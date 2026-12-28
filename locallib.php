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
 * Internal library of functions for module qpractice
 *
 * All the qpractice specific functions, needed to implement the module
 * logic, should go here. Never include this file from your lib.php!
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Consider for deletion.
 * This doesn't seem to be used
 *
 * @param \context $context
 * @return void
 */
function qpractice_make_default_categories($context) {
    if (empty($context)) {
        return false;
    }

    // Create default question categories.
    $defaultcategoryobj = question_make_default_categories([$context]);

    return $defaultcategoryobj;
}

/**
 * This function returns an array of question bank categories accessible to the
 * current user in the given context.
 *
 * @param \context $context The context in which to check for question categories.
 * @param \moodleform $mform The Moodle form object (if applicable).
 * @param int|null $top The top category ID (optional).
 * @param array|null $categories An array of categories (optional).
 * @return array An array of question bank categories.
 */
function qpractice_get_question_categories(\context $context, $mform, ?int $top, ?array $categories): array {
    global $DB;
    if (empty($context)) {
        return '';
    }
    $options = [];
    /* Get all categories in course/system context (for settings form) */
    if (get_config('qpractice', 'systemcontext')) {
        $questioncats = \qbank_managecategories([context_system::instance()]);
    }
    $instanceid = optional_param('update', null, PARAM_INT);

    $contextcategories = qbank_managecategories\helper::get_categories_for_contexts($context->id, 'parent', false);

    $instancecategories = $DB->get_records_menu('qpractice_categories', ['qpracticeid' => $instanceid], '', 'id, categoryid');
    foreach ($contextcategories as $category) {
        if (in_array($category->id, $instancecategories)) {
            $category->checked = true;
        } else {
            $category->checked = false;
        }
    }

    $catarray = [];
    foreach ($contextcategories as $category) {
        $catarray[$category->id] = $category->id;
    }
    $top = 0;
    if (count($catarray) > 0) {
        $top = min($catarray);
    }

    $ct = new CatTree();

    $ct->buildtree($mform, $contextcategories, $top - 1);

    $ct->html = '<div id="fgroup_id_categories101" class="form-group row  fitem femptylabel  " data-groupname="mavg">
    ' . $ct->html;
    $ct->html .= '</div>';
    return [$contextcategories, $ct->html];
}

/**
 * Class to build a tree of question categories with checkboxes for selection.
 */
class CatTree {
    /**
     * Class to build a tree of question categories with checkboxes for selection.
     * @var string $html;
     *
     * /
    public $html;

    /**
     * Build tree of categories with checkboxes to select the ones to
     * appear for a student to select from.
     *
     * @param \MoodleQuickForm $mform The Moodle form object.
     * @param array $elements An array of category elements.
     * @param int $parentid The parent category ID.
     * @return void
     */
    public function buildtree(\MoodleQuickForm $mform, array $elements, int $parentid = 0) {
        $this->html .= "<ul>";
        foreach ($elements as $element) {
            if ($element->parent === (string) $parentid) {
                $this->html .= '<li class="category_list_item">';
                $questioncount = '<span class="question_count">(' . $element->questioncount . ')</span>';
                $id = 'categories[' . $element->id . ']_parent[' . $element->parent . ']';
                $checked = ($element->checked) ? "checked" : "";
                $this->html .= $mform->createElement(
                    'checkbox',
                    $id,
                    '',
                    $element->name,
                    [
                        'class' => 'question_category',
                        'checked' => $checked,
                        'group' => 1,
                    ]
                )->toHtml() . $questioncount;
                $children = $this->buildtree($mform, $elements, $element->id);
                if ($children) {
                    $element->children = $children;
                }
                $this->html .= "</li>";
                $element->name;
            }
        }
        $this->html .= "</ul>";
    }
}

/**
 * Create a qpractice attempt.
 *
 * @param stdClass $fromform data from form
 * @param \context $context the quiz object.
 * @return integer
 */
function qpractice_session_create(stdClass $fromform, \context $context): int {
    global $DB, $USER;
    $qpractice = new stdClass();
     /* $value = $fromform->optiontype;
     * type of practice (optiontype), is being set to 1 normal
     * as the other types (goalpercentage and time) have not been
     * implemented. it might be good to implement them in a later
     * release
     */
    $value = 1;

    if ($value == 1) {
        $qpractice->time = null;
        $qpractice->goalpercentage = null;
        $qpractice->noofquestions = null;
    }

    $quba = question_engine::make_questions_usage_by_activity('mod_qpractice', $context);

    $qpractice->timecreated = time();
    $qpractice->practicedate = time();

    $qpractice->typeofpractice = $value;
    $behaviour = $fromform->behaviour;
    $qpractice->userid = $USER->id;
    $quba->set_preferred_behaviour($behaviour);
    $qpractice->qpracticeid = $fromform->instanceid;

    /* The next block of code replaces
     * question_engine::save_questions_usage_by_activity($quba);
     * which was throwing an exception due to the array_merge
     * call that was added since qpractice was first created.
     */
    $record = new stdClass();
    $record->contextid = $quba->get_owning_context()->id;
    $record->component = $quba->get_owning_component();
    $record->preferredbehaviour = $quba->get_preferred_behaviour();
    $newid = $DB->insert_record('question_usages', $record);
    $quba->set_id_from_database($newid);

    $qpractice->questionusageid = $quba->get_id();
    $qpractice->wrongonly = !empty($fromform->wrongonly) ? 1 : 0;
    $sessionid = $DB->insert_record('qpractice_session', $qpractice);
    foreach ($fromform->categories as $categoryid => $value) {
        $DB->insert_record('qpractice_session_cats', ['category' => $categoryid, 'session' => $sessionid]);
    }
    return $sessionid;
}

 /**
  * Delete a qpractice attempt.
  *
  * @param int $sessionid
  * @return void
  */
function qpractice_delete_attempt(int $sessionid) {
    global $DB;

    if (is_numeric($sessionid)) {
        if (!$session = $DB->get_record('qpractice_session', ['id' => $sessionid])) {
            return;
        }
    }

    question_engine::delete_questions_usage_by_activity($session->questionusageid);
    $DB->delete_records('qpractice_session', ['id' => $session->id]);

    $qpractice = $DB->get_record('qpractice', ['id' => $session->qpracticeid]);
    if ($qpractice) {
        require_once(__DIR__ . '/lib.php');
        qpractice_update_grades($qpractice, (int) $session->userid);
    }
}

/**
 * Get questionid's from category and any subcategories.
 *
 * @param array $categories
 * @return array
 */
function get_available_questions_from_categories(array $categories): array {
    $excludedqtypes = null;
    $questionids = question_bank::get_finder()->get_questions_from_categories($categories, $excludedqtypes);

    return $questionids;
}

/**
 * Get another question (at runtime)
 *
 * @param array $categories
 * @param array $excludedquestions
 * @param bool $allowshuffle
 * @return \stdClass
 */
function choose_other_question(array $categories, array $excludedquestions, bool $allowshuffle = true) {
    $available = get_available_questions_from_categories($categories);
    return choose_other_question_from_ids($available, $excludedquestions, $allowshuffle);
}

/**
 * Get another question (at runtime) from a fixed pool of candidate question ids.
 *
 * @param array $available candidate question ids
 * @param array $excludedquestions
 * @param bool $allowshuffle
 * @return \stdClass
 */
function choose_other_question_from_ids(array $available, array $excludedquestions, bool $allowshuffle = true) {
    shuffle($available);

    foreach ($available as $questionid) {
        if (in_array($questionid, $excludedquestions)) {
            continue;
        }
        $question = question_bank::load_question($questionid, $allowshuffle);
        return $question;
    }

    return null;
}

/**
 * Return the ids of questions the student most recently answered incorrectly (fraction <= 0)
 * across their past sessions for a given qpractice instance. A question that was answered
 * wrong once but later answered correctly is not included, since the latest attempt wins.
 *
 * @param int $qpracticeid
 * @param int $userid
 * @return array List of question ids.
 */
function qpractice_get_incorrect_questionids(int $qpracticeid, int $userid): array {
    global $DB;

    $sessions = $DB->get_records(
        'qpractice_session',
        ['qpracticeid' => $qpracticeid, 'userid' => $userid],
        'id ASC'
    );

    $latestfraction = [];
    foreach ($sessions as $session) {
        if (empty($session->questionusageid)) {
            continue;
        }
        try {
            $quba = question_engine::load_questions_usage_by_activity($session->questionusageid);
        } catch (\Exception $e) {
            continue;
        }
        foreach ($quba->get_slots() as $slot) {
            $question = $quba->get_question($slot, false);
            if (!$question) {
                continue;
            }
            $fraction = $quba->get_question_fraction($slot);
            if ($fraction === null) {
                // Not yet attempted; leave any earlier recorded result untouched.
                continue;
            }
            $latestfraction[$question->id] = $fraction;
        }
    }

    $incorrect = [];
    foreach ($latestfraction as $questionid => $fraction) {
        if ($fraction <= 0) {
            $incorrect[] = $questionid;
        }
    }
    return $incorrect;
}

/**
 * Get behaviour for this instance
 *
 * @param stdClass $cm
 * @return array
 */
function get_options_behaviour(stdClass $cm): array {
    global $DB, $CFG;
    $behaviour = $DB->get_record('qpractice', ['id' => $cm->instance], 'behaviour');
    $comma = explode(",", $behaviour->behaviour);
    $currentbehaviour = '';
    $behaviours = question_engine::get_behaviour_options($currentbehaviour);
    $showbehaviour = [];
    foreach ($comma as $id => $values) {
        foreach ($behaviours as $key => $langstring) {
            if ($values == $key) {
                $showbehaviour[$key] = $langstring;
            }
        }
    }
    return $showbehaviour;
}
/**
 * Add one answered question to a session's totals and, in path mode, to the student's
 * progress on their current stage. If that moves them on, tell them and queue confetti.
 *
 * @param stdClass $session The qpractice_session record.
 * @param stdClass $qpractice The instance.
 * @param float $fraction Fraction of the marks obtained.
 * @param float $maxmarks Marks available for the question.
 * @return void
 */
function qpractice_count_answer(stdClass $session, stdClass $qpractice, float $fraction, float $maxmarks): void {
    global $DB;

    $obtainedmarks = $fraction * $maxmarks;
    $sql = "UPDATE {qpractice_session}
               SET marksobtained = marksobtained + ?, totalmarks = totalmarks + ?,
                   questionsanswered = questionsanswered + 1,
                   totalnoofquestionsright = totalnoofquestionsright + ?
             WHERE id = ?";
    $DB->execute($sql, [$obtainedmarks, $maxmarks, $fraction > 0 ? 1 : 0, $session->id]);

    if (empty($qpractice->pathmode)) {
        return;
    }
    if (qpractice_record_path_answer($qpractice->id, $session->userid, $obtainedmarks, $maxmarks)) {
        $status = qpractice_get_path_status($qpractice->id, $session->userid);
        $a = (object) [
            'stage' => $status->stageno,
            'total' => $status->totalstages,
            'category' => format_string($status->categoryname),
        ];
        \core\notification::add(get_string('pathtargetunlocked', 'qpractice', $a), \core\notification::SUCCESS);
        qpractice_queue_stage_confetti($session->id, $qpractice);
    }
}

/**
 * Save and count the answer to a session's current question, then start the next question.
 *
 * When no question is left the session is finished, so that the question just counted
 * cannot be counted again from the summary page.
 *
 * @param stdClass $session The qpractice_session record.
 * @param stdClass $qpractice The instance.
 * @param question_usage_by_activity $quba The session's question usage.
 * @param array|null $postdata Submitted response, or null to use the current request.
 * @return int|null Slot of the next question, or null if there are no more.
 */
function qpractice_answer_and_continue(
    stdClass $session,
    stdClass $qpractice,
    question_usage_by_activity $quba,
    ?array $postdata = null
): ?int {
    global $DB;

    $transaction = $DB->start_delegated_transaction();
    $slots = $quba->get_slots();
    $slot = end($slots);
    if ($slot) {
        // Save the response submitted with the click first, or deferred feedback loses it.
        $quba->process_all_actions(null, $postdata);
        $quba->finish_question($slot);
        qpractice_count_answer(
            $session,
            $qpractice,
            (float) $quba->get_question_fraction($slot),
            (float) $quba->get_question_max_mark($slot)
        );
    }

    $nextslot = get_next_question($session->id, $quba);
    if ($nextslot === null) {
        // Starting a question saves the usage; with none to start, save the answer here.
        question_engine::save_questions_usage_by_activity($quba);
        $DB->set_field('qpractice_session', 'status', 'finished', ['id' => $session->id]);
    }
    $transaction->allow_commit();
    return $nextslot;
}

/**
 * Add the next question to the usage and start it.
 *
 * @param int $sessionid
 * @param question_usage_by_activity $quba
 * @return int|null The new slot, or null if there are no more questions.
 */
function get_next_question(int $sessionid, question_usage_by_activity $quba): ?int {

    global $DB;

    $session = $DB->get_record('qpractice_session', ['id' => $sessionid]);
    $results = $DB->get_records_menu(
        'question_attempts',
        ['questionusageid' => $session->questionusageid],
        'id',
        'id, questionid'
    );

    $qpractice = $DB->get_record('qpractice', ['id' => $session->qpracticeid]);
    if (!empty($qpractice->pathmode)) {
        // Path mode: only offer questions from the category the student is currently on.
        $categoryid = qpractice_current_path_category($qpractice->id, $session->userid);
        $categories = $categoryid ? [$categoryid] : [];
    } else {
        $categories = $DB->get_records_menu('qpractice_session_cats', ['session' => $sessionid], '', 'id, category');
    }

    if (!empty($session->wrongonly)) {
        $incorrectids = qpractice_get_incorrect_questionids($qpractice->id, $session->userid);
        $available = array_intersect(get_available_questions_from_categories($categories), $incorrectids);
        $questionid = choose_other_question_from_ids($available, $results);
    } else {
        $questionid = choose_other_question($categories, $results);
    }

    if ($questionid == null) {
        return null;
    }

    $question = question_bank::load_question($questionid->id, false);
    $slot = $quba->add_question($question);
    $quba->start_question($slot);
    question_engine::save_questions_usage_by_activity($quba);
    $DB->set_field('qpractice_session', 'totalnoofquestions', $slot, ['id' => $sessionid]);
    return $slot;
}

/**
 * Return the ordered category path stages for a qpractice instance.
 *
 * @param int $qpracticeid
 * @return array List of stdClass rows from qpractice_category_path, ordered by sortorder.
 */
function qpractice_get_path_stages(int $qpracticeid): array {
    global $DB;
    return array_values($DB->get_records('qpractice_category_path', ['qpracticeid' => $qpracticeid], 'sortorder ASC'));
}

/**
 * Get (creating if necessary) the path progress row for a student, starting them on the
 * first stage the first time they attempt a path-mode instance.
 *
 * @param int $qpracticeid
 * @param int $userid
 * @return stdClass|null The progress row, or null if this instance has no path stages.
 */
function qpractice_get_or_create_path_progress(int $qpracticeid, int $userid): ?stdClass {
    global $DB;

    $stages = qpractice_get_path_stages($qpracticeid);
    if (!$stages) {
        return null;
    }

    $progress = $DB->get_record('qpractice_user_path_progress', ['qpracticeid' => $qpracticeid, 'userid' => $userid]);
    if ($progress) {
        return $progress;
    }

    $progress = (object) [
        'qpracticeid' => $qpracticeid,
        'userid' => $userid,
        'currentsortorder' => $stages[0]->sortorder,
        'stagecorrect' => 0,
        'stagetotal' => 0,
        'stageanswered' => 0,
        'timemodified' => time(),
    ];
    $progress->id = $DB->insert_record('qpractice_user_path_progress', $progress);
    return $progress;
}

/**
 * Return the category id of the stage a student is currently working through.
 *
 * @param int $qpracticeid
 * @param int $userid
 * @return int|null The category id, or null if this instance has no path stages.
 */
function qpractice_current_path_category(int $qpracticeid, int $userid): ?int {
    $stages = qpractice_get_path_stages($qpracticeid);
    if (!$stages) {
        return null;
    }
    $progress = qpractice_get_or_create_path_progress($qpracticeid, $userid);
    foreach ($stages as $stage) {
        if ($stage->sortorder == $progress->currentsortorder) {
            return (int) $stage->categoryid;
        }
    }
    // The student's stage no longer exists (path was edited); fall back to the first stage.
    return (int) $stages[0]->categoryid;
}

/**
 * Return the stage a student moves to on reaching a stage's target.
 *
 * That is the following stage, or for a stage set to "go to category", the stage using
 * that category, which may be earlier or later in the path.
 *
 * @param array $stages Stages as returned by qpractice_get_path_stages().
 * @param int $index Index in $stages of the stage whose target was reached.
 * @return stdClass|null The destination stage, or null if this stage never moves on.
 */
function qpractice_path_destination_stage(array $stages, int $index): ?stdClass {
    $stage = $stages[$index];
    if ($stage->targetpercent === null) {
        return null;
    }
    if ($stage->onachieve === 'nextstage') {
        return $stages[$index + 1] ?? null;
    }
    if ($stage->onachieve === 'gotocategory' && !empty($stage->gotocategoryid)) {
        foreach ($stages as $i => $s) {
            if ($i !== $index && $s->categoryid == $stage->gotocategoryid) {
                return $s;
            }
        }
    }
    return null;
}

/**
 * Describe where a student is on the category path, so it can be shown to them while
 * they practise.
 *
 * The returned object has:
 * - stageno, totalstages: the stage's position (from 1) and the number of stages.
 * - categoryid, categoryname: the stage's category (name unformatted, '' if it is gone).
 * - stagepercent: score on this stage so far, or null before any marks are recorded.
 * - targetpercent: score needed to move on, or null if the stage cannot advance (the
 *   final stage, or one set to stay).
 * - questionsneeded: answers still needed before the target can move them on.
 *
 * @param int $qpracticeid
 * @param int $userid
 * @return stdClass|null Null if this instance has no path stages.
 */
function qpractice_get_path_status(int $qpracticeid, int $userid): ?stdClass {
    global $DB;

    $stages = qpractice_get_path_stages($qpracticeid);
    if (!$stages) {
        return null;
    }
    $progress = qpractice_get_or_create_path_progress($qpracticeid, $userid);

    // Fall back to the first stage if the student's stage no longer exists, as
    // qpractice_current_path_category() does.
    $index = 0;
    foreach ($stages as $i => $s) {
        if ($s->sortorder == $progress->currentsortorder) {
            $index = $i;
            break;
        }
    }
    $stage = $stages[$index];
    $canadvance = qpractice_path_destination_stage($stages, $index) !== null;

    return (object) [
        'stageno' => $index + 1,
        'totalstages' => count($stages),
        'categoryid' => (int) $stage->categoryid,
        'categoryname' => (string) $DB->get_field('question_categories', 'name', ['id' => $stage->categoryid]),
        'stagepercent' => $progress->stagetotal > 0
            ? (int) round($progress->stagecorrect / $progress->stagetotal * 100)
            : null,
        'targetpercent' => $canadvance ? (int) $stage->targetpercent : null,
        'questionsneeded' => $canadvance ? max(0, (int) $stage->minquestions - (int) $progress->stageanswered) : 0,
    ];
}

/**
 * Record the outcome of one answered question against the student's current path stage,
 * and move them on if their running percentage now meets its target and they have
 * answered at least the stage's minimum number of questions. They move to the next
 * stage, or to the stage set by "go to category".
 *
 * @param int $qpracticeid
 * @param int $userid
 * @param float $obtainedmarks Marks obtained for the question just answered.
 * @param float $maxmarks Marks available for the question just answered.
 * Each stage completed is recorded in qpractice_path_history.
 *
 * @return bool True if the student advanced to a new stage as a result of this answer.
 */
function qpractice_record_path_answer(int $qpracticeid, int $userid, float $obtainedmarks, float $maxmarks): bool {
    global $DB;

    $stages = qpractice_get_path_stages($qpracticeid);
    if (!$stages) {
        return false;
    }
    $progress = qpractice_get_or_create_path_progress($qpracticeid, $userid);

    $stage = null;
    $stageindex = null;
    foreach ($stages as $i => $s) {
        if ($s->sortorder == $progress->currentsortorder) {
            $stage = $s;
            $stageindex = $i;
            break;
        }
    }
    if ($stage === null) {
        return false;
    }

    $progress->stagecorrect += $obtainedmarks;
    $progress->stagetotal += $maxmarks;
    $progress->stageanswered++;
    $progress->timemodified = time();

    $advanced = false;
    $nextstage = qpractice_path_destination_stage($stages, $stageindex);
    if (
        $nextstage
        && $progress->stagetotal > 0
        && $progress->stageanswered >= $stage->minquestions
        && ($progress->stagecorrect / $progress->stagetotal * 100) >= $stage->targetpercent
    ) {
        $DB->insert_record('qpractice_path_history', (object) [
            'qpracticeid' => $qpracticeid,
            'userid' => $userid,
            'categoryid' => $stage->categoryid,
            'sortorder' => $stage->sortorder,
            'stagecorrect' => $progress->stagecorrect,
            'stagetotal' => $progress->stagetotal,
            'stageanswered' => $progress->stageanswered,
            'timecompleted' => $progress->timemodified,
        ]);
        $progress->currentsortorder = $nextstage->sortorder;
        $progress->stagecorrect = 0;
        $progress->stagetotal = 0;
        $progress->stageanswered = 0;
        $advanced = true;
    }

    $DB->update_record('qpractice_user_path_progress', $progress);
    return $advanced;
}

/**
 * Return the path stages a student has completed, oldest first.
 *
 * A stage appears once for each time it was completed, so "go to category" can list
 * a stage more than once. Each row has:
 * - stageno: the stage's position (from 1) when it was completed.
 * - categoryname: the stage's category (name unformatted, '' if it is gone).
 * - percent: score on the stage when it was completed.
 * - answered: questions answered on the stage.
 * - timecompleted: when the stage was completed.
 *
 * @param int $qpracticeid
 * @param int $userid
 * @return array List of stdClass rows.
 */
function qpractice_get_path_history(int $qpracticeid, int $userid): array {
    global $DB;

    $sql = "SELECT h.id, h.sortorder, h.stagecorrect, h.stagetotal, h.stageanswered, h.timecompleted,
                   qc.name AS categoryname
              FROM {qpractice_path_history} h
         LEFT JOIN {question_categories} qc ON qc.id = h.categoryid
             WHERE h.qpracticeid = :qpracticeid AND h.userid = :userid
          ORDER BY h.timecompleted ASC, h.id ASC";
    $rows = $DB->get_records_sql($sql, ['qpracticeid' => $qpracticeid, 'userid' => $userid]);

    $history = [];
    foreach ($rows as $row) {
        $history[] = (object) [
            'stageno' => (int) $row->sortorder + 1,
            'categoryname' => (string) $row->categoryname,
            'percent' => $row->stagetotal > 0 ? (int) round($row->stagecorrect / $row->stagetotal * 100) : 0,
            'answered' => (int) $row->stageanswered,
            'timecompleted' => (int) $row->timecompleted,
        ];
    }
    return $history;
}

/**
 * Ask for confetti on the next page of this session, because the student has just passed
 * a path stage. The answer is processed on a post that then redirects, so the confetti
 * is thrown on the page the redirect leads to.
 *
 * @param int $sessionid
 * @param stdClass $qpractice The instance, with its confetti preset and text.
 * @return void
 */
function qpractice_queue_stage_confetti(int $sessionid, stdClass $qpractice): void {
    global $SESSION;
    if (($qpractice->confetti ?? '') === '') {
        return;
    }
    $SESSION->qpractice_stageconfetti[$sessionid] = [
        'preset' => $qpractice->confetti,
        'text' => $qpractice->confettitext ?? '',
    ];
}

/**
 * Throw any confetti queued for this session by qpractice_queue_stage_confetti(), once.
 *
 * local_confetti throws it. It respects reduced motion and can be turned off for a course.
 *
 * @param int $sessionid
 * @return void
 */
function qpractice_throw_queued_stage_confetti(int $sessionid): void {
    global $SESSION;
    $queued = $SESSION->qpractice_stageconfetti[$sessionid] ?? null;
    if (!$queued) {
        return;
    }
    unset($SESSION->qpractice_stageconfetti[$sessionid]);
    if (qpractice_confetti_available()) {
        \local_confetti\api::throw_confetti($queued['preset'], $queued['text']);
    }
}
