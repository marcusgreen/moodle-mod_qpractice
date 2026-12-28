@mod @mod_qpractice
Feature: Question practice page shows what each user can do
    In order to avoid dead ends
    As a user
    I need to see only the actions I am allowed to take

  Background:
    Given the following "users" exist:
          | username | firstname | lastname | email                |
          | teacher1 | Teacher   | 1        | teacher1@example.com |
          | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
          | fullname | shortname | category |
          | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
          | user     | course | role           |
          | teacher1 | C1     | editingteacher |
          | student1 | C1     | student        |
    And the following "activity" exists:
          | activity | qpractice  |
          | course   | C1         |
          | idnumber | qp1        |
          | name     | Practice 1 |
          | section  | 1          |

  Scenario: Teachers get the sessions report, not a session of their own
    Given I am on the "Practice 1" "qpractice activity" page logged in as "teacher1"
    Then I should not see "Create a new session"
    When I follow "Show Past Sessions"
    Then I should not see "Sorry, but you do not currently have permissions"
    And I should see "Nothing to display"

  Scenario: Students can start a session, and see past sessions once they have one
    Given I am on the "Practice 1" "qpractice activity" page logged in as "student1"
    Then I should see "Create a new session"
    And I should not see "Show Past Sessions"

  Scenario: Users who can neither practise nor see reports are told so
    Given the following "role capability" exists:
          | role                  | student |
          | mod/qpractice:attempt | prevent |
    When I am on the "Practice 1" "qpractice activity" page logged in as "student1"
    Then I should see "You do not have permission to practise in this activity."
    And I should not see "Create a new session"
