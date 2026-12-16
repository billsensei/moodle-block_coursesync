@block @block_coursesync @javascript
Feature: Prepare a site as the source of a Course Sync
  In order to let another Moodle site copy from this one without eleven manual steps
  As an administrator
  I need one page that does the web service setup and gives me a setup code

  Background:
    Given the following "courses" exist:
      | fullname      | shortname | category |
      | Source course | SRC       | 0        |
      | Other course  | OTHER     | 0        |

  Scenario: The administrator sees what will change, confirms, and gets a setup code
    Given I log in as "admin"
    When I visit "/blocks/coursesync/preparesource.php"
    And I set the field "Course" to "Source course"
    And I press "Show what will change"
    Then I should see "What will change"
    And I should see "Create the account coursesyncservice"
    And I should see "Give coursesyncservice the reader role in the course \"Source course\" only"
    And I should see "None of this shares students' data"
    When I press "Make these changes"
    Then I should see "This site is ready"
    And I should see "cs1." in the "Setup code" "field"
    And I should see "Sync account"
    And I should see "coursesyncservice"
    And I should see "SRC"

  Scenario: Running it again shows everything done and gives the code again
    Given I log in as "admin"
    And I visit "/blocks/coursesync/preparesource.php"
    And I set the field "Course" to "Source course"
    And I press "Show what will change"
    And I press "Make these changes"
    When I visit "/blocks/coursesync/preparesource.php"
    And I set the field "Course" to "Source course"
    And I press "Show what will change"
    Then I should see "The account coursesyncservice exists and will be used."
    And I should see "coursesyncservice already has the reader role in the course \"Source course\"."
    And I should see "coursesyncservice already has a token, which will be reused."
    And I should not see "Create the account"

  Scenario: An administrator's account is refused as the sync account
    Given I log in as "admin"
    When I visit "/blocks/coursesync/preparesource.php"
    And I set the field "Course" to "Source course"
    And I set the field "Sync account username" to "admin"
    And I press "Show what will change"
    Then I should see "That account is a site administrator"
