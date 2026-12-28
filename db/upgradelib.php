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
 * Helper functions used when upgrading mod_qpractice.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Delete this plugin's question usages, and the answers in them, that no session uses, and
 * the chosen categories of sessions that no longer exist.
 *
 * Only usages created by mod_qpractice are considered, so other activities are not affected.
 *
 * @return int Number of question usages deleted.
 */
function qpractice_upgrade_delete_orphaned_answers(): int {
    global $CFG, $DB;
    require_once($CFG->libdir . '/questionlib.php');

    $sql = "SELECT qu.id
              FROM {question_usages} qu
         LEFT JOIN {qpractice_session} s ON s.questionusageid = qu.id
             WHERE qu.component = :component AND s.id IS NULL AND qu.id > :lastid
          ORDER BY qu.id";
    $deleted = 0;
    $lastid = 0;
    // In batches, going up by id, so that this always ends.
    while (
        $ids = array_keys($DB->get_records_sql($sql, ['component' => 'mod_qpractice', 'lastid' => $lastid], 0, 1000))
    ) {
        upgrade_set_timeout();
        question_engine::delete_questions_usage_by_activities(new qubaid_list($ids));
        // On MySQL the question engine leaves usages that have no questions.
        $DB->delete_records_list('question_usages', 'id', $ids);
        $deleted += count($ids);
        $lastid = end($ids);
    }

    $DB->delete_records_select(
        'qpractice_session_cats',
        'session IS NULL OR session NOT IN (SELECT id FROM {qpractice_session})'
    );
    return $deleted;
}
