Feature: Expiry of administrator password reset tokens
    In order to keep an old password reset mail from giving access to an account
    As an administrator
    A reset token should stop working after 24 hours, also when it is posted directly

    Background:
        Given a restricted admin "resetadmin" with password "Original123+" and "no" privileges exists

    Scenario: An expired token cannot be used to set a new password
        Given admin "resetadmin" requested the password reset token "behatexpiredtoken" 25 hours ago
        When I post the new password "Attacker123+" for admin "resetadmin" with the reset token "behatexpiredtoken"
        Then the password of admin "resetadmin" should be "Original123+"
        And the fetched response should contain "Unknown token or time expired"

    Scenario: A valid token can be used to set a new password
        Given admin "resetadmin" requested the password reset token "behatvalidtoken" 23 hours ago
        When I post the new password "Changed123+" for admin "resetadmin" with the reset token "behatvalidtoken"
        Then the password of admin "resetadmin" should be "Changed123+"
        And I log in as "resetadmin" with password "Changed123+"

    Scenario: The reset link shows the new password form for a valid token only
        Given admin "resetadmin" requested the password reset token "behatvalidtoken" 23 hours ago
        When I request the password reset link with token "behatvalidtoken"
        Then the fetched response should contain "password1"
        Given admin "resetadmin" requested the password reset token "behatexpiredtoken" 25 hours ago
        When I request the password reset link with token "behatexpiredtoken"
        Then the fetched response should not contain "password1"
