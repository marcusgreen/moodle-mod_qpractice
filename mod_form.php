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
 * Form for creating new instances and editing existing
 * @package    mod_qpractice
 * @copyright  2019 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->libdir . '/questionlib.php');
require_once(dirname(__FILE__) . '/lib.php');
require_once(dirname(__FILE__) . '/locallib.php');
use qbank_managecategories\helper;

use qbank_managecategories\question_categories;
/**
 * The main qpractice configuration form
 *
 * It uses the standard core Moodle formslib. For more info about them, please
 * visit: http://docs.moodle.org/en/Development:lib/formslib.php
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_qpractice_mod_form extends moodleform_mod {
    /** @var array HTML shown by the stage category autocomplete, keyed by category id. */
    protected static array $categoryoptionhtml = [];

    /** @var array|null The question banks the user may use, once found. */
    protected ?array $allowedbanks = null;

    /** @var array|null The category ids saved for this activity, once read. */
    protected ?array $savedcategoryids = null;

    /**
     * Create the interface elements
     *
     * @return void
     */
    public function definition() {
        global $PAGE, $CFG, $COURSE, $DB;
        $PAGE->requires->js_call_amd('mod_qpractice/qpractice', 'init');

        $mform = $this->_form;
        $updateid = optional_param('return', 0, PARAM_INT);

        // Adding the "general" fieldset, where all the common settings are showed.
        $mform->addElement('header', 'general', get_string('general', 'form'));

        // Adding the standard "name" field.
        $mform->addElement('text', 'name', get_string('qpracticename', 'qpractice'), ['size' => '64']);
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEAN);
        }
        $mform->addHelpButton('name', 'qpracticename', 'qpractice');

        $this->standard_intro_elements();

        $mform->addElement('header', 'qpracticefieldset', get_string('categories', 'qpractice'));
        $mform->setExpanded('qpracticefieldset');

        if (!empty($this->current->preferredbehaviour)) {
            $currentbehaviour = $this->current->preferredbehaviour;
        } else {
            $currentbehaviour = '';
        }
        $bankcourseid = $this->add_bank_course($mform, $COURSE);
        $banks = $this->get_categories($COURSE->id, $bankcourseid, $this->get_category_ids_in_use());

        $mform->addElement('advcheckbox', 'pathmode', get_string('pathmode', 'qpractice'));
        $mform->addHelpButton('pathmode', 'pathmode', 'qpractice');
        $mform->setDefault('pathmode', 0);

        $mform->addElement('advcheckbox', 'allowwrongonly', get_string('allowwrongonly', 'qpractice'));
        $mform->addHelpButton('allowwrongonly', 'allowwrongonly', 'qpractice');
        $mform->setDefault('allowwrongonly', 0);
        $mform->hideIf('allowwrongonly', 'pathmode', 'checked');

        $mform->addElement('advcheckbox', 'showpathhistory', get_string('showpathhistory', 'qpractice'));
        $mform->addHelpButton('showpathhistory', 'showpathhistory', 'qpractice');
        $mform->setDefault('showpathhistory', 0);
        $mform->hideIf('showpathhistory', 'pathmode', 'notchecked');

        $this->add_confetti_elements($mform);

        $this->add_path_stages($mform, $banks);

        if (count($banks) <= 1 && !$mform->elementExists('bankcourse')) {
            // Only one bank available: show its categories directly, no dropdown needed.
            $this->add_category_tools($mform);
            foreach ($banks as $bank) {
                $this->add_categories($mform, $bank->items);
            }
        } else {
            // A dropdown at the top of the display selects which bank's categories are shown.
            // Only one bank is visible at a time; selecting another hides the current one.
            // Hidden categories still remain selectable/submitted.
            $banks = array_column($banks, null, 'cmid');
            $options = [];
            foreach ($banks as $cmid => $bank) {
                // The count covers every category in the bank, at any depth.
                $total = array_sum(array_map([self::class, 'count_all_questions'], $bank->items));
                $options[$cmid] = $bank->name . ' (' . $total . ')';
            }
            $preselect = $this->get_preselected_bank($banks);

            $mform->addElement('select', 'otherbankselect', get_string('questionbank', 'qpractice'), $options);
            $mform->setDefault('otherbankselect', $preselect);
            if (optional_param('bankcourseshow', '', PARAM_RAW) !== '') {
                // Show the chosen course's bank, not the one that was being shown.
                $mform->setConstant('otherbankselect', $preselect);
            }
            $this->add_category_tools($mform);

            foreach ($banks as $cmid => $bank) {
                $divattrs = ['id' => 'qp-otherbank-' . $cmid, 'class' => 'qp-otherbank'];
                if ($cmid !== $preselect) {
                    $divattrs['hidden'] = 'hidden';
                }
                $mform->addElement('html', html_writer::start_tag('div', $divattrs));
                $this->add_categories($mform, $bank->items);
                $mform->addElement('html', html_writer::end_tag('div'));
            }
        }

        $hiddencount = count($this->get_hidden_category_ids());
        if ($hiddencount) {
            $mform->addElement('static', 'hiddencategories', '', get_string('hiddencategories', 'qpractice', $hiddencount));
            $mform->hideIf('hiddencategories', 'pathmode', 'checked');
        }

        // Free-choice category checkboxes (and the bank picker) are only relevant when
        // path mode is off; hide them (they remain submitted/harmless if left checked
        // from before path mode was turned on, since upsert only runs for the active mode).
        if (!empty($mform->elementExists('otherbankselect'))) {
            $mform->hideIf('otherbankselect', 'pathmode', 'checked');
        }
        $mform->hideIf('select_all_none', 'pathmode', 'checked');
        foreach ($this->flatten_category_ids($banks) as $categoryid) {
            $elid = "categories[$categoryid]";
            if ($mform->elementExists($elid)) {
                $mform->hideIf($elid, 'pathmode', 'checked');
            }
        }

        $mform->addElement('header', 'qpracticefieldset', get_string('behaviours', 'qpractice'));

        $behaviours = question_engine::get_behaviour_options($currentbehaviour);

        foreach ($behaviours as $key => $langstring) {
            $enabled = get_config('mod_qpractice', $key);
            if (!in_array('correctness', question_engine::get_behaviour_unused_display_options($key))) {
                $behaviour = 'behaviour[' . $key . ']';
                $mform->addElement('checkbox', $behaviour, null, $langstring);
                $mform->setDefault($behaviour, $enabled);
            }
        }
        $this->add_grading_elements($mform);

        // Add standard elements, common to all modules.
        $this->standard_coursemodule_elements();
        // Add standard buttons, common to all modules.
        $this->add_action_buttons();
    }

    /**
     * The confetti thrown when a student passes a path stage, with a preview. Only
     * offered when local_confetti, which throws it, is installed. Otherwise the
     * saved choice is kept, so it is not lost if local_confetti is installed later.
     *
     * @param MoodleQuickForm $mform The Moodle form object.
     * @return void
     */
    protected function add_confetti_elements(MoodleQuickForm $mform): void {
        if (!qpractice_confetti_available()) {
            $mform->addElement('hidden', 'confetti', '');
            $mform->setType('confetti', PARAM_ALPHANUMEXT);
            $mform->addElement('hidden', 'confettitext', '');
            $mform->setType('confettitext', PARAM_TEXT);
            return;
        }
        $api = \local_confetti\api::class;

        $options = ['' => get_string('confettinone', 'qpractice')] + $api::get_presets();
        $mform->addElement('select', 'confetti', get_string('confetti', 'qpractice'), $options);
        $mform->addHelpButton('confetti', 'confetti', 'qpractice');
        $mform->setDefault('confetti', QPRACTICE_CONFETTI_DEFAULT);
        $mform->hideIf('confetti', 'pathmode', 'notchecked');

        $mform->addElement('text', 'confettitext', get_string('confettitext', 'qpractice'), ['size' => 10]);
        $mform->setType('confettitext', PARAM_TEXT);
        $mform->addHelpButton('confettitext', 'confettitext', 'qpractice');
        $mform->hideIf('confettitext', 'confetti', 'neq', 'text');
        $mform->hideIf('confettitext', 'pathmode', 'notchecked');

        $button = $api::get_preview_button('confetti', 'confettitext', 'id_confettipreview');
        $mform->addElement('static', 'confettipreview', '', $button);
        $mform->hideIf('confettipreview', 'confetti', 'eq', '');
        $mform->hideIf('confettipreview', 'pathmode', 'notchecked');
    }

    /**
     * Add the standard grade fields, and how the grade is worked out.
     *
     * Grades are points only; a scale is rejected in validation().
     *
     * @param MoodleQuickForm $mform The Moodle form object.
     * @return void
     */
    protected function add_grading_elements(MoodleQuickForm $mform): void {
        $this->standard_grading_coursemodule_elements();
        if (!$mform->elementExists('grade')) {
            return;
        }

        $mform->addElement(
            'select',
            'grademethod',
            get_string('grademethod', 'qpractice'),
            \mod_qpractice\grade_calculator::get_methods()
        );
        $mform->addHelpButton('grademethod', 'grademethod', 'qpractice');
        $mform->setType('grademethod', PARAM_INT);
        $mform->setDefault('grademethod', QPRACTICE_GRADE_HIGHEST);
        $mform->hideIf('grademethod', 'grade[modgrade_type]', 'neq', 'point');

        // May be left empty: the default is then worked out from the questions available.
        $mform->addElement('text', 'grademinquestions', get_string('grademinquestions', 'qpractice'), ['size' => 3]);
        $mform->addHelpButton('grademinquestions', 'grademinquestions', 'qpractice');
        $mform->setType('grademinquestions', PARAM_RAW_TRIMMED);
        $mform->hideIf('grademinquestions', 'grade[modgrade_type]', 'neq', 'point');
        $mform->hideIf('grademinquestions', 'grademethod', 'eq', QPRACTICE_GRADE_PATH);
    }

    /**
     * Return the selectable question categories, grouped by question bank.
     *
     * Building a bank's category tree is slow, so only the banks of one course are returned,
     * plus any others holding the given categories. All of them must be banks the user may
     * use, whatever ids are given. Each returned bank carries its full category tree so the
     * tree can be rendered with question counts and descriptions.
     *
     * @param int $courseid The course the activity is in.
     * @param int|null $bankcourseid The course whose banks to return, by default the same one.
     * @param array $categoryids Categories whose banks are returned whichever course they are in.
     * @return array List of banks, each a stdClass with ->cmid, ->courseid, ->name and ->items
     *     (category tree). Those of the chosen course come first.
     */
    public function get_categories(int $courseid, ?int $bankcourseid = null, array $categoryids = []): array {
        $bankcourseid ??= $courseid;
        $allowed = $this->get_allowed_banks($courseid);
        if (!$allowed) {
            \core\notification::add(get_string('noquestionbanks', 'qpractice'), \core\notification::WARNING);
            return [];
        }

        $chosen = array_filter($allowed, fn($bank) => $bank->courseid == $bankcourseid);
        $inuse = array_intersect_key($allowed, $this->get_bank_cmids($categoryids));
        $banks = [];
        foreach ($chosen + $inuse as $cmid => $bank) {
            $bank->items = $this->build_category_items($cmid);
            if (empty($bank->items)) {
                continue;
            }
            if ($bank->courseid != $bankcourseid) {
                $bank->name = get_string('questionbankincourse', 'qpractice', $bank);
            }
            $banks[] = $bank;
        }
        return $banks;
    }

    /**
     * Return the question banks the user may use in this activity, without their categories.
     *
     * These are all the banks in the activity's course, then the shareable banks the user may
     * use in courses in the same course category or one above it, or on the site front page.
     *
     * @param int $courseid The course the activity is in.
     * @return array [cmid => stdClass with ->cmid, ->courseid, ->course (its name) and ->name]
     */
    protected function get_allowed_banks(int $courseid): array {
        if ($this->allowedbanks !== null) {
            return $this->allowedbanks;
        }
        $describe = fn(\cm_info $cm) => (object) [
            'cmid' => $cm->id,
            'courseid' => $cm->course,
            'course' => format_string($cm->get_course()->fullname),
            'name' => format_string($cm->name),
        ];

        $banks = [];
        foreach (get_fast_modinfo($courseid)->get_instances_of('qbank') as $cm) {
            if (!$cm->deletioninprogress) {
                $banks[$cm->id] = $describe($cm);
            }
        }
        ksort($banks);

        $allowedcats = $this->get_category_ancestry($courseid);
        $sharedbanks = \core_question\local\bank\question_bank_helper::get_activity_instances_with_shareable_questions(
            havingcap: ['moodle/question:useall'],
        );
        foreach ($sharedbanks as $bank) {
            $cm = $bank->cminfo;
            $bankcourse = $cm->get_course();
            if ($bankcourse->id == SITEID || isset($allowedcats[$bankcourse->category])) {
                $banks[$cm->id] ??= $describe($cm);
            }
        }
        $this->allowedbanks = $banks;
        return $banks;
    }

    /**
     * Return the question banks that hold the given categories.
     *
     * @param array $categoryids
     * @return array Set of course module ids, keyed by id.
     */
    protected function get_bank_cmids(array $categoryids): array {
        global $DB;
        if (!$categoryids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_unique($categoryids), SQL_PARAMS_NAMED);
        $sql = "SELECT DISTINCT ctx.instanceid, ctx.instanceid AS cmid
                  FROM {question_categories} qc
                  JOIN {context} ctx ON ctx.id = qc.contextid AND ctx.contextlevel = :level
                 WHERE qc.id $insql";
        return $DB->get_records_sql_menu($sql, $params + ['level' => CONTEXT_MODULE]);
    }

    /**
     * Return the categories the activity uses: those saved, and those chosen on the form
     * when it is being reloaded or saved.
     *
     * @return array Category ids.
     */
    protected function get_category_ids_in_use(): array {
        $stages = $this->get_path_stages();
        return array_filter(array_merge(
            $this->get_selected_category_ids(),
            array_column($stages, 'categoryid'),
            array_column($stages, 'gotocategoryid'),
            array_keys(array_filter(optional_param_array('categories', [], PARAM_INT))),
            optional_param_array('pathstagecategory', [], PARAM_INT),
            optional_param_array('pathstagegotocategory', [], PARAM_INT)
        ));
    }

    /**
     * Add the choice of course whose question banks are shown, if other courses have any.
     *
     * @param MoodleQuickForm $mform The Moodle form object.
     * @param stdClass $course The course the activity is in.
     * @return int The id of the chosen course.
     */
    protected function add_bank_course(MoodleQuickForm $mform, stdClass $course): int {
        $names = [];
        $counts = [$course->id => 0];
        foreach ($this->get_allowed_banks($course->id) as $bank) {
            $names[$bank->courseid] = $bank->course;
            $counts[$bank->courseid] = ($counts[$bank->courseid] ?? 0) + 1;
        }
        unset($names[$course->id]);
        if (!$names) {
            return $course->id;
        }
        \core_collator::asort($names);
        $names = [$course->id => format_string($course->fullname)] + $names;

        $options = [];
        foreach ($names as $id => $name) {
            $options[$id] = get_string($counts[$id] == 1 ? 'bankcourseoption' : 'bankcourseoptions', 'qpractice', (object) [
                'course' => $name,
                'count' => $counts[$id],
            ]);
        }
        $mform->addElement('select', 'bankcourse', get_string('bankcourse', 'qpractice'), $options);
        $mform->addHelpButton('bankcourse', 'bankcourse', 'qpractice');
        $mform->setDefault('bankcourse', $course->id);
        // Reloads the form with the chosen course's banks. JavaScript submits it in the
        // background, and swaps in the banks from the page that comes back.
        $mform->registerNoSubmitButton('bankcourseshow');
        $mform->addElement('submit', 'bankcourseshow', get_string('bankcourseshow', 'qpractice'), [
            'onclick' => 'skipClientValidation = true;',
            'data-skip-validation' => 1,
            'data-no-submit' => 1,
        ]);

        $chosen = optional_param('bankcourse', $course->id, PARAM_INT);
        $chosen = isset($options[$chosen]) ? $chosen : (int) $course->id;
        $attributes = ['class' => 'alert alert-info', 'role' => 'status', 'data-region' => 'qp-bankcourse-none'];
        if ($counts[$chosen]) {
            $attributes['hidden'] = 'hidden';
        }
        $mform->addElement('html', html_writer::div(get_string('bankcoursenone', 'qpractice'), '', $attributes));
        return $chosen;
    }

    /**
     * Return the saved categories that cannot be shown on the form, because the user may not
     * use their question bank. They are kept when the form is saved.
     *
     * @return array Category ids.
     */
    protected function get_hidden_category_ids(): array {
        global $DB;
        $hidden = array_filter(
            $this->get_selected_category_ids(),
            fn($id) => !$this->_form->elementExists("categories[$id]")
        );
        if (!$hidden) {
            return [];
        }
        // Leave out any that have been deleted.
        [$insql, $params] = $DB->get_in_or_equal($hidden);
        return $DB->get_fieldset_select('question_categories', 'id', "id $insql", $params);
    }

    /**
     * Keep the saved categories the form could not show.
     *
     * @param stdClass $data The submitted data, passed by reference.
     * @return void
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        foreach ($this->get_hidden_category_ids() as $id) {
            $data->categories[$id] = 1;
        }
    }

    /**
     * Build the category tree items for a question bank.
     *
     * @param int $cmid The qbank course-module id.
     * @return array The category tree items, keyed by category id, or an empty array.
     */
    protected function build_category_items(int $cmid): array {
        global $PAGE;

        $cats = new question_categories($PAGE->url, cmid: $cmid);
        return $cats->editlist->items ?? [];
    }

    /**
     * Return the given course's category id and all of its ancestor category ids.
     *
     * @param int $courseid The course id.
     * @return array Set of category ids, keyed by id, that make up the ancestry.
     */
    protected function get_category_ancestry(int $courseid): array {
        global $DB;

        $catid = (int) $DB->get_field('course', 'category', ['id' => $courseid]);
        $ancestry = [];
        if ($catid) {
            $ancestry[$catid] = $catid;
            $cat = \core_course_category::get($catid, IGNORE_MISSING);
            if ($cat) {
                foreach ($cat->get_parents() as $parentid) {
                    $ancestry[$parentid] = $parentid;
                }
            }
        }
        return $ancestry;
    }

    /**
     * Return the question category ids already selected for this instance.
     *
     * @return array List of selected category ids (empty when creating a new instance).
     */
    protected function get_selected_category_ids(): array {
        global $DB;

        if (empty($this->_instance)) {
            return [];
        }
        $this->savedcategoryids ??= $DB->get_fieldset_select(
            'qpractice_categories',
            'categoryid',
            'qpracticeid = ?',
            [$this->_instance]
        );
        return $this->savedcategoryids;
    }

    /**
     * Return the bank to show first: the first of a course just chosen, else the one already
     * being shown, else the first with a selected category.
     *
     * @param array $banks [cmid => bank], with those of the chosen course first.
     * @return int|null Course module id of the bank, or null if there are none.
     */
    protected function get_preselected_bank(array $banks): ?int {
        if (optional_param('bankcourseshow', '', PARAM_RAW) !== '') {
            return array_key_first($banks);
        }
        $shown = optional_param('otherbankselect', 0, PARAM_INT);
        if (isset($banks[$shown])) {
            return $shown;
        }
        $selectedids = $this->get_selected_category_ids();
        foreach ($banks as $cmid => $bank) {
            if ($this->bank_has_selected($bank->items, $selectedids)) {
                return $cmid;
            }
        }
        return array_key_first($banks);
    }

    /**
     * Recursively check whether a bank's category tree contains any selected category.
     *
     * @param array $items The category tree items.
     * @param array $selectedids The selected category ids.
     * @return bool True if any category (at any depth) is selected.
     */
    protected function bank_has_selected(array $items, array $selectedids): bool {
        foreach ($items as $c) {
            if (in_array($c->id, $selectedids)) {
                return true;
            }
            if (isset($c->children) && $this->bank_has_selected($c->children, $selectedids)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Flatten every category id out of the bank tree structure returned by get_categories().
     *
     * @param array $banks List of bank objects, each with ->items (category tree).
     * @return array Flat list of category ids.
     */
    protected function flatten_category_ids(array $banks): array {
        $ids = [];
        $walk = function (array $items) use (&$ids, &$walk) {
            foreach ($items as $c) {
                $ids[] = $c->id;
                if (isset($c->children)) {
                    $walk($c->children);
                }
            }
        };
        foreach ($banks as $bank) {
            $walk($bank->items);
        }
        return $ids;
    }

    /**
     * Return the HTML the stage category autocomplete shows for a category.
     *
     * @param string $value Category id.
     * @return string|false HTML, or false to use the plain label.
     */
    public static function category_option_html($value) {
        return self::$categoryoptionhtml[$value] ?? false;
    }

    /**
     * Count the questions in a category and all the categories inside it.
     *
     * @param stdClass $category A category from the tree, with its children.
     * @return int
     */
    protected static function count_all_questions(stdClass $category): int {
        return $category->questioncount + array_sum(array_map([self::class, 'count_all_questions'], $category->children ?? []));
    }

    /**
     * Describe how many questions a category has. When it has others inside it, that is its
     * own questions, then the total including those inside.
     *
     * @param stdClass $category A category from the tree, with its children.
     * @return string
     */
    protected static function category_count_text(stdClass $category): string {
        if (empty($category->children)) {
            return (string) $category->questioncount;
        }
        return get_string('categorycounttotal', 'qpractice', (object) [
            'count' => $category->questioncount,
            'total' => self::count_all_questions($category),
        ]);
    }

    /**
     * Flatten the bank tree into options for the stage category autocomplete.
     *
     * Returns plain labels ("Past (28) — QPBank › Grammar › Tenses"), used without
     * JavaScript and by screen readers, plus matching HTML that the autocomplete shows
     * instead: tree guide lines in the list, the path under the name while searching, and
     * name then muted path once selected. The path stays in the HTML (visually hidden when
     * browsing) so a search for a parent's name also finds everything under it.
     *
     * Empty categories are left out unless they have children, where they are kept (muted)
     * to show the tree's shape; validation stops them being chosen.
     *
     * @param array $banks List of bank objects, each with ->name and ->items (category tree).
     * @return array [categoryid => label, categoryid => html]
     */
    protected function flatten_categories_for_select(array $banks): array {
        $labels = [];
        $html = [];
        $emptytitle = get_string('pathstagecategoryempty', 'qpractice');
        // Each entry in $lastflags says whether an ancestor was the last of its siblings,
        // which decides if a vertical guide line continues past it.
        $walk = function (
            array $items,
            array $path,
            array $lastflags,
            bool $bankstart
        ) use (
            &$labels,
            &$html,
            &$walk,
            $emptytitle
        ) {
            $items = array_values(array_filter($items, fn($c) => $c->questioncount > 0 || !empty($c->children)));
            foreach ($items as $i => $c) {
                $islast = $i === count($items) - 1;
                $a = (object) [
                    'name' => format_string($c->name),
                    'count' => self::category_count_text($c),
                    'path' => implode(' › ', array_map('format_string', $path)),
                ];
                $depth = count($path) - 1;
                $guide = '';
                if ($depth > 0) {
                    $col = 0;
                    foreach ($lastflags as $ancestorlast) {
                        $guide .= html_writer::span(
                            '',
                            'qp-catopt-g' . ($ancestorlast ? '' : ' qp-catopt-g-pipe'),
                            ['style' => '--qp-col: ' . $col++]
                        );
                    }
                    $guide .= html_writer::span(
                        '',
                        'qp-catopt-g ' . ($islast ? 'qp-catopt-g-end' : 'qp-catopt-g-tee'),
                        ['style' => '--qp-col: ' . $col]
                    );
                    $guide = html_writer::span($guide, 'qp-catopt-guide', ['aria-hidden' => 'true']);
                }
                $classes = ['qp-catopt'];
                if ($depth === 0) {
                    $classes[] = 'qp-catopt-top';
                    if ($bankstart && $i === 0) {
                        $classes[] = 'qp-catopt-bankstart';
                    }
                }
                $attributes = [];
                if ($c->questioncount == 0) {
                    $classes[] = 'qp-catopt-empty';
                    $attributes['title'] = $emptytitle;
                }
                $labels[$c->id] = get_string('pathstagecategoryoption', 'qpractice', $a);
                $html[$c->id] = html_writer::span(
                    $guide . html_writer::span(
                        html_writer::span($a->name, 'qp-catopt-name')
                            . ' ' . html_writer::span('(' . $a->count . ')', 'qp-catopt-count')
                            . ' ' . html_writer::span($a->path, 'qp-catopt-path'),
                        'qp-catopt-text'
                    ),
                    implode(' ', $classes),
                    $attributes
                );
                if (!empty($c->children)) {
                    $childflags = $depth > 0 ? array_merge($lastflags, [$islast]) : [];
                    $walk($c->children, array_merge($path, [$c->name]), $childflags, false);
                }
            }
        };
        foreach ($banks as $bank) {
            $walk($bank->items, [$bank->name], [], true);
        }
        return [$labels, $html];
    }

    /**
     * Add the repeatable "category path" stage rows (stage heading, category, target
     * percent, on-achieve action, remove button). Hidden unless "pathmode" is checked.
     *
     * @param MoodleQuickForm $mform The Moodle form object.
     * @param array $banks List of bank objects, used to build the category dropdown.
     * @return void
     */
    protected function add_path_stages(MoodleQuickForm $mform, array $banks): void {
        global $DB;

        [$categorylabels, self::$categoryoptionhtml] = $this->flatten_categories_for_select($banks);
        // The empty option leaves a new stage with nothing chosen, instead of the first category.
        $categoryoptions = ['' => ''] + $categorylabels;
        $onachieveoptions = [
            'nextstage' => get_string('onachieve_nextstage', 'qpractice'),
            'gotocategory' => get_string('onachieve_gotocategory', 'qpractice'),
            'stay' => get_string('onachieve_stay', 'qpractice'),
        ];

        $existingstages = $this->get_path_stages();
        $repeatno = max(1, count($existingstages));

        // A saved stage's category may since have been emptied; keep it selectable, or the
        // autocomplete would silently drop it.
        foreach ($existingstages as $stage) {
            foreach ([$stage->categoryid, $stage->gotocategoryid] as $categoryid) {
                if ($categoryid && !isset($categoryoptions[$categoryid])) {
                    $name = $DB->get_field('question_categories', 'name', ['id' => $categoryid]);
                    if ($name !== false) {
                        $categoryoptions[$categoryid] = format_string($name);
                    }
                }
            }
        }

        $gotooptions = $this->get_goto_category_options($categoryoptions, $existingstages);

        // These buttons reload the form rather than saving it. repeat_elements() only marks a
        // top-level remove button this way, and ours is in a group.
        $noskip = ['onclick' => 'skipClientValidation = true;', 'data-skip-validation' => 1, 'data-no-submit' => 1];

        // Labels are placeholders here; they are numbered in relabel_path_stages() once
        // we know which stages survived any "Remove stage" clicks.
        $repeatarray = [
            $mform->createElement('static', 'pathstageheading', ''),
            $mform->createElement('autocomplete', 'pathstagecategory', '', $categoryoptions, [
                'placeholder' => get_string('pathstagecategorysearch', 'qpractice'),
                'noselectionstring' => get_string('pathstagecategorynone', 'qpractice'),
                // A closure can't be used: repeat_elements() serializes each element to copy it.
                'valuehtmlcallback' => [self::class, 'category_option_html'],
            ]),
            $mform->createElement('text', 'pathstagetarget', '', ['size' => 3]),
            $mform->createElement('text', 'pathstageminquestions', '', ['size' => 3]),
            $mform->createElement('select', 'pathstageonachieve', '', $onachieveoptions),
            $mform->createElement('select', 'pathstagegotocategory', '', $gotooptions),
            // All of a stage's buttons on one row. repeat_elements() finds the remove button
            // by name, so it still works inside the group.
            $mform->createElement('group', 'pathstageactions', '', [
                $mform->createElement(
                    'submit',
                    'pathstagemoveup',
                    get_string('pathmoveup', 'qpractice'),
                    $noskip,
                    false,
                    ['customclassoverride' => 'btn-outline-secondary']
                ),
                $mform->createElement(
                    'submit',
                    'pathstagemovedown',
                    get_string('pathmovedown', 'qpractice'),
                    $noskip,
                    false,
                    ['customclassoverride' => 'btn-outline-secondary']
                ),
                $mform->createElement(
                    'submit',
                    'pathstagedelete',
                    '',
                    $noskip,
                    false,
                    ['customclassoverride' => 'btn-outline-danger']
                ),
            ], ' ', false),
        ];
        $repeatoptions = [
            'pathstagecategory' => ['type' => PARAM_INT],
            'pathstagetarget' => ['type' => PARAM_INT],
            'pathstageminquestions' => ['type' => PARAM_INT, 'default' => 0],
            'pathstageonachieve' => ['type' => PARAM_ALPHA],
            'pathstagegotocategory' => ['type' => PARAM_INT],
        ];

        $stagecount = $this->repeat_elements(
            $repeatarray,
            $repeatno,
            $repeatoptions,
            'pathstagerepeats',
            'pathstageadd',
            1,
            get_string('pathaddstage', 'qpractice'),
            true,
            'pathstagedelete'
        );

        $this->relabel_path_stages($mform, $stagecount);
        $mform->hideIf('pathstageadd', 'pathmode', 'notchecked');
    }

    /**
     * Number the stages that are still on the form, set up the final stage, and hide
     * everything unless path mode is on.
     *
     * repeat_elements() numbers labels by repeat index, so after a stage is removed the
     * rest would read "Stage 1, Stage 3". Number them by position instead.
     *
     * The final stage has nowhere to advance to, so its target and "when target reached"
     * fields are replaced with a note. On other stages the target is hidden when the
     * stage is set to stay, as it then has no effect.
     *
     * @param MoodleQuickForm $mform The Moodle form object.
     * @param int $stagecount Number of repeats, including removed ones.
     * @return void
     */
    protected function relabel_path_stages(MoodleQuickForm $mform, int $stagecount): void {
        // Stages not removed by their "Remove stage" button.
        $indexes = array_values(array_filter(
            range(0, $stagecount - 1),
            fn($i) => $mform->elementExists("pathstageheading[$i]")
        ));
        $lastindex = end($indexes);

        foreach ($indexes as $position => $i) {
            $stageno = $position + 1;
            // Each of these fields has a lang string of the same name taking the stage number.
            $fields = [
                'pathstagecategory',
                'pathstagetarget',
                'pathstageminquestions',
                'pathstageonachieve',
                'pathstagegotocategory',
            ];

            if ($i === $lastindex) {
                $mform->removeElement("pathstagetarget[$i]");
                $mform->removeElement("pathstageminquestions[$i]");
                $mform->removeElement("pathstageonachieve[$i]");
                $mform->removeElement("pathstagegotocategory[$i]");
                $fields = ['pathstagecategory'];
                $mform->insertElementBefore(
                    $mform->createElement('static', "pathstagefinal[$i]", '', get_string('pathstagefinal', 'qpractice')),
                    "pathstageactions[$i]"
                );
                $mform->hideIf("pathstagefinal[$i]", 'pathmode', 'notchecked');
            } else {
                $mform->addHelpButton("pathstagetarget[$i]", 'pathstagetargethelp', 'qpractice');
                $mform->hideIf("pathstagetarget[$i]", "pathstageonachieve[$i]", 'eq', 'stay');
                $mform->addHelpButton("pathstageminquestions[$i]", 'pathstageminquestionshelp', 'qpractice');
                $mform->hideIf("pathstageminquestions[$i]", "pathstageonachieve[$i]", 'eq', 'stay');
                $mform->addHelpButton("pathstagegotocategory[$i]", 'pathstagegotocategoryhelp', 'qpractice');
                $mform->hideIf("pathstagegotocategory[$i]", "pathstageonachieve[$i]", 'neq', 'gotocategory');
            }

            $mform->getElement("pathstageheading[$i]")->setLabel(get_string('pathstage', 'qpractice', $stageno));
            foreach ($fields as $name) {
                $mform->getElement("{$name}[$i]")->setLabel(get_string($name, 'qpractice', $stageno));
            }
            $mform->registerNoSubmitButton("pathstagemoveup[$i]");
            $mform->registerNoSubmitButton("pathstagemovedown[$i]");
            foreach ($mform->getElement("pathstageactions[$i]")->getElements() as $button) {
                if ($button->getName() === "pathstagedelete[$i]") {
                    $button->setValue(get_string('pathremovestage', 'qpractice', $stageno));
                    continue;
                }
                $up = $button->getName() === "pathstagemoveup[$i]";
                $arialabel = get_string($up ? 'pathmoveupstage' : 'pathmovedownstage', 'qpractice', $stageno);
                $button->updateAttributes(['aria-label' => $arialabel, 'title' => $arialabel]);
                // The first stage can't move up, nor the last down.
                if (($up && $position === 0) || (!$up && $i === $lastindex)) {
                    $button->updateAttributes(['disabled' => 'disabled']);
                }
            }

            foreach (array_merge(['pathstageheading', 'pathstageactions'], $fields) as $name) {
                $mform->hideIf("{$name}[$i]", 'pathmode', 'notchecked');
            }
        }
    }

    /**
     * Return the options for "Category to go to": the categories used in the path.
     *
     * Includes the submitted stages, as a select drops a submitted value that is not one of
     * its options, and any category already chosen, so validation can report one that is no
     * longer in the path. The options follow the stages in mod_qpractice/qpractice.
     *
     * @param array $categoryoptions Every category a stage can use, [categoryid => label].
     * @param array $existingstages The saved stages.
     * @return array [categoryid => label], starting with an empty choice.
     */
    protected function get_goto_category_options(array $categoryoptions, array $existingstages): array {
        $ids = array_merge(
            array_column($existingstages, 'categoryid'),
            optional_param_array('pathstagecategory', [], PARAM_INT),
            array_column($existingstages, 'gotocategoryid'),
            optional_param_array('pathstagegotocategory', [], PARAM_INT)
        );
        $options = ['' => get_string('pathstagegotocategorychoose', 'qpractice')];
        foreach (array_filter($ids) as $id) {
            if (isset($categoryoptions[$id])) {
                $options[$id] = $categoryoptions[$id];
            }
        }
        return $options;
    }

    /**
     * Apply a "Move up" / "Move down" click once the submitted values are loaded.
     *
     * @return void
     */
    public function definition_after_data() {
        parent::definition_after_data();
        $this->move_path_stage();
    }

    /**
     * Swap a stage with its neighbour when its "Move up" or "Move down" button was pressed.
     *
     * The form layout is by position, so this swaps the submitted values rather than the
     * elements. The final stage has no target fields, so moving into or out of last place
     * swaps only the category; the targets stay with their position.
     *
     * @return void
     */
    protected function move_path_stage(): void {
        $mform = $this->_form;
        $up = optional_param_array('pathstagemoveup', [], PARAM_RAW);
        $down = optional_param_array('pathstagemovedown', [], PARAM_RAW);
        $pressed = array_key_first($up) ?? array_key_first($down);
        if ($pressed === null || !$mform->elementExists("pathstageheading[$pressed]")) {
            return;
        }

        // Stages still on the form, in order; removed ones leave gaps in the indexes.
        $indexes = array_values(array_filter(
            range(0, (int) $mform->getElement('pathstagerepeats')->getValue() - 1),
            fn($i) => $mform->elementExists("pathstageheading[$i]")
        ));
        $position = array_search($pressed, $indexes);
        $other = $indexes[$position + ($up ? -1 : 1)] ?? null;
        if ($other === null) {
            return;
        }

        $names = ['pathstagecategory', 'pathstagetarget', 'pathstageminquestions', 'pathstageonachieve', 'pathstagegotocategory'];
        foreach ($names as $name) {
            if ($mform->elementExists("{$name}[$pressed]") && $mform->elementExists("{$name}[$other]")) {
                $a = $mform->getElement("{$name}[$pressed]");
                $b = $mform->getElement("{$name}[$other]");
                $value = $a->getValue();
                $a->setValue($b->getValue());
                $b->setValue($value);
            }
        }
    }

    /**
     * Return the saved path stages for this instance, ordered by sortorder.
     *
     * @return array List of stdClass rows from qpractice_category_path (empty when creating).
     */
    protected function get_path_stages(): array {
        global $DB;

        if (empty($this->_instance)) {
            return [];
        }
        return array_values($DB->get_records('qpractice_category_path', ['qpracticeid' => $this->_instance], 'sortorder ASC'));
    }

    /**
     * Add the filter, select all and clear all tools that sit above the category checkboxes.
     *
     * @param MoodleQuickForm $mform The Moodle form object.
     * @return void
     */
    protected function add_category_tools(MoodleQuickForm $mform): void {
        global $OUTPUT;
        $mform->addElement('static', 'select_all_none', '', $OUTPUT->render_from_template('mod_qpractice/category_tools', []));
    }

    /**
     * Recursively adds category checkboxes to the form.
     *
     * Each checkbox says which category it is inside, for the selection tools in
     * mod_qpractice/qpractice.
     *
     * @param MoodleQuickForm $mform The Moodle form object to which the checkboxes will be added.
     * @param array $categories An array of category objects, each containing properties like id, name, questioncount, and children.
     * @param int $depth The current depth of the category in the tree. Defaults to 0.
     * @param int $parentid The id of the category these are inside, 0 at the top of the tree.
     * @return void This method modifies the $mform object by adding checkboxes.
     */
    public function add_categories($mform, $categories, $depth = 0, int $parentid = 0) {
        $savedids = $this->get_selected_category_ids();
        foreach ($categories as $c) {
            // Skip categories with no children and no questions, unless there is one to untick.
            if (!isset($c->children) && $c->questioncount == 0 && !in_array($c->id, $savedids)) {
                continue;
            }

            $nameattrs = ['class' => 'category_name'];
            // Show the category description (if any) as a hover tooltip.
            if (!empty($c->info)) {
                $description = content_to_text(
                    format_text($c->info, $c->infoformat ?? FORMAT_HTML, ['context' => $this->context]),
                    false
                );
                if ($description !== '') {
                    $nameattrs['title'] = $description;
                }
            }
            $labelattrs = ['class' => 'qp-category-label', 'data-depth' => $depth];
            if ($depth > 0) {
                // Indent proportionally to tree depth (scales beyond Bootstrap's capped ps-* utilities).
                $labelattrs['style'] = 'padding-left: ' . ($depth * 1.5) . 'rem;';
            }
            $label = html_writer::span(
                html_writer::span($c->name, '', $nameattrs)
                    . ' ' . html_writer::span('(' . self::category_count_text($c) . ')', 'question_count'),
                '',
                $labelattrs
            );
            $mform->addElement('advcheckbox', "categories[$c->id]", null, $label, [
                'data-qp-category' => $c->id,
                'data-qp-parent' => $parentid,
                'data-qp-count' => $c->questioncount,
                'data-qp-name' => html_entity_decode(strip_tags(format_string($c->name)), ENT_QUOTES),
            ]);
            if (isset($c->children)) {
                $depth++;
                $this->add_categories($mform, $c->children, $depth, $c->id);
                $depth--;
            }
        }
    }

    /**
     * Set the values of the behaviour checkboxes.
     * when editing an existing instance
     * @param array $toform
     * @return void
     */
    public function data_preprocessing(&$toform) {
        if (isset($toform['behaviour'])) {
            $used = explode(',', $toform['behaviour']);
            foreach (array_keys(question_engine::get_behaviour_options(null)) as $key) {
                $toform['behaviour[' . $key . ']'] = in_array($key, $used) ? 1 : 0;
            }
        }
    }
    /**
     * Load in existing data as form defaults.
     *
     * @param mixed $defaultvalues object or array of default values
     */
    public function set_data($defaultvalues) {
        global $DB;
        $mform = $this->_form;
        if (isset($defaultvalues->topcategory)) {
            $this->_form->setDefault('selectcategories', '0');
        } else {
            $this->_form->setDefault('selectcategories', '1');
        }

        $categories = $DB->get_records('qpractice_categories', ['qpracticeid' => $defaultvalues->id]);
        foreach ($categories as $c) {
            $elid = "categories[$c->categoryid]";
            // Skip saved categories that are no longer rendered (deleted, or in a
            // bank the user can no longer access) so the form does not fatal.
            if ($mform->elementExists($elid)) {
                $mform->getElement($elid)->setChecked(true);
            }
        }

        $stages = $DB->get_records('qpractice_category_path', ['qpracticeid' => $defaultvalues->id], 'sortorder ASC');
        $pathstagecategory = [];
        $pathstagetarget = [];
        $pathstageminquestions = [];
        $pathstageonachieve = [];
        $pathstagegotocategory = [];
        foreach ($stages as $stage) {
            $pathstagecategory[] = $stage->categoryid;
            $pathstagetarget[] = $stage->targetpercent;
            $pathstageminquestions[] = $stage->minquestions;
            $pathstageonachieve[] = $stage->onachieve;
            $pathstagegotocategory[] = $stage->gotocategoryid;
        }
        if ($pathstagecategory) {
            $defaultvalues->pathstagecategory = $pathstagecategory;
            $defaultvalues->pathstagetarget = $pathstagetarget;
            // The repeat_elements() default is stored under the flat "name[i]" key, which the
            // element finds before a nested array, so the saved values must use it too.
            foreach ($pathstageminquestions as $i => $value) {
                $defaultvalues->{"pathstageminquestions[$i]"} = $value;
            }
            $defaultvalues->pathstageonachieve = $pathstageonachieve;
            $defaultvalues->pathstagegotocategory = $pathstagegotocategory;
        }

        parent::set_data($defaultvalues);
    }


    /**
     * return errors if no behaviour was selected
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        if (!empty($data['pathmode'])) {
            // The browser submits nothing for a stage with no category, so add those stages back.
            for ($i = 0; $i < (int) ($data['pathstagerepeats'] ?? 0); $i++) {
                if ($this->_form->elementExists("pathstagecategory[$i]")) {
                    $data['pathstagecategory'][$i] ??= 0;
                }
            }
            if (!empty($data['pathstagecategory'])) {
                ksort($data['pathstagecategory']);
            }
            $errors += $this->validate_path_stages($data);
        } else {
            // Only inspect the category checkboxes, not the whole submission.
            $selected = array_filter($data['categories'] ?? [], function ($checked) {
                return $checked != 0;
            });

            if (!$selected && !$this->get_hidden_category_ids()) {
                // Anchor the error to the always-present tools that sit above the list.
                $errors['select_all_none'] = get_string('nocategoriesselected', 'qpractice');
            }
        }

        if (!isset($data['behaviour'])) {
            $errors['behaviour[adaptive]'] = get_string('selectonebehaviourerror', 'qpractice');
        }

        $errors += $this->validate_grading($data);

        return $errors;
    }

    /**
     * Validate the grade fields: points only, path progress only in path mode, and a
     * minimum number of questions that is empty or a whole number.
     *
     * @param array $data Submitted form data.
     * @return array Errors keyed by element name.
     */
    protected function validate_grading(array $data): array {
        $errors = [];
        $grade = $data['grade'] ?? 0;
        if ($grade < 0) {
            // The modgrade element stores a scale as its negative id.
            $errors['grade'] = get_string('gradescalenotsupported', 'qpractice');
        }
        if ($grade <= 0) {
            return $errors;
        }
        if (($data['grademethod'] ?? 0) == QPRACTICE_GRADE_PATH && empty($data['pathmode'])) {
            $errors['grademethod'] = get_string('gradepathneedspathmode', 'qpractice');
        }
        $minquestions = trim((string) ($data['grademinquestions'] ?? ''));
        if ($minquestions !== '' && !ctype_digit($minquestions)) {
            $errors['grademinquestions'] = get_string('grademinquestionsinvalid', 'qpractice');
        }
        return $errors;
    }

    /**
     * Validate the repeatable path stage rows: every stage needs a category, no
     * category may appear twice, and every non-final stage needs a target percent
     * (unless it's explicitly set to "stay" rather than advance). A stage set to
     * "go to category" must name the category of another stage.
     *
     * @param array $data Submitted form data.
     * @return array Errors keyed by element name.
     */
    protected function validate_path_stages(array $data): array {
        global $DB;

        $errors = [];
        $categories = $data['pathstagecategory'] ?? [];
        $targets = $data['pathstagetarget'] ?? [];
        $minquestions = $data['pathstageminquestions'] ?? [];
        $onachieve = $data['pathstageonachieve'] ?? [];
        $gotocategories = $data['pathstagegotocategory'] ?? [];

        $seen = [];
        $lastfilled = -1;
        foreach ($categories as $i => $categoryid) {
            if ((int) $categoryid <= 0) {
                $errors["pathstagecategory[$i]"] = get_string('pathstagecategoryrequired', 'qpractice');
                continue;
            }
            $lastfilled = $i;
            if (!$DB->record_exists('question_bank_entries', ['questioncategoryid' => $categoryid])) {
                $errors["pathstagecategory[$i]"] = get_string('pathstagecategoryempty', 'qpractice');
            }
            if (isset($seen[$categoryid])) {
                $errors["pathstagecategory[$i]"] = get_string('pathduplicatecategory', 'qpractice', $categoryid);
            }
            $seen[$categoryid] = true;
        }

        if ($lastfilled < 0) {
            // Stage 0 may have been removed, so attach the error to whichever stage is first.
            $first = array_key_first($categories);
            $errors[$first === null ? 'pathmode' : "pathstagecategory[$first]"] =
                get_string('pathstagerequired', 'qpractice');
            return $errors;
        }

        // Removed stages leave gaps in the indexes; number stages by position, as the form does.
        $stageno = 0;
        foreach ($categories as $i => $categoryid) {
            $stageno++;
            if ((int) $categoryid <= 0) {
                continue;
            }
            if ($i === $lastfilled) {
                // Final stage: no target required, it's open-ended practice.
                continue;
            }
            if (($onachieve[$i] ?? 'nextstage') === 'stay') {
                // The target field is hidden and ignored for a stage that never advances.
                continue;
            }
            $target = $targets[$i] ?? '';
            if ($target === '' || (int) $target < 1 || (int) $target > 100) {
                $errors["pathstagetarget[$i]"] = get_string('pathstagetargetrequired', 'qpractice', $stageno);
            }
            if ((int) ($minquestions[$i] ?? 0) < 0) {
                $errors["pathstageminquestions[$i]"] = get_string('pathstageminquestionsinvalid', 'qpractice', $stageno);
            }
            if (($onachieve[$i] ?? 'nextstage') === 'gotocategory') {
                $goto = (int) ($gotocategories[$i] ?? 0);
                if ($goto == $categoryid || !isset($seen[$goto])) {
                    $errors["pathstagegotocategory[$i]"] = get_string('pathstagegotocategoryinvalid', 'qpractice', $stageno);
                }
            }
        }

        return $errors;
    }
}
