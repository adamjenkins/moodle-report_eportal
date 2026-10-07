@report @report_eportal
Feature: Teachers see the class results of external tool activities
  In order to follow my class's progress
  As a teacher
  I need to see every student's results in one table

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | lastnamephonetic | firstnamephonetic |
      | teacher1 | Keiko     | Sato     | サトウ           | ケイコ            |
      | student1 | Taro      | Yamada   | ヤマダ           | タロウ            |
      | student2 | Hana      | Abe      | アベ             | ハナ              |
    And the following "courses" exist:
      | fullname | shortname |
      | Class 1A | C1A       |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1A    | editingteacher |
      | student1 | C1A    | student        |
      | student2 | C1A    | student        |
    And the following "activities" exist:
      | activity | course | name         | idnumber |
      | lti      | C1A    | Drill tool   | lti1     |

  Scenario: The teacher sees the class table with every student
    When I am on the "C1A" "report_eportal > Class view" page logged in as "teacher1"
    Then I should see "Class results"
    And I should see "Drill tool" in the "report-eportal-class-table" "table"
    And I should see "Taro Yamada" in the "report-eportal-class-table" "table"
    And I should see "Hana Abe" in the "report-eportal-class-table" "table"
    And I should not see "Keiko Sato" in the "report-eportal-class-table" "table"
    And I should see "Download class results"

  Scenario: The teacher opens one student's page from the class table
    When I am on the "C1A" "report_eportal > Class view" page logged in as "teacher1"
    And I click on "Taro Yamada" "link" in the "report-eportal-class-table" "table"
    Then I should see "Student results"
    And I should see "Taro Yamada"
    And I should see "Drill tool" in the "report-eportal-student-table" "table"
