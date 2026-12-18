@mod @mod_consentform @amc @consentform_backup_restore
Feature: Restore a Consentform with or without participant responses
  Course backups always preserve the form and its settings.
  Participant responses are preserved when the backup includes enrolled users.

  Background:
    Given the following config values are set as admin:
      | enablecompletion  | 1 |
      | enableasyncbackup | 0 |
    And the following config values are set as admin:
      | sendcoursewelcomemessage | 0 | enrol_manual |
    And the following "courses" exist:
      | fullname          | shortname | enablecompletion |
      | Source workshop   | SOURCE    | 1                |
      | Restored workshop | RESTORED  | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email               |
      | teacher1 | Taylor    | Morgan   | taylor@example.com  |
      | student1 | Avery     | Brooks   | avery@example.com   |
      | student2 | Cameron   | Ellis    | cameron@example.com |
      | student3 | Jordan    | Quinn    | jordan@example.com  |
    And the following "user preferences" exist:
      | user     | preference | value    |
      | teacher1 | htmleditor | textarea |
    And the following "course enrolments" exist:
      | user     | course   | role           |
      | student1 | SOURCE   | student        |
      | student2 | SOURCE   | student        |
      | student3 | SOURCE   | student        |
      | teacher1 | RESTORED | editingteacher |
    And the following "activities" exist:
      | activity    | name             | idnumber         | course | completion | confirmationtext                                | optionrefuse | optionrevoke | textagreementbutton | textrefusalbutton | textrevocationbutton |
      | consentform | Workshop consent | workshop_consent | SOURCE | 2          | These terms apply to all workshop participants. | 1            | 1            | Accept the terms    | Decline the terms | Withdraw my consent  |
    And the following "mod_consentform > responses" exist:
      | consentform      | user     | response |
      | workshop_consent | student1 | agreed   |
      | workshop_consent | student2 | refused  |
      | workshop_consent | student3 | revoked  |

  @javascript
  Scenario: Restoring with enrolled users preserves each participant response
    Given I log in as "admin"
    When I backup "Source workshop" course using this options:
      | Initial      | Include enrolled users | 1                       |
      | Confirmation | Filename               | workshop-with-users.mbz |
    And I restore "workshop-with-users.mbz" backup into "Restored workshop" course using this options:
      | Settings | Include enrolled users | 1 |
    And I am on the "Restored workshop" "course" page logged in as "teacher1"
    And I click on "Workshop consent" "link" in the "Workshop consent" "activity"
    And I follow "Settings"
    And the following fields match these values:
      | Consentform text to agree to | These terms apply to all workshop participants. |
      | optionrefuse                 | 1                                               |
      | Option to revoke             | 1                                               |
      | Label Agreement Button       | Accept the terms                                |
      | Label Refusal Button         | Decline the terms                               |
      | Label Revocation Button      | Withdraw my consent                             |
    And I am on "Restored workshop" course homepage
    And I click on "Workshop consent" "link" in the "Workshop consent" "activity"
    And I click on "All" "link" in the "#region-main .list-group" "css_element"
    Then the following should exist in the "generaltable" table:
      | Email address       | Status  |
      | avery@example.com   | agreed  |
      | cameron@example.com | refused |
      | jordan@example.com  | revoked |
    And "Export" "link" should exist

  @javascript
  Scenario: Restoring without enrolled users preserves the form settings and omits responses
    Given the following "course enrolments" exist:
      | user     | course   | role    |
      | student1 | RESTORED | student |
      | student2 | RESTORED | student |
      | student3 | RESTORED | student |
    And I log in as "admin"
    When I backup "Source workshop" course using this options:
      | Initial      | Include enrolled users | 0                          |
      | Confirmation | Filename               | workshop-without-users.mbz |
    And I restore "workshop-without-users.mbz" backup into "Restored workshop" course using this options:
    And I am on the "Restored workshop" "course" page logged in as "teacher1"
    And I click on "Workshop consent" "link" in the "Workshop consent" "activity"
    And I follow "Settings"
    And the following fields match these values:
      | Consentform text to agree to | These terms apply to all workshop participants. |
      | optionrefuse                 | 1                                               |
      | Option to revoke             | 1                                               |
      | Label Agreement Button       | Accept the terms                                |
      | Label Refusal Button         | Decline the terms                               |
      | Label Revocation Button      | Withdraw my consent                             |
    And I am on "Restored workshop" course homepage
    And I click on "Workshop consent" "link" in the "Workshop consent" "activity"
    And I click on "All" "link" in the "#region-main .list-group" "css_element"
    Then the following should exist in the "generaltable" table:
      | Email address       | Date | Status    |
      | avery@example.com   | -    | No Action |
      | cameron@example.com | -    | No Action |
      | jordan@example.com  | -    | No Action |
