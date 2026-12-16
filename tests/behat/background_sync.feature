@block @block_coursesync
Feature: Sync in the background
  In order to copy a big course without waiting on the page or meeting the web server's time limit
  As a teacher
  I need Sync now to run in the background when the site allows it, and to show me how it went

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

  Scenario: Sync now is queued, then run by cron, and the result is shown
    Given Course Sync background runs are switched on
    When I am on the "C1" "block_coursesync > Sync" page
    And I press "Copy the ticked activities"
    Then I should see "Your sync is waiting"
    And I should not see "Queued notes"

    # While it waits, Sync now does not offer another run.
    When I am on the "C1" "block_coursesync > Sync" page
    Then I should see "Your sync is waiting"
    And I should not see "Choose what to copy"

    # Nothing is in the course until cron has run it.
    When I am on "Course 1" course homepage
    Then I should not see "Queued notes"

    When I run all adhoc tasks
    And I am on the "C1" "block_coursesync > Sync" page
    Then I should see "Choose what to copy"
    When I am on "Course 1" course homepage
    Then I should see "Queued notes"

  Scenario: The progress page shows the finished run
    Given Course Sync background runs are switched on
    And I am on the "C1" "block_coursesync > Sync" page
    And I press "Copy the ticked activities"
    When I run all adhoc tasks
    And I reload the page
    Then I should see "The run has finished: 1 copied or updated"

  Scenario: A waiting run can be cancelled once cron seems to have stopped
    Given Course Sync background runs are switched on
    And I am on the "C1" "block_coursesync > Sync" page
    And I press "Copy the ticked activities"
    And Moodle's cron has not run for a day
    When I reload the page
    Then I should see "It has been waiting a while"
    When I press "Cancel this run"
    Then I should see "This run was cancelled before it started"
    When I am on "Course 1" course homepage
    Then I should not see "Queued notes"

  Scenario: Without a running cron the sync happens in the page, as before
    Given Course Sync background runs are switched on
    And Moodle's cron has not run for a day
    When I am on the "C1" "block_coursesync > Sync" page
    And I press "Copy the ticked activities"
    Then I should not see "Your sync is waiting"
    When I am on "Course 1" course homepage
    Then I should see "Queued notes"
