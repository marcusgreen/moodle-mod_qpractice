@mod @mod_qpractice @javascript
Feature: Choose categories when starting a session
  In order to practise everything quickly
  As a student
  I need to select all the categories at once

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | name            | course | idnumber |
      | qbank    | Question bank 1 | C1     | qbank1   |
    And the following "question categories" exist:
      | contextlevel    | reference | name  |
      | Activity module | qbank1    | Past  |
      | Activity module | qbank1    | Nouns |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext |
      | Past             | truefalse | TF1  | Is it true?  |
      | Nouns            | truefalse | TF2  | Is it true?  |
    And the following "activity" exists:
      | activity           | qpractice   |
      | course             | C1          |
      | idnumber           | qp1         |
      | name               | Practice 1  |
      | questioncategories | Past, Nouns |

  Scenario: Select all ticks and clears every category
    Given I am on the "Practice 1" "qpractice activity" page logged in as "student1"
    And I follow "Create a new session"
    When I set the field "Select all" to "1"
    Then the field "Past" matches value "1"
    And the field "Nouns" matches value "1"
    When I click on "Nouns" "checkbox"
    Then the field "Select all" matches value "0"
    When I click on "Nouns" "checkbox"
    Then the field "Select all" matches value "1"
    When I click on "Select all" "checkbox"
    Then the field "Past" matches value "0"
    When I click on "Select all" "checkbox"
    And I press "Start Practice"
    Then I should see "Is it true?"
