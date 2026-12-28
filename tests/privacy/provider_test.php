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

namespace mod_qpractice\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\database_table;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/qpractice/lib.php');
require_once($CFG->dirroot . '/mod/qpractice/locallib.php');
require_once($CFG->libdir . '/questionlib.php');

/**
 * Tests for exporting and deleting user data, and for deleting an activity.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_qpractice\privacy\provider
 * @covers     ::qpractice_delete_sessions
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass[] Two activities. */
    protected array $activities;
    /** @var \stdClass[] Two students, each with an answered session in each activity. */
    protected array $students;

    /**
     * Two students each answer a question in each of two activities.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $course = $generator->create_course();
        $bank = $generator->create_module('qbank', ['course' => $course->id]);
        $category = $questiongenerator->create_question_category([
            'name' => 'Privacy category',
            'contextid' => \context_module::instance($bank->cmid)->id,
        ]);
        $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        foreach ([0, 1] as $i) {
            $this->activities[$i] = $generator->create_module('qpractice', [
                'course' => $course->id,
                'categories' => [$category->id => 1],
            ]);
            $this->students[$i] = $generator->create_and_enrol($course, 'student');
        }
        foreach ($this->activities as $activity) {
            foreach ($this->students as $student) {
                $this->add_answered_session($activity, $student, $category->id);
            }
        }
    }

    /**
     * Give a student a session with one answered question, and path progress.
     *
     * @param \stdClass $activity
     * @param \stdClass $student
     * @param int $categoryid
     */
    protected function add_answered_session(\stdClass $activity, \stdClass $student, int $categoryid): void {
        global $DB;
        $this->setUser($student);
        $sessionid = qpractice_session_create((object) [
            'behaviour' => 'deferredfeedback',
            'instanceid' => $activity->id,
            'categories' => [$categoryid => 1],
        ], \context_module::instance($activity->cmid));
        $session = $DB->get_record('qpractice_session', ['id' => $sessionid]);
        $quba = \question_engine::load_questions_usage_by_activity($session->questionusageid);
        $slot = get_next_question($sessionid, $quba);
        $postdata = $quba->prepare_simulated_post_data([$slot => $quba->get_correct_response($slot)]);
        $qpractice = $DB->get_record('qpractice', ['id' => $activity->id]);
        qpractice_answer_and_continue($session, $qpractice, $quba, $postdata);
        $DB->insert_record('qpractice_user_path_progress', (object) [
            'qpracticeid' => $activity->id,
            'userid' => $student->id,
        ]);
    }

    /**
     * Check which activities and students still have data, and that nothing else is left behind.
     *
     * @param array $expected List of [activity index, student index].
     */
    protected function assert_remaining(array $expected): void {
        global $DB;
        foreach ($this->activities as $a => $activity) {
            foreach ($this->students as $s => $student) {
                $params = ['qpracticeid' => $activity->id, 'userid' => $student->id];
                $count = in_array([$a, $s], $expected) ? 1 : 0;
                $this->assertEquals($count, $DB->count_records('qpractice_session', $params));
                $this->assertEquals($count, $DB->count_records('qpractice_user_path_progress', $params));
            }
        }
        $this->assertEquals(count($expected), $DB->count_records('qpractice_session_cats'));
        $this->assertEquals(count($expected), $DB->count_records('question_usages', ['component' => 'mod_qpractice']));
        $this->assertEquals(count($expected), $DB->count_records('question_attempts'));
        // The remaining sessions still have their answers.
        foreach ($DB->get_records('qpractice_session') as $session) {
            $this->assertTrue($DB->record_exists('question_usages', ['id' => $session->questionusageid]));
        }
    }

    /**
     * Every table and field described exists.
     */
    public function test_metadata(): void {
        global $DB;
        $items = provider::get_metadata(new collection('mod_qpractice'))->get_collection();
        foreach ($items as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'mod_qpractice'));
            if ($item instanceof database_table) {
                $this->assertEmpty(array_diff(
                    array_keys($item->get_privacy_fields()),
                    array_keys($DB->get_columns($item->get_name()))
                ), $item->get_name());
            }
        }
    }

    /**
     * The export has the student's sessions, with their categories and answers.
     */
    public function test_export(): void {
        global $DB;
        $context = \context_module::instance($this->activities[0]->cmid);
        $this->export_context_data_for_user($this->students[0]->id, $context, 'mod_qpractice');

        $writer = writer::with_context($context);
        $sessions = $writer->get_data(['sessions'])->sessions;
        $this->assertCount(1, $sessions);
        $this->assertSame(['Privacy category'], $sessions[0]->categories);
        $this->assertEquals(1, $sessions[0]->questionsanswered);

        $sessionid = $DB->get_field('qpractice_session', 'id', [
            'qpracticeid' => $this->activities[0]->id,
            'userid' => $this->students[0]->id,
        ]);
        $question = $writer->get_data(['sessions', $sessionid, get_string('questions', 'core_question'), 1]);
        $this->assertSame('True', $question->answer);
    }

    /**
     * Deleting one student's data in an activity leaves everything else.
     */
    public function test_delete_for_user(): void {
        $context = \context_module::instance($this->activities[0]->cmid);
        provider::delete_data_for_user(new approved_contextlist($this->students[0], 'mod_qpractice', [$context->id]));
        $this->assert_remaining([[0, 1], [1, 0], [1, 1]]);
    }

    /**
     * Deleting listed users' data in an activity leaves everything else.
     */
    public function test_delete_for_users(): void {
        $context = \context_module::instance($this->activities[0]->cmid);
        provider::delete_data_for_users(new approved_userlist($context, 'mod_qpractice', [$this->students[1]->id]));
        $this->assert_remaining([[0, 0], [1, 0], [1, 1]]);
    }

    /**
     * Deleting all users' data in an activity leaves the other activity's.
     */
    public function test_delete_for_all_users(): void {
        provider::delete_data_for_all_users_in_context(\context_module::instance($this->activities[0]->cmid));
        $this->assert_remaining([[1, 0], [1, 1]]);
    }

    /**
     * Deleting an activity deletes its students' answers too.
     */
    public function test_delete_instance(): void {
        global $DB;
        $this->assertTrue(qpractice_delete_instance($this->activities[0]->id));
        $this->assert_remaining([[1, 0], [1, 1]]);
        $this->assertFalse($DB->record_exists('qpractice', ['id' => $this->activities[0]->id]));
    }
}
