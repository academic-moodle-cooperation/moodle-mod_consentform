@mod @mod_consentform @amc @consentform_rejection
Feature: Refusing and revoking consent
  Teachers configure the available responses and review them in the consent report.

  Background:
    Given the following config values are set as admin:
      | config             | value |
      | enablecompletion   | 1     |
      | enableavailability | 1     |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | enablecompletion |
      | Course 1 | C1        | 0        | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: Revoking consent with a custom button label restricts the dependent activity
    Given the following "activities" exist:
      | activity    | name                  | course | completion | optionrevoke |
      | consentform | Participation consent | C1     | 2          | 1            |
      | page        | Participation details | C1     | 0          |              |
    And the page "Participation details" has a "agreement" restriction from the consent form "Participation consent"
    When I am on the "Participation consent" "consentform activity editing" page logged in as "teacher1"
    And I set the following fields to these values:
      | Label Agreement Button  | Accept the participation terms |
      | Label Revocation Button | Withdraw my consent            |
    And I press "Save and return to course"
    And I am on the "Participation consent" "consentform activity" page logged in as "student1"
    And I press "Accept the participation terms"
    And "Participation details" "link" should exist in the "Participation details" "activity"
    And I am on the "Participation consent" "consentform activity" page
    And I press "Withdraw my consent"
    Then I should see "REVOKED this consentform statement."
    And "Participation details" "link" should not exist in the "Participation details" "activity"
    And I should see "Not available unless" in the "Participation details" "activity"

  Scenario: Refusing consent with a custom button label keeps the dependent activity restricted
    Given the following "activities" exist:
      | activity    | name           | course | completion |
      | consentform | Workshop terms | C1     | 2          |
      | page        | Workshop guide | C1     | 0          |
    And the page "Workshop guide" has a "agreement" restriction from the consent form "Workshop terms"
    When I am on the "Workshop terms" "consentform activity editing" page logged in as "teacher1"
    And I set the following fields to these values:
      | optionrefuse         | 1                          |
      | Label Refusal Button | Decline the workshop terms |
    And I press "Save and return to course"
    And I am on the "Workshop terms" "consentform activity" page logged in as "student1"
    And I press "Decline the workshop terms"
    Then I should see "You have refused this consentform statement."
    And "Workshop guide" "link" should not exist in the "Workshop guide" "activity"
    And I should see "Not available unless" in the "Workshop guide" "activity"

  Scenario Outline: A learner can replace a previous decision with an agreement
    Given the following "activities" exist:
      | activity    | name           | course | completion | optionrefuse | optionrevoke |
      | consentform | Workshop terms | C1     | 2          | 1            | 1            |
    And the following "mod_consentform > responses" exist:
      | consentform    | user     | response   |
      | Workshop terms | student1 | <response> |
    And I am on the "Workshop terms" "consentform activity" page logged in as "student1"
    And I should see "<previousmessage>"
    When I press "Agree"
    And I am on the "Workshop terms" "consentform activity" page
    Then I should see "You have agreed at"
    And I should not see "<previousmessage>"
    And "Revoke" "button" should exist
    And "Refuse" "button" should not exist
    And the consent form "Workshop terms" has one "agreed" response for "student1"

    Examples:
      | response | previousmessage                   |
      | refused  | You have refused agreement at     |
      | revoked  | You have revoked your agreement at |

  Scenario: Participants can only agree when refusal is disabled
    Given the following "activities" exist:
      | activity    | name           | course | completion | optionrefuse |
      | consentform | Workshop terms | C1     | 2          | 0            |
    When I am on the "Workshop terms" "consentform activity" page logged in as "student1"
    Then "Agree" "button" should exist
    And "Refuse" "button" should not exist

  Scenario: The refusal report remains available when refusal is disabled
    Given the following "activities" exist:
      | activity    | name           | course | completion | optionrefuse |
      | consentform | Workshop terms | C1     | 2          | 0            |
    When I am on the "Workshop terms" "consentform activity" page logged in as "teacher1"
    And I follow "Refusals"
    Then I should see "Refusals (0)" in the ".urlselect option[selected]" "css_element"
    And I should see "No entries found."

  Scenario: Participants cannot revoke an agreement when revocation is disabled
    Given the following "activities" exist:
      | activity    | name           | idnumber       | course | completion | optionrevoke |
      | consentform | Workshop terms | workshop_terms | C1     | 2          | 0            |
    And the following "mod_consentform > responses" exist:
      | consentform    | user     | response |
      | workshop_terms | student1 | agreed   |
    When I am on the "Workshop terms" "consentform activity" page logged in as "student1"
    Then I should see "You have agreed at"
    And "Revoke" "button" should not exist

  @javascript
  Scenario: Button labels support Multilang filter v2 and more than 100 characters
    Given the "filter_multilang2" plugin is installed
    And the "multilang2" filter is "on"
    And the "multilang2" filter applies to "content and headings"
    And I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1" and I fill the form with:
      | Name                         | consentform - Multilang2 |
      | Consentform text to agree to | consentform text |
      | Label Agreement Button       | {mlang de}Ich stimme dieser langen Einverstaendniserklaerung fuer den Multilang Test ausdruecklich zu{mlang}{mlang en}I agree to this consent form now{mlang} |
      | Label Refusal Button         | {mlang de}Ich lehne diese lange Einverstaendniserklaerung fuer den Multilang Test ausdruecklich ab{mlang}{mlang en}I refuse this consent form now{mlang} |
      | Label Revocation Button      | {mlang de}Ich widerrufe diese lange Einverstaendniserklaerung fuer den Multilang Test ausdruecklich{mlang}{mlang en}I revoke this consent form now{mlang} |
    And I am on the "consentform - Multilang2" "consentform activity" page
    And I follow "Settings"
    And I set the field "optionrefuse" to "1"
    And I press "Save and return to course"
    And I am on the "consentform - Multilang2" "consentform activity" page logged in as "student1"
    Then "I agree to this consent form now" "button" should be visible
    And "I refuse this consent form now" "button" should be visible
    And "input[type='submit'][value*='{mlang de}']" "css_element" should not exist
    And I press "I agree to this consent form now"
    When I am on the "consentform - Multilang2" "consentform activity" page logged in as "student1"
    Then "I revoke this consent form now" "button" should be visible
    And "input[type='submit'][value*='{mlang de}']" "css_element" should not exist
    And I press "I revoke this consent form now"
