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
 * Admin page: import the semester timetable CSV.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('mod_presence_timetable');

$form = new \mod_presence\form\timetable_form();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('timetableimport', 'mod_presence'));
if ($form->get_data()) {
    $result = \mod_presence\local\timetable::import($form->get_file_content('csvfile'));
    echo $OUTPUT->notification(get_string('timetableresult', 'mod_presence', (object)$result), 'success');
    foreach ($result['errors'] as $line => $message) {
        echo $OUTPUT->notification(get_string('timetableerror', 'mod_presence',
            (object)['line' => $line, 'message' => s($message)]), 'error');
    }
}
$form->display();
echo $OUTPUT->footer();
