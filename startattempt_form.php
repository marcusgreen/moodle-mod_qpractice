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
 * The form for starting a new session.
 *
 * It uses the standard core Moodle formslib. For more info about them, please
 * visit: http://docs.moodle.org/en/Development:lib/formslib.php
 *
 * @package    mod_qpractice
 * @copyright  2013 Jayesh Anandani
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once("$CFG->libdir/formslib.php");

/**
 * Runs when the student makes an attempt
 *
 * @package    mod_qpractice
 * @copyright  2019 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_qpractice_startattempt_form extends moodleform {
    /**
     * set up the form elements
     *
     * @return void
     */
    public function definition() {
        global $PAGE;

        $mform = $this->_form;
        // Adding the "general" fieldset, where all the common settings are showed.
        /* Stops headers being collapsible */
        $mform->setDisableShortForms(true);
        $mform->addElement('header', 'general', get_string('setuppractice', 'qpractice'));
        $mform->addHelpButton('general', 'setuppractice', 'qpractice');
        $mform->setType('eranchor', PARAM_TEXT);
        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);
        $categories = $this->_customdata['categories'];
        $pathmode = !empty($this->_customdata['pathmode']);
        if (!$categories) {
            // Nothing to practise, so the only thing to offer is the way back.
            $message = \html_writer::div(get_string('nomorequestions', 'qpractice'), 'alert alert-info');
            $mform->addElement('html', $message);
            $mform->addElement('cancel');
            return;
        }
        if ($pathmode || count($categories) == 1) {
            // Path mode (or only one category available): nothing to choose, the category
            // is fixed, so just show it and submit it as a hidden field.
            $category = reset($categories);
            $mform->addElement('static', 'category', get_string('category'), $category->name);
            $mform->addElement('hidden', "categories[$category->categoryid]", 1);
            $mform->setType("categories[$category->categoryid]", PARAM_INT);
        } else {
            // Kept out of the categories group, so it is not submitted as a category.
            $PAGE->requires->js_call_amd('core/checkbox-toggleall', 'init');
            $selectall = get_string('categoryselectall', 'qpractice');
            $mform->addGroup([
                $mform->createElement('checkbox', 'all', $selectall, null, [
                    'data-action' => 'toggle',
                    'data-toggle' => 'toggler',
                    'data-togglegroup' => 'qpractice-categories',
                    'data-toggle-selectall' => $selectall,
                    'data-toggle-deselectall' => $selectall,
                ]),
            ], 'selectall', '');
            foreach ($categories as $category) {
                $cbx[] = $mform->createElement('checkbox', $category->categoryid, $category->name, null, [
                    'data-action' => 'toggle',
                    'data-toggle' => 'target',
                    'data-togglegroup' => 'qpractice-categories',
                ]);
            }
            // The group is a wrapping flex row, so a full width separator puts each category on its own line.
            $mform->addGroup($cbx, 'categories', get_string('category'), '<div class="w-100"></div>');
        }
        $behaviours = $this->_customdata['behaviours'];
        if (count($behaviours) == 1) {
            // Only one behaviour: nothing to choose, so just show it. get_data() supplies it.
            $mform->addElement('static', 'behaviour', get_string('behaviour', 'qpractice'), reset($behaviours));
        } else {
            $mform->addElement('select', 'behaviour', get_string('behaviour', 'qpractice'), $behaviours);
        }

        if (!empty($this->_customdata['showwrongonly'])) {
            $mform->addElement('advcheckbox', 'wrongonly', get_string('onlyincorrect', 'qpractice'));
            $mform->setDefault('wrongonly', 0);
        }

        $this->add_action_buttons(true, get_string('startpractice', 'qpractice'));
    }

    /**
     * Return the submitted data, adding the activity's instance id, and the behaviour when
     * there was only one to show.
     *
     * Neither is submitted with the form, so they cannot be altered.
     *
     * @return stdClass|null
     */
    public function get_data() {
        $data = parent::get_data();
        $behaviours = $this->_customdata['behaviours'];
        if ($data) {
            $data->instanceid = $this->_customdata['instanceid'];
            if (count($behaviours) == 1) {
                $data->behaviour = array_key_first($behaviours);
            }
        }
        return $data;
    }

    /**
     * Check the question text is valid, specifically that
     * it contains at lease one gap (text surrounded by delimiters
     * as in [cat]
     *
     * @param array $fromform
     * @param array $data
     * @return boolean
     */
    public function validation($fromform, $data) {
        $errors = [];
        if (!isset($fromform['categories'])) {
            $msg = get_string('error:atleastonecategory', 'qpractice');
            \core\notification::add($msg, \core\notification::WARNING);
            $errors['true'] = true;
        }
        if ($errors) {
            return $errors;
        } else {
            return true;
        }
    }
}
