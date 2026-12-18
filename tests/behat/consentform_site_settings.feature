@mod @mod_consentform @amc
Feature: Site-wide Consentform settings
  In order to configure Consentform consistently across courses
  As a site administrator
  I need to understand and set the defaults used in a new activity

  @javascript
  Scenario: New consent forms use the defaults set by the site administrator
    Given the following config values are set as admin:
      | enablecompletion | 1 |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Course    | Teacher  | teacher1@example.com |
    And the following "user preferences" exist:
      | user     | preference | value    |
      | teacher1 | htmleditor | textarea |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Consentform" in site administration
    And I set the following fields to these values:
      | id_s_consentform_optionrefuse | 1                   |
      | Option to revoke              | 0                   |
      | Agreement in course overview  | 1                   |
      | No course module list         | 1                   |
      | Label Agreement Button        | Accept these terms  |
      | Label Refusal Button          | Decline these terms |
      | Label Revocation Button       | Withdraw consent    |
    And I press "Save changes"
    And I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1"
    Then the following fields match these values:
      | optionrefuse                 | 1                   |
      | Option to revoke             | 0                   |
      | Agreement in course overview | 1                   |
      | No course module list        | 1                   |
      | Label Agreement Button       | Accept these terms  |
      | Label Refusal Button         | Decline these terms |
      | Label Revocation Button      | Withdraw consent    |

  Scenario: The site settings page explains each consent option and button label
    When I log in as "admin"
    And I navigate to "Plugins > Activity modules > Consentform" in site administration
    Then I should see "Default for option to revoke"
    And I should see "Default for option to refuse."
    And I should see "Agreement/Refusal is given in course overview page."
    And I should see "No course module list is used. If you want to configure the dependencies by yourself"
    And I should see "Default value for the label of the agreement button."
    And I should see "Default value for the label of the refuse button."
    And I should see "Default value for the label of the revoke button."
