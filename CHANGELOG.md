CHANGELOG
=========

5.3.0 (2026-12-07)
------------------
* Moodle 5.3 compatible version
* [FIXED] Keep copied consent dependencies editable alongside other prerequisites.
* [FIXED] Keep dependency selections and row colours in sync after rapid bulk changes.
* [FIXED] Prevent overlapping completion labels and clipped status text in the consent report.
* [FIXED] Recalculate completion when consent requirements change and when course consent responses are reset.
* [FIXED] Remove nested consent dependencies while retaining other access restrictions.
* [FIXED] Quote CSV fields containing separators, quotes, or line breaks.
* [FIXED] Synchronize consent grade item names and preserve configured grading when rebuilding or resetting the gradebook.

5.2.0 (2026-05-12)
------------------
* Moodle 5.2.0 compatible version
* [CHANGED] #8689 Update activity information language strings
* [FEATURE] #8556 Add explicit completion conditions for agreeing to or refusing the consentform
* [FEATURE] #8692 Support Multilang filter v2 in button labels
* [FIXED] #8766 Fix cross-site activity restore [github pull #17 @dasistwas]

5.1.0 (2025-10-06)
------------------
* Moodle 5.1.0 compatible version
* [FEATURE] #8613 Implement consentform overview block for activity dashboard

5.0.0 (2025-05-07)
------------------
* Moodle 5.0.0 compatible version

4.5.0 (2024-10-12)
-------------------
* [FEATURE] Duplicate module dependencies as well
* [FEATURE] Support filters in module names in dependencies list
* Moodle 4.5.0 compatible version

4.4.0 (2024-04-10)
-------------------
* [UPDATE]  New Moodle 4.4 plugin icon
* [FIXED]   Use uploaded pictures and other files in conformation text editor now
* [FIXED]   Fix all codechecker warnings and errors
* [FEATURE] Confirmation's cssclasses as instance setting
* Moodle 4.4.0 compatible version

4.3.0 (2024-01-07)
-------------------
* [FIXED] #7829 Fix bug when copying inline consentform instance (wrong page is loaded in iframe)
* [FIXED] #7825 Make all button texts mandatory
* [FIXED] #7649 Bottom margin of inline consentform in course main page too high
* Moodle 4.3.0 compatible version

4.2.0 (2023-06-08)
-------------------
* [FIXED] #7612 Deprecated event log function
* [FEATURE] #7600 Add description to module list
* [FIXED] #7599 New behavior if course module list is deactivated
* [FIXED] #7512 New message if completion is not active, instance creating is not possible anymore
* [FIXED] #7509 Add consentform:submit-like rights for admins
* [FEATURE] #7494 New navigation structure
* [FEATURE] #7391 Changes of button and links lang strings
* Moodle 4.2.0 compatible version

4.1.1 (2023-02-24)
-------------------
* [FIXED] #7475 Activating use grade-option when editing instance settings sets all participants to completion_complete

4.1.0 (2022-11-16)
-------------------
* Moodle 4.1.0 compatible version

4.0.1 (2022-11-11)
-------------------
* [FIXED] #7331 Fix feature agreement in course overview
* [UPDATE] #7330 Agreement overview: Do not show entries of users with submit-rights
* [FIXED] #7329 New navigation for Moodle 4
* [UPDATE] #7327 Eliminate double instance name
* [UPDATE] #7325 narrow page width
* [FIXED] #7298 Notice instead of error message when enablecompletion is off
* [FEATURE] #7164 Show agreements overview even if module is freezed

4.0.0 (2022-08-05)
-------------------
* Moodle 4.0.0 compatible version

3.11.2 (2022-07-19)
-------------------
* [FIXED] #7263 Add consenform_states to backup
* [FIXED] #7262 Add github action support ci file
* [FIXED] #7261 Use Moodle username function
* [FIXED] #7260 Implement sesskey check when deleting user action
* [FIXED] #7259 Use placeholders in all sql queries
* [FIXED] #7258 Make style names unique

3.11.0 (2022-03-18)
-------------------
* First release for Moodle 3.11
