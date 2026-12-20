@block @block_coursesync
Feature: Course Sync setup by one code
  In order to connect to another Moodle site without copying three separate values
  As a teacher who may set up the connection
  I need to paste the single setup code the other site gave me

  Background:
    Given the following "courses" exist:
      | fullname      | shortname | category |
      | Course 1      | C1        | 0        |
      | Source course | SRC       | 0        |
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

  Scenario: A code with a course connects and maps it in one step
    Given I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    When I enter a Course Sync setup code for this site and course "SRC"
    And I press "Use this code"
    Then I should see "Mapped to Source course (SRC) on the other site."
    And I should see "Choose the course on the other site"

  Scenario: The course in a code survives a first test that fails
    Given the Course Sync service is switched off
    And I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    When I enter a Course Sync setup code for this site and course "SRC"
    And I press "Use this code"
    Then I should not see "Mapped to Source course"
    Given the Course Sync service is switched on
    When I follow "Test the connection"
    Then I should see "Mapped to Source course (SRC) on the other site."

  Scenario: A code without a course connects and asks for the course
    Given I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    When I enter a Course Sync setup code for this site and course ""
    And I press "Use this code"
    Then I should see "Now choose the course to copy from."

  Scenario: A code that is not a code is refused and nothing is saved
    Given I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    When I set the field "Setup code" to "this is not a setup code"
    And I press "Use this code"
    Then I should see "That is not a Course Sync setup code"
    And I should see "Or enter the details one at a time"

  Scenario: A code that was cut short is refused
    Given I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    When I set the field "Setup code" to "cs1.eyJ1IjoiaHR0cHM6Ly9tb29kbGUuZXhhbXBsZS5lZHUiLCJ0IjoiMDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWYiLCJjIjoiIn0.000000"
    And I press "Use this code"
    Then I should see "That setup code looks cut short or changed"

  Scenario: A code whose token the other site rejects shows the usual test failure
    Given I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    When I enter a Course Sync setup code with a token the other site does not know
    And I press "Use this code"
    Then I should see "The other site did not accept the security token"

  Scenario: The quick way is on the first step, above the manual fields
    Given I am on the "C1" "block_coursesync > Setup" page logged in as "teacher1"
    Then I should see "paste it here"
    And I should see "Remote site URL"
