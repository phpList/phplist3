Feature: Campaign content cannot run script in another admin's session
    In order to protect super users from a restricted admin's campaign content
    As the super user
    I need the campaign view and previews to show the campaign HTML only in a sandbox, and the footer only as text

    Background:
        Given I have logged in as an administrator
        And a restricted admin "restricted1" with password "Restricted123+" exists
        And a restricted admin "restricted2" with password "Restricted123+" exists
        And I log out
        And I log in as "restricted1" with password "Restricted123+"
        And I start a new campaign
        And I fill in "subject" with "Campaign view XSS"
        And I fill in "fromfield" with "From me me@mydomain.com"
        And I fill in "sendmethod" with "inputhere"
        And I fill in "campaigntitle" with "Campaign view XSS"
        # onbegin is not in the disableJavascript() block list, so it survives saving
        And I set the campaign field "message" to:
            """
            <p>Benign campaign body</p><svg><animate onbegin="window.top.xssBody=1" attributeName="x" dur="1s"></animate></svg>
            """
        And I set the campaign field "footer" to:
            """
            <script>window.xssFooter=1</script>
            """
        And I press "Save and continue editing" and wait for the page to reload
        And I remember the id of the campaign being edited

    Scenario: The super user sees the footer as text and the body only in a sandboxed iframe
        Given I log out
        And I log in as "admin" with password "Mypassword123+"
        When I open the campaign view of that campaign
        Then the page variable "xssBody" should not be set
        And the page variable "xssFooter" should not be set
        And I should see "<script>window.xssFooter=1</script>"
        And the campaign view should not contain "<script>window.xssFooter=1</script>"
        And the campaign view should not contain "<p>Benign campaign body</p>"
        And the campaign view should not contain "<animate onbegin"
        And the campaign HTML content should be shown in a sandboxed iframe
        And the campaign preview iframe should show "Benign campaign body"

    Scenario: The owner sees their own campaign the same way
        When I open the campaign view of that campaign
        Then the page variable "xssBody" should not be set
        And the page variable "xssFooter" should not be set
        And I should see "<script>window.xssFooter=1</script>"
        And the campaign HTML content should be shown in a sandboxed iframe
        And the campaign preview iframe should show "Benign campaign body"

    Scenario: The HTML preview is served sandboxed and without a csrf token
        Given I log out
        And I log in as "admin" with password "Mypassword123+"
        When I request the HTML preview of that campaign
        Then the fetched response status should be 200
        And the fetched response should contain "Benign campaign body"
        And the fetched response should contain "onbegin"
        And the fetched response should not contain "messageView"
        And the fetched response header "Content-Security-Policy" should contain "sandbox"
        And the fetched response header "Content-Security-Policy" should contain "script-src 'none'"
        And the fetched response header "Content-Security-Policy" should contain "frame-ancestors 'self'"
        And the fetched response header "X-Frame-Options" should contain "SAMEORIGIN"
        And the fetched response header "X-Content-Type-Options" should contain "nosniff"
        And the fetched response header "Referrer-Policy" should contain "no-referrer"

    Scenario: The owner can request the HTML preview of their own campaign
        When I request the HTML preview of that campaign
        Then the fetched response status should be 200
        And the fetched response should contain "Benign campaign body"
        And the fetched response header "Content-Security-Policy" should contain "sandbox"

    Scenario: Another restricted admin cannot see the campaign
        Given I log out
        And I log in as "restricted2" with password "Restricted123+"
        When I request the HTML preview of that campaign
        Then the fetched response should not contain "Benign campaign body"
        When I request the campaign view of that campaign with a csrf token
        Then the fetched response should not contain "Benign campaign body"
        And the fetched response should not contain "xssFooter"

    Scenario: The campaign view itself still requires a csrf token
        Given I log out
        And I log in as "admin" with password "Mypassword123+"
        When I request the campaign view of that campaign without a csrf token
        Then the fetched response should be a redirect
        When I request the campaign view of that campaign with a csrf token
        Then the fetched response status should be 200
        And the fetched response should contain "messageView"

    Scenario: The preview url does not let a resend skip the csrf token
        Given I log out
        And I log in as "admin" with password "Mypassword123+"
        When I post a resend of that campaign to its HTML preview url without a csrf token
        Then the fetched response should be a redirect
        And the campaign status should be "draft"

    Scenario: The prepared campaign view is sandboxed and limited to the owner and super users
        Given that campaign is marked as prepared
        When I request the prepared view of that campaign
        Then the fetched response status should be 200
        And the fetched response should contain "Benign campaign body"
        And the fetched response header "Content-Security-Policy" should contain "sandbox"
        And the fetched response header "X-Frame-Options" should contain "SAMEORIGIN"
        And the fetched response header "X-Content-Type-Options" should contain "nosniff"
        Given I log out
        And I log in as "restricted2" with password "Restricted123+"
        When I request the prepared view of that campaign
        Then the fetched response should not contain "Benign campaign body"
        Given I log out
        And I log in as "admin" with password "Mypassword123+"
        When I request the prepared view of that campaign
        Then the fetched response status should be 200
        And the fetched response should contain "Benign campaign body"
