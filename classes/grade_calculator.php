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

use stdClass;

/**
 * Works out the fraction (0 to 1) of the maximum grade each student has earned.
 *
 * The score methods use session marks. A session counts when it has marks available
 * and at least the activity's grademinquestions answered questions. Sessions still in
 * progress count too. Path progress uses the stages a student has completed.
 *
 * Each method is one grouped query, so regrading a whole activity does not run a
 * query per user.
 *
 * @package    mod_qpractice
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class grade_calculator {
    /** Best single session. */
    const HIGHEST = 1;
    /** All sessions, weighted by marks. */
    const AVERAGE = 2;
    /** Most recent session. */
    const LATEST = 3;
    /** Category path progress. */
    const PATH = 4;

    /**
     * Return the grading methods, for a select menu.
     *
     * @param bool $pathmode Whether to include path progress.
     * @return array [method => label]
     */
    public static function get_methods(bool $pathmode = true): array {
        $methods = [
            self::HIGHEST => get_string('gradehighest', 'qpractice'),
            self::AVERAGE => get_string('gradeaverage', 'qpractice'),
            self::LATEST => get_string('gradelatest', 'qpractice'),
        ];
        if ($pathmode) {
            $methods[self::PATH] = get_string('gradepath', 'qpractice');
        }
        return $methods;
    }

    /**
     * Return one student's fraction of the maximum grade.
     *
     * @param stdClass $qpractice The qpractice record.
     * @param int $userid
     * @return float|null Null if the student has nothing to grade.
     */
    public static function get_fraction(stdClass $qpractice, int $userid): ?float {
        return self::calculate($qpractice, $userid)[$userid] ?? null;
    }

    /**
     * Return every graded student's fraction of the maximum grade.
     *
     * @param stdClass $qpractice The qpractice record.
     * @return array [userid => fraction] Students with nothing to grade are left out.
     */
    public static function get_fractions(stdClass $qpractice): array {
        return self::calculate($qpractice, 0);
    }

    /**
     * Work out fractions for one student or, with userid 0, all students.
     *
     * @param stdClass $qpractice The qpractice record.
     * @param int $userid
     * @return array [userid => fraction]
     */
    protected static function calculate(stdClass $qpractice, int $userid): array {
        $method = (int) ($qpractice->grademethod ?? self::HIGHEST);
        if ($method === self::PATH) {
            return self::path_fractions($qpractice, $userid);
        }
        return self::session_fractions($qpractice, $method, $userid);
    }

    /**
     * Fractions from session marks, for the highest, average and latest methods.
     *
     * @param stdClass $qpractice The qpractice record.
     * @param int $method One of the class constants.
     * @param int $userid A user, or 0 for all.
     * @return array [userid => fraction]
     */
    protected static function session_fractions(stdClass $qpractice, int $method, int $userid): array {
        global $DB;

        $params = [
            'qpracticeid' => $qpractice->id,
            'minquestions' => (int) ($qpractice->grademinquestions ?? 0),
        ];
        $where = 's.qpracticeid = :qpracticeid AND s.totalmarks > 0 AND s.questionsanswered >= :minquestions';
        if ($userid) {
            $where .= ' AND s.userid = :userid';
            $params['userid'] = $userid;
        }

        switch ($method) {
            case self::AVERAGE:
                // Weighted by marks, so a one-question session counts for less than a long one.
                $sql = "SELECT s.userid, SUM(s.marksobtained) / SUM(s.totalmarks) AS fraction
                          FROM {qpractice_session} s
                         WHERE $where
                      GROUP BY s.userid";
                break;
            case self::LATEST:
                // Session ids rise over time, so the highest id that counts is the latest.
                $params['qpracticeid2'] = $params['qpracticeid'];
                $params['minquestions2'] = $params['minquestions'];
                $sql = "SELECT s.userid, s.marksobtained / s.totalmarks AS fraction
                          FROM {qpractice_session} s
                          JOIN (SELECT userid, MAX(id) AS id
                                  FROM {qpractice_session}
                                 WHERE qpracticeid = :qpracticeid2 AND totalmarks > 0
                                       AND questionsanswered >= :minquestions2
                              GROUP BY userid) latest ON latest.id = s.id
                         WHERE $where";
                break;
            default:
                $sql = "SELECT s.userid, MAX(s.marksobtained / s.totalmarks) AS fraction
                          FROM {qpractice_session} s
                         WHERE $where
                      GROUP BY s.userid";
        }

        $fractions = [];
        foreach ($DB->get_records_sql_menu($sql, $params) as $id => $fraction) {
            $fractions[$id] = max(0.0, min(1.0, (float) $fraction));
        }
        return $fractions;
    }

    /**
     * Fractions from category path progress.
     *
     * A stage counts once however often it was completed. The final stage can never be
     * completed, so it counts as done once the student reaches it. Students who have not
     * started the path are left out.
     *
     * @param stdClass $qpractice The qpractice record.
     * @param int $userid A user, or 0 for all.
     * @return array [userid => fraction]
     */
    protected static function path_fractions(stdClass $qpractice, int $userid): array {
        global $DB;

        if (empty($qpractice->pathmode)) {
            return [];
        }
        $stages = $DB->get_fieldset_select(
            'qpractice_category_path',
            'sortorder',
            'qpracticeid = ? ORDER BY sortorder ASC',
            [$qpractice->id]
        );
        if (!$stages) {
            return [];
        }
        $finalsortorder = (int) end($stages);

        // Only history for stages still on the path counts, in case the path was edited. Stages
        // are matched by category, as their positions may have changed. The final stage is
        // counted below, when the student is on it, so it is left out here.
        $params = [
            'qpracticeid' => $qpractice->id,
            'qpracticeid2' => $qpractice->id,
            'finalsortorder' => $finalsortorder,
        ];
        $where = 'p.qpracticeid = :qpracticeid';
        if ($userid) {
            $where .= ' AND p.userid = :userid';
            $params['userid'] = $userid;
        }
        $sql = "SELECT p.userid, p.currentsortorder, COALESCE(done.completed, 0) AS completed
                  FROM {qpractice_user_path_progress} p
             LEFT JOIN (SELECT h.userid, COUNT(DISTINCT h.categoryid) AS completed
                          FROM {qpractice_path_history} h
                          JOIN {qpractice_category_path} cp
                               ON cp.qpracticeid = h.qpracticeid AND cp.categoryid = h.categoryid
                         WHERE h.qpracticeid = :qpracticeid2 AND cp.sortorder <> :finalsortorder
                      GROUP BY h.userid) done ON done.userid = p.userid
                 WHERE $where";

        $fractions = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $done = (int) $row->completed + ((int) $row->currentsortorder === $finalsortorder ? 1 : 0);
            $fractions[$row->userid] = min(1.0, $done / count($stages));
        }
        return $fractions;
    }

    /**
     * Return the default grademinquestions: 10, or fewer if the activity cannot serve 10.
     *
     * In free-choice mode the questions are those in the activity's categories. In path
     * mode they are those in all the path stage categories. Call it after the categories
     * or stages are saved.
     *
     * @param stdClass $qpractice The qpractice record, with id and pathmode.
     * @return int
     */
    public static function default_min_questions(stdClass $qpractice): int {
        return min(10, self::count_available_questions($qpractice));
    }

    /**
     * Count the questions an activity can serve, as saved.
     *
     * @param stdClass $qpractice The qpractice record, with id and pathmode.
     * @return int
     */
    public static function count_available_questions(stdClass $qpractice): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/qpractice/locallib.php');

        $table = empty($qpractice->pathmode) ? 'qpractice_categories' : 'qpractice_category_path';
        $categories = $DB->get_fieldset_select($table, 'categoryid', 'qpracticeid = ?', [$qpractice->id]);
        $categories = array_filter(array_unique($categories));
        if (!$categories) {
            return 0;
        }
        return count(get_available_questions_from_categories($categories));
    }
}
