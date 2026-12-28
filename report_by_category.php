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
 * This script displays the categories covered in a qpractice session.
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/renderer.php');
require_once(dirname(__FILE__) . '/lib.php');
require_once(dirname(__FILE__) . '/locallib.php');

$sessionid = required_param('sessionid', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);

$cm = get_coursemodule_from_id('qpractice', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$qpractice = $DB->get_record('qpractice', ['id' => $cm->instance], '*', MUST_EXIST);
// The session must belong to this activity.
$session = $DB->get_record('qpractice_session', ['id' => $sessionid, 'qpracticeid' => $qpractice->id], '*', MUST_EXIST);

require_login($course, true, $cm);

$context = context_module::instance($cm->id);
require_capability('mod/qpractice:view', $context);
// Users may see their own sessions; other users' sessions need the view-all capability.
if ($session->userid != $USER->id) {
    require_capability('mod/qpractice:viewallreports', $context);
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/mod/qpractice/report_by_category.php', ['sessionid' => $sessionid, 'cmid' => $cmid]));
$params = [
    'objectid' => $cm->id,
    'context' => $context,
];
$event = \mod_qpractice\event\qpractice_report_viewed::create($params);
$event->trigger();

$PAGE->set_title($qpractice->name);
$PAGE->set_heading($course->fullname);
$PAGE->set_pagelayout('admin');
$output = $PAGE->get_renderer('mod_qpractice');

echo $OUTPUT->header();
echo $output->report_by_category_page($session, $qpractice, $cm);

// Finish the page.
echo $OUTPUT->footer();
