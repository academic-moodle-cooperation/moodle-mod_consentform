@mod @mod_consentform @amc
Feature: Consentform management and participant roles

  Background:
    Given the following config values are set as admin:
      | enablecompletion | 1 |
    And the following "courses" exist:
      | fullname  | shortname | enablecompletion |
      | Workshops | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email            |
      | student1 | Sam       | Malik    | sam@example.com  |
      | student2 | Jade      | Bell     | jade@example.com |
    And the following "roles" exist:
      | name        | shortname   | archetype |
      | Participant | participant | student   |
    And the following "course enrolments" exist:
      | user     | course | role        |
      | student1 | C1     | participant |
      | student2 | C1     | student     |
    And the following "activities" exist:
      | activity    | name           | idnumber       | course | completion | optionrefuse |
      | consentform | Workshop terms | workshop-terms | C1     | 2          | 1            |
    And the following "mod_consentform > responses" exist:
      | consentform    | user     | response |
      | workshop-terms | student2 | agreed   |

  Scenario Outline: An explicit management capability opens the management view
    Given the following "permission overrides" exist:
      | capability             | permission | role        | contextlevel | reference   |
      | mod/consentform:submit | Allow      | participant | <scope>      | <reference> |
    When I am on the "Workshop terms" "consentform activity" page logged in as "student1"
    Then "View all agreements" "link" should exist in the "region-main" "region"
    And "Define dependencies" "link" should exist in the "region-main" "region"
    And I should see "1" in the "#region-main .list-group a[href*='tab=1'] .badge" "css_element"
    And "Agree" "button" should not exist

    Examples:
      | scope  | reference      |
      | course | C1             |
      | module | workshop-terms |

  Scenario: An activity override gives a course manager the participant view for that form
    Given the following "activities" exist:
      | activity    | name         | course | completion |
      | consentform | Course terms | C1     | 2          |
    And the following "permission overrides" exist:
      | capability             | permission | role        | contextlevel | reference      |
      | mod/consentform:submit | Allow      | participant | course       | C1             |
      | mod/consentform:submit | Prevent    | participant | module       | workshop-terms |
    When I am on the "Course terms" "consentform activity" page logged in as "student1"
    And "View all agreements" "link" should exist in the "region-main" "region"
    And I am on the "Workshop terms" "consentform activity" page
    Then I should see "Please confirm."
    And "Agree" "button" should exist
    And "Refuse" "button" should exist
    And "View all agreements" "link" should not exist in the "region-main" "region"
    And "Define dependencies" "link" should not exist in the "region-main" "region"

  @javascript
  Scenario: An administrator with a course role can manage consent and preview the participant view
    Given the following "course enrolments" exist:
      | user  | course | role           |
      | admin | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name           | course |
      | page     | Workshop guide | C1     |
    When I am on the "Workshop terms" "consentform activity" page logged in as "admin"
    And I follow "View all agreements"
    And the following should exist in the "generaltable" table:
      | Email address    | Status |
      | jade@example.com | agreed |
    And I am on the "Workshop terms" "consentform activity" page
    And I follow "Define dependencies"
    And ".selectcoursemodule:enabled" "css_element" should exist in the "Workshop guide" "table_row"
    And I am on the "Workshop terms" "consentform activity" page
    And I follow "Switch role to..." in the user menu
    And I press "Student"
    And I am on the "Workshop terms" "consentform activity" page
    Then I should see "Please confirm."
    And "Agree" "button" should exist
    And "Refuse" "button" should exist
