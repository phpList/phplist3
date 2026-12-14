Feature: Private lists on the preferences page
  In order to keep private lists private
  As a subscriber
  I must keep and see the private lists I am on, but never be able to join new ones

  Background:
    Given I have private list "Private staff list"
    And I have private list "Private secret list"

  Scenario: A subscriber stays on their private list and sees it
    Given subscriber "private-member@example.com" is on list "Private staff list"
    When I open the preferences page of "private-member@example.com"
    Then I must see "Private staff list"
    When I save the preferences form
    Then subscriber "private-member@example.com" should be on list "Private staff list"

  Scenario: A subscriber cannot see private lists they are not on
    Given subscriber "private-outsider@example.com" exists
    When I open the preferences page of "private-outsider@example.com"
    Then I should not see "Private secret list"

  Scenario: A subscriber cannot join a private list with a crafted request
    Given subscriber "private-member@example.com" is on list "Private staff list"
    When I open the preferences page of "private-member@example.com"
    And I try to subscribe to "Private secret list" by tampering with the preferences form
    Then subscriber "private-member@example.com" should not be on list "Private secret list"
    And subscriber "private-member@example.com" should be on list "Private staff list"

  Scenario: A subscriber can leave a private list they are on
    Given subscriber "private-leaver@example.com" is on list "Private staff list"
    When I open the preferences page of "private-leaver@example.com"
    And I uncheck the "Private staff list" list
    And I save the preferences form
    Then subscriber "private-leaver@example.com" should not be on list "Private staff list"

  Scenario: A subscriber can leave a public list that is not on the subscribe page
    Given the subscribe page only offers the list "newsletter"
    And subscriber "public-leaver@example.com" is on list "Public extra list"
    When I open the preferences page of "public-leaver@example.com"
    And I uncheck the "Public extra list" list
    And I save the preferences form
    Then subscriber "public-leaver@example.com" should not be on list "Public extra list"

  Scenario: A private list that is the only list in its category is shown
    Given I have private list "Private category list"
    And the subscribe page only offers the list "newsletter"
    And the subscribe page shows the list "Private category list" in the category "Staff only"
    And subscriber "category-member@example.com" is on list "Private category list"
    When I open the preferences page of "category-member@example.com"
    Then I must see "Private category list"
