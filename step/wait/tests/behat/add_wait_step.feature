@tool @tool_lifecycle @lifecyclestep @lifecyclestep_wait
Feature: Add a waiting period step to a workflow

  Background:
    Given I log in as "admin"
    And I am on workflowdrafts page
    And I click on "Create new workflow" "link"
    And I set the following fields to these values:
      | Title                    | My Workflow    |
      | Displayed workflow title | Teachers view  |
    And I press "Save changes"
    And I select "Start Date Delay Trigger" from the "tool_lifecycle-choose-trigger" singleselect
    And I set the following fields to these values:
      | Instance name   | My Trigger |
      | delay[number]   | 3          |
      | delay[timeunit] | days       |
    And I press "Save changes"

  Scenario: Add a waiting period step
    When I select "Waiting period" from the "tool_lifecycle-choose-step" singleselect
    And I set the following fields to these values:
      | Instance name      | Wait two weeks  |
      | duration[number]   | 0               |
      | duration[timeunit] | days            |
    And I press "Save changes"
    Then I should see "The waiting period must be greater than zero."
    And I set the following fields to these values:
      | duration[number]   | 2     |
      | duration[timeunit] | weeks |
    And I press "Save changes"
    And I should see "Wait two weeks"
