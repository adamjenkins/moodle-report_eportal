@report @report_eportal
Feature: Students see only their own results
  In order to check my own progress safely
  As a student
  I need to see my results and nobody else's

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Taro      | Yamada   |
      | student2 | Hana      | Abe      |
    And the following "courses" exist:
      | fullname | shortname |
      | Class 1A | C1A       |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1A    | student |
      | student2 | C1A    | student |
    And the following "activities" exist:
      | activity | course | name       | idnumber |
      | lti      | C1A    | Drill tool | lti1     |

  Scenario: A student opening the class view is sent to their own page
    When I am on the "C1A" "report_eportal > Class view" page logged in as "student1"
    Then I should see "My results"
    And I should see "Drill tool" in the "report-eportal-student-table" "table"
    And I should not see "Hana Abe"

  Scenario: A student cannot open another student's page
    Given I am on the "C1A/student2" "report_eportal > Student view" page logged in as "student1"
    Then I should see "Sorry, but you do not currently have permissions to do that"
