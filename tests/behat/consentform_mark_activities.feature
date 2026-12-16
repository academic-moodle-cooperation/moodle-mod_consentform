@mod @mod_consentform @amc
Feature: In a course, a teacher should be able to add the control of an activity to this consentform module
    In order to add an activity control
    As a teacher
    I need to be able to add the activity to this consentform instance.

  @javascript
  Scenario: Add a consentform and a quiz instance to the course
    Given the following config values are set as admin:
      | config           | value |
      | enablecompletion | 1     |
    And the following "courses" exist:
      | fullname | shortname | category | groupmode | enablecompletion | showcompletionconditions |
      | Course 1 | C1        | 0        | 0         | 1                | 1                        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@teacher.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    When I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1" and I fill the form with:
      | Name                         | My consent form |
      | Consentform text to agree to | Text.....      |
    And I add a quiz activity to course "Course 1" section "1" and I fill the form with:
      | Name        | Test quiz name        |
      | Description | Test quiz description |
    And I add a "True/False" question to the "Test quiz name" quiz with:
      | Question name                      | First question                          |
      | Question text                      | Answer the first question               |
      | General feedback                   | Thank you, this is the general feedback |
      | Correct answer                     | False                                   |
      | Feedback for the response 'True'.  | So you think it is true                 |
      | Feedback for the response 'False'. | So you think it is false                |
    When I am on "Course 1" course homepage
    And I am on the "My consent form" "Consentform activity" page
    And I follow "Define dependencies"
    Then I should see "Test quiz name"
    And I click on "selectcoursemodule[]" "checkbox"
    When I am on "Course 1" course homepage
    Then I should see "Not available unless:"

  @javascript
  Scenario: Deselect all dependencies immediately after selecting all
    Given the following config values are set as admin:
      | config           | value    |
      | enablecompletion | 1        |
      | texteditors      | textarea |
    And the following "courses" exist:
      | fullname | shortname | category | enablecompletion |
      | Course 1 | C1        | 0        | 1                |
    And the following "activities" exist:
      | activity | course | name        | content     |
      | page     | C1     | First page  | First page  |
      | page     | C1     | Second page | Second page |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Test      | Teacher  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1" and I fill the form with:
      | Name                         | Consent to continue |
      | Consentform text to agree to | Please agree.       |
    And I am on the "Consent to continue" "Consentform activity" page
    And I follow "Define dependencies"
    And I click on "#consentform_activitytable .co_all" "css_element"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    And "#consentform_activitytable .selectcoursemodule:checked" "css_element" should exist
    And I click on "#consentform_activitytable .co_none" "css_element"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    When I change all consentform dependencies to selected and immediately clear them
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    Then "#consentform_activitytable tr[data-consentform-selected=true]" "css_element" should not exist
    And no consentform dependency checkbox should be selected
    And "#consentform_activitytable tr[data-consentform-selected=false]" "css_element" should exist
    And I reload the page
    And no consentform dependency checkbox should be selected
