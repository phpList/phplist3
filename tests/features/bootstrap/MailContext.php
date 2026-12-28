<?php

use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;


/**
 * Class MailContext
 */
class MailContext implements Context
{
    /**
     * How long to wait for an email to arrive, in seconds
     */
    const MAX_WAIT = 10;

    private $mailDir;

    private $renderSentEmailTable = true;

    public function __construct($mail_dir)
    {
        $this->mailDir = $mail_dir;
    }

    /**
     * Send the queued campaigns, the way a cron job does
     *
     * @When I process the queue from the command line
     */
    public function iProcessTheQueueFromTheCommandLine()
    {
        $lists = dirname(__DIR__, 3).'/public_html/lists';
        $command = sprintf(
            '%s %s -c %s -p processqueue 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($lists.'/admin/index.php'),
            escapeshellarg($lists.'/config/config.php')
        );
        exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            throw new \Exception(sprintf(
                "Processing the queue failed with exit code %d:\n%s",
                $exitCode,
                implode(PHP_EOL, $output)
            ));
        }
    }

    /**
     * Empty mails directory before scenario
     *
     * @BeforeScenario @emptySentMail
     * @Then I have empty mailbox
     */
    public function iHaveEmptyEmailBox()
    {
        $files = $this->getMailFiles();
        foreach($files as $file){
            unlink($file);
        }
    }

    /**
     * @Given /I should have email sent with the following:/
     */
    public function iHaveSentEmailWithTheFollowing(TableNode $node)
    {
        // we should disable rendering sent email table first.
        $this->renderSentEmailTable = false;

        $map = array(
            'from' => 'iHaveEmailSentFrom',
            'from_address' => 'iHaveEmailSentFromAddress',
            'to_address' => 'iHaveEmailSentToAddress',
            'to' => 'iHaveSentEmailToAddress',
        );
        $rows = $node->getRowsHash();
        $exceptions = [];
        foreach($rows as $name => $expected){
            $underscore = strtr($name,array(
                ' ' => "_",
            ));
            if(!isset($map[$underscore])){
                throw new \InvalidArgumentException(sprintf(
                    'Can not find email sent property for this "%s" key. Valid property is: ',
                    implode(", ", array_keys($map))
                ));
            }
            $callback = [$this, $map[$underscore]];
            try {
                call_user_func($callback,$expected);
            }catch (\Exception $e){
                $exceptions[] = $e->getMessage();
            }
        }

        $this->renderSentEmailTable = true;

        if(count($exceptions) > 0){
            $message = sprintf(
                "Failed to assert sent email. Error Messages:\n%s".PHP_EOL,
                implode(PHP_EOL,$exceptions)
            );
            $this->renderException($message);
        }
    }


    /**
     * @Given /I should have email sent from address "(.*)"/
     * @throws Exception
     */
    public function iHaveEmailSentFromAddress($from)
    {
        if(!$this->assertEmailProperty('getFromAddress',$from)){
            $this->renderException(sprintf(
                'No email sent from "%s" address.',
                $from
            ));
        }
    }

    /**
     * @Given /I should have email sent from "(.*)"/
     */
    public function iHaveEmailSentFrom($senderName)
    {
        if(!$this->assertEmailProperty('getFromName',$senderName)){
            $this->renderException(sprintf(
                'No sender with "%s" name found in sent email.',
                $senderName
            ));
        }
    }

    /**
     * @Given /I should have email sent to address "(.*)"/
     */
    public function iHaveEmailSentToAddress($to)
    {
        if(!$this->assertEmailProperty('getToAddress',$to)){
            $this->renderException(sprintf(
                'No sent email found to "%s" address.',
                $to
            ));
        }
    }

    /**
     * @Given /^I should have email sent to "(.*)"/
     */
    public function iHaveEmailSentToName($toName)
    {
        if(!$this->assertEmailProperty('getToName',$toName)){
            $this->renderException(sprintf(
                'No sent email found to "%s".',
                $toName
            ));
        }
    }

    /**
     * @Given /I should have email sent contains "(.*)"/
     * @throws AssertSentEmailException
     */
    public function iHaveEmailSentContains($expected)
    {
        if(!$this->assertEmailProperty('getTextMessage',$expected,true)){
            $this->renderException(sprintf(
                'There are no sent email messages containing "%s".',
                $expected
            ));
        }
    }

    /**
     * @param $message
     * @throws AssertSentEmailException
     */
    private function renderException($message)
    {
        throw new AssertSentEmailException($message);
    }

    /**
     * Check that one of the emails has the expected value, waiting for it to arrive
     */
    private function assertEmailProperty($property,$expected, $assertContains = false)
    {
        $giveUpAt = time() + self::MAX_WAIT;
        do {
            foreach($this->getMessages() as $message){
                if($this->messageMatches($message,$property,$expected,$assertContains)){
                    return true;
                }
            }
            usleep(500000);
        } while (time() < $giveUpAt);

        return false;
    }

    private function messageMatches(Message $message,$property,$expected,$assertContains)
    {
        $value = $message->$property();
        if(is_array($value)){
            return in_array($expected,$value);
        }
        if($assertContains){
            return strpos((string) $value,$expected) !== false;
        }

        return $value == $expected;
    }

    /**
     * @return Message[]
     */
    private function getMessages()
    {
        $messages = [];
        foreach($this->getMailFiles() as $file){
            $messages[] = Message::from(file_get_contents($file));
        }

        return $messages;
    }

    /**
     * smtp-sink stores the emails in a directory for each hour, so look in the subdirectories as well
     *
     * @return string[]
     */
    private function getMailFiles()
    {
        clearstatcache(true);
        $files = [];
        if(!is_dir($this->mailDir)){
            return $files;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->mailDir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach($iterator as $file){
            if($file->isFile()){
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}

class AssertSentEmailException extends \Exception
{
}
