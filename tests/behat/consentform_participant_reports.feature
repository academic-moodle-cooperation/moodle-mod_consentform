@mod @mod_consentform @amc @javascript
Feature: Consentform participant reports and exports

  Background:
    Given the following config values are set as admin:
      | enablecompletion | 1 |
    And the following "courses" exist:
      | fullname  | shortname | enablecompletion |
      | Workshops | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher1 | Alex      | Taylor   | teacher@example.com |
      | student1 | Jade      | Bell     | jade@example.com    |
      | student2 | Ana       | Ortega   | ana@example.com     |
      | student3 | Nina      | Novak    | nina@example.com    |
      | student4 | Sam       | Malik    | sam@example.com     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
      | student4 | C1     | student        |
    And the following "activities" exist:
      | activity    | name           | course | completion | optionrefuse | optionrevoke |
      | consentform | Workshop terms | C1     | 2          | 1            | 1            |
    And the following "mod_consentform > responses" exist:
      | consentform    | user     | response |
      | Workshop terms | student1 | agreed   |
      | Workshop terms | student2 | refused  |
      | Workshop terms | student3 | revoked  |

  Scenario Outline: A response filter shows and exports only the matching participant
    When I am on the "Workshop terms" "consentform activity" page logged in as "teacher1"
    And I click on "All" "link" in the "#region-main .list-group" "css_element"
    And I set the field "jump" to "<report> (1)"
    Then I should see "<report>" in the "#region-main h2" "css_element"
    And the following should exist in the "generaltable" table:
      | First name  | Last name  | Email address | Status   |
      | <firstname> | <lastname> | <email>       | <status> |
    And I should see "1" node occurrences of type "tr" in the ".generaltable tbody" "css_element"
    And the "Export" download matches the Consentform report table

    Examples:
      | report      | firstname | lastname | email            | status    |
      | Agreements  | Jade      | Bell     | jade@example.com | agreed    |
      | Refusals    | Ana       | Ortega   | ana@example.com  | refused   |
      | Revocations | Nina      | Novak    | nina@example.com | revoked   |
      | No action   | Sam       | Malik    | sam@example.com  | No Action |

  Scenario: The All report shows and exports every participant with their current status
    When I am on the "Workshop terms" "consentform activity" page logged in as "teacher1"
    And I follow "View all agreements"
    And I set the field "jump" to "All (4)"
    Then I should see "All" in the "#region-main h2" "css_element"
    And the following should exist in the "generaltable" table:
      | First name | Last name | Email address    | Status    |
      | Jade       | Bell      | jade@example.com | agreed    |
      | Ana        | Ortega    | ana@example.com  | refused   |
      | Nina       | Novak     | nina@example.com | revoked   |
      | Sam        | Malik     | sam@example.com  | No Action |
    And I should see "4" node occurrences of type "tr" in the ".generaltable tbody" "css_element"
    And "Sam" row "Date" column of "generaltable" table should contain "-"
    And the "Export" download matches the Consentform report table
