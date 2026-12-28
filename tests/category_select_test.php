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
 * Tests for the category checkboxes on the settings form.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_qpractice_mod_form
 */
final class category_select_test extends \advanced_testcase {
    /**
     * Each checkbox carries its category's id, parent, question count and plain text name.
     */
    public function test_checkboxes_describe_the_tree(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/course/modedit.php');

        $course = $this->getDataGenerator()->create_course();
        $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
        $contextid = \context_module::instance($qbank->cmid)->id;
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $add = fn(string $name, array $extra = []) => $generator->create_question_category(
            ['contextid' => $contextid, 'name' => $name] + $extra
        );
        $grammar = $add('Grammar & "usage"');
        $tenses = $add('Tenses', ['parent' => $grammar->id]);
        $past = $add('Past', ['parent' => $tenses->id]);
        $nouns = $add('Nouns', ['parent' => $grammar->id]);
        $unused = $add('Unused', ['parent' => $grammar->id]);
        foreach ([$past, $past, $nouns] as $category) {
            $generator->create_question('truefalse', null, ['category' => $category->id]);
        }

        $form = (new \ReflectionClass(\mod_qpractice_mod_form::class))->newInstanceWithoutConstructor();
        $items = (new \ReflectionMethod($form, 'build_category_items'))->invoke($form, $qbank->cmid);
        $mform = new \MoodleQuickForm('test', 'post', '');
        $form->add_categories($mform, $items);

        $expected = [
            [$grammar->id, 0, 0, 'Grammar & "usage"'],
            [$tenses->id, $grammar->id, 0, 'Tenses'],
            [$past->id, $tenses->id, 2, 'Past'],
            [$nouns->id, $grammar->id, 1, 'Nouns'],
        ];
        foreach ($expected as [$id, $parent, $count, $name]) {
            $checkbox = $mform->getElement("categories[$id]");
            $this->assertEquals($id, $checkbox->getAttribute('data-qp-category'));
            $this->assertEquals($parent, $checkbox->getAttribute('data-qp-parent'));
            $this->assertEquals($count, $checkbox->getAttribute('data-qp-count'));
            $this->assertSame($name, $checkbox->getAttribute('data-qp-name'));
        }
        // Parents also show the total including the categories inside them, at any depth.
        foreach ([[$grammar, '(0, 3 in total)'], [$tenses, '(0, 2 in total)'], [$past, '(2)']] as [$category, $text]) {
            $this->assertStringContainsString($text, $mform->getElement("categories[$category->id]")->toHtml());
        }
        $this->assertFalse($mform->elementExists("categories[$unused->id]"));
    }
}
