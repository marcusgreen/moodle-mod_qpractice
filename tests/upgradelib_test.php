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

namespace mod_qpractice;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/upgradelib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/mod/qpractice/locallib.php');
require_once($CFG->dirroot . '/mod/qpractice/db/upgradelib.php');

/**
 * Tests for the upgrade helper functions.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::qpractice_upgrade_delete_orphaned_answers
 */
final class upgradelib_test extends \advanced_testcase {
    /**
     * Only answers from this plugin that no session uses are deleted.
     */
    public function test_delete_orphaned_answers(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        $course = $generator->create_course();
        $activity = $generator->create_module('qpractice', ['course' => $course->id]);
        $context = \context_module::instance($activity->cmid);

        // Sessions: one kept, one deleted leaving its answers, one deleted before any question.
        $sessions = [];
        foreach (['kept' => true, 'orphan' => true, 'empty' => false] as $name => $hasquestion) {
            $sessionid = qpractice_session_create((object) [
                'behaviour' => 'deferredfeedback',
                'instanceid' => $activity->id,
                'categories' => [$category->id => 1],
            ], $context);
            $sessions[$name] = $DB->get_record('qpractice_session', ['id' => $sessionid]);
            if ($hasquestion) {
                $quba = \question_engine::load_questions_usage_by_activity($sessions[$name]->questionusageid);
                get_next_question($sessionid, $quba);
            }
        }
        $DB->delete_records_list('qpractice_session', 'id', [$sessions['orphan']->id, $sessions['empty']->id]);

        // Another activity's answers.
        $other = \question_engine::make_questions_usage_by_activity('mod_quiz', $context);
        $other->set_preferred_behaviour('deferredfeedback');
        $other->start_question($other->add_question(\question_bank::load_question($question->id)));
        \question_engine::save_questions_usage_by_activity($other);

        $this->assertSame(2, qpractice_upgrade_delete_orphaned_answers());

        $expected = [$sessions['kept']->questionusageid, $other->get_id()];
        $this->assertEqualsCanonicalizing($expected, $DB->get_fieldset('question_usages', 'id'));
        $this->assertEqualsCanonicalizing($expected, $DB->get_fieldset('question_attempts', 'questionusageid'));
        $this->assertEquals([$sessions['kept']->id], $DB->get_fieldset('qpractice_session_cats', 'session'));

        // Running it again finds nothing.
        $this->assertSame(0, qpractice_upgrade_delete_orphaned_answers());
    }
}
