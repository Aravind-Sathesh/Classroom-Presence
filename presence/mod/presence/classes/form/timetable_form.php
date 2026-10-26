<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Timetable CSV upload form.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_presence\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Upload form for the semester timetable CSV.
 */
class timetable_form extends \moodleform {
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('static', 'columns', get_string('timetablecolumns', 'mod_presence'),
            implode(',', \mod_presence\local\timetable::COLUMNS));
        $mform->addElement('filepicker', 'csvfile', get_string('timetablefile', 'mod_presence'), null,
            ['accepted_types' => ['.csv']]);
        $mform->addRule('csvfile', null, 'required');
        $this->add_action_buttons(false, get_string('timetableimport', 'mod_presence'));
    }
}
