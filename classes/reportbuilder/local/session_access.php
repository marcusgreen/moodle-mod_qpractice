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

namespace mod_qpractice\reportbuilder\local;

use core_reportbuilder\local\helpers\database;

/**
 * Limits a system report to the practice sessions the current user may see.
 *
 * Users with mod/qpractice:viewallreports see every session in an activity. Users with
 * only mod/qpractice:viewmyreport see their own. Used by reports created in the context
 * of a qpractice activity or, to cover all its activities, a course.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait session_access {
    /**
     * Whether the current user may open the report. The sessions listed are limited separately.
     *
     * @return bool
     */
    protected function can_view(): bool {
        $context = $this->get_context();
        if ($context instanceof \context_module) {
            if (!get_coursemodule_from_id('qpractice', $context->instanceid)) {
                return false;
            }
        } else if (!$context instanceof \context_course) {
            return false;
        }
        return has_any_capability(['mod/qpractice:viewallreports', 'mod/qpractice:viewmyreport'], $context);
    }

    /**
     * Add the condition limiting the report to sessions the current user may see.
     *
     * @param string $sessionsalias Alias of the qpractice_session table.
     * @return void
     */
    protected function limit_to_visible_sessions(string $sessionsalias): void {
        global $DB, $USER;

        // Instance ids where the user sees every session, and where they see only their own.
        $all = [];
        $own = [];
        foreach ($this->get_reportable_instances() as $cmid => $instanceid) {
            $context = \context_module::instance($cmid);
            if (has_capability('mod/qpractice:viewallreports', $context)) {
                $all[] = $instanceid;
            } else if (has_capability('mod/qpractice:viewmyreport', $context)) {
                $own[] = $instanceid;
            }
        }

        // With no activities to show, get_in_or_equal() gives a condition that matches nothing.
        $prefix = database::generate_param_name() . '_';
        [$allsql, $allparams] = $DB->get_in_or_equal($all, SQL_PARAMS_NAMED, $prefix, true, null);
        $prefix = database::generate_param_name() . '_';
        [$ownsql, $ownparams] = $DB->get_in_or_equal($own, SQL_PARAMS_NAMED, $prefix, true, null);
        $userparam = database::generate_param_name();

        $this->add_base_condition_sql(
            "({$sessionsalias}.qpracticeid {$allsql}
                OR ({$sessionsalias}.qpracticeid {$ownsql} AND {$sessionsalias}.userid = :{$userparam}))",
            $allparams + $ownparams + [$userparam => $USER->id]
        );
    }

    /**
     * Return the activities the report covers: the one it was opened in, or for a course
     * all those visible to the user.
     *
     * @return array [course module id => qpractice id]
     */
    private function get_reportable_instances(): array {
        $context = $this->get_context();
        if ($context instanceof \context_module) {
            $cm = get_coursemodule_from_id('qpractice', $context->instanceid);
            return $cm ? [$cm->id => $cm->instance] : [];
        }
        $instances = [];
        if ($context instanceof \context_course) {
            foreach (get_fast_modinfo($context->instanceid)->get_instances_of('qpractice') as $cm) {
                if ($cm->uservisible) {
                    $instances[$cm->id] = $cm->instance;
                }
            }
        }
        return $instances;
    }
}
