Feature: Deleting a plugin needs a CSRF token
    In order to keep the installed plugins when I visit another site while logged in
    As an administrator
    I need the plugins page to refuse a delete request without my session token

    Scenario: A delete request without a token does not delete the plugin
        Given a plugin "behatcsrfprobe" installed from the interface exists
        When I log in as "admin" with password "Mypassword123+"
        And I request the admin url "?page=plugins&delete=behatcsrfprobe" without a csrf token
        Then the plugin "behatcsrfprobe" should still be installed

    Scenario: A delete request with a token deletes the plugin
        Given a plugin "behatcsrfprobe" installed from the interface exists
        When I log in as "admin" with password "Mypassword123+"
        And I request the admin url "?page=plugins&delete=behatcsrfprobe" with a csrf token
        Then the plugin "behatcsrfprobe" should have been deleted
