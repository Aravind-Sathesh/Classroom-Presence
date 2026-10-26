@mod @mod_presence @_file_upload
Feature: Import the semester timetable
  In order to have lecture sessions without manual setup
  As an admin
  I need to import a timetable CSV

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Signals  | EEE F342  |
    And the following "activities" exist:
      | activity | name     | course   |
      | presence | Lectures | EEE F342 |
    And the following "users" exist:
      | username | firstname | lastname |
      | prof     | Ada       | Prof     |
    And the following "groups" exist:
      | name | course   | idnumber |
      | S1   | EEE F342 | S1       |

  @javascript
  Scenario: Admin imports a timetable and sees what was created
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > Classroom Presence > Import timetable" in site administration
    And I upload "mod/presence/tests/fixtures/timetable.csv" file to "Timetable CSV" filemanager
    When I press "Import timetable"
    Then I should see "Created 3, updated 0, skipped 0"
