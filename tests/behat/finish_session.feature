@mod @mod_qpractice
Feature: Finish a question practice session
    In order to trust my results
    As a student
    I need every answer to count once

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
          | contextlevel    | reference | name       |
          | Activity module | qbank1    | Finish cat |
    And the following "questions" exist:
          | questioncategory | qtype     | name | questiontext |
          | Finish cat       | truefalse | TF1  | Is it true?  |
    And the following "activity" exists:
          | activity           | qpractice  |
          | course             | C1         |
          | idnumber           | qp1        |
          | name               | Practice 1 |
          | section            | 1          |
          | questioncategories | Finish cat |

  Scenario: The answer to the last question counts, and the session is then finished
    Given I am on the "Practice 1" "qpractice activity" page logged in as "student1"
    And I follow "Create a new session"
    And I press "Start Practice"
    When I set the field "True" to "1"
    And I press "View next question"
    Then I should see "Sorry, no more questions to display"
    And I should see "1.00/1.00"
    # A finished session cannot be resumed.
    And I am on the "Practice 1" "qpractice activity" page
    And I should not see "Continue"

  Scenario: A finished session cannot be reopened to count its last answer again
    Given I am on the "Practice 1" "qpractice activity" page logged in as "student1"
    And I follow "Create a new session"
    And I press "Start Practice"
    And I set the field "True" to "1"
    And I press "Check"
    And I press "Stop practice"
    And I press "Submit and Finish Practice"
    When I press the "back" button in the browser
    And I press the "back" button in the browser
    Then I should see "1.00/1.00"
    And I should not see "View next question"
