Feature: Authorization of the storemessage action
    In order to protect campaigns from other admins
    As the super user
    I need the storemessage action to only accept requests from the campaign owner with a valid token

    Background:
        Given I have logged in as an administrator
        And I follow "Campaigns"
        And I follow "Send a campaign"
        And I follow "Start a new campaign"
        When I fill in "subject" with "Victim Campaign Original"
        And I fill in "fromfield" with "From me me@mydomain.com"
        And I fill in "sendmethod" with "inputhere"
        And I fill in "message" with "Original body"
        And I fill in "campaigntitle" with "Victim campaign"
        And I press "Save and continue editing"
        Then I must see "Original body"
        And I remember the id of the campaign being edited

    Scenario: The owner can update the campaign through storemessage
        When I post subject "Updated by owner" to the storemessage action of that campaign
        Then the campaign subject should be "Updated by owner"

    Scenario: A request without a CSRF token is refused
        When I post subject "No token" to the storemessage action of that campaign without a csrf token
        And I log out
        And I log in as "admin" with password "Mypassword123+"
        Then the campaign subject should be "Victim Campaign Original"

    Scenario: A restricted admin cannot rewrite another admin's campaign
        Given a restricted admin "restricted1" with password "Restricted123+" exists
        And I log out
        And I log in as "restricted1" with password "Restricted123+"
        When I post subject "PWNED-BY-RESTRICTED" to the storemessage action of that campaign
        And I log out
        And I log in as "admin" with password "Mypassword123+"
        Then the campaign subject should be "Victim Campaign Original"
