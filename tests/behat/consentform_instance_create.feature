@mod @mod_consentform @addconsentform
Feature: Creating and configuring consent forms
  In order to collect consent in a course
  As a teacher
  I need to configure and save a consent form.

  Background:
    Given the following config values are set as admin:
      | enablecompletion | 1 |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "user preferences" exist:
      | user     | preference | value    |
      | teacher1 | htmleditor | textarea |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  @javascript
  Scenario: Editing the consent text preserves the default activity settings
    When I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Consentform" to section "1" using the activity chooser
    And I set the following fields to these values:
      | Name                         | Default consent form     |
      | Consentform text to agree to | Please read these terms. |
    And I press "Save and return to course"
    And I am on the "Default consent form" "consentform activity editing" page
    And I set the field "Consentform text to agree to" to "Please read these updated terms."
    And I press "Save and return to course"
    And I am on the "Default consent form" "consentform activity editing" page
    Then the following fields match these values:
      | Consentform text to agree to | Please read these updated terms. |
      | Label Agreement Button       | I agree                          |
      | Label Refusal Button         | I refuse                         |
      | Label Revocation Button      | I revoke                         |
      | Option to revoke             | 1                                |
      | optionrefuse                 | 0                                |
      | Use grade                    | 0                                |
      | Agreement in course overview | 0                                |
      | No course module list        | 0                                |

  Scenario Outline: Consent form creation is blocked when site completion tracking is disabled
    Given the following config values are set as admin:
      | enablecompletion | 0 |
    And the following config values are set as admin:
      | enablecompletion | <coursedefault> | moodlecourse |
    When I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1"
    Then I should see "Completion not active"
    And I should see "Consentform needs the moodle feature"
    And "Link to more information" "link" should exist
    And "Link to the course settings" "link" should not exist
    And "Save and return to course" "button" should not exist

    Examples:
      | coursedefault |
      | 1             |
      | 0             |

  Scenario: The course completion warning links to the course settings
    Given the following "courses" exist:
      | fullname                  | shortname | enablecompletion |
      | Course without completion | C2        | 0                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C2     | editingteacher |
    When I log in as "teacher1"
    And I add a consentform activity to course "Course without completion" section "1"
    Then I should see "Completion not active"
    And I should see "This COURSE needs the moodle feature"
    And "Link to the course settings" "link" should exist
    And "Link to more information" "link" should not exist
    And "Save and return to course" "button" should not exist

  @javascript
  Scenario: A new consent form saves custom settings and button labels
    When I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1"
    And I set the following fields to these values:
      | Name                         | Custom consent form          |
      | Consentform text to agree to | May we publish your project? |
      | Label Agreement Button       | Allow publication            |
      | Label Refusal Button         | Keep private                 |
      | Label Revocation Button      | Withdraw permission          |
      | Option to revoke             | 0                            |
      | optionrefuse                 | 1                            |
      | Use grade                    | 1                            |
      | Agreement in course overview | 1                            |
      | No course module list        | 1                            |
    And I press "Save and return to course"
    And I am on the "Custom consent form" "consentform activity editing" page
    Then the following fields match these values:
      | Consentform text to agree to | May we publish your project? |
      | Label Agreement Button       | Allow publication            |
      | Label Refusal Button         | Keep private                 |
      | Label Revocation Button      | Withdraw permission          |
      | Option to revoke             | 0                            |
      | optionrefuse                 | 1                            |
      | Use grade                    | 1                            |
      | Agreement in course overview | 1                            |
      | No course module list        | 1                            |

  @javascript
  Scenario Outline: A new consent form requires consent text and each response button label
    When I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1"
    And I set the following fields to these values:
      | Name                         | Incomplete consent form |
      | Consentform text to agree to | Please read the terms.  |
    And I set the field "<field>" to ""
    And I press "Save and return to course"
    Then I should see "<message>" in the "<field>" "form_row"
    And "Save and return to course" "button" should exist

    Examples:
      | field                        | message                       |
      | Consentform text to agree to | Required                      |
      | Label Agreement Button       | You must supply a value here. |
      | Label Refusal Button         | You must supply a value here. |
      | Label Revocation Button      | You must supply a value here. |

  @javascript
  Scenario Outline: Teachers cannot change inline consent when editing an activity
    Given the following "activities" exist:
      | activity    | name           | course | completion | confirmincourseoverview |
      | consentform | Workshop terms | C1     | 2          | <inlineconsent>         |
    When I am on the "Workshop terms" "consentform activity editing" page logged in as "teacher1"
    Then the "Agreement in course overview" "checkbox" should be disabled
    And the field "Agreement in course overview" matches value "<inlineconsent>"

    Examples:
      | inlineconsent |
      | 0             |
      | 1             |

  @javascript
  Scenario: Revocation help explains that participants can withdraw consent
    When I log in as "teacher1"
    And I add a consentform activity to course "Course 1" section "1"
    And I click on "#id_optionrevoke ~ div .help-icon" "css_element"
    Then I should see "Allow participants to revoke their agreement." in the ".help-popover" "css_element"
