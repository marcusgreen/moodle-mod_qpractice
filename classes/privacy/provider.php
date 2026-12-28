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

namespace mod_qpractice\privacy;

use context;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper; // For export helpers.
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy API provider for mod_qpractice.
 *
 * Describes, exports and deletes user data stored by the qpractice activity
 * (e.g. per-user practice sessions and categories selected).
 *
 * @package     mod_qpractice
 * @copyright   2025
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Return metadata about this plugin's stored user data.
     *
     * @param collection $items
     * @return collection
     */
    public static function get_metadata(collection $items): collection {
        // Session table stores per-user practice attempts/sessions.
        $items->add_database_table('qpractice_session', [
            'qpracticeid' => 'privacy:metadata:qpractice_session:qpracticeid',
            'userid' => 'privacy:metadata:qpractice_session:userid',
            'practicedate' => 'privacy:metadata:qpractice_session:practicedate',
            'totalnoofquestions' => 'privacy:metadata:qpractice_session:totalnoofquestions',
            'marksobtained' => 'privacy:metadata:qpractice_session:marksobtained',
            'totalmarks' => 'privacy:metadata:qpractice_session:totalmarks',
            'questionsanswered' => 'privacy:metadata:qpractice_session:questionsanswered',
        ], 'privacy:metadata:qpractice_session');

        // The question categories chosen for each session.
        $items->add_database_table('qpractice_session_cats', [
            'session' => 'privacy:metadata:qpractice_session_cats:session',
            'category' => 'privacy:metadata:qpractice_session_cats:category',
        ], 'privacy:metadata:qpractice_session_cats');

        // The answers given in each session are stored by the question engine.
        $items->add_subsystem_link('core_question', [], 'privacy:metadata:core_question');

        // Path mode: tracks which stage of the category path each student has reached.
        $items->add_database_table('qpractice_user_path_progress', [
            'qpracticeid' => 'privacy:metadata:qpractice_user_path_progress:qpracticeid',
            'userid' => 'privacy:metadata:qpractice_user_path_progress:userid',
            'currentsortorder' => 'privacy:metadata:qpractice_user_path_progress:currentsortorder',
            'categoryid' => 'privacy:metadata:qpractice_user_path_progress:categoryid',
            'stagecorrect' => 'privacy:metadata:qpractice_user_path_progress:stagecorrect',
            'stagetotal' => 'privacy:metadata:qpractice_user_path_progress:stagetotal',
            'stageanswered' => 'privacy:metadata:qpractice_user_path_progress:stageanswered',
            'timemodified' => 'privacy:metadata:qpractice_user_path_progress:timemodified',
        ], 'privacy:metadata:qpractice_user_path_progress');

        // Path mode: each stage of the category path a student has completed.
        $items->add_database_table('qpractice_path_history', [
            'qpracticeid' => 'privacy:metadata:qpractice_path_history:qpracticeid',
            'userid' => 'privacy:metadata:qpractice_path_history:userid',
            'categoryid' => 'privacy:metadata:qpractice_path_history:categoryid',
            'sortorder' => 'privacy:metadata:qpractice_path_history:sortorder',
            'stagecorrect' => 'privacy:metadata:qpractice_path_history:stagecorrect',
            'stagetotal' => 'privacy:metadata:qpractice_path_history:stagetotal',
            'stageanswered' => 'privacy:metadata:qpractice_path_history:stageanswered',
            'timecompleted' => 'privacy:metadata:qpractice_path_history:timecompleted',
        ], 'privacy:metadata:qpractice_path_history');

        return $items;
    }

    /**
     * Get list of contexts that contain user information for the specified user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();

        // Find all course modules where the user has sessions.
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextmodule
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {qpractice} qp ON qp.id = cm.instance
                  JOIN {qpractice_session} s ON s.qpracticeid = qp.id
                 WHERE s.userid = :userid";
        $params = [
            'contextmodule' => CONTEXT_MODULE,
            'modname' => 'qpractice',
            'userid' => $userid,
        ];

        $contextlist->add_from_sql($sql, $params);

        // Also pick up contexts where the user only has category path progress (path mode).
        $pathsql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextmodule2
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname2
                  JOIN {qpractice} qp ON qp.id = cm.instance
                  JOIN {qpractice_user_path_progress} p ON p.qpracticeid = qp.id
                 WHERE p.userid = :userid2";
        $pathparams = [
            'contextmodule2' => CONTEXT_MODULE,
            'modname2' => 'qpractice',
            'userid2' => $userid,
        ];
        $contextlist->add_from_sql($pathsql, $pathparams);

        return $contextlist;
    }

    /**
     * Export data for the approved contexts for a user.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $CFG, $DB;
        require_once($CFG->libdir . '/questionlib.php');

        if (empty($contextlist->get_contextids())) {
            return;
        }

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('qpractice', $context->instanceid);
            if (!$cm) {
                continue;
            }

            // Export all sessions for this user within this activity instance.
            $sessions = $DB->get_records('qpractice_session', [
                'qpracticeid' => $cm->instance,
                'userid' => $userid,
            ], 'practicedate ASC, id ASC');

            if ($sessions) {
                $data = [];
                foreach ($sessions as $s) {
                    $categories = $DB->get_fieldset_sql(
                        "SELECT qc.name
                           FROM {qpractice_session_cats} sc
                           JOIN {question_categories} qc ON qc.id = sc.category
                          WHERE sc.session = ?
                       ORDER BY sc.id",
                        [$s->id]
                    );
                    $data[] = (object) [
                        'categories' => array_map(
                            fn($name) => format_string($name, true, ['context' => $context]),
                            $categories
                        ),
                        'practicedate' => transform::datetime($s->practicedate),
                        'totalnoofquestions' => $s->totalnoofquestions,
                        'marksobtained' => $s->marksobtained,
                        'totalmarks' => $s->totalmarks,
                        'questionsanswered' => $s->questionsanswered,
                    ];

                    // The questions in the session and the user's answers to them.
                    \core_question\privacy\provider::export_question_usage(
                        $userid,
                        $context,
                        ['sessions', $s->id],
                        $s->questionusageid,
                        new \question_display_options(),
                        true
                    );
                }

                writer::with_context($context)
                    ->export_data(['sessions'], (object) ['sessions' => $data]);
            }

            $progress = $DB->get_record('qpractice_user_path_progress', [
                'qpracticeid' => $cm->instance,
                'userid' => $userid,
            ]);
            if ($progress) {
                writer::with_context($context)->export_data(['pathprogress'], (object) [
                    'currentsortorder' => $progress->currentsortorder,
                    'categoryid' => $progress->categoryid,
                    'stagecorrect' => $progress->stagecorrect,
                    'stagetotal' => $progress->stagetotal,
                    'stageanswered' => $progress->stageanswered,
                    'timemodified' => transform::datetime($progress->timemodified),
                ]);
            }

            $history = $DB->get_records('qpractice_path_history', [
                'qpracticeid' => $cm->instance,
                'userid' => $userid,
            ], 'timecompleted ASC, id ASC');
            if ($history) {
                $data = [];
                foreach ($history as $h) {
                    $data[] = (object) [
                        'categoryid' => $h->categoryid,
                        'sortorder' => $h->sortorder,
                        'stagecorrect' => $h->stagecorrect,
                        'stagetotal' => $h->stagetotal,
                        'stageanswered' => $h->stageanswered,
                        'timecompleted' => transform::datetime($h->timecompleted),
                    ];
                }
                writer::with_context($context)->export_data(['pathhistory'], (object) ['stages' => $data]);
            }
        }
    }

    /**
     * Delete user data for the specified contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/qpractice/lib.php');

        if (empty($contextlist->get_contextids())) {
            return;
        }

        $userid = $contextlist->get_user()->id;

        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_module) {
                continue;
            }

            $cm = get_coursemodule_from_id('qpractice', $context->instanceid);
            if (!$cm) {
                continue;
            }

            qpractice_delete_sessions('qpracticeid = ? AND userid = ?', [$cm->instance, $userid]);
            $DB->delete_records('qpractice_user_path_progress', [
                'qpracticeid' => $cm->instance,
                'userid' => $userid,
            ]);
            $DB->delete_records('qpractice_path_history', [
                'qpracticeid' => $cm->instance,
                'userid' => $userid,
            ]);
        }
    }

    /**
     * Delete all user data for all users in the specified context.
     *
     * @param context $context
     */
    public static function delete_data_for_all_users_in_context(context $context) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/qpractice/lib.php');

        if (!$context instanceof context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('qpractice', $context->instanceid);
        if (!$cm) {
            return;
        }

        qpractice_delete_sessions('qpracticeid = ?', [$cm->instance]);
        $DB->delete_records('qpractice_user_path_progress', ['qpracticeid' => $cm->instance]);
        $DB->delete_records('qpractice_path_history', ['qpracticeid' => $cm->instance]);
    }

    /**
     * Delete all user data for a set of users in a context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/qpractice/lib.php');

        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('qpractice', $context->instanceid);
        if (!$cm) {
            return;
        }

        $userids = $userlist->get_userids();
        if (empty($userids)) {
            return;
        }

        [$insql, $inparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = ['qpracticeid' => $cm->instance] + $inparams;
        qpractice_delete_sessions("qpracticeid = :qpracticeid AND userid $insql", $params);
        $DB->delete_records_select(
            'qpractice_user_path_progress',
            "qpracticeid = :qpracticeid AND userid $insql",
            $params
        );
        $DB->delete_records_select(
            'qpractice_path_history',
            "qpracticeid = :qpracticeid AND userid $insql",
            $params
        );
    }

    /**
     * Add users with data in the given context to the userlist.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();
        if (!$context instanceof context_module) {
            return;
        }

        $cm = get_coursemodule_from_id('qpractice', $context->instanceid);
        if (!$cm) {
            return;
        }

        $sql = "SELECT s.userid
                  FROM {qpractice_session} s
                 WHERE s.qpracticeid = :qpracticeid";
        $params = ['qpracticeid' => $cm->instance];

        $userlist->add_from_sql('userid', $sql, $params);

        $pathsql = "SELECT p.userid
                  FROM {qpractice_user_path_progress} p
                 WHERE p.qpracticeid = :qpracticeid";
        $userlist->add_from_sql('userid', $pathsql, $params);
    }
}
