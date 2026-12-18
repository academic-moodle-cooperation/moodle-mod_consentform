@mod @mod_consentform @amc @consentform_workflow_edges
Feature: Consentform responses, restrictions and downloads work through Moodle pages
  Background:
    Given the following config values are set as admin:
      | enablecompletion   | 1 |
      | enableavailability | 1 |
      | contextlocking     | 1 |
    And the following "categories" exist:
      | name           | idnumber |
      | Consent tests  | CFTEST   |
    And the following "courses" exist:
      | fullname        | shortname | category | numsections | enablecompletion |
      | Consent course  | CF1       | CFTEST   | 2           | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher1 | Alex      | Teacher  | teacher@example.com |
      | student1 | Zoë       | Élan     | zoe@example.com     |
      | student2 | Ana       | Zulu     | ana@example.com     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CF1    | editingteacher |
      | student1 | CF1    | student        |
      | student2 | CF1    | student        |
    And the following "activities" exist:
      | activity    | course | section | name  | completion | confirmincourseoverview | showdescription | optionrevoke |
      | consentform | CF1    | 1       | Terms | 2          | 1                       | 1               | 1            |

  @javascript
  Scenario: Agreeing and revoking inline refreshes access to a dependent activity
    Given the following "activities" exist:
      | activity | course | section | name           |
      | page     | CF1    | 1       | Follow-up page |
    And the page "Follow-up page" has a "agreement" restriction from the consent form "Terms"
    When I am on the "CF1" "course" page logged in as "student1"
    Then ".activity-instance a" "css_element" should not exist in the "Follow-up page" "activity"
    When I press "Agree" in the inline confirmation for "Terms"
    Then ".activity-instance a" "css_element" should exist in the "Follow-up page" "activity"
    And the consent form "Terms" has one "agreed" response for "student1"
    When I press "Revoke" in the inline confirmation for "Terms"
    Then ".activity-instance a" "css_element" should not exist in the "Follow-up page" "activity"
    And the consent form "Terms" has one "revoked" response for "student1"

  @javascript
  Scenario: Refusing inline records the learner's response
    Given the following "activities" exist:
      | activity    | name           | course | section | completion | confirmincourseoverview | showdescription | optionrefuse |
      | consentform | Workshop terms | CF1    | 1       | 2          | 1                       | 1               | 1            |
    When I am on the "CF1" "course" page logged in as "student1"
    And I press "Refuse" in the inline confirmation for "Workshop terms"
    And I am on the "Workshop terms" "consentform activity" page
    Then I should see "You have refused agreement at"
    And "Refuse" "button" should not exist

  @javascript
  Scenario Outline: Context locks hide response actions on both confirmation paths
    Given the "<level>" context of the consent form "Terms" is locked
    When I am on the "Terms" "consentform activity" page logged in as "student1"
    Then "Agree" "button" should not exist
    And I should see "Please confirm."
    When I am on "CF1" course homepage
    Then the inline confirmation for "Terms" is read-only and shows "Please confirm."

    Examples:
      | level    |
      | activity |
      | course   |
      | category |

  @javascript
  Scenario: Section and course bulk controls preserve protected restrictions
    Given the following "activities" exist:
      | activity | course | section | name             |
      | page     | CF1    | 1       | First page       |
      | page     | CF1    | 2       | Second page      |
      | page     | CF1    | 1       | Alternative page |
      | page     | CF1    | 2       | Negated page     |
    And the page "Alternative page" has a "alternative" restriction from the consent form "Terms"
    And the page "Negated page" has a "negated" restriction from the consent form "Terms"
    When I am on the "Terms" "consentform activity" page logged in as "teacher1"
    And I follow "Define dependencies"
    And I click on ".co_section_all.section1" "css_element"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    And the page "First page" has Consentform dependency status "linked" for "Terms"
    And the page "Second page" has Consentform dependency status "unlinked" for "Terms"
    And I click on "#consentform_activitytable thead .co_all" "css_element"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    And the page "Second page" has Consentform dependency status "linked" for "Terms"
    And I click on ".co_section_none.section1" "css_element"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    And the page "First page" has Consentform dependency status "unlinked" for "Terms"
    And the page "Second page" has Consentform dependency status "linked" for "Terms"
    And I click on "#consentform_activitytable tfoot .co_none" "css_element"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    Then the page "Second page" has Consentform dependency status "unlinked" for "Terms"
    And the page "Alternative page" has Consentform dependency status "alternative" for "Terms"
    And the page "Negated page" has Consentform dependency status "negated" for "Terms"

  @javascript
  Scenario: Course bulk selection leaves dependencies unchanged when the form is locked
    Given the following "activities" exist:
      | activity | course | section | name        |
      | page     | CF1    | 1       | First page  |
      | page     | CF1    | 2       | Second page |
    And the "activity" context of the consent form "Terms" is locked
    When I am on the "Terms" "consentform activity" page logged in as "teacher1"
    And I follow "Define dependencies"
    And I click on ".co_all" "css_element"
    Then the page "First page" has Consentform dependency status "unlinked" for "Terms"
    And the page "Second page" has Consentform dependency status "unlinked" for "Terms"

  Scenario: Participants see the confirmation form instead of the management report
    Given I am on the "Terms" "consentform activity" page logged in as "student1"
    Then "View all agreements" "link" should not exist
    And "Define dependencies" "link" should not exist
    When I visit the "participant report" management page for the consent form "Terms"
    Then "Agree" "button" should exist
    And "Export" "link" should not exist
    And I should not see "ana@example.com"
    When I visit the "activity dependencies" management page for the consent form "Terms"
    Then "#consentform_activitytable" "css_element" should not exist

  Scenario: A teacher downloads the selected unanswered report in descending name order
    Given I am on the "Terms" "consentform activity" page logged in as "teacher1"
    When I follow "No action"
    And I follow "Last name"
    Then the "Export" download contains these Consentform CSV rows:
      | Zulu | Ana | ana@example.com | - | No Action |
      | Élan | Zoë | zoe@example.com | - | No Action |

  Scenario: A delimiter and double quotes in a participant name stay within one exported field
    Given the following "users" exist:
      | username | firstname | lastname          | email           |
      | student3 | Sam       | Dufour; "Dubois"  | sam@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student3 | CF1    | student |
    And I am on the "Terms" "consentform activity" page logged in as "teacher1"
    When I follow "No action"
    Then the "Export" download contains these Consentform CSV rows:
      | Dufour; "Dubois" | Sam | sam@example.com | - | No Action |
      | Élan             | Zoë | zoe@example.com | - | No Action |
      | Zulu             | Ana | ana@example.com | - | No Action |

  @javascript
  Scenario: A copied consent form keeps its attachment and accepts a separate response
    Given the consent form "Terms" has a nested confirmation attachment
    And the following "mod_consentform > responses" exist:
      | consentform | user     | response |
      | Terms       | student1 | agreed   |
    When I log in as "teacher1"
    And I am on "CF1" course homepage with editing mode on
    And I duplicate "Terms" activity
    And I should see "Terms (copy)"
    And I am on the "Terms (copy)" "consentform activity" page logged in as "student1"
    And I should not see "You have agreed at"
    And I press "Agree"
    And I am on the "Terms (copy)" "consentform activity" page
    Then I should see "You have agreed at"
    And the consent form "Terms" has one "agreed" response for "student1"
    And following "Read the terms file" should download a file that:
      | Contains text | These are the restored consent terms. |
