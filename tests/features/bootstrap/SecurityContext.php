<?php

use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for authorization tests that need a second, restricted (non super user) admin.
 */
class SecurityContext implements Context
{
    /**
     * @var FeatureContext
     */
    private $featureContext;

    /**
     * @var int|null id of the campaign created by the super user
     */
    private $campaignId;

    /**
     * @var array|null status, type, headers and body of the last fetched response
     */
    private $response;

    /**
     * @var array|null database link and table prefix; static because the config file
     *                 (which defines constants) can only be included once per process
     */
    private static $db;

    /**
     * @var string|null path of the phpList config file, for direct database access
     */
    private $configFile;

    /**
     * @param string|null $config_file phpList config file; defaults to public_html/lists/config/config.php
     */
    public function __construct($config_file = null)
    {
        $this->configFile = $config_file;
    }

    /**
     * @param BeforeScenarioScope $scope
     * @BeforeScenario
     */
    public function beforeScenario(BeforeScenarioScope $scope)
    {
        $this->featureContext = $scope->getEnvironment()->getContext('FeatureContext');
        $this->campaignId = null;
        $this->response = null;
    }

    private function session()
    {
        return $this->featureContext->getSession();
    }

    /**
     * Visit a path relative to the Mink base_url (Selenium only accepts absolute urls).
     */
    private function visitPath($path)
    {
        $this->session()->visit($this->featureContext->locatePath($path));
    }

    private function waitForPage()
    {
        $this->session()->wait(5000, "document.readyState === 'complete'");
    }

    /**
     * @Given I remember the id of the campaign being edited
     */
    public function iRememberTheCampaignId()
    {
        $this->waitForPage();
        if (!preg_match('/[?&]id=(\d+)/', $this->session()->getCurrentUrl(), $m)) {
            throw new ExpectationException('No campaign id in the url '.$this->session()->getCurrentUrl(), $this->session());
        }
        $this->campaignId = (int) $m[1];
    }

    /**
     * @Given a restricted admin :login with password :password exists
     */
    public function aRestrictedAdminExists($login, $password)
    {
        $this->visitPath('/lists/admin/?page=admin');
        $this->waitForPage();
        $js = sprintf(
            "document.getElementsByName('loginname')[0].value=%s;".
            "document.getElementsByName('email')[0].value=%s;".
            "var r=document.getElementById('passwordoption0'); if (r) { r.checked=true; }".
            "document.getElementById('adminpassword').value=%s;".
            "document.getElementById('confirmpassword').value=%s;".
            // a restricted admin that can work with its own campaigns (not a super user)
            "var c=document.getElementsByName('campaigns')[0]; if (c) { c.checked=true; }".
            "document.getElementById('savechanges').click();",
            json_encode($login),
            json_encode($login.'@example.com'),
            json_encode($password),
            json_encode($password)
        );
        $this->session()->executeScript($js);
        $this->waitForPage();
    }

    /**
     * @Given I log out
     */
    public function iLogOut()
    {
        $this->visitPath('/lists/admin/?page=logout');
        $this->waitForPage();
    }

    /**
     * @Given I log in as :login with password :password
     */
    public function iLogInAs($login, $password)
    {
        $this->visitPath('/lists/admin/');
        $this->waitForPage();
        $this->featureContext->fillField('login', $login);
        $this->featureContext->fillField('password', $password);
        $this->featureContext->pressButton('Continue');
        $this->featureContext->spins(function () {
            if ($this->session()->getPage()->findById('logout') === null) {
                throw new Exception('Not logged in yet');
            }
        });
    }

    /**
     * Post to the storemessage action of the remembered campaign using the session of the logged in admin.
     *
     * @When I post subject :subject to the storemessage action of that campaign
     * @When I post subject :subject to the storemessage action of that campaign :withToken a csrf token
     */
    public function iPostToStoreMessage($subject, $withToken = 'with')
    {
        $withToken = $withToken !== 'without';
        $script = <<<JS
(function () {
    var html = document.documentElement.innerHTML;
    var m = html.match(/[?&;]tk=([a-f0-9]+)/);
    var url = './?action=storemessage&id=%d' + (%s && m ? '&tk=' + m[1] : '');
    var xhr = new XMLHttpRequest();
    xhr.open('POST', url, false);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.send('subject=' + encodeURIComponent(%s) + '&message=' + encodeURIComponent('replaced body'));
    return xhr.status;
})();
JS;
        $this->session()->evaluateScript(sprintf(
            $script,
            $this->campaignId,
            $withToken ? 'true' : 'false',
            json_encode($subject)
        ));
    }

    /**
     * @Given I start a new campaign
     */
    public function iStartANewCampaign()
    {
        $this->visitPath('/lists/admin/?page=send&new=1');
        $this->waitForPage();
    }

    /**
     * Set a form field by name through JavaScript, so that the value (HTML, quotes, script tags)
     * is stored exactly as written, including fields on campaign tabs that are not visible.
     *
     * @Given I set the campaign field :name to:
     */
    public function iSetTheCampaignFieldTo($name, PyStringNode $value)
    {
        $this->waitForPage();
        $set = $this->session()->evaluateScript(sprintf(
            "(function () { var f = document.getElementsByName(%s)[0]; if (!f) { return false; } f.value = %s; return true; })()",
            json_encode($name),
            json_encode($value->getRaw())
        ));
        if (!$set) {
            throw new ExpectationException(sprintf('No form field named "%s"', $name), $this->session());
        }
    }

    /**
     * Press a button and wait until the browser has loaded the page the form posted to, so that a
     * following step (e.g. logging out) cannot abort the request before it is stored.
     *
     * @Given I press :button and wait for the page to reload
     */
    public function iPressAndWaitForReload($button)
    {
        $this->session()->executeScript('window.__behatBeforeSubmit = true;');
        $this->featureContext->pressButton($button);
        $this->featureContext->spins(function () {
            $reloaded = $this->session()->evaluateScript(
                "typeof window.__behatBeforeSubmit === 'undefined' && document.readyState === 'complete'"
            );
            if (!$reloaded) {
                throw new Exception('The page has not reloaded yet');
            }
        });
    }

    /**
     * @When I open the campaign view of that campaign
     */
    public function iOpenTheCampaignView()
    {
        $this->visitPath(sprintf('/lists/admin/?page=message&id=%d&tk=%s', $this->campaignId, $this->csrfToken()));
        $this->waitForPage();
    }

    /**
     * @Then the campaign HTML content should be shown in a sandboxed iframe
     */
    public function theHtmlContentShouldBeInASandboxedIframe()
    {
        $iframe = $this->session()->getPage()->find('css', 'table.messageView iframe#campaignpreview');
        if ($iframe === null) {
            throw new ExpectationException('No preview iframe in the campaign view', $this->session());
        }
        $sandbox = $iframe->getAttribute('sandbox');
        if ($sandbox === null || trim($sandbox) !== '') {
            // an empty sandbox attribute applies every restriction (no scripts, opaque origin)
            throw new ExpectationException(sprintf('The preview iframe sandbox is "%s", expected an empty sandbox attribute', var_export($sandbox, true)), $this->session());
        }
        $src = (string) $iframe->getAttribute('src');
        if (strpos($src, 'htmlpreview=1') === false || preg_match('/[?&]tk=/', $src)) {
            throw new ExpectationException(sprintf('Unexpected preview iframe src "%s" (must be the preview url, without a csrf token)', $src), $this->session());
        }
    }

    /**
     * @Then the campaign view should not contain :text
     */
    public function theCampaignViewShouldNotContain($text)
    {
        if (strpos($this->session()->getPage()->getContent(), $text) !== false) {
            throw new ExpectationException(sprintf('"%s" is inline in the campaign view', $text), $this->session());
        }
    }

    /**
     * @Then the campaign preview iframe should show :text
     */
    public function theCampaignPreviewIframeShouldShow($text)
    {
        $this->session()->switchToIFrame('campaignpreview');
        try {
            $this->featureContext->spins(function () use ($text) {
                if (strpos($this->session()->getPage()->getText(), $text) === false) {
                    throw new Exception(sprintf('"%s" not shown in the preview iframe', $text));
                }
            }, 5);
        } finally {
            $this->session()->switchToIFrame(null);
        }
    }

    /**
     * @Then the page variable :name should not be set
     */
    public function thePageVariableShouldNotBeSet($name)
    {
        // give event handlers such as SVG animation onbegin time to fire
        sleep(2);
        $set = $this->session()->evaluateScript(sprintf('typeof window[%s] !== "undefined"', json_encode($name)));
        if ($set) {
            throw new ExpectationException(sprintf('window.%s was set: a script from the campaign ran in the admin page', $name), $this->session());
        }
    }

    /**
     * @When I request the HTML preview of that campaign
     */
    public function iRequestTheHtmlPreview()
    {
        $this->fetch(sprintf('/lists/admin/?page=message&id=%d&htmlpreview=1&omitall=yes', $this->campaignId));
    }

    /**
     * @When I request the campaign view of that campaign with a csrf token
     */
    public function iRequestTheCampaignViewWithToken()
    {
        $this->fetch(sprintf('/lists/admin/?page=message&id=%d&tk=%s', $this->campaignId, $this->csrfToken()));
    }

    /**
     * @When I request the campaign view of that campaign without a csrf token
     */
    public function iRequestTheCampaignViewWithoutToken()
    {
        $this->fetch(sprintf('/lists/admin/?page=message&id=%d', $this->campaignId));
    }

    /**
     * @When I post a resend of that campaign to its HTML preview url without a csrf token
     */
    public function iPostAResendToThePreviewUrl()
    {
        $this->fetch(
            sprintf('/lists/admin/?page=message&id=%d&htmlpreview=1&omitall=yes', $this->campaignId),
            'POST',
            'resend=1&list%5Ball%5D=1'
        );
    }

    /**
     * @When I request the prepared view of that campaign
     */
    public function iRequestThePreparedView()
    {
        $this->fetch(sprintf('/lists/admin/?page=viewmessage&embed=yes&omitall=yes&id=%d', $this->campaignId));
    }

    /**
     * @Then the fetched response status should be :status
     */
    public function theFetchedResponseStatusShouldBe($status)
    {
        if ((string) $this->response['status'] !== (string) $status) {
            throw new ExpectationException(sprintf('Expected status %s, got %s (%s)', $status, $this->response['status'], $this->response['type']), $this->session());
        }
    }

    /**
     * @Then the fetched response should be a redirect
     */
    public function theFetchedResponseShouldBeARedirect()
    {
        if ($this->response['type'] !== 'opaqueredirect') {
            throw new ExpectationException(sprintf('Expected a redirect, got status %s (%s)', $this->response['status'], $this->response['type']), $this->session());
        }
    }

    /**
     * @Then the fetched response header :name should contain :value
     */
    public function theFetchedResponseHeaderShouldContain($name, $value)
    {
        $name = strtolower($name);
        $actual = isset($this->response['headers'][$name]) ? $this->response['headers'][$name] : null;
        if ($actual === null || stripos($actual, $value) === false) {
            throw new ExpectationException(sprintf('Header %s is "%s", expected it to contain "%s"', $name, var_export($actual, true), $value), $this->session());
        }
    }

    /**
     * @Then the fetched response should contain :text
     */
    public function theFetchedResponseShouldContain($text)
    {
        if (strpos($this->response['body'], $text) === false) {
            throw new ExpectationException(sprintf('The response does not contain "%s"', $text), $this->session());
        }
    }

    /**
     * @Then the fetched response should not contain :text
     */
    public function theFetchedResponseShouldNotContain($text)
    {
        if (strpos($this->response['body'], $text) !== false) {
            throw new ExpectationException(sprintf('The response contains "%s"', $text), $this->session());
        }
    }

    /**
     * Campaigns only get the "prepared" status with USE_PREPARE enabled, which the test install does not use.
     *
     * @Given that campaign is marked as prepared
     */
    public function thatCampaignIsMarkedAsPrepared()
    {
        $db = $this->db();
        mysqli_query($db['link'], sprintf(
            "update %smessage set status = 'prepared' where id = %d",
            $db['prefix'],
            $this->campaignId
        ));
    }

    /**
     * @Then the campaign status should be :status
     */
    public function theCampaignStatusShouldBe($status)
    {
        $db = $this->db();
        $res = mysqli_query($db['link'], sprintf('select status from %smessage where id = %d', $db['prefix'], $this->campaignId));
        $row = $res ? mysqli_fetch_row($res) : null;
        if (!$row || $row[0] !== $status) {
            throw new ExpectationException(sprintf('Expected campaign status "%s", got "%s"', $status, $row ? $row[0] : 'no campaign'), $this->session());
        }
    }

    /**
     * Fetch a url with the browser session of the logged in admin, without following redirects,
     * and keep the status, headers and body for the "fetched response" steps.
     */
    private function fetch($url, $method = 'GET', $body = null)
    {
        if (strpos($this->session()->getCurrentUrl(), '/lists/admin/') === false) {
            $this->visitPath('/lists/admin/');
            $this->waitForPage();
        }
        $script = <<<'JS'
(function (url, method, body) {
    window.__behatResponse = undefined;
    var opts = {method: method, credentials: 'same-origin', redirect: 'manual'};
    if (body !== null) {
        opts.headers = {'Content-Type': 'application/x-www-form-urlencoded'};
        opts.body = body;
    }
    fetch(url, opts).then(function (r) {
        var headers = {};
        r.headers.forEach(function (v, k) { headers[k.toLowerCase()] = v; });
        return r.text().then(function (text) {
            window.__behatResponse = {status: r.status, type: r.type, headers: headers, body: text};
        });
    }).catch(function (e) {
        window.__behatResponse = {status: -1, type: 'error', headers: {}, body: String(e)};
    });
})(%s, %s, %s);
JS;
        $this->session()->executeScript(sprintf($script, json_encode($url), json_encode($method), json_encode($body)));
        if (!$this->session()->wait(10000, 'window.__behatResponse !== undefined')) {
            throw new ExpectationException(sprintf('No response for %s %s', $method, $url), $this->session());
        }
        $this->response = json_decode($this->session()->evaluateScript('JSON.stringify(window.__behatResponse)'), true);
    }

    /**
     * The CSRF token of the logged in admin, taken from the links on an admin page.
     */
    private function csrfToken()
    {
        if (strpos($this->session()->getCurrentUrl(), '/lists/admin/') === false
            || !preg_match('/[?&;]tk=([a-f0-9]{32})/', $this->session()->getPage()->getContent())
        ) {
            $this->visitPath('/lists/admin/');
            $this->waitForPage();
        }
        if (!preg_match('/[?&;]tk=([a-f0-9]{32})/', $this->session()->getPage()->getContent(), $m)) {
            throw new ExpectationException('No csrf token found on the page', $this->session());
        }

        return $m[1];
    }

    /**
     * Connection to the phpList database, using the settings of the phpList config file under test.
     */
    private function db()
    {
        if (self::$db === null) {
            $configFile = $this->configFile ?: dirname(__DIR__, 3).'/public_html/lists/config/config.php';
            $config = (static function ($file) {
                include $file;

                return get_defined_vars();
            })($configFile);
            $link = mysqli_connect(
                $config['database_host'],
                $config['database_user'],
                $config['database_password'],
                $config['database_name'],
                isset($config['database_port']) ? (int) $config['database_port'] : 3306
            );
            if (!$link) {
                throw new RuntimeException('Cannot connect to the phpList database from '.$configFile);
            }
            self::$db = array(
                'link'   => $link,
                'prefix' => isset($config['table_prefix']) ? $config['table_prefix'] : 'phplist_',
            );
        }

        return self::$db;
    }

    /**
     * @Then the campaign subject should be :subject
     */
    public function theCampaignSubjectShouldBe($subject)
    {
        $this->visitPath(sprintf('/lists/admin/?page=send&id=%d', $this->campaignId));
        $this->waitForPage();
        $field = $this->session()->getPage()->findField('subject');
        if ($field === null || $field->getValue() !== $subject) {
            throw new ExpectationException(
                sprintf('Expected campaign subject "%s", got "%s"', $subject, $field ? $field->getValue() : 'no field'),
                $this->session()
            );
        }
    }
}
