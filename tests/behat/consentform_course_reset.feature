@mod @mod_consentform @amc @javascript
Feature: Resetting Consentform responses for a course

  Scenario: A learner can agree again after a teacher clears Consentform action data
    Given the following config values are set as admin:
      | enableavailability  | 1 |
      | enablecompletion    | 1 |
      | enableasyncresets   | 0 |
      | grade_displaytype   | 1 |
      | grade_decimalpoints | 2 |
    And the following "courses" exist:
      | fullname  | shortname | enablecompletion |
      | Workshops | C1        | 1                |
    And the following "users" exist:
      | username |
      | teacher1 |
      | student1 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activity" exists:
      | activity   | consentform      |
      | course     | C1               |
      | name       | Workshop consent |
      | completion | 2                |
      | usegrade   | 1                |
    And the following "activity" exists:
      | activity | page                             |
      | course   | C1                               |
      | name     | Workshop guide                   |
      | content  | Bring your workshop notes along. |
    And the page "Workshop guide" has a "agreement" restriction from the consent form "Workshop consent"
    And I am on the "Workshop consent" "consentform activity" page logged in as "student1"
    And I press "Agree"
    And I am on "C1" course homepage
    And "Workshop guide" "link" should exist in the "Workshop guide" "activity"
    And I navigate to "User report" in the course gradebook
    And the following should exist in the "user-grade" table:
      | Grade item       | Grade |
      | Workshop consent | 1.00  |
    And I am on the "Workshops" "reset" page logged in as "teacher1"
    When I click on "Deselect all" "button"
    And I set the field "Clear all action data" to "1"
    And I click on "Reset course" "button"
    And I click on "Reset course" "button" in the "Reset course?" "dialogue"
    Then I should see "Done" in the "All data removed" "table_row"
    And I am on the "C1" "course" page logged in as "student1"
    And I should see "Not available unless" in the "Workshop guide" "core_availability > Activity availability"
    And "Workshop guide" "link" should not exist in the "Workshop guide" "activity"
    And I navigate to "User report" in the course gradebook
    And the following should exist in the "user-grade" table:
      | Grade item       | Grade |
      | Workshop consent | -     |
    And I am on the "Workshop consent" "consentform activity" page
    And I press "Agree"
    And I am on "C1" course homepage
    And I follow "Workshop guide"
    And I should see "Bring your workshop notes along."
    And I am on "C1" course homepage
    And I navigate to "User report" in the course gradebook
    And the following should exist in the "user-grade" table:
      | Grade item       | Grade |
      | Workshop consent | 1.00  |
