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
     * @var array names of the marker plugins created by a scenario, removed after it
     */
    private $markerPlugins = array();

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
     */
    public function iPostToStoreMessage($subject)
    {
        $this->postToStoreMessage($subject, true);
    }

    /**
     * @When I post subject :subject to the storemessage action of that campaign without a csrf token
     */
    public function iPostToStoreMessageWithoutToken($subject)
    {
        $this->postToStoreMessage($subject, false);
    }

    private function postToStoreMessage($subject, $withToken)
    {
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
     * The pattern is a regex with an unnamed group on purpose: Behat 3.5 passes a :name placeholder as a
     * named argument and the text block as a positional one, which is a fatal error on PHP 8.
     *
     * @Given /^I set the campaign field "([^"]*)" to:$/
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
     * Created directly in the database, with either "all" privileges or "no" privileges.
     *
     * @Given a restricted admin :login with password :password and :privileges privileges exists
     */
    public function aRestrictedAdminWithPrivilegesExists($login, $password, $privileges)
    {
        $prefix = $this->db()['prefix'];
        $this->execute(sprintf("delete from %sadmin where loginname = '%s'", $prefix, $this->escape($login)));
        $this->execute(sprintf(
            "insert into %sadmin (loginname, namelc, email, created, password, passwordchanged, superuser, disabled, privileges)
            values('%s', '%s', '%s', now(), '%s', now(), 0, 0, '%s')",
            $prefix,
            $this->escape($login),
            $this->escape(strtolower($login)),
            $this->escape($login.'@example.com'),
            hash('sha256', $password),
            // "unset" is an admin whose privileges were never stored
            $privileges === 'unset' ? '' : $this->escape(serialize(array_fill_keys(
                array('subscribers', 'campaigns', 'statistics', 'settings'),
                $privileges === 'all'
            )))
        ));
    }

    /**
     * @Given a list :list owned by :login with subscriber :email exists
     */
    public function aListWithSubscriberExists($list, $login, $email)
    {
        $prefix = $this->db()['prefix'];
        $link = $this->db()['link'];
        $this->execute(sprintf("delete from %slist where name = '%s'", $prefix, $this->escape($list)));
        $this->execute(sprintf("delete from %suser_user where email = '%s'", $prefix, $this->escape($email)));
        $this->execute(sprintf(
            "insert into %slist (name, description, entered, active, owner)
            select '%s', '', now(), 1, id from %sadmin where loginname = '%s'",
            $prefix,
            $this->escape($list),
            $prefix,
            $this->escape($login)
        ));
        $listId = mysqli_insert_id($link);
        $this->execute(sprintf(
            "insert into %suser_user (email, confirmed, entered, uniqid, uuid) values('%s', 1, now(), '%s', '%s')",
            $prefix,
            $this->escape($email),
            md5($email),
            md5($email)
        ));
        $this->execute(sprintf(
            'insert into %slistuser (userid, listid, entered) values(%d, %d, now())',
            $prefix,
            mysqli_insert_id($link),
            $listId
        ));
    }

    /**
     * {subscriber:email} and {list:name} are replaced with the id of that subscriber or list.
     *
     * @When I request the admin url :query with a csrf token
     */
    public function iRequestTheAdminUrl($query)
    {
        $this->fetch('/lists/admin/'.$this->replaceIds($query).'&tk='.$this->csrfToken());
    }

    /**
     * @When I post :body to the storemessage url of that campaign
     */
    public function iPostToTheStoreMessageUrl($body)
    {
        $this->fetch(
            sprintf('/lists/admin/?page=pageaction&action=storemessage&id=%d&tk=%s', $this->campaignId, $this->csrfToken()),
            'POST',
            $this->replaceIds($body)
        );
    }

    /**
     * @Then subscriber :email should not be blacklisted
     */
    public function subscriberShouldNotBeBlacklisted($email)
    {
        $this->assertCount(1, sprintf(
            "select count(*) from %suser_user where blacklisted = 0 and email = '%s'",
            $this->db()['prefix'],
            $this->escape($email)
        ));
    }

    /**
     * @Given the config item :item is :value
     */
    public function theConfigItemIs($item, $value)
    {
        $prefix = $this->db()['prefix'];
        $this->execute(sprintf("delete from %sconfig where item = '%s'", $prefix, $this->escape($item)));
        $this->execute(sprintf(
            "insert into %sconfig (item, value, editable) values('%s', '%s', 1)",
            $prefix,
            $this->escape($item),
            $this->escape($value)
        ));
    }

    /**
     * The plugins action stores md5('plugin-<name>-initialised') when it disables or enables a plugin.
     *
     * @Given the plugin settings of :name have not been written
     */
    public function thePluginSettingsHaveNotBeenWritten($name)
    {
        $this->execute(sprintf("delete from %sconfig where item = '%s'", $this->db()['prefix'], md5('plugin-'.$name.'-initialised')));
    }

    /**
     * @Then the plugin settings of :name should not have been written
     */
    public function thePluginSettingsShouldNotHaveBeenWritten($name)
    {
        $this->assertPluginSettingsWritten($name, false);
    }

    /**
     * @Then the plugin settings of :name should have been written
     */
    public function thePluginSettingsShouldHaveBeenWritten($name)
    {
        $this->assertPluginSettingsWritten($name, true);
    }

    private function assertPluginSettingsWritten($name, $expected)
    {
        $value = $this->configValue(md5('plugin-'.$name.'-initialised'));
        if (($value !== null) !== $expected) {
            throw new ExpectationException(
                sprintf('The plugin settings of "%s" were %swritten', $name, $value === null ? 'not ' : ''),
                $this->session()
            );
        }
    }

    /**
     * A campaign that was sent to, clicked by and bounced for the subscriber.
     *
     * @Given a campaign :title owned by :login was sent to :email with link :url
     */
    public function aCampaignWasSentTo($title, $login, $email, $url)
    {
        $prefix = $this->db()['prefix'];
        $link = $this->db()['link'];
        $title = $this->escape($title);
        $url = $this->escape($url);
        $userId = (int) $this->replaceIds('{subscriber:'.$email.'}');
        $this->execute(sprintf("delete from %slinktrack_forward where url = '%s'", $prefix, $url));
        $this->execute(sprintf(
            "insert into %smessage (subject, fromfield, tofield, replyto, message, entered, status, owner, uuid)
            select '%s', '', '', '', '', now(), 'sent', id, uuid() from %sadmin where loginname = '%s'",
            $prefix, $title, $prefix, $this->escape($login)
        ));
        $messageId = mysqli_insert_id($link);
        $this->execute(sprintf("insert into %smessagedata (id, name, data) values(%d, 'campaigntitle', '%s')", $prefix, $messageId, $title));
        $this->execute(sprintf("insert into %susermessage (messageid, userid, entered, status) values(%d, %d, now(), 'sent')", $prefix, $messageId, $userId));
        $this->execute(sprintf('insert into %suser_message_bounce (user, message, bounce, time) values(%d, %d, %d, now())', $prefix, $userId, $messageId, $messageId));
        $this->execute(sprintf("insert into %slinktrack (messageid, userid, url, forward, clicked) values(%d, %d, '%s', '%s', 1)", $prefix, $messageId, $userId, $url, $url));
        $this->execute(sprintf("insert into %slinktrack_forward (url, urlhash, uuid) values('%s', md5('%s'), uuid())", $prefix, $url, $url));
        $this->execute(sprintf('insert into %slinktrack_uml_click (messageid, userid, forwardid, firstclick, latestclick, clicked) values(%d, %d, %d, now(), now(), 1)',
            $prefix, $messageId, $userId, mysqli_insert_id($link)));
    }

    private function configValue($item)
    {
        $row = mysqli_fetch_row($this->execute(sprintf(
            "select value from %sconfig where item = '%s'",
            $this->db()['prefix'],
            $this->escape($item)
        )));

        return $row ? $row[0] : null;
    }

    /**
     * A plugin as the plugins page lists it for deletion: only the info file and the plugin
     * directory, no plugin code, so that the plugin loader never runs anything from it.
     *
     * @Given a plugin :name installed from the interface exists
     */
    public function aPluginInstalledFromTheInterfaceExists($name)
    {
        $dir = $this->pluginDir().'/'.$name;
        if (!is_dir($dir)) {
            mkdir($dir);
        }
        file_put_contents($dir.'.info.txt', serialize(array('installUrl' => 'behat')));
        $this->markerPlugins[$name] = true;
    }

    /**
     * @Then the plugin :name should still be installed
     */
    public function thePluginShouldStillBeInstalled($name)
    {
        if (!is_file($this->pluginDir().'/'.$name.'.info.txt')) {
            throw new ExpectationException(sprintf('The plugin "%s" was deleted', $name), $this->session());
        }
    }

    /**
     * @Then the plugin :name should have been deleted
     */
    public function thePluginShouldHaveBeenDeleted($name)
    {
        if (is_file($this->pluginDir().'/'.$name.'.info.txt')) {
            throw new ExpectationException(sprintf('The plugin "%s" was not deleted', $name), $this->session());
        }
    }

    /**
     * @When I request the admin url :query without a csrf token
     */
    public function iRequestTheAdminUrlWithoutToken($query)
    {
        $this->fetch('/lists/admin/'.$this->replaceIds($query));
    }

    /**
     * @AfterScenario
     */
    public function removeMarkerPlugins()
    {
        foreach (array_keys($this->markerPlugins) as $name) {
            $dir = $this->pluginDir().'/'.$name;
            if (is_file($dir.'.info.txt')) {
                unlink($dir.'.info.txt');
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
        $this->markerPlugins = array();
    }

    private function pluginDir()
    {
        return dirname(__DIR__, 3).'/public_html/lists/admin/plugins';
    }

    /**
     * @Then subscriber :email should be blacklisted
     */
    public function subscriberShouldBeBlacklisted($email)
    {
        $this->assertCount(1, sprintf(
            "select count(*) from %suser_user where blacklisted = 1 and email = '%s'",
            $this->db()['prefix'],
            $this->escape($email)
        ));
    }

    /**
     * @Then list :list should be targeted by :count campaigns
     */
    public function listShouldBeTargeted($list, $count)
    {
        $this->assertCount($count, sprintf(
            'select count(*) from %slistmessage where listid = %d',
            $this->db()['prefix'],
            $this->replaceIds('{list:'.$list.'}')
        ));
    }

    /**
     * @Then list :list should have :count subscribers
     */
    public function listShouldHaveSubscribers($list, $count)
    {
        $this->assertCount($count, sprintf(
            'select count(*) from %slistuser where listid = %d',
            $this->db()['prefix'],
            $this->replaceIds('{list:'.$list.'}')
        ));
    }

    /**
     * @Given subscriber :email is blacklisted
     */
    public function subscriberIsBlacklisted($email)
    {
        $this->execute(sprintf(
            "update %suser_user set blacklisted = 1 where email = '%s'",
            $this->db()['prefix'],
            $this->escape($email)
        ));
    }

    /**
     * Blacklisted the way the "jump off" unsubscribe does it, which reconcileusers
     * option deleteblacklistedunsubscribed looks for.
     *
     * @Given subscriber :email unsubscribed with "jump off"
     */
    public function subscriberUnsubscribedWithJumpOff($email)
    {
        $prefix = $this->db()['prefix'];
        $this->subscriberIsBlacklisted($email);
        $email = $this->escape($email);
        $this->execute(sprintf("delete from %suser_blacklist where email = '%s'", $prefix, $email));
        $this->execute(sprintf("delete from %suser_blacklist_data where email = '%s'", $prefix, $email));
        $this->execute(sprintf("insert into %suser_blacklist (email, added) values('%s', now())", $prefix, $email));
        $this->execute(sprintf(
            "insert into %suser_blacklist_data (email, name, data) values('%s', 'reason', '%s')",
            $prefix,
            $email,
            $this->escape('"Jump off" set, reason not requested')
        ));
    }

    /**
     * @Given an empty list :list owned by :login exists
     */
    public function anEmptyListExists($list, $login)
    {
        $prefix = $this->db()['prefix'];
        $this->execute(sprintf("delete from %slist where name = '%s'", $prefix, $this->escape($list)));
        $this->execute(sprintf(
            "insert into %slist (name, description, entered, active, owner)
            select '%s', '', now(), 1, id from %sadmin where loginname = '%s'",
            $prefix,
            $this->escape($list),
            $prefix,
            $this->escape($login)
        ));
    }

    /**
     * @Then subscriber :email should exist
     */
    public function subscriberShouldExist($email)
    {
        $this->assertCount(1, sprintf(
            "select count(*) from %suser_user where email = '%s'",
            $this->db()['prefix'],
            $this->escape($email)
        ));
    }

    /**
     * @Then list :list should exist
     */
    public function listShouldExist($list)
    {
        $this->assertCount(1, sprintf(
            "select count(*) from %slist where name = '%s'",
            $this->db()['prefix'],
            $this->escape($list)
        ));
    }

    /**
     * Open the subscriber page and submit its form with a new email address. When the page shows
     * no edit form (access refused), nothing is submitted.
     *
     * @When I change the email of subscriber :email to :newEmail on the subscriber page
     */
    public function iChangeTheSubscriberEmail($email, $newEmail)
    {
        // left over from an earlier run, it would make the change fail as a duplicate
        $this->execute(sprintf("delete from %suser_user where email = '%s'", $this->db()['prefix'], $this->escape($newEmail)));
        $this->visitPath('/lists/admin/'.$this->replaceIds('?page=user&id={subscriber:'.$email.'}'));
        $this->waitForPage();
        $submitted = $this->session()->evaluateScript(sprintf(
            "(function () { var f = document.getElementsByName('email')[0]; var b = document.getElementsByName('change')[0];".
            " if (!f || !b) { return false; } f.value = %s; window.__behatBeforeSubmit = true; b.click(); return true; })()",
            json_encode($newEmail)
        ));
        if ($submitted) {
            $this->featureContext->spins(function () {
                if (!$this->session()->evaluateScript("typeof window.__behatBeforeSubmit === 'undefined' && document.readyState === 'complete'")) {
                    throw new Exception('The page has not reloaded yet');
                }
            });
        }
    }

    /**
     * @Given admin :login requested the password reset token :token :hours hours ago
     */
    public function adminRequestedAPasswordResetToken($login, $token, $hours)
    {
        $prefix = $this->db()['prefix'];
        $this->execute(sprintf("delete from %sadmin_password_request where key_value = '%s'", $prefix, $this->escape($token)));
        $this->execute(sprintf(
            "insert into %sadmin_password_request (date, admin, key_value)
            select date_sub(now(), interval %d hour), id, '%s' from %sadmin where loginname = '%s'",
            $prefix,
            $hours,
            $this->escape($token),
            $prefix,
            $this->escape($login)
        ));
    }

    /**
     * Posts straight to the branch of the login page that writes the password, without opening the reset link first.
     *
     * @When I post the new password :password for admin :login with the reset token :token
     */
    public function iPostANewPasswordWithResetToken($password, $login, $token)
    {
        $row = mysqli_fetch_row($this->execute(sprintf(
            "select id from %sadmin where loginname = '%s'",
            $this->db()['prefix'],
            $this->escape($login)
        )));
        $this->visitPath('/lists/admin/');
        $this->waitForPage();
        $this->fetch(
            '/lists/admin/?page=login&token='.urlencode($token),
            'POST',
            http_build_query(array('password1' => $password, 'password2' => $password, 'admin' => $row[0]))
        );
    }

    /**
     * @When I request the password reset link with token :token
     */
    public function iRequestThePasswordResetLink($token)
    {
        $this->visitPath('/lists/admin/');
        $this->waitForPage();
        $this->fetch('/lists/admin/?page=login&token='.urlencode($token));
    }

    /**
     * @Then the password of admin :login should be :password
     */
    public function thePasswordOfAdminShouldBe($login, $password)
    {
        $this->assertCount(1, sprintf(
            "select count(*) from %sadmin where loginname = '%s' and password = '%s'",
            $this->db()['prefix'],
            $this->escape($login),
            hash('sha256', $password)
        ));
    }

    private function assertCount($expected, $query)
    {
        $row = mysqli_fetch_row($this->execute($query));
        if ((int) $row[0] !== (int) $expected) {
            throw new ExpectationException(sprintf('Expected %d, got %d for: %s', $expected, $row[0], $query), $this->session());
        }
    }

    private function replaceIds($text)
    {
        return preg_replace_callback('/\{(subscriber|list):([^}]+)\}/', function ($m) {
            $row = mysqli_fetch_row($this->execute(sprintf(
                $m[1] === 'list' ? "select id from %slist where name = '%s'" : "select id from %suser_user where email = '%s'",
                $this->db()['prefix'],
                $this->escape($m[2])
            )));
            if (!$row) {
                throw new ExpectationException(sprintf('There is no %s "%s"', $m[1], $m[2]), $this->session());
            }

            return $row[0];
        }, $text);
    }

    private function escape($value)
    {
        return mysqli_real_escape_string($this->db()['link'], $value);
    }

    private function execute($query)
    {
        $link = $this->db()['link'];
        $result = mysqli_query($link, $query);
        if ($result === false) {
            throw new RuntimeException(mysqli_error($link).': '.$query);
        }

        return $result;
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
