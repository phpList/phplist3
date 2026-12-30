<?php

require __DIR__.'/bootstrap.php';

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;

class SubscriberContext implements Context
{
    /**
     * @var FeatureContext
     */
    private $featureContext;

    /**
     * @param BeforeScenarioScope $scope
     * @BeforeScenario
     */
    public function beforeScenario(BeforeScenarioScope $scope)
    {
        $this->featureContext = $scope->getEnvironment()->getContext('FeatureContext');
    }

    /**
     * @param string $list
     * @param PyStringNode $stringNode
     * @throws Exception
     * @Given /I have "(.*)" list with the following subscribers:/
     */
    public function iHaveSubscribersForList($list, PyStringNode $stringNode)
    {
        $rows = $stringNode->getStrings();
        $db = $this->featureContext->getMysqli();
        $list = $this->iHaveList($list);
        $table = 'phplist_listuser';
        foreach($rows as $row){
            $subscriber = $this->iHaveSubscriber($row);

            $select = sprintf(
                'SELECT userid,listid from %s where userid=%s and listid=%s',
                $table,
                $subscriber['id'],
                $list['id']
            );
            $results = $db->query($select)->fetch_assoc();
            if(!isset($results['userid'])){
                // insert here
                $insert = sprintf(
                    'INSERT into %s(userid,listid,entered,modified) VALUES(%s,%s,now(),now())',
                    $table,
                    $subscriber['id'],
                    $list['id']
                );
                $db->query($insert);
                if($db->affected_rows <= 0){
                    throw new \Exception($db->error);
                }
            }
        }
    }

    public function iHaveSubscriber($email)
    {
        $table = 'phplist_user_user';
        $insert = <<<EOC
insert into {$table} (email,entered,htmlemail,confirmed,uniqid)
values("%s",now(),1,1,"%s")
EOC;
        ;
        $select = <<<EOC
select * from {$table} where email = "%s"
EOC;
        $db = $this->featureContext->getMysqli();
        $results = $db
            ->query(sprintf($select,$email))
            ->fetch_assoc()
        ;
        if(isset($results['id'])){
            return $results;
        }

        // else we add subscriber
        $uniqid = bin2hex(random_bytes(16));
        $results = $db
            ->query(sprintf($insert,$email,$uniqid))
        ;

        $results = $db
            ->query(sprintf($select,$email))
            ->fetch_assoc()
        ;
        return $results;
    }

    public function iHaveList($name, $owner = null, $description=null)
    {
        if(is_null($description)){
            $description = 'Description for '.$name;
        }
        if(is_null($owner)){
            $owner = $this->featureContext->getCurrentUser();
        }
        $db = $this->featureContext->getMysqli();
        $selectQuery = sprintf(
            'SELECT * from %s where name="%s"',
            'phplist_list',
            $name
        );

        $results = $db->query($selectQuery)->fetch_array();
        if(isset($results['id'])){
            return $results;
        }

        $query = sprintf(
            'INSERT into %s(name,description,owner,active,entered) values("%s","%s",%s,%s,%s)',
            'phplist_list',
            $name,
            $description,
            $owner['id'],
            1,
            'now()'
        );

        $results = $db->query($query);

        if($db->affected_rows <= 0 ){
            throw new \Exception($db->error);
        }

        $results = $db->query($selectQuery)->fetch_assoc();
        return $results;

    }

    /**
     * @Given /I want to send campaign with title "(.*)"/
     */
    public function iWantToSendCampaignWithTitle($title)
    {
        $db = $this->featureContext->getMysqli();
        $table = 'phplist_message';
        $select = "SELECT id from {$table} where subject='{$title}'";
        $results = $db->query($select)->fetch_assoc();

        if(!isset($results['id'])){
            $uuid = UUID::generate(4);
            $insert = <<<EOC
insert into {$table}
  (subject, status, entered, sendformat, embargo, repeatuntil, owner, uuid)
  values({$title}, "draft", now(), "HTML", now(), now(), , %d, "{$uuid}" )
EOC;

        }

        $link = $this->featureContext->generateUrl([
            'page' => 'send',
            'id' => $results['id'],
        ]);
        $this->featureContext->visit($link);
    }

    /**
     * @param $name
     * @Given /^I check "(.*)" as target list/
     */
    public function iCheckAsTargetList($name)
    {
        $page = $this->featureContext->getSession()->getPage();
        $checkbox = $page->find('xpath', sprintf(
            '//input[@type="checkbox"][starts-with(@name, "targetlist[")][contains(normalize-space(ancestor::li[1]), "%s")]',
            $name
        ));
        if ($checkbox === null) {
            throw new Exception(sprintf('There is no target list "%s"', $name));
        }

        // the lists are divided over tabs by category, and only the lists of the open tab can be checked
        $category = $checkbox->find('xpath', 'ancestor::div[starts-with(@id, "targetlist")][1]');
        $page->find('css', sprintf('a[href="#%s"]', $category->getAttribute('id')))->click();
        $checkbox->check();
    }

    /**
     * @var string email of the subscriber whose preferences page is open
     */
    private $preferencesEmail;

    /**
     * @var int|null list to untick when the form is saved
     */
    private $uncheckListId;

    /**
     * @Given /^I have private list "([^"]*)"$/
     */
    public function iHavePrivateList($name)
    {
        $list = $this->iHaveList($name, array('id' => 1));
        $this->featureContext->getMysqli()->query(sprintf('UPDATE phplist_list SET active = 0 WHERE id = %d', $list['id']));
    }

    /**
     * @Given /^subscriber "([^"]*)" is on list "([^"]*)"$/
     */
    public function subscriberIsOnList($email, $listName)
    {
        $subscriber = $this->iHaveSubscriber($email);
        $list = $this->iHaveList($listName, array('id' => 1));
        $this->featureContext->getMysqli()->query(sprintf(
            'REPLACE INTO phplist_listuser (userid, listid, entered, modified) VALUES (%d, %d, now(), now())',
            $subscriber['id'],
            $list['id']
        ));
    }

    /**
     * @When /^I open the preferences page of "([^"]*)"$/
     */
    public function iOpenThePreferencesPageOf($email)
    {
        $subscriber = $this->iHaveSubscriber($email);
        $this->preferencesEmail = $email;
        $url = '/lists/?p=preferences&uid='.$subscriber['uniqid'];
        if ($this->subscribePageId !== null) {
            $url .= '&id='.$this->subscribePageId;
        }
        $this->featureContext->visit($url);
    }

    /**
     * Posts a signup for a list that is not offered on the form, like a crafted request would.
     *
     * @When /^I try to subscribe to "([^"]*)" by tampering with the preferences form$/
     */
    public function iTamperWithPreferencesForm($listName)
    {
        $list = $this->iHaveList($listName, array('id' => 1));
        $this->submitPreferencesForm((int) $list['id']);
    }

    /**
     * @When /^I save the preferences form$/
     */
    public function iSaveThePreferencesForm()
    {
        $this->submitPreferencesForm(null);
    }

    private function submitPreferencesForm($extraListId)
    {
        $script = <<<JS
(function () {
    var form = document.querySelector('input[name="email"]').form;
    var email = %s;
    form.querySelector('input[name="email"]').value = email;
    var confirm = form.querySelector('input[name="emailconfirm"]');
    if (confirm) { confirm.value = email; }
    function add(name, value) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    }
    add('update', '1');
    var extra = %s;
    var uncheck = %s;
    if (uncheck) { form.querySelector('input[name="list[' + uncheck + ']"]').checked = false; }
    if (extra) { add('list[' + extra + ']', 'signup'); }
    form.submit();
})();
JS;
        $this->featureContext->getSession()->executeScript(sprintf(
            $script,
            json_encode($this->preferencesEmail),
            $extraListId ? (int) $extraListId : 'null',
            $this->uncheckListId ? (int) $this->uncheckListId : 'null'
        ));
        $this->featureContext->iWaitForSeconds(2);
    }

    /**
     * @Then /^subscriber "([^"]*)" should be on list "([^"]*)"$/
     */
    public function subscriberShouldBeOnList($email, $listName)
    {
        if (!$this->isOnList($email, $listName)) {
            throw new \Exception(sprintf('%s is not on list %s', $email, $listName));
        }
    }

    /**
     * @Then /^subscriber "([^"]*)" should not be on list "([^"]*)"$/
     */
    public function subscriberShouldNotBeOnList($email, $listName)
    {
        if ($this->isOnList($email, $listName)) {
            throw new \Exception(sprintf('%s is on list %s', $email, $listName));
        }
    }

    private function isOnList($email, $listName)
    {
        $subscriber = $this->iHaveSubscriber($email);
        $list = $this->iHaveList($listName, array('id' => 1));
        $row = $this->featureContext->getMysqli()->query(sprintf(
            'SELECT 1 FROM phplist_listuser WHERE userid = %d AND listid = %d',
            $subscriber['id'],
            $list['id']
        ))->fetch_assoc();

        return (bool) $row;
    }

    /**
     * @When /^I uncheck the "([^"]*)" list$/
     */
    public function iUncheckTheList($listName)
    {
        $list = $this->iHaveList($listName, array('id' => 1));
        $this->uncheckListId = (int) $list['id'];
    }

    /**
     * @Given /^subscriber "([^"]*)" exists$/
     */
    public function subscriberExists($email)
    {
        $this->iHaveSubscriber($email);
    }

    /**
     * @var int|null id of the subscribe page a scenario created to configure
     */
    private $subscribePageId;

    private function setSubscribePageData($name, $data)
    {
        $db = $this->featureContext->getMysqli();
        if ($this->subscribePageId === null) {
            $db->query("INSERT INTO phplist_subscribepage (title, active, owner) VALUES ('behat page', 1, 1)");
            $this->subscribePageId = (int) $db->insert_id;
        }
        $db->query(sprintf(
            "REPLACE INTO phplist_subscribepage_data (id, name, data) VALUES (%d, '%s', '%s')",
            $this->subscribePageId,
            $name,
            $db->real_escape_string($data)
        ));
    }

    /**
     * @Given /^the subscribe page only offers the list "([^"]*)"$/
     */
    public function theSubscribePageOnlyOffersTheList($listName)
    {
        $list = $this->iHaveList($listName, array('id' => 1));
        $this->setSubscribePageData('lists', (string) $list['id']);
    }

    /**
     * @Given /^the subscribe page shows the list "([^"]*)" in the category "([^"]*)"$/
     */
    public function theSubscribePageShowsTheListInTheCategory($listName, $category)
    {
        $list = $this->iHaveList($listName, array('id' => 1));
        $db = $this->featureContext->getMysqli();
        $db->query(sprintf("UPDATE phplist_list SET category = '%s' WHERE id = %d", $db->real_escape_string($category), $list['id']));
        $this->setSubscribePageData('showcategories', 'yes');
    }

    /**
     * @AfterScenario
     */
    public function removeSubscribePage()
    {
        if ($this->subscribePageId !== null) {
            $db = $this->featureContext->getMysqli();
            $db->query(sprintf('DELETE FROM phplist_subscribepage_data WHERE id = %d', $this->subscribePageId));
            $db->query(sprintf('DELETE FROM phplist_subscribepage WHERE id = %d', $this->subscribePageId));
            $this->subscribePageId = null;
        }
    }
}
