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
require_once($CFG->dirroot . '/mod/qpractice/mod_form.php');

/**
 * Tests for which question banks the settings form shows.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_qpractice_mod_form
 */
final class bank_course_test extends \advanced_testcase {
    /** @var \stdClass[] Courses by name: home, other (same course category) and far (another one). */
    protected array $courses = [];

    /** @var int[] Question category ids by course name. */
    protected array $categoryids = [];

    /**
     * Each course has one bank with a category holding a question. The teacher teaches in
     * home and other only.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_user();
        $farcategory = $generator->create_category();
        foreach (['home' => 1, 'other' => 1, 'far' => $farcategory->id] as $name => $coursecategory) {
            $course = $generator->create_course(['fullname' => "Course $name", 'category' => $coursecategory]);
            $this->courses[$name] = $course;
            $this->categoryids[$name] = $this->create_bank($course, "Bank $name");
            if ($name !== 'far') {
                $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
            }
        }
        $this->setUser($teacher);
    }

    /**
     * Create a question bank with one category holding a question.
     *
     * @param \stdClass $course
     * @param string $name
     * @return int The question category id.
     */
    protected function create_bank(\stdClass $course, string $name): int {
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id, 'name' => $name]);
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(
            ['contextid' => \context_module::instance($qbank->cmid)->id, 'name' => "Category of $name"]
        );
        $generator->create_question('truefalse', null, ['category' => $category->id]);
        return (int) $category->id;
    }

    /**
     * Build the settings form for an activity in the home course.
     *
     * @param array $categoryids Categories saved for the activity.
     * @param array $submitted Request data.
     * @return \mod_qpractice_mod_form
     */
    protected function make_form(array $categoryids = [], array $submitted = []): \mod_qpractice_mod_form {
        global $DB, $PAGE;
        $course = $this->courses['home'];
        $activity = $this->getDataGenerator()->create_module('qpractice', [
            'course' => $course->id,
            'categories' => array_fill_keys($categoryids, 1),
        ]);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/course/modedit.php');
        $PAGE->set_course($course);
        foreach ($submitted as $name => $value) {
            $_POST[$name] = $value;
        }
        [, $cm] = get_course_and_cm_from_cmid($activity->cmid);
        $data = $DB->get_record('qpractice', ['id' => $activity->id]);
        $data->instance = $data->id;
        $data->coursemodule = $activity->cmid;
        $data->modulename = 'qpractice';
        return new \mod_qpractice_mod_form($data, 0, $cm->get_course_module_record(true), $course);
    }

    /**
     * Return the names of the courses whose category is offered on a form.
     *
     * @param \mod_qpractice_mod_form $form
     * @return array
     */
    protected function offered(\mod_qpractice_mod_form $form): array {
        $mform = $this->get_mform($form);
        return array_keys(array_filter($this->categoryids, fn($id) => $mform->elementExists("categories[$id]")));
    }

    /**
     * Return the form's inner QuickForm object.
     *
     * @param \mod_qpractice_mod_form $form
     * @return \MoodleQuickForm
     */
    protected function get_mform(\mod_qpractice_mod_form $form): \MoodleQuickForm {
        return (new \ReflectionProperty($form, '_form'))->getValue($form);
    }

    /**
     * Only the current course's banks are shown at first, and only allowed courses are listed.
     */
    public function test_current_course_by_default(): void {
        $form = $this->make_form();
        $this->assertSame(['home'], $this->offered($form));
        $html = $form->render();
        $this->assertStringContainsString('Course home (1 bank)', $html);
        $this->assertStringContainsString('Course other (1 bank)', $html);
        $this->assertStringNotContainsString('Course far', $html);
    }

    /**
     * Choosing a course shows its banks, and keeps those with ticked categories.
     */
    public function test_choose_course(): void {
        $form = $this->make_form([], ['bankcourse' => $this->courses['other']->id]);
        $this->assertSame(['other'], $this->offered($form));

        $_POST['categories'] = [$this->categoryids['home'] => 1];
        $form = $this->make_form();
        $this->assertSame(['home', 'other'], $this->offered($form));
        $this->assertStringContainsString('Bank home — Course home (1)', $form->render());
    }

    /**
     * Banks holding saved categories, or the categories of path stages, are always shown.
     */
    public function test_banks_in_use(): void {
        $this->assertSame(['home', 'other'], $this->offered($this->make_form([$this->categoryids['other']])));

        $form = $this->make_form([], ['pathstagecategory' => [$this->categoryids['other']]]);
        $this->assertSame(['home', 'other'], $this->offered($form));
    }

    /**
     * Submitting a course or category from a bank the teacher may not use does not show it.
     */
    public function test_cannot_load_other_banks(): void {
        $id = $this->categoryids['far'];
        $form = $this->make_form([], [
            'bankcourse' => $this->courses['far']->id,
            'categories' => [$id => 1],
            'pathstagecategory' => [$id],
        ]);
        $this->assertSame(['home'], $this->offered($form));
        $this->assertStringNotContainsString('Category of Bank far', $form->render());
    }

    /**
     * Saved categories in a bank the teacher may not use are kept on save, unless deleted.
     */
    public function test_hidden_categories_are_kept(): void {
        global $DB;
        $form = $this->make_form([$this->categoryids['far'], $this->categoryids['home'], 999999]);
        $this->assertStringContainsString('access to their question bank: 1.', $form->render());

        $data = (object) ['categories' => [$this->categoryids['home'] => 0]];
        $form->data_postprocessing($data);
        $this->assertEquals([$this->categoryids['home'] => 0, $this->categoryids['far'] => 1], $data->categories);

        // One in a bank the teacher can use is shown even when it has no questions, to untick.
        $DB->delete_records('question_bank_entries', ['questioncategoryid' => $this->categoryids['home']]);
        $this->assertSame(['home'], $this->offered($this->make_form([$this->categoryids['home']])));
    }

    /**
     * With no other course to choose, the drop-down is left out.
     */
    public function test_no_other_courses(): void {
        global $DB;
        $DB->set_field('course', 'category', $this->courses['far']->category, ['id' => $this->courses['other']->id]);
        rebuild_course_cache($this->courses['other']->id, true);
        $form = $this->make_form();
        $this->assertFalse($this->get_mform($form)->elementExists('bankcourse'));
        $this->assertSame(['home'], $this->offered($form));
    }
}
