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
 * Library of interface functions and constants for module qpractice
 *
 * All the core Moodle functions, neeeded to allow the module to work
 * integrated in Moodle should be placed here.
 * All the qpractice specific functions, needed to implement all the module
 * logic, should go to locallib.php. This will help to save some memory when
 * Moodle is performing actions across all modules.
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_qpractice\grade_calculator;

/** Grade by the best single session. */
const QPRACTICE_GRADE_HIGHEST = grade_calculator::HIGHEST;
/** Grade by all sessions, weighted by marks. */
const QPRACTICE_GRADE_AVERAGE = grade_calculator::AVERAGE;
/** Grade by the most recent session. */
const QPRACTICE_GRADE_LATEST = grade_calculator::LATEST;
/** Grade by category path progress. */
const QPRACTICE_GRADE_PATH = grade_calculator::PATH;
/** The local_confetti preset new activities throw when a path stage is passed. */
const QPRACTICE_CONFETTI_DEFAULT = 'realistic';

/**
 * Returns the information on whether the module supports a feature
 *
 * @see plugin_supports() in lib/moodlelib.php
 * @param string $feature FEATURE_xx constant for requested feature
 * @return mixed true or false if the feature is known, a purpose for FEATURE_MOD_PURPOSE, null if unknown
 */
function qpractice_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_USES_QUESTIONS:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ASSESSMENT;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_GRADE_OUTCOMES:
            return false;
        default:
            return null;
    }
}

/**
 * Saves a new instance of the qpractice into the database
 *
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will create a new instance and return the id number
 * of the new instance.
 *
 * @param stdClass $qpractice An object from the form in mod_form.php
 * @param mod_qpractice_mod_form|null $mform The form object, if available
 * @return int The id of the newly inserted qpractice record
 */
function qpractice_add_instance(stdClass $qpractice, ?mod_qpractice_mod_form $mform = null) {
    global $DB, $CFG;
    require_once($CFG->libdir . '/questionlib.php');

    $qpractice->timecreated = time();
    $behaviour = $qpractice->behaviour;
    $comma = implode(",", array_keys($behaviour));
    $qpractice->behaviour = $comma;
    $qpractice->grade = $qpractice->grade ?? 0;
    $qpractice->grademethod = $qpractice->grademethod ?? QPRACTICE_GRADE_HIGHEST;
    // Worked out once the categories are saved.
    $minquestions = $qpractice->grademinquestions ?? '';
    $qpractice->grademinquestions = 0;

    qpractice_clean_confetti($qpractice);
    $qpractice->id = $DB->insert_record('qpractice', $qpractice);
    if (!isset($qpractice->categories) || !is_array($qpractice->categories)) {
        $qpractice->categories = optional_param_array('categories', [], PARAM_INT);
    }

    upsert_categories($qpractice);
    upsert_category_path($qpractice);
    qpractice_set_min_questions($qpractice, $minquestions);

    qpractice_after_add_or_update($qpractice);
    qpractice_grade_item_update($qpractice);

    return $qpractice->id;
}

/**
 * Save grademinquestions, using the default when it was left empty.
 *
 * @param stdClass $qpractice The instance, with its categories or path stages already saved.
 * @param mixed $value The submitted value: a number of questions, or '' or null for the default.
 * @return void
 */
function qpractice_set_min_questions(stdClass $qpractice, $value): void {
    global $DB;

    if ($value === null || trim((string) $value) === '') {
        $qpractice->grademinquestions = grade_calculator::default_min_questions($qpractice);
    } else {
        $qpractice->grademinquestions = max(0, (int) $value);
        // Allowed, as more questions may be added later, but no session can count until then.
        $available = grade_calculator::count_available_questions($qpractice);
        if (
            !empty($qpractice->grade) && ($qpractice->grademethod ?? 0) != QPRACTICE_GRADE_PATH
            && $qpractice->grademinquestions > $available
        ) {
            \core\notification::warning(get_string('grademinquestionsmorethanavailable', 'qpractice', (object) [
                'min' => $qpractice->grademinquestions,
                'available' => $available,
            ]));
        }
    }
    $DB->set_field('qpractice', 'grademinquestions', $qpractice->grademinquestions, ['id' => $qpractice->id]);
}
/**
 * Whether local_confetti, which throws the confetti, is installed.
 *
 * @return bool
 */
function qpractice_confetti_available(): bool {
    return class_exists(\local_confetti\api::class);
}

/**
 * Fill in the confetti fields, emptying a preset local_confetti does not know.
 *
 * Activities saved without the form get no confetti. Without local_confetti the
 * preset cannot be checked, so the saved one is kept for when it is installed.
 *
 * @param stdClass $qpractice The instance about to be saved.
 * @return void
 */
function qpractice_clean_confetti(stdClass $qpractice): void {
    $qpractice->confetti = (string) ($qpractice->confetti ?? '');
    $qpractice->confettitext = core_text::substr(trim((string) ($qpractice->confettitext ?? '')), 0, 255);
    if (
        $qpractice->confetti !== '' && qpractice_confetti_available()
            && !\local_confetti\api::is_preset($qpractice->confetti)
    ) {
        $qpractice->confetti = '';
    }
}

/**
 * Update the linked categories available for this instance of qpractice
 *
 * @param stdClass $qpractice
 * @return void
 */
function upsert_categories(stdClass $qpractice) {
    global $DB;
    $DB->delete_records('qpractice_categories', ['qpracticeid' => $qpractice->id]);
    $recordstoinsert = [];
    foreach ($qpractice->categories as $categoryid => $checked) {
        if ($checked > 0) {
            $recordstoinsert[] = (object) [
                'qpracticeid' => $qpractice->id,
                'categoryid' => $categoryid,
            ];
        }
    }
    $DB->insert_records('qpractice_categories', $recordstoinsert);
}

/**
 * Replace the category path stages for this instance from the submitted repeat_elements
 * rows (pathstagecategory[], pathstagetarget[], pathstageonachieve[], pathstagegotocategory[]).
 *
 * Called for both create and update; when pathmode is off, any previously saved stages
 * are removed so a later switch back to path mode starts from a clean slate.
 *
 * @param stdClass $qpractice
 * @return void
 */
function upsert_category_path(stdClass $qpractice) {
    global $DB;

    $DB->delete_records('qpractice_category_path', ['qpracticeid' => $qpractice->id]);

    if (empty($qpractice->pathmode) || empty($qpractice->pathstagecategory)) {
        return;
    }

    $recordstoinsert = [];
    $sortorder = 0;
    foreach ($qpractice->pathstagecategory as $i => $categoryid) {
        $categoryid = (int) $categoryid;
        if ($categoryid <= 0) {
            continue;
        }
        $onachieve = $qpractice->pathstageonachieve[$i] ?? 'nextstage';
        // A stage that stays put never uses its target, and the form hides it.
        $target = $onachieve === 'stay' ? '' : ($qpractice->pathstagetarget[$i] ?? '');
        $minquestions = $onachieve === 'stay' ? 0 : (int) ($qpractice->pathstageminquestions[$i] ?? 0);
        $gotocategoryid = $onachieve === 'gotocategory' ? (int) ($qpractice->pathstagegotocategory[$i] ?? 0) : 0;
        $recordstoinsert[] = (object) [
            'qpracticeid' => $qpractice->id,
            'categoryid' => $categoryid,
            'sortorder' => $sortorder++,
            'targetpercent' => $target === '' ? null : (int) $target,
            'minquestions' => max(0, $minquestions),
            'onachieve' => $onachieve,
            'gotocategoryid' => $gotocategoryid ?: null,
        ];
    }

    if ($recordstoinsert) {
        $DB->insert_records('qpractice_category_path', $recordstoinsert);
        qpractice_sync_path_progress($qpractice->id);
    }
}

/**
 * Keep students on their stage after the path's stages have been changed.
 *
 * A student's stage is found by its category, so they follow it if it has moved. If it has
 * been removed they go to the stage now in its place, or the last one, and start that stage
 * with no marks.
 *
 * @param int $qpracticeid
 * @return void
 */
function qpractice_sync_path_progress(int $qpracticeid): void {
    global $DB;

    $stages = $DB->get_records('qpractice_category_path', ['qpracticeid' => $qpracticeid], 'sortorder ASC');
    if (!$stages) {
        return;
    }
    $bycategory = array_column($stages, null, 'categoryid');

    foreach ($DB->get_records('qpractice_user_path_progress', ['qpracticeid' => $qpracticeid]) as $progress) {
        $stage = $bycategory[$progress->categoryid] ?? null;
        $samestage = $stage !== null;
        if (!$stage) {
            // The first stage at or after the student's position, or failing that the last.
            foreach ($stages as $stage) {
                if ($stage->sortorder >= $progress->currentsortorder) {
                    break;
                }
            }
            // With no category recorded, the position is all there is to say it is the same stage.
            $samestage = !$progress->categoryid && $stage->sortorder == $progress->currentsortorder;
        }
        if ($stage->sortorder == $progress->currentsortorder && $stage->categoryid == $progress->categoryid) {
            continue;
        }
        $progress->currentsortorder = $stage->sortorder;
        $progress->categoryid = $stage->categoryid;
        if (!$samestage) {
            $progress->stagecorrect = 0;
            $progress->stagetotal = 0;
            $progress->stageanswered = 0;
        }
        $DB->update_record('qpractice_user_path_progress', $progress);
    }
}

/**
 * Updates an instance of the qpractice in the database
 *
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will update an existing instance with new data.
 *
 * @param stdClass $qpractice An object from the form in mod_form.php
 * @param mod_qpractice_mod_form|null $mform The form object, can be null
 * @return bool Success/Fail
 */
function qpractice_update_instance(stdClass $qpractice, ?mod_qpractice_mod_form $mform) {
    global $DB;

    $qpractice->timemodified = time();
    $qpractice->id = $qpractice->instance;
    $behaviour = $qpractice->behaviour;
    $comma = implode(",", array_keys($behaviour));
    $qpractice->behaviour = $comma;

    $old = $DB->get_record('qpractice', ['id' => $qpractice->id], '*', MUST_EXIST);
    $oldstages = qpractice_path_signature($qpractice->id);

    upsert_categories($qpractice);
    upsert_category_path($qpractice);
    if (count($qpractice->categories) > 1) {
        $qpractice->topcategory = null;
    } else {
        $category = array_flip($qpractice->categories);
        $qpractice->topcategory = array_pop($category);
    }
    qpractice_clean_confetti($qpractice);
    $minquestions = $qpractice->grademinquestions ?? '';
    unset($qpractice->grademinquestions);
    $DB->update_record('qpractice', $qpractice);
    qpractice_set_min_questions($qpractice, $minquestions);

    $cmidnumber = $qpractice->cmidnumber ?? null;
    $qpractice = $DB->get_record('qpractice', ['id' => $qpractice->id], '*', MUST_EXIST);
    $qpractice->cmidnumber = $cmidnumber;
    qpractice_grade_item_update($qpractice);

    $changed = $old->grade != $qpractice->grade
        || $old->grademethod != $qpractice->grademethod
        || $old->grademinquestions != $qpractice->grademinquestions
        || $old->pathmode != $qpractice->pathmode
        || $oldstages !== qpractice_path_signature($qpractice->id);
    if ($changed) {
        qpractice_update_grades($qpractice);
    }
    return true;
}

/**
 * Describe an instance's path stages, to tell whether an edit changed them.
 *
 * @param int $qpracticeid
 * @return string
 */
function qpractice_path_signature(int $qpracticeid): string {
    global $DB;
    $stages = $DB->get_records(
        'qpractice_category_path',
        ['qpracticeid' => $qpracticeid],
        'sortorder ASC',
        'sortorder, categoryid, targetpercent, minquestions, onachieve, gotocategoryid'
    );
    return json_encode(array_values(array_map('array_values', array_map('get_object_vars', $stages))));
}

/**
 * Removes an instance of the qpractice from the database
 *
 * Given an ID of an instance of this module,
 * this function will permanently delete the instance
 * and any data that depends on it.
 *
 * @param int $id Id of the module instance
 * @return boolean Success/Failure
 */
function qpractice_delete_instance($id) {
    global $DB;

    if (!$qpractice = $DB->get_record('qpractice', ['id' => $id])) {
        return false;
    }

    // Delete associated sessions, with the students' answers.
    qpractice_delete_sessions('qpracticeid = ?', [$qpractice->id]);

    // Delete associated categories.
    $DB->delete_records('qpractice_categories', ['qpracticeid' => $qpractice->id]);

    // Delete associated category path stages and per-user path progress and history.
    $DB->delete_records('qpractice_category_path', ['qpracticeid' => $qpractice->id]);
    $DB->delete_records('qpractice_user_path_progress', ['qpracticeid' => $qpractice->id]);
    $DB->delete_records('qpractice_path_history', ['qpracticeid' => $qpractice->id]);

    qpractice_grade_item_delete($qpractice);

    // Delete the main qpractice record.
    $DB->delete_records('qpractice', ['id' => $qpractice->id]);

    return true;
}

/**
 * Delete sessions, with their chosen categories and the students' answers to their questions.
 *
 * Grades and category path progress are not changed.
 *
 * @param string $select SQL condition on the qpractice_session table.
 * @param array $params Parameters for $select.
 * @return void
 */
function qpractice_delete_sessions(string $select, array $params): void {
    global $CFG, $DB;
    require_once($CFG->libdir . '/questionlib.php');

    $sessions = $DB->get_records_select_menu('qpractice_session', $select, $params, '', 'id, questionusageid');
    // In batches, to keep within the database's limit on query parameters.
    foreach (array_chunk($sessions, 1000, true) as $batch) {
        $sessionids = array_keys($batch);
        question_engine::delete_questions_usage_by_activities(new qubaid_list(array_values($batch)));
        $DB->delete_records_list('qpractice_session_cats', 'session', $sessionids);
        $DB->delete_records_list('qpractice_session', 'id', $sessionids);
    }
}

/**
 * This function is called at the end of qpractice_add_instance
 * to do the common processing.
 *
 * @param object $qpractice the qpractice object.
 */
function qpractice_after_add_or_update($qpractice) {
    global $DB;
    $cmid = $qpractice->coursemodule;

    // We need to use context now, so we need to make sure all needed info is already in db.
    $DB->set_field('course_modules', 'instance', $qpractice->id, ['id' => $cmid]);
    $context = context_module::instance($cmid);
    $contexts = [$context];
    question_make_default_categories($contexts);
}

/**
 * Create or update the grade item for a qpractice instance.
 *
 * Grades are points only. A grade of 0 means the activity is not graded.
 *
 * @param stdClass $qpractice The instance, with cmidnumber if available.
 * @param mixed $grades Grades for the gradebook, 'reset' to reset them, or null.
 * @return int GRADE_UPDATE_OK, GRADE_UPDATE_FAILED etc.
 */
function qpractice_grade_item_update(stdClass $qpractice, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $item = ['itemname' => clean_param($qpractice->name, PARAM_NOTAGS)];
    if (!empty($qpractice->cmidnumber)) {
        $item['idnumber'] = $qpractice->cmidnumber;
    }
    if ($qpractice->grade > 0) {
        $item['gradetype'] = GRADE_TYPE_VALUE;
        $item['grademax'] = $qpractice->grade;
        $item['grademin'] = 0;
    } else {
        $item['gradetype'] = GRADE_TYPE_NONE;
    }

    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }

    return grade_update('mod/qpractice', $qpractice->course, 'mod', 'qpractice', $qpractice->id, 0, $grades, $item);
}

/**
 * Delete the grade item for a qpractice instance.
 *
 * @param stdClass $qpractice
 * @return int GRADE_UPDATE_OK, GRADE_UPDATE_FAILED etc.
 */
function qpractice_grade_item_delete(stdClass $qpractice) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    return grade_update('mod/qpractice', $qpractice->course, 'mod', 'qpractice', $qpractice->id, 0, null, ['deleted' => 1]);
}

/**
 * Return the grades of one user or all users, as worked out from their practice.
 *
 * @param stdClass $qpractice
 * @param int $userid A user, or 0 for all users.
 * @return array [userid => stdClass with userid and rawgrade] Users with nothing to grade are left out.
 */
function qpractice_get_user_grades(stdClass $qpractice, int $userid = 0): array {
    $fractions = $userid
        ? array_filter([$userid => grade_calculator::get_fraction($qpractice, $userid)], fn($f) => $f !== null)
        : grade_calculator::get_fractions($qpractice);

    $grades = [];
    foreach ($fractions as $id => $fraction) {
        $grades[$id] = (object) ['userid' => $id, 'rawgrade' => $fraction * $qpractice->grade];
    }
    return $grades;
}

/**
 * Update the grades of one user or all users in the gradebook.
 *
 * When all users are regraded, users who had a grade but no longer have anything to
 * grade have their grade removed.
 *
 * @param stdClass $qpractice
 * @param int $userid A user, or 0 for all users.
 * @param bool $nullifnone Remove the grade of a user with nothing to grade.
 * @return void
 */
function qpractice_update_grades(stdClass $qpractice, int $userid = 0, bool $nullifnone = true): void {
    global $CFG, $DB;
    require_once($CFG->libdir . '/gradelib.php');

    if ($qpractice->grade <= 0) {
        qpractice_grade_item_update($qpractice);
        return;
    }

    $grades = qpractice_get_user_grades($qpractice, $userid);
    if ($nullifnone) {
        if ($userid) {
            $graded = [$userid];
        } else {
            $graded = $DB->get_fieldset_sql(
                "SELECT gg.userid
                   FROM {grade_grades} gg
                   JOIN {grade_items} gi ON gi.id = gg.itemid
                  WHERE gi.itemtype = 'mod' AND gi.itemmodule = 'qpractice' AND gi.iteminstance = ?
                        AND gi.itemnumber = 0 AND gg.rawgrade IS NOT NULL",
                [$qpractice->id]
            );
        }
        foreach ($graded as $id) {
            if (!isset($grades[$id])) {
                $grades[$id] = (object) ['userid' => $id, 'rawgrade' => null];
            }
        }
    }

    qpractice_grade_item_update($qpractice, $grades ?: null);
}

/**
 * Whether a scale is used by a qpractice instance. Grades are points only, so never.
 *
 * @param int $qpracticeid
 * @param int $scaleid
 * @return bool
 */
function qpractice_scale_used($qpracticeid, $scaleid) {
    return false;
}

/**
 * Whether a scale is used by any qpractice instance. Grades are points only, so never.
 *
 * @param int $scaleid
 * @return bool
 */
function qpractice_scale_used_anywhere($scaleid) {
    return false;
}

/**
 * Returns a small object with summary information about what a
 * user has done with a given particular instance of this module
 * Used for user activity reports.
 * $return->time = the time they did it
 * $return->info = a short text description
 *
 * @param int $course
 * @param int $user
 * @param int $mod
 * @param int $qpractice
 * @return stdClass|null
 */
function qpractice_user_outline(int $course, int $user, int $mod, int $qpractice) {
    $return = new stdClass();
    $return->time = 0;
    $return->info = '';
    return $return;
}

/**
 * Prints a detailed representation of what a user has done with
 * a given particular instance of this module, for user activity reports.
 *
 * @param stdClass $course the current course record
 * @param stdClass $user the record of the user we are generating report for
 * @param cm_info $mod course module info
 * @param stdClass $qpractice the module instance record
 * @return void, is supposed to echp directly
 */
function qpractice_user_complete($course, $user, $mod, $qpractice) {
}

/**
 * Given a course and a time, this module should find recent activity
 * that has occurred in qpractice activities and print it out.
 * Return true if there was output, or false is there was none.
 *
 * @return boolean
 */
/**
 * Always returns false (?)
 *
 * @param ? $course - not an int; called by block_recent_activity with $PAGE->course (see pagelib.php)
 * @param bool $viewfullnames
 * @param int $timestart
 * @return void
 */
function qpractice_print_recent_activity($course, bool $viewfullnames, int $timestart) {
    return false;  // True if anything was printed, otherwise false.
}

/**
 * Prepares the recent activity data
 *
 * This callback function is supposed to populate the passed array with
 * custom activity records. These records are then rendered into HTML via
 * qpractice_print_recent_mod_activity()
 *
 * @param array $activities sequentially indexed array of objects with the 'cmid' property
 * @param int $index the index in the $activities to use for the next record
 * @param int $timestart append activities since this time
 * @param int $courseid the id of the course we produce the report for
 * @param int $cmid course module id
 * @param int $userid check for a particular user's activity only, defaults to 0 (all users)
 * @param int $groupid check for a particular group's activity only, defaults to 0 (all groups)
 * @return void adds items into $activities and increases $index
 */
function qpractice_get_recent_mod_activity(&$activities, &$index, $timestart, $courseid, $cmid, $userid = 0, $groupid = 0) {
}

/**
 * Function to be run periodically according to the moodle cron
 * This function searches for things that need to be done, such
 * as sending out mail, toggling flags etc ...
 *
 * @return boolean
 *
 * */
function qpractice_cron() {
    return true;
}

/**
 * Returns all other caps used in the module
 *
 * @return array
 */
function qpractice_get_extra_capabilities() {
    global $CFG;
    require_once($CFG->libdir . '/questionlib.php');
    $caps = question_get_all_capabilities();
    $caps[] = 'moodle/site:accessallgroups';
    return $caps;
}

/**
 * Returns the lists of all browsable file areas within the given module context
 *
 * The file area 'intro' for the activity introduction field is added automatically
 * by file_browser::get_file_info_context_module()
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param stdClass $context
 * @return array of [(string)filearea] => (string)description
 */
function qpractice_get_file_areas($course, $cm, $context) {
    return [];
}

/**
 * File browsing support for qpractice file areas
 *
 * @package mod_qpractice
 * @category files
 *
 * @param file_browser $browser
 * @param array $areas
 * @param stdClass $course
 * @param stdClass $cm
 * @param stdClass $context
 * @param string $filearea
 * @param int $itemid
 * @param string $filepath
 * @param string $filename
 * @return file_info instance or null if not found
 */
function qpractice_get_file_info($browser, $areas, $course, $cm, $context, $filearea, $itemid, $filepath, $filename) {
    return null;
}

/**
 * Serves the files from the qpractice file areas
 *
 * @package mod_qpractice
 * @category files
 *
 * @param stdClass $course the course object
 * @param stdClass $cm the course module object
 * @param stdClass $context the qpractice's context
 * @param string $filearea the name of the file area
 * @param array $args extra arguments (itemid, path)
 * @param bool $forcedownload whether or not force download
 * @param array $options additional options affecting the file serving
 */
function qpractice_pluginfile($course, $cm, $context, $filearea, array $args, $forcedownload, array $options = []) {
    global $DB, $CFG;

    if ($context->contextlevel != CONTEXT_MODULE) {
        send_file_not_found();
    }

    require_login($course, true, $cm);

    send_file_not_found();
}

/**
 * Serves the qpractice question files.
 *
 * @param stdClass $course The course object.
 * @param context $context The context object (module or higher).
 * @param string $component The component name (e.g. 'question').
 * @param string $filearea The file area within the component.
 * @param int $qubaid The question usage by activity id.
 * @param int $slot The slot number within the usage.
 * @param array $args Remaining path arguments for the file.
 * @param bool $forcedownload Whether to force download.
 * @param array $options Additional options affecting the file serving.
 * @return void Sends the file or raises not found; does not return on success.
 */
function mod_qpractice_question_pluginfile(
    \stdClass $course,
    \context $context,
    string $component,
    string $filearea,
    int $qubaid,
    int $slot,
    array $args,
    $forcedownload,
    array $options = []
) {
    $fs = get_file_storage();
    $relativepath = implode('/', $args);
    $fullpath = "/$context->id/$component/$filearea/$relativepath";

    $file = $fs->get_file_by_hash(sha1($fullpath));
    if (!$file) {
        send_file_not_found();
    }
    if ($file->is_directory()) {
        send_file_not_found();
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Extends the global navigation tree by adding qpractice nodes if there is a relevant content
 *
 * This can be called by an AJAX request so do not rely on $PAGE as it might not be set up properly.
 *
 * @param navigation_node $navref An object representing the navigation tree node of the qpractice module instance
 * @param stdClass $course
 * @param stdClass $module
 * @param cm_info $cm
 */
function qpractice_extend_navigation(navigation_node $navref, stdClass $course, stdClass $module, cm_info $cm) {
}

/**
 * Extends the settings navigation with the qpractice settings
 *
 * This function is called when the context for the page is a qpractice module. This is not called by AJAX
 * so it is safe to rely on the $PAGE.
 *
 * @param settings_navigation $settingsnav The settings navigation object
 * @param navigation_node|null $qpracticenode The qpractice navigation node, if available
 */
function qpractice_extend_settings_navigation(settings_navigation $settingsnav, ?navigation_node $qpracticenode) {
    global $PAGE, $CFG;
    require_once($CFG->libdir . '/questionlib.php');
    question_extend_settings_navigation($qpracticenode, $PAGE->cm->context)->trim_if_empty();
}
