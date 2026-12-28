@mod @mod_qpractice @javascript
Feature: Select several question categories at once
  In order to choose what students can practise
  As a teacher
  I need to select question categories together on the settings form

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity  | name          | course | idnumber |
      | qbank     | Language bank | C1     | qbank1   |
      | qbank     | Science bank  | C1     | qbank2   |
      | qpractice | QPracticeTest | C1     | qp1      |
    And the following "question categories" exist:
      | contextlevel    | reference | name    |
      | Activity module | qbank1    | Grammar |
      | Activity module | qbank1    | Reading |
      | Activity module | qbank2    | Physics |
    And the following "question categories" exist:
      | contextlevel    | reference | name   | questioncategory |
      | Activity module | qbank1    | Tenses | Grammar          |
      | Activity module | qbank1    | Past   | Tenses           |
      | Activity module | qbank1    | Future | Tenses           |
      | Activity module | qbank1    | Nouns  | Grammar          |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext |
      | Grammar          | truefalse | TF1  | Is it true?  |
      | Past             | truefalse | TF2  | Is it true?  |
      | Future           | truefalse | TF3  | Is it true?  |
      | Nouns            | truefalse | TF4  | Is it true?  |
      | Reading          | truefalse | TF5  | Is it true?  |
      | Physics          | truefalse | TF6  | Is it true?  |
    And I am on the "QPracticeTest" "qpractice activity editing" page logged in as "teacher1"
    And I set the field "Question bank" to "Language bank (5)"

  Scenario: Select and clear a category with everything inside it
    Given I should see "0 of 5 categories selected."
    When I click on "Select categories in Grammar" "button"
    And I click on "This and all inside" "button" in the ".dropdown-menu.show" "css_element"
    Then the following fields match these values:
      | Grammar | 1 |
      | Tenses  | 0 |
      | Past    | 1 |
      | Future  | 1 |
      | Nouns   | 1 |
      | Reading | 0 |
    And I should see "3 of 3 selected inside"
    And I should see "4 of 5 categories selected."
    When I click on "Select categories in Tenses" "button"
    And I click on "Clear this and all inside" "button" in the ".dropdown-menu.show" "css_element"
    Then the following fields match these values:
      | Grammar | 1 |
      | Past    | 0 |
      | Future  | 0 |
      | Nouns   | 1 |
    When I click on "Select categories in Grammar" "button"
    And I click on "All inside, not this one" "button" in the ".dropdown-menu.show" "css_element"
    Then the following fields match these values:
      | Grammar | 0 |
      | Past    | 1 |
      | Future  | 1 |
      | Nouns   | 1 |
    When I press "Save and display"
    And I am on the "QPracticeTest" "qpractice activity editing" page
    Then the following fields match these values:
      | Grammar | 0 |
      | Tenses  | 0 |
      | Past    | 1 |
      | Future  | 1 |
      | Nouns   | 1 |
      | Reading | 0 |

  Scenario: A checkbox changes only its own category
    When I set the field "Grammar" to "1"
    Then the field "Past" matches value "0"
    And the field "Nouns" matches value "0"
    And I should see "1 of 5 categories selected."

  Scenario: Select all and clear all change only the question bank shown
    Given I set the field "Past" to "1"
    When I press "Select all"
    Then the following fields match these values:
      | Grammar | 1 |
      | Tenses  | 0 |
      | Past    | 1 |
      | Reading | 1 |
    When I set the field "Question bank" to "Science bank (1)"
    Then the field "Physics" matches value "0"
    And I should see "0 of 1 categories selected. 5 selected in other question banks."
    When I press "Select all"
    And I press "Clear all"
    Then the field "Physics" matches value "0"
    When I set the field "Question bank" to "Language bank (5)"
    Then I should see "5 of 5 categories selected."

  Scenario: Filter categories and select the matches
    When I set the field "Filter categories" to "past"
    Then "Past" "checkbox" should be visible
    And "Tenses" "checkbox" should be visible
    And "Nouns" "checkbox" should not be visible
    When I press "Select matches"
    And I set the field "Filter categories" to ""
    Then "Nouns" "checkbox" should be visible
    And the following fields match these values:
      | Grammar | 0 |
      | Tenses  | 0 |
      | Past    | 1 |
      | Nouns   | 0 |
    When I set the field "Filter categories" to "zzz"
    Then I should see "No categories match."

  Scenario: The tools hide with path mode, and the error shows when nothing is selected
    When I press "Save and display"
    Then I should see "You must select at least one category"
    When I set the field "Enable category path" to "1"
    Then "Filter categories" "field" should not be visible
    And "Select all" "button" should not be visible
