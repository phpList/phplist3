Feature: Restricted admins stay within their own privileges, lists and subscribers
    In order to share an installation between several admins
    As the super user
    I need page actions and subscriber pages to refuse what an admin has no access to

    Background:
        Given a restricted admin "noprivs" with password "Restricted123+" and "no" privileges exists
        And a restricted admin "listowner" with password "Restricted123+" and "all" privileges exists
        And a list "Other list" owned by "admin" with subscriber "victim@example.com" exists
        And a list "Own list" owned by "listowner" with subscriber "own@example.com" exists

    Scenario Outline: An admin without privileges cannot run page actions
        When I log in as "noprivs" with password "Restricted123+"
        And I request the admin url "<url>" with a csrf token
        Then subscriber "victim@example.com" should not be blacklisted
        And the fetched response should contain "Access denied"

        Examples:
            | url                                                                                       |
            | ?page=pageaction&action=user&blacklist=1&id={subscriber:victim@example.com}               |
            | ?page=home&action=user&blacklist=1&id={subscriber:victim@example.com}                     |
            | ?page=pageaction&action=none&origpage=user&blacklist=1&id={subscriber:victim@example.com} |
            | ?page=pageaction&action=reconcileusers&option=deleteblacklisted                           |
            | ?page=pageaction&action=removeemptylists                                                  |
            | ?page=pageaction&action=mergeduplicatelists                                               |
            | ?page=pageaction&action=processqueue                                                      |

    Scenario: The super user can blacklist a subscriber through the page action
        When I log in as "admin" with password "Mypassword123+"
        And I request the admin url "?page=pageaction&action=user&blacklist=1&id={subscriber:victim@example.com}" with a csrf token
        Then subscriber "victim@example.com" should be blacklisted

    Scenario: A list owner cannot blacklist a subscriber of another admin
        When I log in as "listowner" with password "Restricted123+"
        And I request the admin url "?page=pageaction&action=user&blacklist=1&id={subscriber:victim@example.com}" with a csrf token
        Then subscriber "victim@example.com" should not be blacklisted

    Scenario Outline: Restricted admins cannot delete blacklisted subscribers
        Given subscriber "victim@example.com" is blacklisted
        When I log in as "<login>" with password "Restricted123+"
        And I request the admin url "?page=pageaction&action=reconcileusers&option=deleteblacklisted" with a csrf token
        Then subscriber "victim@example.com" should exist

        Examples:
            | login     |
            | noprivs   |
            | listowner |

    Scenario Outline: Restricted admins cannot run the other reconcile options
        Given a list "Invalid list" owned by "admin" with subscriber "not-an-email" exists
        And subscriber "victim@example.com" unsubscribed with "jump off"
        When I log in as "<login>" with password "Restricted123+"
        And I request the admin url "?page=home&action=reconcileusers&option=<option>" with a csrf token
        Then subscriber "not-an-email" should exist
        And subscriber "victim@example.com" should exist

        Examples:
            | login     | option                        |
            | noprivs   | deleteinvalidemail            |
            | noprivs   | deleteblacklistedunsubscribed |
            | listowner | deleteinvalidemail            |

    Scenario: An admin without privileges cannot read the remote processing secret
        Given the config item "remote_processing_secret" is "behatsecret0123456789"
        When I log in as "noprivs" with password "Restricted123+"
        And I request the admin url "?page=home&action=configure&id=remote_processing_secret" with a csrf token
        Then the fetched response should not contain "behatsecret0123456789"

    Scenario: The super user can read the remote processing secret through the configure action
        Given the config item "remote_processing_secret" is "behatsecret0123456789"
        When I log in as "admin" with password "Mypassword123+"
        And I request the admin url "?page=home&action=configure&id=remote_processing_secret" with a csrf token
        Then the fetched response should contain "behatsecret0123456789"

    Scenario: An admin without privileges cannot change the plugin settings
        Given the plugin settings of "behatprobe" have not been written
        When I log in as "noprivs" with password "Restricted123+"
        And I request the admin url "?page=home&action=plugins&disable=behatprobe" with a csrf token
        Then the plugin settings of "behatprobe" should not have been written

    Scenario: The super user can change the plugin settings
        Given the plugin settings of "behatprobe" have not been written
        When I log in as "admin" with password "Mypassword123+"
        And I request the admin url "?page=home&action=plugins&disable=behatprobe" with a csrf token
        Then the plugin settings of "behatprobe" should have been written

    Scenario: The super user can delete blacklisted subscribers
        Given subscriber "victim@example.com" is blacklisted
        When I log in as "admin" with password "Mypassword123+"
        And I request the admin url "?page=pageaction&action=reconcileusers&option=deleteblacklisted" with a csrf token
        Then list "Other list" should have "0" subscribers

    Scenario Outline: Restricted admins cannot remove the empty lists of other admins
        Given an empty list "Empty list" owned by "admin" exists
        When I log in as "<login>" with password "Restricted123+"
        And I request the admin url "?page=pageaction&action=removeemptylists" with a csrf token
        Then list "Empty list" should exist

        Examples:
            | login     |
            | noprivs   |
            | listowner |

    Scenario: A list owner cannot change the email of a subscriber of another admin
        When I log in as "listowner" with password "Restricted123+"
        And I change the email of subscriber "victim@example.com" to "hijacked@example.com" on the subscriber page
        Then subscriber "victim@example.com" should exist

    Scenario: A list owner can change the email of a subscriber on their own list
        When I log in as "listowner" with password "Restricted123+"
        And I change the email of subscriber "own@example.com" to "own2@example.com" on the subscriber page
        Then subscriber "own2@example.com" should exist

    Scenario: An admin without privileges cannot export a subscriber
        When I log in as "noprivs" with password "Restricted123+"
        And I request the admin url "?page=exportuserdata&id={subscriber:victim@example.com}" with a csrf token
        Then the fetched response should not contain "victim@example.com"

    Scenario Outline: A list owner cannot see subscribers of other admins
        When I log in as "listowner" with password "Restricted123+"
        And I request the admin url "<url>" with a csrf token
        Then the fetched response should not contain "victim@example.com"

        Examples:
            | url                                                     |
            | ?page=user&id={subscriber:victim@example.com}           |
            | ?page=exportuserdata&id={subscriber:victim@example.com} |
            | ?page=members&id=all                                    |

    Scenario: A list owner can see the subscribers on their own list
        When I log in as "listowner" with password "Restricted123+"
        And I request the admin url "?page=user&id={subscriber:own@example.com}" with a csrf token
        Then the fetched response should contain "own@example.com"
        When I request the admin url "?page=exportuserdata&id={subscriber:own@example.com}" with a csrf token
        Then the fetched response should contain "own@example.com"

    Scenario: A list owner cannot put a subscriber of another admin on their own list by id
        When I log in as "listowner" with password "Restricted123+"
        And I request the admin url "?page=members&id={list:Own list}&add=1&doadd={subscriber:victim@example.com}" with a csrf token
        Then list "Own list" should have "1" subscribers

    Scenario: A list owner can only send campaigns to their own lists
        When I log in as "listowner" with password "Restricted123+"
        And I start a new campaign
        And I remember the id of the campaign being edited
        And I post "targetlist[{list:Other list}]=signup&targetlist[{list:Own list}]=signup" to the storemessage url of that campaign
        Then list "Other list" should be targeted by "0" campaigns
        And list "Own list" should be targeted by "1" campaigns

    Scenario Outline: A list owner only sees their own campaigns in the data of a shared subscriber
        Given a campaign "Own campaign" owned by "listowner" was sent to "own@example.com" with link "https://own.example.com/"
        And a campaign "Other campaign" owned by "admin" was sent to "own@example.com" with link "https://other.example.com/"
        When I log in as "listowner" with password "Restricted123+"
        And I request the admin url "<url>" with a csrf token
        Then the fetched response should contain "<own>"
        And the fetched response should not contain "<other>"
        And the fetched response status should be "200"
        When I go to "/lists/admin/?page=logout"
        And I log in as "admin" with password "Mypassword123+"
        And I request the admin url "<url>" with a csrf token
        Then the fetched response should contain "<own>"
        And the fetched response should contain "<other>"

        Examples:
            | url                                                              | own                      | other                      |
            | ?page=pageaction&action=campaigns&id={subscriber:own@example.com} | Own campaign             | Other campaign             |
            | ?page=pageaction&action=bounces&id={subscriber:own@example.com}   | Own campaign             | Other campaign             |
            | ?page=exportuserdata&id={subscriber:own@example.com}              | https://own.example.com/ | https://other.example.com/ |

    Scenario: An admin without stored privileges cannot open the queue processing page
        Given a restricted admin "nostored" with password "Restricted123+" and "unset" privileges exists
        When I log in as "nostored" with password "Restricted123+"
        And I request the admin url "?page=processqueue" with a csrf token
        Then the fetched response should contain "this page can only be used by super admins"
        When I go to "/lists/admin/?page=logout"
        And I log in as "admin" with password "Mypassword123+"
        And I request the admin url "?page=processqueue" with a csrf token
        Then the fetched response should not contain "this page can only be used by super admins"
