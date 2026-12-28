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
 * Question practice module test data generator class
 *
 * @package mod_qpractice
 * @copyright 2019 Marcus Green
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Question practice module test data generator class
 *
 * @package mod_qpractice
 * @copyright 2016 Marcus Green
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_qpractice_generator extends testing_module_generator {
    /**
     * Creates an instance of the qpractice module.
     *
     * @param array|null $record An array of data to create the instance. Defaults to null.
     * @param array|null $options An  array of options for creating the instance. Defaults to null.
     * @return stdClass The created instance object.
     */
    public function create_instance($record = null, ?array $options = null) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/qpractice/locallib.php');
        $record = (object)(array)$record;
        $defaultquizsettings = [
            'questionusageid'         => 0,
            'name'                    => 'QpracticeTest',
            'intro      '             => '',
            'introformat'             => 1,
            'behaviour'               => ['interactive' => 1],
             ];
        foreach ($defaultquizsettings as $name => $value) {
            if (!isset($record->{$name})) {
                $record->{$name} = $value;
            }
        }
        // Question categories offered in free-choice mode, by name, comma separated.
        if (!empty($record->questioncategories)) {
            $record->categories = [];
            foreach (explode(',', $record->questioncategories) as $name) {
                $categoryid = $DB->get_field('question_categories', 'id', ['name' => trim($name)], MUST_EXIST);
                $record->categories[$categoryid] = 1;
            }
            unset($record->questioncategories);
        }
        return parent::create_instance($record, (array)$options);
    }
}
