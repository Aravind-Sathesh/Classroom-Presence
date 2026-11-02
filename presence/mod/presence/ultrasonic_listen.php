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
 * Phone / second device: recover the rotating ultrasonic token through the microphone.
 *
 * The token is decoded from audio only. This page never fetches the token from the server.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_presence\local\ultrasonic;

$sessionid = required_param('sessionid', PARAM_INT);
$bandname = optional_param('freq', 'phone', PARAM_ALPHA);

$session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
$presence = $DB->get_record('presence', ['id' => $session->presenceid], '*', MUST_EXIST);
$cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
$course = get_course($cm->course);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:view', $context);

$band = ultrasonic::band($bandname);

$PAGE->set_url('/mod/presence/ultrasonic_listen.php', ['sessionid' => $session->id, 'freq' => $band['name']]);
$PAGE->set_title(get_string('ultrasoniclisten', 'mod_presence') . ' | ' . format_string($course->fullname));
$PAGE->set_pagelayout('standard');
$PAGE->add_body_class('limitedwidth');

$timefmt = get_string('strftimetime24', 'langconfig');
$parts = [userdate($session->slotstart, $timefmt) . '–' . userdate($session->slotend, $timefmt)];
if ($session->groupid) {
    $parts[] = groups_get_group_name($session->groupid);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_presence/ultrasonic_listen', [
    'course' => format_string($course->fullname),
    'label' => implode(' · ', array_map('format_string', $parts)),
    'bandlabel' => get_string('ultrasonicband_' . $band['name'], 'mod_presence'),
    'live' => $session->status === 'live',
    'config' => json_encode([
        'f0' => $band['f0'],
        'f1' => $band['f1'],
        'bitMs' => $band['bitMs'],
        'band' => $band['name'],
        'secure' => is_https(),
    ]),
]);
echo $OUTPUT->footer();
