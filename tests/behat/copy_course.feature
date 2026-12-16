@block @block_coursesync
Feature: Copy a whole course
  In order to set up a course like one on another site without building it first
  As a manager
  I need to create a new course from a source course in one step, with its sections and activities copied into it

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | manager1 | Manager   | One      | manager1@example.com |
    And the following "system role assigns" exist:
      | user     | role    |
      | manager1 | manager |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "blocks" exist:
      | blockname  | contextlevel | reference | pagetypepattern | defaultregion |
      | coursesync | Course       | C1        | course-view-*   | side-pre      |
    And this site is set up as a Course Sync source
    And the following "courses" exist:
      | fullname      | shortname | category | numsections |
      | Source Course | SRC       | 0        | 3           |
    And the following "activities" exist:
      | activity | course | name         | intro         | section |
      | page     | SRC    | Copied notes | Copy this one | 2       |
    And the Course Sync block in course "C1" points at this site
    And I am on the "C1" "block_coursesync > Setup" page logged in as "admin"
    And I enter the Course Sync token
    And I press "Save and test"
    And I follow "Next"
    And I set the field "Remote course ID or shortname" to "SRC"
    And I press "Save the course"

  Scenario: A new course is created hidden, with the activities in it
    When I am on the "C1" "block_coursesync > Sync" page
    And I follow "Copy a whole course"
    And I set the field "Remote course ID or shortname" to "SRC"
    And I set the field "Course short name (empty: the same as the source)" to "COPY1"
    And I set the field "Course full name (empty: the same as the source)" to "Copied Course"
    And I press "Create the course and copy"
    Then I should see "Copied notes"
    When I am on "Copied Course" course homepage
    Then I should see "Copied notes"

  Scenario: The source's short name is taken here, so another is asked for
    When I am on the "C1" "block_coursesync > Sync" page
    And I follow "Copy a whole course"
    And I set the field "Remote course ID or shortname" to "SRC"
    And I press "Create the course and copy"
    Then I should see "A course with this short name already exists here"

  Scenario: With background runs on, the copying is queued
    Given Course Sync background runs are switched on
    When I am on the "C1" "block_coursesync > Sync" page
    And I follow "Copy a whole course"
    And I set the field "Remote course ID or shortname" to "SRC"
    And I set the field "Course short name (empty: the same as the source)" to "COPY2"
    And I set the field "Course full name (empty: the same as the source)" to "Queued Course"
    And I press "Create the course and copy"
    Then I should see "Your sync is waiting"
    When I run all adhoc tasks
    And I am on "Queued Course" course homepage
    Then I should see "Copied notes"

  Scenario: A manager, not an administrator, copies a course
    Given I log out
    When I am on the "C1" "block_coursesync > Sync" page logged in as "manager1"
    And I follow "Copy a whole course"
    And I set the field "Remote course ID or shortname" to "SRC"
    And I set the field "Course short name (empty: the same as the source)" to "COPY3"
    And I set the field "Course full name (empty: the same as the source)" to "Manager Course"
    And I press "Create the course and copy"
    Then I should see "Copied notes"
    When I am on "Manager Course" course homepage
    Then I should see "Copied notes"

  Scenario: A manager's copy runs in the background
    Given Course Sync background runs are switched on
    And I log out
    When I am on the "C1" "block_coursesync > Sync" page logged in as "manager1"
    And I follow "Copy a whole course"
    And I set the field "Remote course ID or shortname" to "SRC"
    And I set the field "Course short name (empty: the same as the source)" to "COPY4"
    And I set the field "Course full name (empty: the same as the source)" to "Manager Queued"
    And I press "Create the course and copy"
    Then I should see "Your sync is waiting"
    When I run all adhoc tasks
    And I am on "Manager Queued" course homepage
    Then I should see "Copied notes"

  Scenario: A teacher is not offered it
    Given the following "permission overrides" exist:
      | capability                 | permission | role           | contextlevel | reference |
      | block/coursesync:configure | Allow      | editingteacher | Course       | C1        |
    And I log out
    When I am on the "C1" "block_coursesync > Sync" page logged in as "teacher1"
    Then I should not see "Copy a whole course"
