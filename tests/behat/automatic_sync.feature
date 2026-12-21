@block @block_coursesync
Feature: Automatic sync
  In order to keep a course up to date without remembering to sync it
  As a teacher
  I need the plugin to copy new activities on a timetable, and to leave anything else for me

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "permission overrides" exist:
      | capability                 | permission | role           | contextlevel | reference |
      | block/coursesync:configure | Allow      | editingteacher | Course       | C1        |
    And the following "blocks" exist:
      | blockname  | contextlevel | reference | pagetypepattern | defaultregion |
      | coursesync | Course       | C1        | course-view-*   | side-pre      |
    And Course Sync automatic syncs are allowed
    And this site is set up as a Course Sync source
    And the following "courses" exist:
      | fullname      | shortname | category | numsections |
      | Source Course | SRC       | 0        | 3           |
    And the following "activities" exist:
      | activity | course | name         | intro         | section |
      | page     | SRC    | Queued notes | Copy this one | 1       |
    And the Course Sync block in course "C1" points at this site
    And I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    And I enter the Course Sync token
    And I press "Save and test"
    And I follow "Next"
    And I set the field "Remote course ID or shortname" to "SRC"
    And I press "Save the course"

  Scenario: The site has not allowed automatic syncs
    Given the following config values are set as admin:
      | allowscheduledsync | 0 | block_coursesync |
    When I am on the "C1" "block_coursesync > Sync" page
    Then I should not see "Automatic sync"

  Scenario: A teacher switches it on, cron copies what is new, and a second run copies nothing more
    When I am on the "C1" "block_coursesync > Sync" page
    And I follow "Automatic sync"
    Then I should see "Off" in the "How often" "field"
    When I set the field "How often" to "Every hour"
    And I press "Save"
    Then I should see "The automatic sync was saved."
    And I should see "Teacher One"

    When I run the scheduled task "\block_coursesync\task\run_schedules"
    And I run all adhoc tasks
    And I am on "Course 1" course homepage
    Then I should see "Queued notes"

    # Nothing is new now, and it is not due again: no further job or run is left behind.
    When I run the scheduled task "\block_coursesync\task\run_schedules"
    And I run all adhoc tasks
    And I am on the "C1" "block_coursesync > History" page
    Then I should see "Queued notes"
    And I should see "Nothing failed: an automatic sync"
    And I should not see "The activities that failed"

  Scenario: Someone the run would stop on cannot switch it on
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Manny     | Ger      | manager1@example.com |
    And the following "system role assigns" exist:
      | user     | role    |
      | manager1 | manager |
    And I log out
    When I am on the "C1" "block_coursesync > Sync" page logged in as "manager1"
    And I follow "Automatic sync"
    Then I should see "you are not enrolled in this course"
    When I set the field "How often" to "Every hour"
    And I press "Save"
    Then I should see "You cannot switch on an automatic sync here."
    And I should not see "The automatic sync was saved."
    And I should not see "Runs as"

  Scenario: Switching it off
    When I am on the "C1" "block_coursesync > Sync" page
    And I follow "Automatic sync"
    And I set the field "How often" to "Every day"
    And I press "Save"
    And I set the field "How often" to "Off"
    And I press "Save"
    Then I should see "The automatic sync was switched off."

  Scenario: Choosing a day and a time of day
    When I am on the "C1" "block_coursesync > Sync" page
    And I follow "Automatic sync"
    And I set the following fields to these values:
      | How often                     | Every week |
      | Day of the week (weekly only) | Monday     |
      | Time of day                   | 03:15      |
    And I press "Save"
    Then I should see "The automatic sync was saved."
    And I should see "Monday" in the "Next run" "table_row"
    And I should see "3:15 AM" in the "Next run" "table_row"
    And the field "How often" matches value "Every week"
    And the field "Day of the week (weekly only)" matches value "Monday"
    And the field "Time of day" matches value "03:15"
    And I should see "The time of day is in your time zone"

    When I set the following fields to these values:
      | How often   | Every day |
      | Time of day | 00:00     |
    And I press "Save"
    Then I should see "12:00 AM" in the "Next run" "table_row"
    And the field "Time of day" matches value "00:00"
