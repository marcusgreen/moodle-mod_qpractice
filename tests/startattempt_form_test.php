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
 * Unit tests for the form a student uses to start a practice session.
 *
 * @package    mod_qpractice
 * @category   test
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_qpractice;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/qpractice/startattempt_form.php');

/**
 * Tests for the start session form.
 *
 * @package     mod_qpractice
 * @copyright   2026 Marcus Green
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers      \mod_qpractice_startattempt_form
 */
final class startattempt_form_test extends \advanced_testcase {
    /**
     * Build the form with one category and the given behaviours, submitting $submit.
     *
     * @param array $behaviours Behaviour name => label.
     * @param array $submit Data to submit with the form.
     * @return \mod_qpractice_startattempt_form
     */
    private function make_form(array $behaviours, array $submit): \mod_qpractice_startattempt_form {
        $category = (object) ['categoryid' => 5, 'name' => 'Cat'];
        \mod_qpractice_startattempt_form::mock_submit($submit + ['categories' => [5 => 1]]);
        return new \mod_qpractice_startattempt_form(null, [
            'categories' => [$category],
            'behaviours' => $behaviours,
            'instanceid' => 1,
        ]);
    }

    /**
     * With one behaviour it is shown as text, not a dropdown, and is used whatever is submitted.
     */
    public function test_single_behaviour_is_shown_as_text(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $form = $this->make_form(['deferredfeedback' => 'Deferred feedback'], ['behaviour' => 'immediatefeedback']);
        $html = $form->render();
        $this->assertDoesNotMatchRegularExpression('/<(select|input)[^>]*name="behaviour"/', $html);
        $this->assertStringContainsString('Deferred feedback', $html);

        $this->assertSame('deferredfeedback', $form->get_data()->behaviour);
    }

    /**
     * With several behaviours the student chooses from a dropdown.
     */
    public function test_several_behaviours_give_a_dropdown(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $behaviours = ['deferredfeedback' => 'Deferred feedback', 'immediatefeedback' => 'Immediate feedback'];
        $form = $this->make_form($behaviours, ['behaviour' => 'immediatefeedback']);
        $this->assertMatchesRegularExpression('/<select[^>]*name="behaviour"/', $form->render());

        $this->assertSame('immediatefeedback', $form->get_data()->behaviour);
    }

    /**
     * Select all is offered when there are several categories, and is not itself saved as one.
     */
    public function test_select_all(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $behaviours = ['deferredfeedback' => 'Deferred feedback'];
        $this->assertStringNotContainsString('selectall', $this->make_form($behaviours, [])->render());

        \mod_qpractice_startattempt_form::mock_submit(['selectall' => ['all' => 1], 'categories' => [5 => 1, 6 => 1]]);
        $form = new \mod_qpractice_startattempt_form(null, [
            'categories' => [(object) ['categoryid' => 5, 'name' => 'Cat'], (object) ['categoryid' => 6, 'name' => 'Dog']],
            'behaviours' => $behaviours,
            'instanceid' => 1,
        ]);
        $this->assertStringContainsString('name="selectall[all]"', $form->render());
        $this->assertSame([5, 6], array_keys($form->get_data()->categories));
    }

    /**
     * The form heading has a help button.
     */
    public function test_help_button(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->make_form(['deferredfeedback' => 'Deferred feedback'], [])->render();
        $this->assertStringContainsString(get_string('helpprefix2', '', get_string('setuppractice', 'qpractice')), $html);
    }

    /**
     * With no categories there is a message and a way back, but nothing to start.
     */
    public function test_no_categories(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $form = new \mod_qpractice_startattempt_form(null, [
            'categories' => [],
            'behaviours' => ['deferredfeedback' => 'Deferred feedback'],
            'instanceid' => 1,
        ]);
        $html = $form->render();
        $this->assertStringContainsString('alert alert-info', $html);
        $this->assertStringContainsString('name="cancel"', $html);
        $this->assertStringNotContainsString('name="submitbutton"', $html);
    }

    /**
     * A submitted instance id is ignored, as are categories the activity does not offer.
     */
    public function test_submitted_instance_and_categories_cannot_be_altered(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $behaviours = ['deferredfeedback' => 'Deferred feedback'];
        $form = $this->make_form($behaviours, ['instanceid' => 99, 'categories' => [5 => 1, 77 => 1]]);
        $this->assertStringNotContainsString('name="instanceid"', $form->render());

        $data = $form->get_data();
        $this->assertEquals(1, $data->instanceid);
        $this->assertSame([5], array_keys($data->categories));
    }
}
