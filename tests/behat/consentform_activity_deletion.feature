@mod @mod_consentform @amc @javascript
Feature: Deleting a consent form with dependent activities

  Scenario: A dependent activity stays restricted after its consent form is deleted
    Given the following config values are set as admin:
      | enablecompletion   | 1 |
      | enableavailability | 1 |
    And the following config values are set as admin:
      | coursebinenable | 1 | tool_recyclebin |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Workshop | C1        | 1                |
    And the following "users" exist:
      | username |
      | teacher1 |
      | student1 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity    | name             | course | completion |
      | consentform | Workshop consent | C1     | 2          |
      | page        | Workshop guide   | C1     | 0          |
    And the page "Workshop guide" has a "agreement" restriction from the consent form "Workshop consent"
    When I log in as "teacher1"
    And I am on "Workshop" course homepage with editing mode on
    And I delete "Workshop consent" activity
    And I run all adhoc tasks
    And I am on the "Workshop" "course" page logged in as "student1"
    Then "Workshop consent" "activity" should not exist
    And I should see "(Missing activity)" in the "Workshop guide" "core_availability > Activity availability"
    And "Workshop guide" "link" should not exist in the "Workshop guide" "activity"
