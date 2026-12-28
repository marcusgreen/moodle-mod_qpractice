@mod @mod_qpractice @javascript
Feature: Use question banks from other courses
  In order to practise questions kept in another course
  As a teacher
  I need to choose which course's question banks the settings form shows

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
      | Course 2 | C2        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | teacher1 | C2     | editingteacher |
    And the following "activities" exist:
      | activity  | name          | course | idnumber |
      | qbank     | Language bank | C1     | qbank1   |
      | qbank     | Science bank  | C2     | qbank2   |
      | qpractice | QPracticeTest | C1     | qp1      |
    And the following "question categories" exist:
      | contextlevel    | reference | name    |
      | Activity module | qbank1    | Grammar |
      | Activity module | qbank2    | Physics |
      | Activity module | qbank2    | Biology |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext |
      | Grammar          | truefalse | TF1  | Is it true?  |
      | Physics          | truefalse | TF2  | Is it true?  |
      | Biology          | truefalse | TF3  | Is it true?  |
    And I am on the "QPracticeTest" "qpractice activity editing" page logged in as "teacher1"

  Scenario: Select categories from two courses
    Given "Physics" "checkbox" should not exist
    And I set the field "Question Practice name" to "Renamed practice"
    And I set the field "Grammar" to "1"
    And I start watching to see if a new page loads
    When I set the field "Course" to "Course 2 (1 bank)"
    Then a new page should not have loaded since I started watching
    And the field "Question Practice name" matches value "Renamed practice"
    And the field "Question bank" matches value "Science bank (2)"
    And I should see "1 selected in other question banks."
    When I set the field "Physics" to "1"
    # Switching back and forth keeps ticks that are not saved yet.
    And I set the field "Course" to "Course 1 (1 bank)"
    Then the field "Question bank" matches value "Language bank (1)"
    And the field "Grammar" matches value "1"
    And I should see "1 of 1 categories selected. 1 selected in other question banks."
    When I press "Save and display"
    And I am on the "Renamed practice" "qpractice activity editing" page
    Then the field "Course" matches value "Course 1 (1 bank)"
    And the field "Question bank" matches value "Language bank (1)"
    And the field "Grammar" matches value "1"
    When I set the field "Question bank" to "Science bank — Course 2 (2)"
    Then the field "Physics" matches value "1"
    And the field "Biology" matches value "0"

  Scenario: Use a category from another course in a path
    Given I set the field "Enable category path" to "1"
    And I press "Add stage"
    And I set the field "Stage 1 category" to "Grammar"
    And I set the field "Stage 1 target to advance (%)" to "50"
    And I start watching to see if a new page loads
    When I set the field "Course" to "Course 2 (1 bank)"
    Then a new page should not have loaded since I started watching
    And the field "Stage 1 target to advance (%)" matches value "50"
    And "Physics" "checkbox" should not be visible
    When I set the field "Stage 2 category" to "Physics"
    And I press "Save and display"
    And I am on the "QPracticeTest" "qpractice activity editing" page
    Then I should see "Grammar" in the "Stage 1 category" "form_row"
    And I should see "Physics" in the "Stage 2 category" "form_row"

  Scenario: The activity's course has no question banks
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 3 | C3        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C3     | editingteacher |
    And the following "activity" exists:
      | activity | qpractice  |
      | name     | No banks   |
      | course   | C3         |
      | idnumber | qp3        |
    When I am on the "No banks" "qpractice activity editing" page
    Then I should see "This course has no question banks."
    And "Question bank" "field" should not be visible
    And "Select all" "button" should not be visible
    When I set the field "Course" to "Course 2 (1 bank)"
    Then I should not see "This course has no question banks."
    When I press "Select all"
    And I press "Save and display"
    And I am on the "No banks" "qpractice activity editing" page
    Then the field "Physics" matches value "1"
    And the field "Biology" matches value "1"
