@mod @mod_consentform @amc @javascript
Feature: Using Consentform on a narrow screen

  Background:
    Given the following config values are set as admin:
      | theme              | boost |
      | enablecompletion   | 1     |
      | enableavailability | 1     |
    And the following "courses" exist:
      | fullname  | shortname | enablecompletion |
      | Workshops | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher1 | Alex      | Taylor   | teacher@example.com |
      | student1 | Jade      | Bell     | jade@example.com    |
    And the following "user preferences" exist:
      | user     | preference        | value |
      | teacher1 | drawer-open-index | 0     |
      | student1 | drawer-open-index | 0     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activity" exists:
      | activity            | consentform                               |
      | name                | Workshop consent                          |
      | course              | C1                                        |
      | completion          | 2                                         |
      | confirmationtext    | Please read the workshop terms carefully. |
      | textagreementbutton | Agree to the workshop participation terms |
      | nocoursemoduleslist | 0                                         |

  Scenario: A teacher can open the dependency list and report on a narrow screen
    Given the following "activity" exists:
      | activity | page           |
      | name     | Workshop guide |
      | course   | C1             |
    And the following "mod_consentform > responses" exist:
      | consentform      | user     | response |
      | Workshop consent | student1 | agreed   |
    And I change viewport size to "425x750"
    When I am on the "Workshop consent" "consentform activity" page logged in as "teacher1"
    And I follow "Define dependencies"
    And "#consentform_activitytable" "css_element" should be visible
    And I should see "Workshop guide" in the "#consentform_activitytable" "css_element"
    And I am on the "Workshop consent" "consentform activity" page
    And I follow "View all agreements"
    Then "#region-main table.generaltable" "css_element" should be visible
    And the following should exist in the "generaltable" table:
      | Email address    | Status |
      | jade@example.com | agreed |

  Scenario: A learner can agree on a narrow screen and see their saved response
    Given I change viewport size to "425x750"
    When I am on the "Workshop consent" "consentform activity" page logged in as "student1"
    And I should see "Please read the workshop terms carefully."
    And I press "Agree to the workshop participation terms"
    And I am on the "Workshop consent" "consentform activity" page
    Then I should see "You have agreed at"

  Scenario Outline: A teacher can read the locked completion warning on a narrow screen
    Given I am on the "Workshop consent" "consentform activity" page logged in as "student1"
    And I press "Agree to the workshop participation terms"
    And I change viewport size to "<viewport>"
    When I am on the "Workshop consent" "consentform activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    Then I should see "Completion options locked" in the "#fitem_id_completedwarning" "css_element"
    And I should see "This activity is marked as done for one or more students." in the "#fitem_id_completedwarning" "css_element"
    And "Unlock completion settings" "button" should be visible
    And the completion warning fits its form columns

    Examples:
      | viewport |
      | 425x750  |
      | 768x900  |
