<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Step definition for life cycle.
 *
 * @package    tool_lifecycle
 * @category   test
 * @copyright  2018 Tobias Reischmann
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use Behat\Mink\Exception\ElementNotFoundException;
use Behat\Mink\Exception\ExpectationException;

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Step definition for life cycle.
 *
 * @package    tool_lifecycle
 * @category   test
 * @copyright  2018 Tobias Reischmann
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tool_lifecycle extends behat_base {
    /**
     * Click on an entry in the tools menu of a table.
     *
     * @When /^I click on the tool "([^"]*)" in the "([^"]*)" row of the "([^"]*)" table$/
     *
     * @param string $tool Identifier of the tool
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    public function click_on_the_tool_in_the_row_of_the_table($tool, $rowname, $tablename) {
        $this->open_or_close_action_menu($tool, $rowname, $tablename);
        $xpathelement = $this->i_should_see_the_tool_in_the_row_of_the_table($tool, $rowname, $tablename);

        $this->execute('behat_general::i_click_on', [$xpathelement, 'xpath_element']);
    }

    /**
     * I should see a tool for a entry of a table.
     *
     * @When /^I should see the tool "([^"]*)" in the "([^"]*)" row of the "([^"]*)" table$/
     *
     * @param string $tool Identifier of the tool
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @return string the selector of the searched tool
     * @throws Exception
     */
    public function i_should_see_the_tool_in_the_row_of_the_table($tool, $rowname, $tablename) {

        $xpathelement = $this->get_xpath_of_tool_in_table($tool, $rowname, $tablename);

        $this->open_or_close_action_menu($tool, $rowname, $tablename);

        try {
            $this->find('xpath', $xpathelement);
            $this->open_or_close_action_menu($tool, $rowname, $tablename);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The tool "' . $tool . '"  was not found for the row "' . $rowname .
                '" of the table ' . $tablename, $this->getSession());
        }

        return $xpathelement;
    }

    /**
     * I should see a tool for a entry of a table.
     *
     * @When /^I should see the tool "([^"]*)" in all rows of the "([^"]*)" table$/
     *
     * @param string $tool Identifier of the tool
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    public function i_should_see_the_tool_in_all_rows_of_the_table($tool, $tablename) {
        $xpathelement = "//table/tbody/tr[contains(@id, '$tablename') and not(contains(@class, 'emptyrow'))]";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The table ' . $tablename . ' was not found.', $this->getSession());
        }

        $xpathelement = $xpathelement . "//a[@title = '$tool']" .
            " | " . $xpathelement . "//span[contains(text(), '$tool')]/parent::a" .
            " | " . $xpathelement . "//button[text() = '$tool']";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The tool "' . $tool .
                '"  was not found for at least one row of the table ' . $tablename, $this->getSession());
        }
    }

    /**
     * I should not see an entire table.
     *
     * @When /^I should not see the table "([^"]*)"$/
     *
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    public function i_should_not_see_the_table($tablename) {
        try {
            $this->find_table($tablename);
        } catch (ExpectationException $e) {
            return;
        }
        throw new ExpectationException('"The table "' . $tablename . '"  was found."', $this->getSession());
    }


    /**
     * I should see an entire row.
     *
     * @When /^I should see the row "([^"]*)" in the "([^"]*)" table$/
     *
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    public function i_should_see_the_row($rowname, $tablename) {
        $this->find_table($tablename);
        try {
            $this->find_row($rowname, $tablename);
        } catch (ExpectationException $e) {
            throw new ExpectationException('"The row "' . $tablename . '"  was found."', $this->getSession());
        }

        return;
    }

    /**
     * I should not see an entire row.
     *
     * @When /^I should not see the row "([^"]*)" in the "([^"]*)" table$/
     *
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    public function i_should_not_see_the_row($rowname, $tablename) {
        $this->find_table($tablename);

        try {
            $this->find_row($rowname, $tablename);
        } catch (ExpectationException $e) {
            return;
        }
        throw new ExpectationException('"The row "' . $tablename . '"  was found."', $this->getSession());
    }

    /**
     * I should not see a tool for a entry of a table.
     *
     * @When /^I should not see the tool "([^"]*)" in the "([^"]*)" row of the "([^"]*)" table$/
     *
     * @param string $tool Identifier of the tool
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    public function i_should_not_see_the_tool_in_the_row_of_the_table($tool, $rowname, $tablename) {
        $this->open_or_close_action_menu($tool, $rowname, $tablename);

        $xpathelement = $this->get_xpath_of_tool_in_table($tool, $rowname, $tablename);

        try {
            $this->find('xpath', $xpathelement);
            $this->open_or_close_action_menu($tool, $rowname, $tablename);
        } catch (ElementNotFoundException $e) {
            return;
        }
        throw new ExpectationException('"The tool "' . $tool . '"  was found for the row "' . $rowname .
            '" of the table ' . $tablename, $this->getSession());
    }

    /**
     * If Javascript is active, this function tries to click on an action dropdown, to reveal the underlying actions.
     * @param string $tool Identifier of the tool
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    protected function open_or_close_action_menu($tool, $rowname, $tablename) {
        if ($this->running_javascript()) {
            $actionelement = $this->get_xpath_of_action_menu_in_table($tool, $rowname, $tablename);
            try {
                $element = $this->find('xpath', $actionelement);
                $element->click();
            } catch (ElementNotFoundException $e) {
                return;
            }
        }
    }


    /**
     * Build the xpath to the table element with class tablename, throws exceptions if not present.
     * @param string $tablename Identifier of the table
     * @return string xpath of the table
     * @throws ExpectationException
     */
    private function find_table($tablename) {
        $xpathelement = "//table/tbody/tr[contains(@id, '$tablename')]";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The table ' . $tablename . ' was not found.', $this->getSession());
        }

        return $xpathelement;
    }

    /**
     * Build the xpath to the row element with class $rowname within class tablename, throws exceptions if not present.
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @return string xpath of the table
     * @throws ExpectationException
     */
    private function find_row($rowname, $tablename) {
        $xpathelement = "//table/tbody/tr[contains(@id, '$tablename')]";

        $xpathelement = $xpathelement . "//*[contains(text(),'$rowname')]/ancestor::tr";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The row "' . $rowname .
                '" of the table ' . $tablename . ' was not found.', $this->getSession());
        }

        return $xpathelement;
    }


    /**
     * Build the xpath to the tool element and throws exceptions if either the table or the row are not present.
     * @param string $tool Identifier of the tool
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @return string xpath of the tool
     * @throws ExpectationException
     */
    private function get_xpath_of_tool_in_table($tool, $rowname, $tablename) {
        $xpathelement = "//table/tbody/tr[contains(@id, '$tablename')]";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The table ' . $tablename . ' was not found.', $this->getSession());
        }

        $xpathelement = $xpathelement . "//*[text()[contains(.,'$rowname')]]/ancestor::tr";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The row "' . $rowname .
                '" of the table ' . $tablename . ' was not found.', $this->getSession());
        }

        $xpathelement = $xpathelement . "//a[@title = '$tool']" .
            " | " . $xpathelement . "//span[text()[contains(., '$tool')]]/parent::a" .
            " | " . $xpathelement . "//button[text() = '$tool']";

        return $xpathelement;
    }

    /**
     * Build the xpath to the action menu and throws exceptions if either the table or the row are not present.
     * @param string $tool Identifier of the tool
     * @param string $rowname Identifier of the row
     * @param string $tablename Identifier of the table
     * @return string xpath of the tool
     * @throws ExpectationException
     */
    private function get_xpath_of_action_menu_in_table($tool, $rowname, $tablename) {
        $xpathelement = "//table/tbody/tr[contains(@id, '$tablename')]";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The table ' . $tablename . ' was not found.', $this->getSession());
        }

        $xpathelement = $xpathelement . "//*[text()[contains(.,'$rowname')]]/ancestor::tr";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The row "' . $rowname .
                '" of the table ' . $tablename . ' was not found.', $this->getSession());
        }

        $xpathelement = $xpathelement . "//a[text()[contains(.,'Action')]]";

        return $xpathelement;
    }

    /**
     * I should not see a tool for a entry of a table.
     *
     * @When /^I should not see the tool "([^"]*)" in any row of the "([^"]*)" table$/
     *
     * @param string $tool Identifier of the tool
     * @param string $tablename Identifier of the table
     * @throws Exception
     */
    public function i_should_not_see_the_tool_in_any_row_of_the_table($tool, $tablename) {
        $xpathelement = "//table/tbody/tr[contains(@id, '$tablename')]";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The table ' . $tablename . ' was not found.', $this->getSession());
        }

        $xpathelement = $xpathelement . "//a[@title = '$tool']" .
            " | " . $xpathelement . "//span[contains(text(), '$tool')]/parent::a" .
            " | " . $xpathelement . "//button[text() = '$tool']";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            return;
        }
        throw new ExpectationException('"The tool "' . $tool . '"  was found for a row  of the table ' .
            $tablename, $this->getSession());
    }

    /**
     * Assume a step being at a certain position
     *
     * @When /^the step "([^"]*)" should be at the ([^"]*) position$/
     *
     * @param string $stepname
     * @param int $position
     * @throws ExpectationException
     */
    public function the_step_should_be_at_the_position($stepname, $position) {
        $xpathelement = "(//*[@id='lifecycle-workflow-details']" .
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' workflow-step ')])[$position]" .
            "//a[contains(text(),'$stepname')]";

        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"' . $stepname . '" step was not found at position ' .
                $position . ' of the workflow.', $this->getSession());
        }
    }

    /**
     * Click on a link in a step card with a specific title.
     *
     * @When /^I click on "([^"]*)" in the step "([^"]*)"$/
     *
     * @param string $linktext
     * @param string $stepname
     * @throws ElementNotFoundException
     * @throws ExpectationException
     */
    public function i_click_on_in_the_step($linktext, $stepname) {
        $xpathelement = "//*[@id='lifecycle-workflow-details']" .
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' workflow-step ') and " .
            "descendant::a[contains(text(),'$stepname')]]";
        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The step ' . $stepname . ' was not found.', $this->getSession());
        }
        $xpathelement = $xpathelement . "//span[contains(text(), '$linktext')]/parent::a";
        $element = $this->find('xpath', $xpathelement);
        $element->click();
    }

    /**
     * Click on a link in a trigger card with a specific title.
     *
     * @When /^I click on "([^"]*)" in the trigger "([^"]*)"$/
     *
     * @param string $linktext
     * @param string $triggername
     * @throws ElementNotFoundException
     * @throws ExpectationException
     */
    public function i_click_on_in_the_trigger($linktext, $triggername) {
        $xpathelement = "//*[@id='lifecycle-workflow-details']" .
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' workflow-trigger ') and " .
            "descendant::a[contains(text(),'$triggername')]]";
        try {
            $this->find('xpath', $xpathelement);
        } catch (ElementNotFoundException $e) {
            throw new ExpectationException('"The trigger ' . $triggername . ' was not found.', $this->getSession());
        }
        $xpathelement = $xpathelement . "//span[contains(text(), '$linktext')]/parent::a";
        $element = $this->find('xpath', $xpathelement);
        $element->click();
    }

    /**
     * Opens Teacher's Courses Overview.
     *
     * @Given /^I am on lifecycle view$/
     */
    public function i_am_on_lifecycle_view() {
        $this->getSession()->visit($this->locate_path('/admin/tool/lifecycle/view.php'));
    }

    /**
     * Open the workflowdrafts page.
     *
     * @Given /^I am on workflowdrafts page$/
     */
    public function i_am_on_workflowdrafts_page() {
        $this->execute('behat_general::i_visit', ['/admin/tool/lifecycle/workflowdrafts.php']);
    }

    /**
     * Open the activeworkflows page.
     *
     * @Given /^I am on activeworkflows page$/
     */
    public function i_am_on_activeworkflows_page() {
        $this->execute('behat_general::i_visit', ['/admin/tool/lifecycle/activeworkflows.php']);
    }

    /**
     * Open the delayedworkflows page.
     *
     * @Given /^I am on delayedworkflows page$/
     */
    public function i_am_on_delayedworkflows_page() {
        $this->execute('behat_general::i_visit', ['/admin/tool/lifecycle/delayedcourses.php']);
    }

    /**
     * Open the coursebackups page.
     *
     * @Given /^I am on coursebackups page$/
     */
    public function i_am_on_coursebackups_page() {
        $this->execute('behat_general::i_visit', ['/admin/tool/lifecycle/coursebackups.php']);
    }

    /**
     * Open the approval page.
     *
     * @Given /^I am on approvals page$/
     */
    public function i_am_on_approvals_page() {
        $this->execute('behat_general::i_visit', ['/admin/tool/lifecycle/step/adminapprove/index.php']);
    }

    /**
     * Checks that an email to a user with a subject containing the given text contains the given text.
     *
     * Unlike the core step "the email to :user with subject containing :subject should contain :content",
     * this step checks for a part of the email body. The core step can currently only match the complete body,
     * see MDL-89862. This step can be replaced by the core step once that issue is fixed.
     * It requires an email catcher (TEST_EMAILCATCHER_MAIL_SERVER and TEST_EMAILCATCHER_API_SERVER).
     *
     * @Then /^the lifecycle email to "([^"]*)" with subject containing "([^"]*)" should contain "([^"]*)"$/
     * @param string $username username of the recipient.
     * @param string $subject text the subject has to contain.
     * @param string $content text the plain text or HTML body has to contain.
     * @throws ExpectationException
     */
    public function the_lifecycle_email_should_contain($username, $subject, $content) {
        if (!defined('TEST_EMAILCATCHER_API_SERVER')) {
            throw new ExpectationException('No email catcher server is configured', $this->getSession());
        }
        $user = core_user::get_user_by_username($username, '*', null, MUST_EXIST);
        $catcher = new \core\test\mailpit_email_catcher(TEST_EMAILCATCHER_API_SERVER);
        $found = 0;
        foreach ($catcher->get_messages(showdetails: true) as $message) {
            if (!$message->has_recipient($user->email) || !str_contains($message->get_subject(), $subject)) {
                continue;
            }
            $found++;
            $intext = str_contains($message->get_body_text() ?? '', $content);
            $inhtml = str_contains($message->get_body_html() ?? '', $content);
            if (!$intext && !$inhtml) {
                throw new ExpectationException(
                    "The email \"{$message->get_subject()}\" does not contain \"{$content}\". Body was: " .
                        $message->get_body_text(),
                    $this->getSession()
                );
            }
        }
        if ($found === 0) {
            throw new ExpectationException(
                "No email to {$username} with subject containing \"{$subject}\" found",
                $this->getSession()
            );
        }
    }
}
