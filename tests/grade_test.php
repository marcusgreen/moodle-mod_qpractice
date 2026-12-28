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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/qpractice/lib.php');
require_once($CFG->dirroot . '/mod/qpractice/locallib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests for gradebook integration.
 *
 * @package     mod_qpractice
 * @category    test
 * @copyright   2026 Marcus Green
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(grade_calculator::class)]
#[CoversFunction('qpractice_update_grades')]
#[CoversFunction('qpractice_get_user_grades')]
#[CoversFunction('qpractice_grade_item_update')]
#[CoversFunction('qpractice_set_min_questions')]
#[CoversFunction('qpractice_delete_instance')]
final class grade_test extends \advanced_testcase {
    /** @var \stdClass */
    private \stdClass $course;

    /** @var \stdClass */
    private \stdClass $student;

    /** @var \context|null Context of the question bank used by create_category(). */
    private ?\context $bankcontext = null;

    /**
     * Create a course with an enrolled student.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $_POST['categories'] = [];
    }

    /**
     * Clear the categories posted to qpractice_add_instance().
     */
    protected function tearDown(): void {
        unset($_POST['categories']);
        parent::tearDown();
    }

    /**
     * Create a qpractice activity on the test course.
     *
     * @param array $record Settings, such as grade and grademethod.
     * @return \stdClass The qpractice record as saved.
     */
    private function create_qpractice(array $record = []): \stdClass {
        global $DB;
        $module = $this->getDataGenerator()->create_module('qpractice', ['course' => $this->course->id] + $record);
        $qpractice = $DB->get_record('qpractice', ['id' => $module->id], '*', MUST_EXIST);
        $qpractice->cmid = $module->cmid;
        return $qpractice;
    }

    /**
     * Add a session with the given marks.
     *
     * @param \stdClass $qpractice
     * @param int $userid
     * @param float $marksobtained
     * @param float $totalmarks
     * @param int $answered Questions answered.
     * @param string $status
     * @return int Session id.
     */
    private function add_session(
        \stdClass $qpractice,
        int $userid,
        float $marksobtained,
        float $totalmarks,
        int $answered,
        string $status = 'finished'
    ): int {
        global $DB;
        return $DB->insert_record('qpractice_session', [
            'qpracticeid' => $qpractice->id,
            'questionusageid' => 0,
            'userid' => $userid,
            'typeofpractice' => 1,
            'practicedate' => time(),
            'status' => $status,
            'totalnoofquestions' => $answered,
            'marksobtained' => $marksobtained,
            'totalmarks' => $totalmarks,
            'questionsanswered' => $answered,
        ]);
    }

    /**
     * Create a question category in a question bank on the test course, holding some questions.
     *
     * @param int $questions Number of questions to add.
     * @param int $parent Parent category id, or 0 for the bank's top category.
     * @return \stdClass The category.
     */
    private function create_category(int $questions, int $parent = 0): \stdClass {
        $generator = $this->getDataGenerator();
        if (!$this->bankcontext) {
            $qbank = $generator->create_module('qbank', ['course' => $this->course->id]);
            $this->bankcontext = \context_module::instance($qbank->cmid);
        }
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $record = ['contextid' => $this->bankcontext->id];
        if ($parent) {
            $record['parent'] = $parent;
        }
        $category = $questiongenerator->create_question_category($record);
        for ($i = 0; $i < $questions; $i++) {
            $questiongenerator->create_question('truefalse', null, ['category' => $category->id]);
        }
        return $category;
    }

    /**
     * Add path stages to a qpractice activity and switch path mode on.
     *
     * @param \stdClass $qpractice
     * @param array $stages List of [targetpercent, onachieve] in order; the last is the final stage.
     * @return void
     */
    private function add_stages(\stdClass $qpractice, array $stages): void {
        global $DB;
        $DB->set_field('qpractice', 'pathmode', 1, ['id' => $qpractice->id]);
        $qpractice->pathmode = 1;
        foreach (array_values($stages) as $sortorder => [$target, $onachieve]) {
            $DB->insert_record('qpractice_category_path', [
                'qpracticeid' => $qpractice->id,
                'categoryid' => 100 + $sortorder,
                'sortorder' => $sortorder,
                'targetpercent' => $target,
                'minquestions' => 0,
                'onachieve' => $onachieve,
            ]);
        }
    }

    /**
     * Return a student's grade in the gradebook.
     *
     * @param \stdClass $qpractice
     * @param int $userid
     * @return float|null
     */
    private function gradebook_grade(\stdClass $qpractice, int $userid): ?float {
        $grades = grade_get_grades($this->course->id, 'mod', 'qpractice', $qpractice->id, $userid);
        $grade = $grades->items[0]->grades[$userid]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    public function test_highest_average_latest(): void {
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademinquestions' => 0]);
        $userid = $this->student->id;
        $this->add_session($qpractice, $userid, 3, 4, 4);   // 75%.
        $this->add_session($qpractice, $userid, 0, 0, 0);   // No marks: never counts.
        $this->add_session($qpractice, $userid, 4, 16, 16); // 25%.
        $this->add_session($qpractice, $userid, 1, 2, 2, 'inprogress'); // 50%, still counts.

        $qpractice->grademethod = QPRACTICE_GRADE_HIGHEST;
        $this->assertEqualsWithDelta(0.75, grade_calculator::get_fraction($qpractice, $userid), 0.0001);

        // Weighted by marks: 8 / 22, not the mean of 75%, 25% and 50%.
        $qpractice->grademethod = QPRACTICE_GRADE_AVERAGE;
        $this->assertEqualsWithDelta(8 / 22, grade_calculator::get_fraction($qpractice, $userid), 0.0001);

        $qpractice->grademethod = QPRACTICE_GRADE_LATEST;
        $this->assertEqualsWithDelta(0.5, grade_calculator::get_fraction($qpractice, $userid), 0.0001);
    }

    public function test_get_fractions_groups_by_user(): void {
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademinquestions' => 0]);
        $this->add_session($qpractice, $this->student->id, 1, 4, 4);
        $this->add_session($qpractice, $other->id, 3, 4, 4);
        $this->add_session($qpractice, $other->id, 1, 4, 4);

        $qpractice->grademethod = QPRACTICE_GRADE_LATEST;
        $fractions = grade_calculator::get_fractions($qpractice);
        $this->assertCount(2, $fractions);
        $this->assertEqualsWithDelta(0.25, $fractions[$this->student->id], 0.0001);
        $this->assertEqualsWithDelta(0.25, $fractions[$other->id], 0.0001);
    }

    public function test_min_questions(): void {
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademinquestions' => 5]);
        $userid = $this->student->id;
        $this->add_session($qpractice, $userid, 1, 1, 1);  // 100% but too short.
        $this->add_session($qpractice, $userid, 3, 6, 6);  // 50%.

        $this->assertEqualsWithDelta(0.5, grade_calculator::get_fraction($qpractice, $userid), 0.0001);

        // Latest ignores a short session too.
        $qpractice->grademethod = QPRACTICE_GRADE_LATEST;
        $this->add_session($qpractice, $userid, 0, 1, 1);
        $this->assertEqualsWithDelta(0.5, grade_calculator::get_fraction($qpractice, $userid), 0.0001);

        $qpractice->grademethod = QPRACTICE_GRADE_HIGHEST;
        $qpractice->grademinquestions = 0;
        $this->assertEqualsWithDelta(1.0, grade_calculator::get_fraction($qpractice, $userid), 0.0001);
    }

    public function test_no_sessions_gives_null(): void {
        $qpractice = $this->create_qpractice(['grade' => 10]);
        $this->assertNull(grade_calculator::get_fraction($qpractice, $this->student->id));
        $this->assertSame([], grade_calculator::get_fractions($qpractice));

        qpractice_update_grades($qpractice, $this->student->id);
        $this->assertNull($this->gradebook_grade($qpractice, $this->student->id));
    }

    public function test_default_min_questions_free_choice(): void {
        $small = $this->create_category(3);
        $_POST['categories'] = [$small->id => 1];
        $qpractice = $this->create_qpractice(['grade' => 10]);
        $this->assertEquals(3, $qpractice->grademinquestions);

        $big = $this->create_category(12);
        $_POST['categories'] = [$small->id => 1, $big->id => 1];
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademinquestions' => '']);
        $this->assertEquals(10, $qpractice->grademinquestions);

        // A value given is kept, even above the questions available.
        $_POST['categories'] = [$small->id => 1];
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademinquestions' => '7']);
        $this->assertEquals(7, $qpractice->grademinquestions);
    }

    public function test_default_min_questions_path_mode(): void {
        $a = $this->create_category(2);
        $b = $this->create_category(4);
        $qpractice = $this->create_qpractice([
            'grade' => 10,
            'pathmode' => 1,
            'pathstagecategory' => [$a->id, $b->id],
            'pathstagetarget' => [50, ''],
            'pathstageonachieve' => ['nextstage', 'nextstage'],
        ]);
        $this->assertEquals(6, $qpractice->grademinquestions);
    }

    public function test_path_progress(): void {
        global $DB;
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademethod' => QPRACTICE_GRADE_PATH]);
        $this->add_stages($qpractice, [[50, 'nextstage'], [50, 'nextstage'], [50, 'nextstage'], [null, 'nextstage']]);
        $userid = $this->student->id;

        // Not started.
        $this->assertNull(grade_calculator::get_fraction($qpractice, $userid));

        // Started, nothing completed.
        qpractice_get_or_create_path_progress($qpractice->id, $userid);
        $this->assertEqualsWithDelta(0.0, grade_calculator::get_fraction($qpractice, $userid), 0.0001);

        // One stage completed.
        qpractice_record_path_answer($qpractice->id, $userid, 1, 1);
        $this->assertEqualsWithDelta(0.25, grade_calculator::get_fraction($qpractice, $userid), 0.0001);

        // Final stage reached: it counts as done.
        qpractice_record_path_answer($qpractice->id, $userid, 1, 1);
        qpractice_record_path_answer($qpractice->id, $userid, 1, 1);
        $this->assertEquals(3, $DB->count_records('qpractice_path_history', ['userid' => $userid]));
        $this->assertEqualsWithDelta(1.0, grade_calculator::get_fraction($qpractice, $userid), 0.0001);
    }

    public function test_path_progress_goto_loop_counts_once(): void {
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademethod' => QPRACTICE_GRADE_PATH]);
        // Stage 2 sends the student back to stage 1.
        $this->add_stages($qpractice, [[50, 'nextstage'], [50, 'gotocategory'], [null, 'nextstage']]);
        global $DB;
        $DB->set_field('qpractice_category_path', 'gotocategoryid', 100, ['qpracticeid' => $qpractice->id, 'sortorder' => 1]);
        $userid = $this->student->id;

        // Round the loop twice: stages 1 and 2 are each completed twice.
        for ($i = 0; $i < 4; $i++) {
            qpractice_record_path_answer($qpractice->id, $userid, 1, 1);
        }
        $this->assertEquals(4, $DB->count_records('qpractice_path_history', ['userid' => $userid]));
        $this->assertEqualsWithDelta(2 / 3, grade_calculator::get_fraction($qpractice, $userid), 0.0001);
    }

    public function test_path_progress_stay_stage(): void {
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademethod' => QPRACTICE_GRADE_PATH]);
        $this->add_stages($qpractice, [[50, 'nextstage'], [null, 'stay'], [null, 'nextstage']]);
        $userid = $this->student->id;

        // Stage 1 completed; stage 2 never advances, however well the student does.
        for ($i = 0; $i < 5; $i++) {
            qpractice_record_path_answer($qpractice->id, $userid, 1, 1);
        }
        $this->assertEqualsWithDelta(1 / 3, grade_calculator::get_fraction($qpractice, $userid), 0.0001);
    }

    public function test_path_progress_needs_path_mode(): void {
        global $DB;
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademethod' => QPRACTICE_GRADE_PATH]);
        $this->add_stages($qpractice, [[50, 'nextstage'], [null, 'nextstage']]);
        qpractice_record_path_answer($qpractice->id, $this->student->id, 1, 1);

        $qpractice->pathmode = 0;
        $this->assertNull(grade_calculator::get_fraction($qpractice, $this->student->id));
    }

    public function test_update_grades_writes_gradebook(): void {
        $qpractice = $this->create_qpractice(['grade' => 20, 'grademinquestions' => 0]);
        $this->add_session($qpractice, $this->student->id, 3, 4, 4);

        qpractice_update_grades($qpractice, $this->student->id);
        $this->assertEqualsWithDelta(15.0, $this->gradebook_grade($qpractice, $this->student->id), 0.0001);

        $item = \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'qpractice', 'iteminstance' => $qpractice->id]);
        $this->assertEquals(20, $item->grademax);
        $this->assertEquals(0, $item->grademin);
        $this->assertEquals(GRADE_TYPE_VALUE, $item->gradetype);
    }

    public function test_deleting_session_recalculates(): void {
        global $DB;
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademinquestions' => 0]);
        $best = $this->add_session($qpractice, $this->student->id, 4, 4, 4);
        $other = $this->add_session($qpractice, $this->student->id, 1, 4, 4);
        $context = \context_module::instance($qpractice->cmid);
        foreach ([$best, $other] as $sessionid) {
            $quba = \question_engine::make_questions_usage_by_activity('mod_qpractice', $context);
            $quba->set_preferred_behaviour('interactive');
            \question_engine::save_questions_usage_by_activity($quba);
            $DB->set_field('qpractice_session', 'questionusageid', $quba->get_id(), ['id' => $sessionid]);
        }
        qpractice_update_grades($qpractice, $this->student->id);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($qpractice, $this->student->id), 0.0001);

        qpractice_delete_attempt($best);
        $this->assertEqualsWithDelta(2.5, $this->gradebook_grade($qpractice, $this->student->id), 0.0001);

        qpractice_delete_attempt($other);
        $this->assertNull($this->gradebook_grade($qpractice, $this->student->id));
    }

    public function test_update_instance_regrades_everyone(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $qpractice = $this->create_qpractice(['grade' => 10, 'grademinquestions' => 0]);
        $this->add_session($qpractice, $this->student->id, 4, 4, 4);
        $this->add_session($qpractice, $this->student->id, 0, 4, 4);
        $this->add_session($qpractice, $other->id, 1, 1, 1);
        qpractice_update_grades($qpractice);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($qpractice, $this->student->id), 0.0001);
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($qpractice, $other->id), 0.0001);

        // Average, out of 20, and a minimum that the other student's session does not meet.
        $data = (object) [
            'instance' => $qpractice->id,
            'coursemodule' => $qpractice->cmid,
            'course' => $this->course->id,
            'name' => $qpractice->name,
            'behaviour' => ['interactive' => 1],
            'categories' => [],
            'pathmode' => 0,
            'grade' => 20,
            'grademethod' => QPRACTICE_GRADE_AVERAGE,
            'grademinquestions' => '2',
        ];
        qpractice_update_instance($data, null);

        $this->assertEquals(QPRACTICE_GRADE_AVERAGE, $DB->get_field('qpractice', 'grademethod', ['id' => $qpractice->id]));
        $this->assertEqualsWithDelta(10.0, $this->gradebook_grade($qpractice, $this->student->id), 0.0001);
        $this->assertNull($this->gradebook_grade($qpractice, $other->id));
    }

    public function test_no_grade_creates_no_grade_item(): void {
        $qpractice = $this->create_qpractice();
        $this->assertEquals(0, $qpractice->grade);
        $this->add_session($qpractice, $this->student->id, 1, 1, 1);
        qpractice_update_grades($qpractice, $this->student->id);

        $this->assertFalse(\grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'qpractice',
            'iteminstance' => $qpractice->id]));
    }

    public function test_delete_instance_deletes_grade_item(): void {
        $qpractice = $this->create_qpractice(['grade' => 10]);
        $this->assertNotFalse(\grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'qpractice',
            'iteminstance' => $qpractice->id]));

        qpractice_delete_instance($qpractice->id);
        $this->assertFalse(\grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'qpractice',
            'iteminstance' => $qpractice->id]));
    }
}
