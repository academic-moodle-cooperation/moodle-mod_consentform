@mod @mod_consentform @amc @javascript
Feature: Consentform grades in the student user report
  Background:
    Given the following config values are set as admin:
      | enablecompletion    | 1 |
      | grade_displaytype   | 1 |
      | grade_decimalpoints | 2 |
    And the following "courses" exist:
      | fullname       | shortname | enablecompletion |
      | Consent course | CF1       | 1                |
    And the following "users" exist:
      | username |
      | student1 |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | CF1    | student |
    And the following "activities" exist:
      | activity    | course | idnumber        | name             | completion | usegrade | optionrefuse | optionrevoke |
      | consentform | CF1    | consentgraded   | Graded consent   | 2          | 1        | 1            | 1            |
      | consentform | CF1    | consentungraded | Ungraded consent | 2          | 0        | 0            | 0            |

  Scenario Outline: Agreement and refusal record different grades
    Given I am on the "Graded consent" "consentform activity" page logged in as "student1"
    When I press "<button>"
    And I am on "CF1" course homepage
    And I navigate to "User report" in the course gradebook
    Then the following should exist in the "user-grade" table:
      | Grade item     | Grade   |
      | Graded consent | <grade> |

    Examples:
      | button | grade |
      | Agree  | 1.00  |
      | Refuse | 0.00  |

  Scenario: Revoking agreement changes the grade to zero
    Given the following "mod_consentform > responses" exist:
      | consentform   | user     | response |
      | consentgraded | student1 | agreed   |
    And I am on the "Graded consent" "consentform activity" page logged in as "student1"
    When I press "Revoke"
    And I am on "CF1" course homepage
    And I navigate to "User report" in the course gradebook
    Then the following should exist in the "user-grade" table:
      | Grade item     | Grade |
      | Graded consent | 0.00  |

  Scenario: Agreement is absent from the user report when grading is disabled
    Given I am on the "Ungraded consent" "consentform activity" page logged in as "student1"
    When I press "Agree"
    And I am on "CF1" course homepage
    And I navigate to "User report" in the course gradebook
    Then the following should not exist in the "user-grade" table:
      | Grade item       |
      | Ungraded consent |
