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
 * Views overall summary of your current attempt.
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once($CFG->libdir . '/questionlib.php');
require_once(dirname(__FILE__) . '/lib.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/renderer.php');
require_once("$CFG->libdir/formslib.php");

$sessionid = required_param('id', PARAM_INT); // Sessionid.
$session = $DB->get_record('qpractice_session', ['id' => $sessionid], '*', MUST_EXIST);
$cm = get_coursemodule_from_instance('qpractice', $session->qpracticeid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$qpractice = $DB->get_record('qpractice', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/qpractice:view', $context);
// Users may see their own sessions; other users' sessions need the view-all capability.
$isowner = ($session->userid == $USER->id);
if (!$isowner) {
    require_capability('mod/qpractice:viewallreports', $context);
}

$params = [
    'objectid' => $cm->id,
    'context' => $context,
];

$event = \mod_qpractice\event\qpractice_summary_viewed::create($params);
$event->trigger();

$actionurl = new moodle_url('/mod/qpractice/attempt.php', ['id' => $sessionid]);
$stopurl = new moodle_url('/mod/qpractice/view.php', ['id' => $cm->id]);

// Only the owner may resume or finish a session.
if ($isowner && data_submitted()) {
    require_sesskey();
    if (optional_param('back', null, PARAM_BOOL)) {
        redirect($actionurl);
    } if (optional_param('finish', null, PARAM_BOOL)) {
        // A session already finished has had its last slot counted; a repeated post must not count it again.
        if ($session->status !== 'inprogress') {
            redirect($stopurl);
        }
        $quba = question_engine::load_questions_usage_by_activity($session->questionusageid);
        $DB->set_field('qpractice_session', 'status', 'finished', ['id' => $sessionid]);
        $slots = $quba->get_slots();
        $slot = end($slots);
        // Each "Next" counts the slot it finishes and then adds a new one, so only this last
        // slot is still uncounted. Count it only if it was graded: an unanswered question adds nothing.
        $fraction = $slot ? $quba->get_question_fraction($slot) : null;
        if ($fraction !== null) {
            $maxmarks = $quba->get_question_max_mark($slot);
            $obtainedmarks = $fraction * $maxmarks;
            $updatesql = "UPDATE {qpractice_session}
                          SET marksobtained = marksobtained + ?, totalmarks = totalmarks + ?,
                              questionsanswered = questionsanswered + 1
                        WHERE id=?";
            $DB->execute($updatesql, [$obtainedmarks, $maxmarks, $sessionid]);
            if ($fraction > 0) {
                $updatesql1 = "UPDATE {qpractice_session}
                          SET totalnoofquestionsright = totalnoofquestionsright + '1'
                        WHERE id=?";
                $DB->execute($updatesql1, [$sessionid]);
            }
            qpractice_update_grades($qpractice, (int) $session->userid);
        }
        redirect($stopurl);
    }
}
$PAGE->set_title($qpractice->name);
$PAGE->set_heading($course->fullname);
$PAGE->set_context($context);
$PAGE->set_url('/mod/qpractice/summary.php', ['id' => $sessionid]);
$output = $PAGE->get_renderer('mod_qpractice');
// The last answer can pass a stage and end the session when no questions are left.
qpractice_throw_queued_stage_confetti($sessionid);

echo $OUTPUT->header();
echo $output->summary_page($session, $cm, $isowner);

// Finish the page.
echo $OUTPUT->footer();
