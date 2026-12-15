<?php

use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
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
     * @param BeforeScenarioScope $scope
     * @BeforeScenario
     */
    public function beforeScenario(BeforeScenarioScope $scope)
    {
        $this->featureContext = $scope->getEnvironment()->getContext('FeatureContext');
        $this->campaignId = null;
    }

    private function session()
    {
        return $this->featureContext->getSession();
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
        $this->session()->visit('/lists/admin/?page=admin');
        $this->waitForPage();
        $js = sprintf(
            "document.getElementsByName('loginname')[0].value=%s;".
            "document.getElementsByName('email')[0].value=%s;".
            "var r=document.getElementById('passwordoption0'); if (r) { r.checked=true; }".
            "document.getElementById('adminpassword').value=%s;".
            "document.getElementById('confirmpassword').value=%s;".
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
        $this->session()->visit('/lists/admin/?page=logout');
        $this->waitForPage();
    }

    /**
     * @Given I log in as :login with password :password
     */
    public function iLogInAs($login, $password)
    {
        $this->session()->visit('/lists/admin/');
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
     * @Then the campaign subject should be :subject
     */
    public function theCampaignSubjectShouldBe($subject)
    {
        $this->session()->visit(sprintf('/lists/admin/?page=send&id=%d', $this->campaignId));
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
