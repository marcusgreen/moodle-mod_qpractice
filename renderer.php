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
 * The renderer for qpractice module.
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Mainly things about reporting
 *
 * @package    mod_qpractice
 * @copyright  2019 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_qpractice_renderer extends plugin_renderer_base {
    /**
     * The summary page for a session: headline figures, the score in each category,
     * and buttons to resume or finish the session and to see the categories covered.
     *
     * Answered counts the finished questions in the usage (the question on screen when
     * the student stopped is still in progress), as on the attempt page. The percentage
     * is marks obtained out of marks available, as in the category breakdown.
     *
     * @param stdClass $session The qpractice_session record.
     * @param stdClass $cm The course module.
     * @param bool $canact True if the viewer may resume or finish the session.
     * @return string Rendered HTML.
     */
    public function summary_page(stdClass $session, stdClass $cm, bool $canact): string {
        $quba = question_engine::load_questions_usage_by_activity($session->questionusageid);

        $answered = 0;
        foreach ($quba->get_slots() as $slot) {
            if ($quba->get_question_state($slot)->is_finished()) {
                $answered++;
            }
        }

        $categories = [];
        foreach ($this->category_breakdown($quba) as $row) {
            $categories[] = [
                'name' => format_string($row->name),
                'count' => $row->count,
                'right' => $row->right,
                'marks' => format_float($row->marks, 2) . '/' . format_float($row->maxmarks, 2),
                'percent' => $row->maxmarks > 0 ? (int) round(100 * $row->marks / $row->maxmarks) : 0,
            ];
        }

        $finished = $session->status === 'finished';
        $data = [
            'finished' => $finished,
            'hasanswers' => $answered > 0,
            'answered' => $answered,
            'right' => (int) $session->totalnoofquestionsright,
            'marks' => format_float($session->marksobtained, 2),
            'totalmarks' => format_float($session->totalmarks, 2),
            'percent' => $session->totalmarks > 0
                ? (int) round(100 * $session->marksobtained / $session->totalmarks) : 0,
            'hascategories' => !empty($categories),
            'categories' => $categories,
            'canact' => $canact && !$finished,
            'actionurl' => (new moodle_url('/mod/qpractice/summary.php', ['id' => $session->id]))->out(false),
            'sesskey' => sesskey(),
            'reporturl' => (new moodle_url(
                '/mod/qpractice/report_by_category.php',
                ['sessionid' => $session->id, 'cmid' => $cm->id]
            ))->out(false),
        ];
        return $this->render_from_template('mod_qpractice/summary', $data);
    }

    /**
     * The categories covered in a session, with how many questions came from each and
     * their share of the session. In path mode, each category's stage is shown and the
     * categories are listed in path order, with any not on the path last.
     *
     * Counts come from the question each attempt actually used, not the session's
     * original category selection, so path-mode sessions, which move through several
     * categories, are counted correctly.
     *
     * @param stdClass $session The qpractice_session record.
     * @param stdClass $qpractice The qpractice instance.
     * @param stdClass $cm The course module.
     * @return string Rendered HTML.
     */
    public function report_by_category_page(stdClass $session, stdClass $qpractice, stdClass $cm): string {
        global $DB;

        $sql = "SELECT qc.id AS categoryid, qc.name AS categoryname, COUNT(qa.id) AS questioncount
                  FROM {question_attempts} qa
                  JOIN {question_versions} qv ON qv.questionid = qa.questionid
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE qa.questionusageid = :usageid
              GROUP BY qc.id, qc.name
              ORDER BY qc.name";
        $records = $DB->get_records_sql($sql, ['usageid' => $session->questionusageid]);

        $pathmode = !empty($qpractice->pathmode);
        $stageindex = [];
        $stagelabels = [];
        if ($pathmode) {
            $stages = qpractice_get_path_stages($qpractice->id);
            foreach ($stages as $i => $stage) {
                $stageindex[$stage->categoryid] = $i;
                $stagelabels[$stage->categoryid] = get_string('pathstageofstages', 'qpractice', (object) [
                    'stage' => $i + 1,
                    'total' => count($stages),
                ]);
            }
            // Stable sort keeps categories not on the path in name order, after the rest.
            uasort($records, function ($a, $b) use ($stageindex) {
                return ($stageindex[$a->categoryid] ?? PHP_INT_MAX) <=> ($stageindex[$b->categoryid] ?? PHP_INT_MAX);
            });
        }

        $total = array_sum(array_column($records, 'questioncount'));
        $categories = [];
        foreach ($records as $record) {
            $categories[] = [
                'name' => format_string($record->categoryname),
                'count' => (int) $record->questioncount,
                'share' => $total > 0 ? (int) round(100 * $record->questioncount / $total) : 0,
                'stage' => $stagelabels[$record->categoryid] ?? '',
            ];
        }

        $data = [
            'practicedate' => userdate($session->practicedate),
            'totalquestions' => $total,
            'pathmode' => $pathmode,
            'hascategories' => !empty($categories),
            'categories' => $categories,
            'summaryurl' => (new moodle_url('/mod/qpractice/summary.php', ['id' => $session->id]))->out(false),
            'backurl' => (new moodle_url('/mod/qpractice/view.php', ['id' => $cm->id]))->out(false),
        ];
        return $this->render_from_template('mod_qpractice/report_by_category', $data);
    }

    /**
     * Per-category score breakdown for a session.
     *
     * No per-category totals are stored on the session, so this is derived on
     * demand from the session's question usage: marks and correctness come from
     * the question engine (which handles partial credit and unanswered
     * questions), and each question is mapped to its category via the question
     * bank tables.
     *
     * @param question_usage_by_activity $quba The session's question usage.
     * @return array Rows keyed by category id, each with name, count, right, marks and
     *     maxmarks. Empty when there is nothing to show.
     */
    protected function category_breakdown(question_usage_by_activity $quba): array {
        global $DB;

        // Collect the question ids used in this session's usage.
        $qids = [];
        foreach ($quba->get_slots() as $slot) {
            $qids[$quba->get_question_attempt($slot)->get_question_id()] = true;
        }
        if (empty($qids)) {
            return [];
        }

        // Map each question id to its category (id + name).
        [$insql, $params] = $DB->get_in_or_equal(array_keys($qids), SQL_PARAMS_NAMED);
        $sql = "SELECT q.id AS questionid, qc.id AS categoryid, qc.name AS categoryname
                  FROM {question} q
                  JOIN {question_versions} qv ON qv.questionid = q.id
                  JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
                  JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
                 WHERE q.id $insql";
        $catmap = $DB->get_records_sql($sql, $params);

        // Aggregate marks and correctness per category. Only answered questions count,
        // as for the session totals; the question left on screen is still in progress.
        $rows = [];
        foreach ($quba->get_slots() as $slot) {
            if (!$quba->get_question_state($slot)->is_finished()) {
                continue;
            }
            $qid = $quba->get_question_attempt($slot)->get_question_id();
            if (!isset($catmap[$qid])) {
                // Question deleted or moved out of the bank since the attempt.
                continue;
            }
            $cat = $catmap[$qid];
            if (!isset($rows[$cat->categoryid])) {
                $rows[$cat->categoryid] = (object) [
                    'name' => $cat->categoryname,
                    'count' => 0,
                    'right' => 0,
                    'marks' => 0.0,
                    'maxmarks' => 0.0,
                ];
            }
            $row = $rows[$cat->categoryid];

            $mark = $quba->get_question_mark($slot); // Null if finished without an answer.
            $row->count++;
            $row->maxmarks += $quba->get_question_max_mark($slot);
            $row->marks += ($mark ?? 0);
            // Any credit (fraction > 0) counts as correct, matching how the
            // session running totals count a right answer. Partial credit counts.
            if ($quba->get_question_fraction($slot) > 0) {
                $row->right++;
            }
        }

        return $rows;
    }

    /**
     * Live progress summary shown above the question during an attempt.
     *
     * The first line says what the student is practising: in path mode, their stage,
     * its category, their score on the stage against its target, and any answers still
     * needed before they can move on; otherwise, the current question's category.
     * If the instance is set to show path history, the stages already completed are
     * listed below that line.
     *
     * The "Stop practice" button sits at the right of that line, away from the
     * question's own controls. It has its own form, posting "finish" to attempt.php.
     * It must not belong to the question form: being first in the page, it would
     * become that form's default button, so pressing Enter in an answer would stop.
     *
     * Below that, once a question has been answered, are the session's running totals:
     * questions answered, how many were correct, the percentage correct, and marks
     * obtained. The answered count is derived from the usage (finished slots) since it
     * is not stored on the session.
     *
     * @param int $sessionid The qpractice_session id.
     * @param question_usage_by_activity $quba The session's question usage.
     * @return string Rendered HTML.
     */
    public function attempt_progress(int $sessionid, question_usage_by_activity $quba): string {
        global $DB;

        $session = $DB->get_record('qpractice_session', ['id' => $sessionid], '*', MUST_EXIST);
        $qpractice = $DB->get_record('qpractice', ['id' => $session->qpracticeid], '*', MUST_EXIST);

        $stopbutton = html_writer::tag(
            'form',
            html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
                . html_writer::tag(
                    'button',
                    $this->output->pix_icon('t/stop', '', 'moodle', ['class' => 'me-1'])
                        . get_string('stoppractice', 'qpractice'),
                    [
                        'type' => 'submit',
                        'name' => 'finish',
                        'value' => 1,
                        'class' => 'btn btn-outline-danger',
                    ]
                ),
            [
                'method' => 'post',
                'action' => (new moodle_url('/mod/qpractice/attempt.php', ['id' => $sessionid]))->out(false),
                'class' => 'ms-auto',
            ]
        );
        $content = html_writer::div(
            $this->attempt_progress_context($qpractice, $session, $quba) . $stopbutton,
            'd-flex flex-wrap align-items-center gap-2 mb-1'
        );
        $content .= $this->attempt_path_history($qpractice, $session);

        // Count questions already finished (the current one is still in progress).
        $answered = 0;
        foreach ($quba->get_slots() as $slot) {
            if ($quba->get_question_state($slot)->is_finished()) {
                $answered++;
            }
        }
        if ($answered > 0) {
            $right = (int) $session->totalnoofquestionsright;
            $pct = (int) round(100 * $right / $answered);

            $stats = html_writer::tag('span', get_string('answered', 'qpractice') . ': ' . $answered)
                . html_writer::tag('span', get_string('correct', 'qpractice') . ': ' . $right . '/' . $answered
                    . ' (' . $pct . '%)')
                . html_writer::tag('span', get_string('score', 'qpractice') . ': '
                    . format_float($session->marksobtained, 2) . '/' . format_float($session->totalmarks, 2));

            $bar = html_writer::div('', 'progress-bar', [
                'style' => 'width: ' . $pct . '%;',
                'role' => 'progressbar',
                'aria-valuenow' => $pct,
                'aria-valuemin' => 0,
                'aria-valuemax' => 100,
            ]);

            $content .= html_writer::tag(
                'div',
                $stats,
                ['class' => 'qpractice-progress-stats d-flex flex-wrap justify-content-between gap-2 mb-1']
            )
                . html_writer::div($bar, 'progress', ['style' => 'height: .5rem;']);
        }

        return html_writer::div(
            $content,
            'qpractice-progress card card-body py-2 mb-3',
            ['aria-label' => get_string('attemptprogress', 'qpractice')]
        );
    }

    /**
     * The stages a student has already completed on the category path, with the score
     * they reached on each, followed by the stage they are now on. Shown only when the
     * instance is set to show path history.
     *
     * Until the student answers a question on the stage they have just moved to, that
     * stage is marked as new, so the move is clear and not lost among the completed stages.
     *
     * @param stdClass $qpractice The qpractice instance.
     * @param stdClass $session The qpractice_session record.
     * @return string Rendered HTML, or '' if there is nothing to show.
     */
    protected function attempt_path_history(stdClass $qpractice, stdClass $session): string {
        if (empty($qpractice->pathmode) || empty($qpractice->showpathhistory)) {
            return '';
        }
        $history = qpractice_get_path_history($qpractice->id, $session->userid);
        $status = qpractice_get_path_status($qpractice->id, $session->userid);
        if (!$history || !$status) {
            return '';
        }

        $items = [];
        $completedicon = $this->output->pix_icon('i/checked', get_string('pathhistorycompleted', 'qpractice'));
        foreach ($history as $row) {
            $items[] = html_writer::tag('li', $completedicon . get_string('pathhistoryitem', 'qpractice', (object) [
                'stage' => $row->stageno,
                'category' => format_string($row->categoryname),
                'score' => $row->percent,
                'answered' => $row->answered,
                'date' => userdate($row->timecompleted, get_string('strftimedatetimeshort', 'langconfig')),
            ]), ['class' => 'text-body-secondary']);
        }

        // No marks yet on the current stage means the student has only just moved to it.
        $justmoved = $status->stagepercent === null;
        $current = $this->output->pix_icon('t/right', '')
            . get_string('pathhistorycurrent', 'qpractice', (object) [
                'stage' => $status->stageno,
                'category' => format_string($status->categoryname),
            ]);
        if ($justmoved) {
            $current .= ' ' . html_writer::span(get_string('pathhistorynewstage', 'qpractice'), 'badge bg-success');
        }
        $items[] = html_writer::tag('li', $current, [
            'class' => 'fw-bold' . ($justmoved ? ' qpractice-path-history-new' : ''),
            'aria-current' => 'step',
        ]);

        $heading = html_writer::tag('span', get_string('pathhistory', 'qpractice'), ['class' => 'fw-bold']);
        return html_writer::div(
            $heading . html_writer::tag('ul', implode('', $items), ['class' => 'list-unstyled mb-0 small']),
            'qpractice-path-history mb-1'
        );
    }

    /**
     * The line at the top of the progress summary saying what the student is practising.
     *
     * @param stdClass $qpractice The qpractice instance.
     * @param stdClass $session The qpractice_session record.
     * @param question_usage_by_activity $quba The session's question usage.
     * @return string Rendered HTML, or '' if there is no current question or stage.
     */
    protected function attempt_progress_context(
        stdClass $qpractice,
        stdClass $session,
        question_usage_by_activity $quba
    ): string {
        global $DB;

        $items = [];
        if (!empty($qpractice->pathmode)) {
            $status = qpractice_get_path_status($qpractice->id, $session->userid);
            if (!$status) {
                return '';
            }
            $items[] = html_writer::tag('strong', get_string('pathstagestatus', 'qpractice', (object) [
                'stage' => $status->stageno,
                'total' => $status->totalstages,
                'category' => format_string($status->categoryname),
            ]));
            if ($status->targetpercent !== null) {
                $items[] = get_string('pathstagescoretarget', 'qpractice', (object) [
                    'score' => $status->stagepercent ?? 0,
                    'target' => $status->targetpercent,
                ]);
                if ($status->questionsneeded > 0) {
                    $items[] = get_string(
                        $status->questionsneeded == 1 ? 'pathquestionneeded' : 'pathquestionsneeded',
                        'qpractice',
                        $status->questionsneeded
                    );
                }
            } else if ($status->stagepercent !== null) {
                $items[] = get_string('pathstagescore', 'qpractice', $status->stagepercent);
            }
        } else {
            $slots = $quba->get_slots();
            $slot = end($slots);
            $question = $slot ? $quba->get_question($slot, false) : null;
            if (!$question) {
                return '';
            }
            $name = $DB->get_field('question_categories', 'name', ['id' => $question->category]);
            if ($name === false) {
                return '';
            }
            $items[] = html_writer::tag('strong', get_string('currentcategory', 'qpractice', format_string($name)));
        }

        $html = '';
        foreach ($items as $item) {
            $html .= html_writer::tag('span', $item);
        }
        return html_writer::div($html, 'qpractice-progress-context d-flex flex-wrap gap-3');
    }


    /**
     * Used for 'show past sessions'
     *
     * @param stdClass $cm
     * @param \context $context
     * @return void
     */
    public function report_table(stdClass $cm, \context $context) {
        global $DB, $USER;

        $canviewallreports = has_capability('mod/qpractice:viewallreports', $context);
        $canviewmyreports = has_capability('mod/qpractice:viewmyreport', $context);

        if ($canviewmyreports) {
            $session = $DB->get_records('qpractice_session', ['qpracticeid' => $cm->instance, 'userid' => $USER->id]);
        } if ($canviewallreports) {
            $session = $DB->get_records('qpractice_session', ['qpracticeid' => $cm->instance]);
        }

        if ($session != null) {
            $table = new html_table();
            $table->attributes['class'] = 'generaltable qpracticesummaryofpractices boxaligncenter';
            $table->caption = get_string('pastsessions', 'qpractice');
            $table->head = [get_string('practicedate', 'qpractice'), get_string('category', 'qpractice'),
                get_string('score', 'qpractice'),
                get_string('noofquestionsviewed', 'qpractice'),
                get_string('noofquestionsright', 'qpractice')];
            $table->align = ['left', 'left', 'left', 'left', 'left', 'left', 'left'];
            $table->size = ['', '', '', '', '', '', '', ''];
            $table->data = [];
            foreach ($session as $qpractice) {
                $date = $qpractice->practicedate;
                $categoryid = $qpractice->categoryid;

                $category = $DB->get_records_menu('question_categories', ['id' => $categoryid], 'name');
                /* If the category has been deleted, jump to the next session */
                if (empty($category)) {
                    continue;
                }
                $table->data[] = [userdate($date), $category[$categoryid],
                    $qpractice->marksobtained . '/' . $qpractice->totalmarks,
                    $qpractice->totalnoofquestions, $qpractice->totalnoofquestionsright];
            }
            echo html_writer::table($table);
        } else {
            $viewurl = new moodle_url('/mod/qpractice/view.php', ['id' => $cm->id]);
            $viewtext = get_string('viewurl', 'qpractice');
            redirect($viewurl, $viewtext);
        }
    }
}
