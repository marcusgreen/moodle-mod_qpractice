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
require_once($CFG->dirroot . '/mod/qpractice/lib.php');
require_once($CFG->dirroot . '/mod/qpractice/locallib.php');
require_once($CFG->libdir . '/questionlib.php');

/**
 * Tests for answering a session's questions, up to and including the last one.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::qpractice_answer_and_continue
 * @covers     ::qpractice_count_answer
 */
final class answer_test extends \advanced_testcase {
    /**
     * Start a deferred feedback session on an activity with some true/false questions.
     *
     * @param int $questions Number of questions.
     * @return array [qpractice record, session record]
     */
    protected function start_session(int $questions): array {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $course = $generator->create_course();
        $bank = $generator->create_module('qbank', ['course' => $course->id]);
        $category = $questiongenerator->create_question_category([
            'contextid' => \context_module::instance($bank->cmid)->id,
        ]);
        for ($i = 0; $i < $questions; $i++) {
            $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        }
        $activity = $generator->create_module('qpractice', [
            'course' => $course->id,
            'categories' => [$category->id => 1],
            'behaviour' => ['deferredfeedback' => 1],
        ]);
        $this->setUser($generator->create_and_enrol($course, 'student'));
        $sessionid = qpractice_session_create((object) [
            'behaviour' => 'deferredfeedback',
            'instanceid' => $activity->id,
            'categories' => [$category->id => 1],
        ], \context_module::instance($activity->cmid));
        $session = $DB->get_record('qpractice_session', ['id' => $sessionid]);
        get_next_question($sessionid, \question_engine::load_questions_usage_by_activity($session->questionusageid));
        return [$DB->get_record('qpractice', ['id' => $activity->id]), $session];
    }

    /**
     * Answer the current question correctly and go on, as "View next question" does.
     *
     * @param \stdClass $qpractice
     * @param \stdClass $session
     * @return int|null The next slot.
     */
    protected function answer(\stdClass $qpractice, \stdClass $session): ?int {
        $quba = \question_engine::load_questions_usage_by_activity($session->questionusageid);
        $slots = $quba->get_slots();
        $slot = end($slots);
        $response = $quba->get_correct_response($slot);
        $postdata = $quba->prepare_simulated_post_data([$slot => $response]);
        return qpractice_answer_and_continue($session, $qpractice, $quba, $postdata);
    }

    /**
     * The last answer is saved and counted, and ends the session.
     */
    public function test_last_answer_is_kept(): void {
        global $DB;
        [$qpractice, $session] = $this->start_session(2);

        $this->assertSame(2, $this->answer($qpractice, $session));
        $this->assertSame('inprogress', $DB->get_field('qpractice_session', 'status', ['id' => $session->id]));

        $this->assertNull($this->answer($qpractice, $session));
        $saved = $DB->get_record('qpractice_session', ['id' => $session->id]);
        $this->assertEquals(2, $saved->questionsanswered);
        $this->assertEquals(2, $saved->totalnoofquestionsright);
        $this->assertEquals(2, $saved->marksobtained);
        $this->assertEquals(2, $saved->totalmarks);
        $this->assertSame('finished', $saved->status);

        // The response itself is saved, not only the totals.
        $quba = \question_engine::load_questions_usage_by_activity($session->questionusageid);
        $this->assertTrue($quba->get_question_state(2)->is_finished());
        $this->assertEquals(1, $quba->get_question_fraction(2));
    }

    /**
     * The last answer also counts towards the category path.
     */
    public function test_last_answer_counts_on_path(): void {
        global $DB;
        [$qpractice, $session] = $this->start_session(1);
        $category = $DB->get_field('qpractice_categories', 'categoryid', ['qpracticeid' => $qpractice->id]);
        $empty = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        foreach ([$category, $empty->id] as $sortorder => $categoryid) {
            $DB->insert_record('qpractice_category_path', (object) [
                'qpracticeid' => $qpractice->id,
                'categoryid' => $categoryid,
                'sortorder' => $sortorder,
                'targetpercent' => $sortorder === 0 ? 50 : null,
            ]);
        }
        $qpractice->pathmode = 1;
        $DB->update_record('qpractice', $qpractice);

        $this->assertNull($this->answer($qpractice, $session));
        $this->assertEquals($empty->id, qpractice_current_path_category($qpractice->id, $session->userid));
        $this->assertCount(1, qpractice_get_path_history($qpractice->id, $session->userid));
    }

    /**
     * Answers are shuffled only when the question says so, and keep their order in a session.
     *
     * @covers ::get_next_question
     */
    public function test_answers_follow_shuffle_setting(): void {
        global $DB;
        [$qpractice, $session] = $this->start_session(0);
        $categoryid = $DB->get_field('qpractice_categories', 'categoryid', ['qpracticeid' => $qpractice->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $expected = [];
        foreach ([1, 0] as $shuffle) {
            $question = $generator->create_question(
                'multichoice',
                'one_of_four',
                ['category' => $categoryid, 'shuffleanswers' => $shuffle]
            );
            $expected[$question->id] = $shuffle;
        }

        $quba = \question_engine::load_questions_usage_by_activity($session->questionusageid);
        foreach ($expected as $unused) {
            $slot = get_next_question($session->id, $quba);
            $question = $quba->get_question($slot, false);
            $this->assertEquals($expected[$question->id], $question->shuffleanswers);

            $order = $question->get_order($quba->get_question_attempt($slot));
            if (!$expected[$question->id]) {
                $this->assertSame(array_keys($question->answers), $order);
            }
            $reloaded = \question_engine::load_questions_usage_by_activity($session->questionusageid);
            $this->assertEquals(
                $order,
                $reloaded->get_question($slot, false)->get_order($reloaded->get_question_attempt($slot))
            );
            unset($expected[$question->id]);
        }
        $this->assertSame([], $expected);
    }
}
