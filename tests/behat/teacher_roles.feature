@block @block_coursesync
Feature: Giving a teacher the Course Sync setup role
  In order to let an editing teacher set up the connection without making roles by hand
  As a manager
  I need the Course Sync roles to be there already, and a way to give one to a teacher

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Manager   | One      | manager1@example.com |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "blocks" exist:
      | blockname  | contextlevel | reference | pagetypepattern | defaultregion |
      | coursesync | Course       | C1        | course-view-*   | side-pre      |

  Scenario: An editing teacher cannot set up the connection, and is not offered a way to give it away
    When I am on the "Course 1" course page logged in as "teacher1"
    Then I should see "A manager has to set up the connection" in the "Course Sync" "block"
    And I should not see "Let a teacher set up the connection" in the "Course Sync" "block"
    And "Set up the connection" "link" should not exist in the "Course Sync" "block"

  Scenario: A manager gives a teacher the role from the block, and the teacher can then set up the connection
    Given I am on the "Course 1" course page logged in as "manager1"
    Then I should see "Let a teacher set up the connection" in the "Course Sync" "block"
    When I click on "Let a teacher set up the connection" "link" in the "Course Sync" "block"
    Then I should see "Course Sync connector"
    When I set the field "addselect" to "Teacher One (teacher1@example.com)"
    And I press "Add"
    And I log out
    And I am on the "Course 1" course page logged in as "teacher1"
    Then I should see "Set up the connection" in the "Course Sync" "block"
    And I should not see "A manager has to set up the connection" in the "Course Sync" "block"

  Scenario: The role is given for one course only
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 2 | C2        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C2     | editingteacher |
    And the following "blocks" exist:
      | blockname  | contextlevel | reference | pagetypepattern | defaultregion |
      | coursesync | Course       | C2        | course-view-*   | side-pre      |
    And the following "role assigns" exist:
      | user     | role                | contextlevel | reference |
      | teacher1 | coursesyncconnector | Course       | C1        |
    When I am on the "Course 1" course page logged in as "teacher1"
    Then I should see "Set up the connection" in the "Course Sync" "block"
    When I am on the "Course 2" course page
    Then I should see "A manager has to set up the connection" in the "Course Sync" "block"
