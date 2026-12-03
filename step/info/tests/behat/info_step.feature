@tool @tool_lifecycle @lifecyclestep @lifecyclestep_info @behat_email
Feature: Add a workflow with an information-only email step and check the sent email

  Background:
    Given an email catcher server is configured
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | startdate      |
      | Course A | CA        | 0        | ##4 days ago## |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | CA     | editingteacher |
      | student1 | CA     | student        |
    And I log in as "admin"
    And I am on workflowdrafts page
    And I click on "Create new workflow" "link"
    And I set the following fields to these values:
      | Title                    | Info mail workflow |
      | Displayed workflow title | Info mail workflow |
    And I press "Save changes"
    And I select "Start Date Delay Trigger" from the "tool_lifecycle-choose-trigger" singleselect
    And I set the following fields to these values:
      | Instance name   | Start date delay trigger |
      | delay[number]   | 3                        |
      | delay[timeunit] | days                     |
    And I press "Save changes"
    And I select "Email step (information only)" from the "tool_lifecycle-choose-step" singleselect
    And I set the following fields to these values:
      | Instance name               | Info email step                       |
      | Subject template            | Info mail for ##shortcourses##        |
      | Content plain text template | Hello ##firstname##, ##courses##      |
      | Content HTML Template       | Hello ##firstname##, ##courses-html## |
    And I press "Save changes"
    And I am on workflowdrafts page
    And I press "Activate"
    And I log out

  @javascript
  Scenario: The info step sends the email to the teacher and does not wait for an interaction
    Given I empty the email inbox
    When I run the scheduled task "tool_lifecycle\task\lifecycle_task"
    Then user "teacher1" should have 1 emails
    And the lifecycle email to "teacher1" with subject containing "Info mail for CA" should contain "Hello Teacher, Course A"
    And user "student1" should have 0 emails
    And I log in as "teacher1"
    And I am on lifecycle view
    And I should see "Course A" in the "tool_lifecycle_remaining" "table"
    And I should not see the table "tool_lifecycle_interaction"
    And I should not see "Keep course"
