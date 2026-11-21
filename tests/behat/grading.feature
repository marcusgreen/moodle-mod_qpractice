@mod @mod_qpractice @core_completion
Feature: Grade question practice in the gradebook
    In order to reward practice
    As a teacher
    I need students' practice to give them a grade

  Background:
    Given the following "users" exist:
          | username | firstname | lastname | email                |
          | teacher1 | Teacher   | 1        | teacher1@example.com |
          | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
          | fullname | shortname | category | enablecompletion | showcompletionconditions |
          | Course 1 | C1        | 0        | 1                | 1                        |
    And the following "course enrolments" exist:
          | user     | course | role           |
          | teacher1 | C1     | editingteacher |
          | student1 | C1     | student        |
    And the following "activities" exist:
          | activity | name            | course | idnumber |
          | qbank    | Question bank 1 | C1     | qbank1   |
    And the following "question categories" exist:
          | contextlevel    | reference | name        |
          | Activity module | qbank1    | Grading cat |
    And the following "questions" exist:
          | questioncategory | qtype     | name | questiontext |
          | Grading cat      | truefalse | TF1  | Is it true?  |
          | Grading cat      | truefalse | TF2  | Is it true?  |
    And the following "activity" exists:
          | activity            | qpractice   |
          | course              | C1          |
          | idnumber            | qp1         |
          | name                | Practice 1  |
          | section             | 1           |
          | questioncategories  | Grading cat |
          | grade               | 10          |
          | grademethod         | 1           |
          | grademinquestions   | 0           |
          | gradepass           | 5           |
          | completion          | 2           |
          | completionusegrade  | 1           |
          | completionpassgrade | 1           |

  Scenario: Answering a question gives the student a grade and meets the pass grade
    Given I am on the "Practice 1" "qpractice activity" page logged in as "student1"
    And the "Receive a grade" completion condition of "Practice 1" is displayed as "todo"
    And the "Receive a passing grade" completion condition of "Practice 1" is displayed as "todo"
    When I follow "Create a new session"
    And I press "Start Practice"
    And I set the field "True" to "1"
    And I press "Check"
    And I press "View next question"
    And I am on the "Practice 1" "qpractice activity" page
    Then the "Receive a grade" completion condition of "Practice 1" is displayed as "done"
    And the "Receive a passing grade" completion condition of "Practice 1" is displayed as "done"
    And I am on the "Course 1" "grades > Grader report > View" page logged in as "teacher1"
    And the following should exist in the "user-grades" table:
          | -1-       | -4-   |
          | Student 1 | 10.00 |

  Scenario: Path progress needs path mode and scales are refused
    Given I am on the "Practice 1" "qpractice activity editing" page logged in as "teacher1"
    And the field "Grading method" matches value "Highest session"
    And the field "Minimum questions per session" matches value "0"
    When I set the field "Grading method" to "Path progress"
    And I press "Save and display"
    Then I should see "Path progress can only be used when category path mode is on."
    And I set the field "Grading method" to "Highest session"
    And I set the field "grade[modgrade_type]" to "Scale"
    And I press "Save and display"
    And I should see "Scales are not supported. Use points."
