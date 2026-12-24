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

  Scenario: An activity without a result shows a dash as its last update
    When I am on the "C1A/student1" "report_eportal > Student view" page logged in as "student1"
    Then "//table[@id='report-eportal-student-table']/tbody/tr[1]/*[5][normalize-space(.)='-']" "xpath_element" should exist

  Scenario: A student sorts their results by grade
    Given the following "activities" exist:
      | activity | course | name          | idnumber |
      | lti      | C1A    | Reading drill | lti2     |
      | lti      | C1A    | Kanji drill   | lti3     |
    And "student1" has the grade "90" in the external tool "Reading drill"
    And "student1" has the grade "40" in the external tool "Kanji drill"
    When I am on the "C1A/student1" "report_eportal > Student view" page logged in as "student1"
    Then "Reading drill" "text" should appear before "Kanji drill" "text" in the "report-eportal-student-table" "table"
    And I click on "Grade" "link" in the "report-eportal-student-table" "table"
    And "Kanji drill" "text" should appear before "Reading drill" "text" in the "report-eportal-student-table" "table"
    # No grade: last, although it comes first in the course.
    And "Reading drill" "text" should appear before "Drill tool" "text" in the "report-eportal-student-table" "table"
    And I click on "Grade" "link" in the "report-eportal-student-table" "table"
    And "Reading drill" "text" should appear before "Kanji drill" "text" in the "report-eportal-student-table" "table"
    And "Kanji drill" "text" should appear before "Drill tool" "text" in the "report-eportal-student-table" "table"

  Scenario: A MEXCBT test that was started but not handed in is in progress
    Given the "mod_mexcbt" plugin is installed
    And the following "activities" exist:
      | activity | course | name        |
      | mexcbt   | C1A    | Maths check |
    And the following "mod_mexcbt > scores" exist:
      | mexcbt      | user     | activityprogress | gradingprogress | scoregiven | scoremaximum |
      | Maths check | student1 | InProgress       | NotReady        | 0          | 10           |
    When I am on the "C1A/student1" "report_eportal > Student view" page logged in as "student1"
    Then I should not see "Not taken" in the "Maths check" "table_row"
    And I should see "In progress" in the "Maths check" "table_row"

  Scenario: Each attempt shows its date and its score apart
    Given the "mod_mexcbt" plugin is installed
    And the "tool_eportal_xapi" plugin is installed
    And the following "activities" exist:
      | activity | course | name        | deliveryid                              |
      | mexcbt   | C1A    | Maths check | http://cbt.mock.local/tao.rdf#d-attempt |
    And "student1" finished the MEXCBT delivery "http://cbt.mock.local/tao.rdf#d-attempt" at "2026-10-01T06:30:00.000+00:00" with "8" out of "10"
    When I am on the "C1A/student1" "report_eportal > Student view" page logged in as "student1"
    Then I should not see ":30: 8 / 10" in the "Maths check" "table_row"
    And I should see "Score: 8 / 10" in the "Maths check" "table_row"

  # A student opening another student's page is refused with an exception, which Behat cannot
  # assert as a pass; it is covered by access_test::test_student_sees_only_own (PHPUnit).
