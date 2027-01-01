@qtype @qtype_scenario @javascript @accessibility
Feature: Review a finished scenario
  In order to learn from my decisions
  As a student
  I need to see a verdict on each action and what I could have done

  Background:
    Given the following "users" exist:
      | username |
      | student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | C1     | student |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype    | name          | template | backtrackmode |
      | Test questions   | scenario | Server outage | server   | free          |

  Scenario: A student finishes a quiz and compares the path with the reference solution
    Given the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | C1     | quiz1    |
    And quiz "Quiz 1" contains the following questions:
      | question      | page |
      | Server outage | 1    |
    When I am on the "Quiz 1" "quiz activity" page logged in as "student"
    And I press "Attempt quiz"
    And I press "Read the system log"
    And I press "Archive and rotate the log file"
    And I should see "Service restored"
    And I press "Take back the last action"
    And I press "Reboot the server"
    Then I should see "Service restored late"
    And I should not see "Your decisions"
    And I should not see "What you could have done"
    When I follow "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "You reached the ending \"Service restored late\", worth 60%."
    And I should see "Critical action" in the "[data-qscn-verdict=milestone]" "css_element"
    And I should see "Elapsed time +40 min" in the "[data-qscn-verdict=costly]" "css_element"
    And I should see "Actions you took back"
    And I should see "How your grade was worked out"
    And I should see "50 of 60 min used" in the ".qscn-comparison-summary" "css_element"
    And I should see "20 of 60 min used" in the ".qscn-comparison-summary" "css_element"
    And I should see "You did not take this" in the "[data-qscn-taken='0']" "css_element"
    And I should see "You took this" in the "[data-qscn-taken='1']" "css_element"
    And the ".qscn-debrief" "css_element" should meet accessibility standards
    And the ".qscn-comparison" "css_element" should meet accessibility standards

  Scenario: The comparison stays hidden when the quiz does not show the right answer
    Given the following "activities" exist:
      | activity | name   | course | idnumber | rightanswerimmediately | marksimmediately |
      | quiz     | Quiz 2 | C1     | quiz2    | 0                      | 0                |
    And quiz "Quiz 2" contains the following questions:
      | question      | page |
      | Server outage | 1    |
    And user "student" has started an attempt at quiz "Quiz 2"
    When I am on the "Quiz 2" "quiz activity" page logged in as "student"
    And I press "Continue your attempt"
    And I press "Read the system log"
    And I press "Reboot the server"
    And I should see "Service restored late"
    And I follow "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "Your decisions"
    And I should not see "What you could have done"
    And I should not see "How your grade was worked out"

  Scenario: The connection is lost in the middle of an action, next to an essay that is not saved yet
    Given the following "questions" exist:
      | questioncategory | qtype | name   | template |
      | Test questions   | essay | Report | plain    |
    And the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 3 | C1     | quiz3    |
    And quiz "Quiz 3" contains the following questions:
      | question      | page |
      | Server outage | 1    |
      | Report        | 1    |
    And user "student" has started an attempt at quiz "Quiz 3"
    And I am on the "Quiz 3" "quiz activity" page logged in as "student"
    And I press "Continue your attempt"
    And I set the field with xpath "//div[contains(@class, 'essay')]//textarea" to "The disk was full, p<0.05 & more"
    When the answer to the next action in the scenario gets lost
    And I press "Read the system log"
    Then I should see "The server did not answer."
    And I should not see "Failed to fetch"
    And I click on "Close" "button" in the ".modal.show" "css_element"
    And I should see "Case log (0)"
    # The server has the action already. Pressed again, it counts once.
    When I press "Read the system log"
    Then I should see "Disk is full"
    And I should see "10 of 60 min used"
    And I should see "Case log (1)"
    When I follow "Finish attempt ..."
    And I should not see "out of sequence"
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "The disk was full, p<0.05 & more"
    And I should see "Elapsed time +10 min" in the ".qscn-debrief" "css_element"
    And "[data-qscn-verdict=repeated]" "css_element" should not exist
