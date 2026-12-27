@qtype @qtype_scenario @javascript @accessibility
Feature: Play a scenario question
  In order to practise decisions step by step
  As a student
  I need to take actions and see only the states I reach

  Background:
    Given the following "users" exist:
      | username |
      | teacher  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype    | name          | template | backtrackmode |
      | Test questions   | scenario | Server outage | server   | free          |

  Scenario: Take actions with the mouse and number keys, go back and save
    When I am on the "Server outage" "core_question > preview" page logged in as "teacher"
    Then I should see "The web shop is down"
    And I should see "0 of 60 min used"
    And I should not see "Disk is full"
    When I press "Read the system log"
    Then I should see "Disk is full"
    And I should see "Good start: evidence first."
    And I should see "10 of 60 min used"
    And I should see "Case log (1)"
    And "Read the system log" "button" should not exist
    And the page should meet accessibility standards
    When I type "1"
    Then I should see "Service restored"
    And I should see "The scenario has ended."
    And I should see "Case log (2)"
    And "Reboot the server" "button" should not exist
    When I press "Take back the last action"
    Then I should see "Reboot the server"
    And I should see "Case log (1)"
    When I press "Reboot the server"
    Then I should see "Service restored late"
    And I should see "50 of 60 min used"
    # The page keeps the sequence check up to date, so saving it is accepted.
    When I press "Save"
    Then I should see "Service restored late"
    And I should not see "out of sequence"
    And "Take back the last action" "button" should exist
    When I press "Submit and finish"
    Then I should see "Service restored late"
    And "Take back the last action" "button" should not exist

  Scenario: The page stays open when the session has ended
    Given I am on the "Server outage" "core_question > preview" page logged in as "teacher"
    And I press "Read the system log"
    When the session behind the scenario ends
    And I press "Reboot the server"
    Then I should see "The session has been logged out or has expired."
    And I should see "Case log (1)"
