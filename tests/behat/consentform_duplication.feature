@mod @mod_consentform @amc @javascript
Feature: Duplicating consent forms within a course

  Scenario: Copies retain the consent settings and their dependency can be removed independently
    Given the following config values are set as admin:
      | enablecompletion   | 1        |
      | enableavailability | 1        |
      | texteditors        | textarea |
    And the following "courses" exist:
      | fullname       | shortname | enablecompletion |
      | Consent course | CF        | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Alex      | Teacher  |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CF     | editingteacher |
    And the following "activity" exists:
      | activity             | consentform                     |
      | course               | CF                              |
      | section              | 1                               |
      | name                 | Workshop terms                  |
      | completion           | 2                               |
      | confirmationtext     | Please read the workshop terms. |
      | textagreementbutton  | Accept workshop terms           |
      | textrefusalbutton    | Decline workshop terms          |
      | textrevocationbutton | Withdraw my consent             |
      | optionrefuse         | 1                               |
      | optionrevoke         | 1                               |
      | usegrade             | 1                               |
    And the following "activity" exists:
      | activity | page               |
      | course   | CF                 |
      | section  | 1                  |
      | name     | Workshop resources |
    And the page "Workshop resources" has a "agreement" restriction from the consent form "Workshop terms"
    When I log in as "teacher1"
    And I am on "Consent course" course homepage with editing mode on
    And I duplicate "Workshop terms" activity
    And I should see "Workshop terms (copy)"
    And I am on the "Workshop terms (copy)" "consentform activity editing" page
    And I set the field "Name" to "Morning consent"
    And I press "Save and return to course"
    And I duplicate "Workshop terms" activity
    And I should see "Workshop terms (copy)"
    And I am on the "Workshop terms (copy)" "consentform activity editing" page
    And I set the field "Name" to "Afternoon consent"
    And I press "Save and return to course"
    And I am on the "Morning consent" "consentform activity" page
    And I follow "Define dependencies"
    And ".selectcoursemodule:checked:enabled" "css_element" should exist in the "Workshop resources" "table_row"
    And "Alert: A consentform entry" "icon" should not exist in the "Workshop resources" "table_row"
    And I click on ".selectcoursemodule" "css_element" in the "Workshop resources" "table_row"
    And I wait until "#consentform_activitytable[aria-busy]" "css_element" does not exist
    And I reload the page
    Then ".selectcoursemodule:not(:checked):enabled" "css_element" should exist in the "Workshop resources" "table_row"
    And I am on the "Workshop terms" "consentform activity" page
    And I follow "Define dependencies"
    And ".selectcoursemodule:checked:enabled" "css_element" should exist in the "Workshop resources" "table_row"
    And "Alert: A consentform entry" "icon" should not exist in the "Workshop resources" "table_row"
    And I am on the "Afternoon consent" "consentform activity" page
    And I follow "Define dependencies"
    And ".selectcoursemodule:checked:enabled" "css_element" should exist in the "Workshop resources" "table_row"
    And "Alert: A consentform entry" "icon" should not exist in the "Workshop resources" "table_row"
    And I am on the "Morning consent" "consentform activity editing" page
    And the following fields match these values:
      | Consentform text to agree to | Please read the workshop terms. |
      | Label Agreement Button       | Accept workshop terms           |
      | Label Refusal Button         | Decline workshop terms          |
      | Label Revocation Button      | Withdraw my consent             |
      | optionrefuse                 | 1                               |
      | Option to revoke             | 1                               |
      | Use grade                    | 1                               |
    And I am on the "Afternoon consent" "consentform activity editing" page
    And the following fields match these values:
      | Consentform text to agree to | Please read the workshop terms. |
      | Label Agreement Button       | Accept workshop terms           |
      | Label Refusal Button         | Decline workshop terms          |
      | Label Revocation Button      | Withdraw my consent             |
      | optionrefuse                 | 1                               |
      | Option to revoke             | 1                               |
      | Use grade                    | 1                               |
