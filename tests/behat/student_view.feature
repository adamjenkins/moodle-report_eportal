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

  # A student opening another student's page is refused with an exception, which Behat cannot
  # assert as a pass; it is covered by access_test::test_student_sees_only_own (PHPUnit).
