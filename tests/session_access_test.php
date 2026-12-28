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

use core_reportbuilder\exception\report_access_exception;
use core_reportbuilder\external\systemreports\retrieve;
use core_reportbuilder\manager;
use core_reportbuilder\system_report_factory;
use mod_qpractice\reportbuilder\local\systemreports\qpractice_session_categories_report;
use mod_qpractice\reportbuilder\local\systemreports\qpractice_sessions_report;

/**
 * Tests that the session reports only show sessions the user may see.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_qpractice\reportbuilder\local\session_access
 */
final class session_access_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    protected \stdClass $course;
    /** @var \stdClass[] Two activities. */
    protected array $activities;
    /** @var \stdClass[] Users: studenta, studentb and teacher. */
    protected array $users;

    /**
     * Two activities. Student A has a session in each, student B one in the first.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $bank = $generator->create_module('qbank', ['course' => $this->course->id]);
        $category = $generator->get_plugin_generator('core_question')->create_question_category([
            'contextid' => \context_module::instance($bank->cmid)->id,
        ]);
        foreach ([0, 1] as $i) {
            $this->activities[$i] = $generator->create_module('qpractice', [
                'course' => $this->course->id,
                'categories' => [$category->id => 1],
            ]);
        }
        $this->users = [
            'studenta' => $generator->create_and_enrol($this->course, 'student'),
            'studentb' => $generator->create_and_enrol($this->course, 'student'),
            'teacher' => $generator->create_and_enrol($this->course, 'editingteacher'),
        ];
        foreach ([['studenta', 0], ['studenta', 1], ['studentb', 0]] as [$user, $i]) {
            $this->add_session($this->users[$user]->id, $this->activities[$i]->id, $category->id);
        }
    }

    /**
     * Add a session with one category.
     *
     * @param int $userid
     * @param int $qpracticeid
     * @param int $categoryid
     */
    protected function add_session(int $userid, int $qpracticeid, int $categoryid): void {
        global $DB;
        $sessionid = $DB->insert_record('qpractice_session', (object) [
            'qpracticeid' => $qpracticeid,
            'userid' => $userid,
            'questionusageid' => 0,
            'typeofpractice' => 1,
            'practicedate' => time(),
        ]);
        $DB->insert_record('qpractice_session_cats', (object) ['session' => $sessionid, 'category' => $categoryid]);
    }

    /**
     * Return the number of rows a user gets from a report through the web service.
     *
     * @param string $report Report class.
     * @param \context $context
     * @param string $user Key in $this->users.
     * @return int
     */
    protected function count_rows(string $report, \context $context, string $user): int {
        $this->setUser($this->users[$user]);
        // Core keeps one report per user for a whole request, and a test is one request.
        manager::reset_caches();
        return retrieve::execute($report, ['contextid' => $context->id])['data']['totalrowcount'];
    }

    /**
     * Students get only their own sessions in an activity, and teachers get them all.
     */
    public function test_sessions_in_activity(): void {
        $context = \context_module::instance($this->activities[0]->cmid);
        $this->assertSame(1, $this->count_rows(qpractice_sessions_report::class, $context, 'studenta'));
        $this->assertSame(1, $this->count_rows(qpractice_sessions_report::class, $context, 'studentb'));
        $this->assertSame(2, $this->count_rows(qpractice_sessions_report::class, $context, 'teacher'));

        $context = \context_module::instance($this->activities[1]->cmid);
        $this->assertSame(0, $this->count_rows(qpractice_sessions_report::class, $context, 'studentb'));
    }

    /**
     * The course report covers all the course's activities, with the same limits.
     */
    public function test_sessions_in_course(): void {
        $context = \context_course::instance($this->course->id);
        $this->assertSame(2, $this->count_rows(qpractice_sessions_report::class, $context, 'studenta'));
        $this->assertSame(1, $this->count_rows(qpractice_sessions_report::class, $context, 'studentb'));
        $this->assertSame(3, $this->count_rows(qpractice_sessions_report::class, $context, 'teacher'));

        // Activities the student cannot see are left out.
        set_coursemodule_visible($this->activities[1]->cmid, 0);
        $this->assertSame(1, $this->count_rows(qpractice_sessions_report::class, $context, 'studenta'));
        $this->assertSame(3, $this->count_rows(qpractice_sessions_report::class, $context, 'teacher'));
    }

    /**
     * The categories report has the same limits.
     */
    public function test_session_categories(): void {
        $context = \context_module::instance($this->activities[1]->cmid);
        $this->assertSame(1, $this->count_rows(qpractice_session_categories_report::class, $context, 'studenta'));
        $this->assertSame(0, $this->count_rows(qpractice_session_categories_report::class, $context, 'studentb'));
        $this->assertSame(1, $this->count_rows(qpractice_session_categories_report::class, $context, 'teacher'));
    }

    /**
     * Without either report capability the report cannot be opened.
     */
    public function test_no_capability(): void {
        $context = \context_module::instance($this->activities[0]->cmid);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(report_access_exception::class);
        system_report_factory::create(qpractice_sessions_report::class, $context);
    }

    /**
     * The report cannot be opened outside a course or a qpractice activity, even by an admin.
     */
    public function test_other_context(): void {
        $this->setAdminUser();
        $this->expectException(report_access_exception::class);
        system_report_factory::create(qpractice_sessions_report::class, \context_system::instance());
    }
}
