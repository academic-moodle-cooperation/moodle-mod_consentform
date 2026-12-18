@mod @mod_consentform @amc
Feature: Managing activity dependencies from a consent form

  Background:
    Given the following config values are set as admin:
      | enablecompletion   | 1 |
      | enableavailability | 1 |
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
    And the following "activities" exist:
      | activity    | name           | course | section | completion | nocoursemoduleslist |
      | consentform | Workshop terms | C1     | 1       | 2          | 0                   |
      | quiz        | Workshop quiz  | C1     | 1       | 0          |                     |
      | page        | Workshop guide | C1     | 1       | 0          |                     |

  @javascript
  Scenario: Administration lists eligible activities and links to their settings
    When I am on the "Workshop terms" "consentform activity" page logged in as "teacher1"
    And "Define dependencies" "link" should exist in the "region-main" "region"
    And I select "Administration" from secondary navigation
    And I should see "Mark all the activities or resources in the list"
    And ".selectcoursemodule:enabled" "css_element" should exist in the "Workshop quiz" "table_row"
    And ".selectcoursemodule:enabled" "css_element" should exist in the "Workshop guide" "table_row"
    And I click on "Workshop quiz" "link" in the "Workshop quiz" "table_row"
    Then the field "Name" matches value "Workshop quiz"
    And "Save and return to course" "button" should exist

  Scenario: Hiding the dependency list keeps existing restrictions in place
    Given the page "Workshop guide" has a "agreement" restriction from the consent form "Workshop terms"
    When I am on the "Workshop terms" "consentform activity editing" page logged in as "teacher1"
    And I set the field "No course module list" to "1"
    And I press "Save and return to course"
    And I am on the "Workshop terms" "consentform activity" page
    And "Define dependencies" "link" should not exist in the "region-main" "region"
    And "Administration" "link" should not exist in the ".secondary-navigation" "css_element"
    And I should see "This instance of consentform shows no course module list to configure dependencies"
    And I follow "Link to the module settings"
    And the field "No course module list" matches value "1"
    And I am on the "C1" "course" page logged in as "student1"
    Then I should see "Not available unless" in the "Workshop guide" "core_availability > Activity availability"
    And "Workshop guide" "link" should not exist in the "Workshop guide" "activity"

  @javascript
  Scenario: Clearing a quiz dependency restores learner access
    Given the quiz "Workshop quiz" has a "agreement" restriction from the consent form "Workshop terms"
    When I am on the "Workshop terms" "consentform activity" page logged in as "teacher1"
    And I follow "Define dependencies"
    And ".selectcoursemodule:checked:enabled" "css_element" should exist in the "Workshop quiz" "table_row"
    And I click on ".selectcoursemodule" "css_element" in the "Workshop quiz" "table_row"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    And ".selectcoursemodule:not(:checked):enabled" "css_element" should exist in the "Workshop quiz" "table_row"
    And I am on the "C1" "course" page logged in as "student1"
    Then "Workshop quiz" "link" should exist in the "Workshop quiz" "activity"
    And I should not see "Not available unless" in the "Workshop quiz" "activity"

  @javascript
  Scenario: Selecting a quiz dependency restricts learner access
    When I am on the "Workshop terms" "consentform activity" page logged in as "teacher1"
    And I follow "Define dependencies"
    And ".selectcoursemodule:not(:checked):enabled" "css_element" should exist in the "Workshop quiz" "table_row"
    And I click on ".selectcoursemodule" "css_element" in the "Workshop quiz" "table_row"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    And ".selectcoursemodule:checked:enabled" "css_element" should exist in the "Workshop quiz" "table_row"
    And I am on the "C1" "course" page logged in as "student1"
    And "Workshop quiz" "link" should not exist in the "Workshop quiz" "activity"
    Then I should see "Not available unless:"

  @javascript
  Scenario: Deselect all dependencies immediately after selecting all
    Given I am on the "Workshop terms" "consentform activity" page logged in as "teacher1"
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
