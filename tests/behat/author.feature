@qtype @qtype_scenario @javascript @accessibility
Feature: Build a scenario on the visual editor
  In order to design a branching case without writing JSON
  As a teacher
  I need to add and connect states on a map and see the checks while I work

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
      | questioncategory | qtype    | name          | template |
      | Test questions   | scenario | Server outage | server   |

  Scenario: Add a state, connect it, follow the checks and save
    When I am on the "Server outage" "core_question > edit" page logged in as "teacher"
    Then "The web shop is down" "button" should exist in the "[data-qscn-region=canvas]" "css_element"
    And "Disk is full" "button" should exist in the "[data-qscn-region=canvas]" "css_element"
    And I should see "Whole scenario" in the "[data-qscn-region=inspector]" "css_element"
    And I should see "Admin User"
    And the "[data-qscn-author]" "css_element" should meet accessibility standards
    When I click on "Add state" "button"
    And I set the field "Title" to "Escalate to the vendor"
    Then I should see "Escalate to the vendor" in the "[data-qscn-region=canvas]" "css_element"
    And I should see "No path leads to these states" in the "[data-qscn-region=lint]" "css_element"
    When I click on "Disk is full" "button" in the "[data-qscn-region=canvas]" "css_element"
    And I click on "Add an action from here" "button"
    And I set the following fields to these values:
      | Action text | Call the hosting vendor           |
      | To state    | Escalate to the vendor (state6)   |
    Then I should not see "No path leads to these states" in the "[data-qscn-region=lint]" "css_element"
    And I should see "state6" in the "[data-qscn-region=lint]" "css_element"
    When I click on "Show state6" "button"
    And I click on "Add an action from here" "button"
    Then I should not see "state6" in the "[data-qscn-region=lint]" "css_element"
    And the "[data-qscn-author]" "css_element" should meet accessibility standards
    When I press "Save changes"
    # The generator made version 1 as admin; the new version is by the teacher.
    Then I should not see "Admin User"
    And "Escalate to the vendor" "button" should exist in the "[data-qscn-region=canvas]" "css_element"

  Scenario: Switch to the JSON view and back
    When I am on the "Server outage" "core_question > edit" page logged in as "teacher"
    And I press "JSON"
    Then "Scenario" "field" should be visible
    And "[data-qscn-region=canvas]" "css_element" should not be visible
    When I set the field "Scenario" to "{not json"
    And I press "Map"
    Then I should see "The JSON cannot be read"
    And I should see "The scenario is not valid JSON" in the "[data-qscn-region=lint]" "css_element"

  Scenario: The form stays open when the session has ended
    Given I am on the "Server outage" "core_question > edit" page logged in as "teacher"
    And I set the field "Question name" to "Server outage at night"
    When the session behind the scenario ends
    And I click on "Add state" "button"
    Then I should see "The session has been logged out or has expired." in the "[data-qscn-region=lint]" "css_element"
    And the field "Question name" matches value "Server outage at night"

  Scenario: Rename the key of a state, go straight to the next one, and change my mind about deleting it
    Given I am on the "Server outage" "core_question > edit" page logged in as "teacher"
    And I click on "Disk is full" "button" in the "[data-qscn-region=canvas]" "css_element"
    And the field "Key" matches value "logs"
    When I click on "Key" "field"
    And I press the end key
    And I type "_disk"
    And I click on "Service restored late" "button" in the "[data-qscn-region=canvas]" "css_element"
    Then the field "Title" matches value "Service restored late"
    And I should see "logs_disk" in the "[data-qscn-region=canvas]" "css_element"
    When I click on "Delete state" "button" in the "[data-qscn-region=inspector]" "css_element"
    And I should see "Service restored late" in the ".modal.show" "css_element"
    And I press the escape key
    Then "Service restored late" "button" should exist in the "[data-qscn-region=canvas]" "css_element"
    # Closing the question must not block the next one.
    When I click on "Delete state" "button" in the "[data-qscn-region=inspector]" "css_element"
    And I click on "Delete" "button" in the ".modal.show" "css_element"
    Then "Service restored late" "button" should not exist in the "[data-qscn-region=canvas]" "css_element"
    And I should see "Whole scenario" in the "[data-qscn-region=inspector]" "css_element"
