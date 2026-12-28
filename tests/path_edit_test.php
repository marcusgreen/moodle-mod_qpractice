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

/**
 * Tests for students' path progress when a teacher edits the path.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::qpractice_sync_path_progress
 * @covers     \mod_qpractice\grade_calculator
 */
final class path_edit_test extends \advanced_testcase {
    /** @var \stdClass The activity. */
    protected \stdClass $qpractice;

    /**
     * An activity with stages using categories 101, 102 and 103, and student 2 on stage 2
     * with one wrong answer, having completed stage 1.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('qpractice', ['course' => $course->id]);
        $DB->set_field('qpractice', 'pathmode', 1, ['id' => $activity->id]);
        $this->qpractice = $DB->get_record('qpractice', ['id' => $activity->id]);
        $this->qpractice->grademethod = QPRACTICE_GRADE_PATH;
        $this->save_stages([101, 102, 103]);
        qpractice_record_path_answer($activity->id, 2, 1, 1);
        qpractice_record_path_answer($activity->id, 2, 0, 1);
    }

    /**
     * Save the path as the settings form does.
     *
     * @param int[] $categoryids Category of each stage, in order.
     */
    protected function save_stages(array $categoryids): void {
        $this->qpractice->pathstagecategory = $categoryids;
        $this->qpractice->pathstagetarget = array_fill(0, count($categoryids), 50);
        upsert_category_path($this->qpractice);
    }

    /**
     * Check the student's stage.
     *
     * @param int $stageno
     * @param int $categoryid
     * @param int $answered Answers counted on the stage.
     */
    protected function assert_stage(int $stageno, int $categoryid, int $answered): void {
        global $DB;
        $status = qpractice_get_path_status($this->qpractice->id, 2);
        $this->assertEquals($stageno, $status->stageno);
        $this->assertEquals($categoryid, $status->categoryid);
        $progress = $DB->get_record('qpractice_user_path_progress', ['qpracticeid' => $this->qpractice->id]);
        $this->assertEquals($categoryid, $progress->categoryid);
        $this->assertEquals($answered, $progress->stageanswered);
        $this->assertEquals($answered, $progress->stagetotal);
    }

    /**
     * Students follow their stage when it moves, keeping their score on it.
     */
    public function test_stage_moved(): void {
        $this->assert_stage(2, 102, 1);
        $this->save_stages([102, 101, 103]);
        $this->assert_stage(1, 102, 1);
        $this->save_stages([99, 101, 102, 103]);
        $this->assert_stage(3, 102, 1);
    }

    /**
     * When their stage is removed, students start the stage now in its place, or the last one.
     */
    public function test_stage_removed(): void {
        $this->save_stages([101, 103]);
        $this->assert_stage(2, 103, 0);
        $this->save_stages([101]);
        $this->assert_stage(1, 101, 0);
    }

    /**
     * Students keep their stage when path mode is turned off and on again.
     */
    public function test_path_mode_off_and_on(): void {
        $this->qpractice->pathmode = 0;
        $this->save_stages([]);
        $this->qpractice->pathmode = 1;
        $this->save_stages([103, 102, 101]);
        $this->assert_stage(2, 102, 1);
    }

    /**
     * Progress recorded without a category keeps its position and score.
     */
    public function test_progress_without_category(): void {
        global $DB;
        $DB->set_field('qpractice_user_path_progress', 'categoryid', 0, ['qpracticeid' => $this->qpractice->id]);
        qpractice_sync_path_progress($this->qpractice->id);
        $this->assert_stage(2, 102, 1);
    }

    /**
     * Grades count the stages completed, wherever they are now in the path.
     */
    public function test_grade_follows_stages(): void {
        $this->assertEqualsWithDelta(1 / 3, grade_calculator::get_fraction($this->qpractice, 2), 0.001);
        // The completed stage has moved, and a new one has taken its position.
        $this->save_stages([102, 101, 103]);
        $this->assertEqualsWithDelta(1 / 3, grade_calculator::get_fraction($this->qpractice, 2), 0.001);
        // The completed stage has been removed.
        $this->save_stages([104, 102, 103]);
        $this->assertEqualsWithDelta(0, grade_calculator::get_fraction($this->qpractice, 2), 0.001);
    }
}
