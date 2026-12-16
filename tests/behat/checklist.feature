@block @block_coursesync
Feature: The Course Sync checklist
  In order to see at a glance whether this site is set up as Course Sync needs
  As an administrator
  I need one page that says what is fine and what is not, in plain words

  Scenario: The administrator opens the checklist from the plugin settings
    Given I log in as "admin"
    When I visit "/admin/settings.php?section=blocksettingcoursesync"
    And I follow "See whether this site is set up as Course Sync needs"
    Then I should see "Course Sync checklist" in the "#region-main" "css_element"
    And I should see "Course Sync: stored tokens can be read"
    And I should see "Course Sync: teacher roles"
    And I should see "Both roles are there and managers may assign them."
    And I should see "No connections are set up, so no token is stored."
    And I should not see "[["

  Scenario: The checklist warns when background sync is on but cron is not running
    Given the following config values are set as admin:
      | runinbackground | 1 | block_coursesync |
      | lastcronstart   | 0 | tool_task        |
    And I log in as "admin"
    When I visit "/blocks/coursesync/checklist.php"
    Then I should see "Background or scheduled sync is on but cron does not seem to be running."
    And I should see "Warning" in the "Course Sync: cron for background work" "table_row"
