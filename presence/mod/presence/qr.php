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
 * Classroom screen: the session's rotating QR code, for students to scan with their phones.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_presence\local\qr;

$sessionid = required_param('sessionid', PARAM_INT);
$poll = optional_param('poll', 0, PARAM_BOOL);

$session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
$presence = $DB->get_record('presence', ['id' => $session->presenceid], '*', MUST_EXIST);
$cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
$course = get_course($cm->course);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:managesessions', $context);

if ($poll) {
    require_sesskey();
    $now = microtime(true);
    $window = (int)floor($now / qr::WINDOW);
    $live = $session->status === 'live';
    header('Content-Type: application/json');
    echo json_encode([
        'live' => $live,
        'url' => $live ? (new moodle_url('/mod/presence/scan.php',
            ['s' => $session->id, 't' => qr::token($session, $window)]))->out(false) : '',
        'expires' => (int)ceil((($window + 1) * qr::WINDOW - $now) * 1000),
        'marked' => $DB->count_records('presence_mark', ['sessionid' => $session->id]),
    ]);
    die();
}

$PAGE->set_url('/mod/presence/qr.php', ['sessionid' => $session->id]);
$PAGE->set_title(get_string('qrcode', 'mod_presence') . ' | ' . format_string($course->fullname));
$PAGE->set_pagelayout('popup');

$timefmt = get_string('strftimetime24', 'langconfig');
$parts = [userdate($session->slotstart, $timefmt) . '–' . userdate($session->slotend, $timefmt)];
if ($session->groupid) {
    $parts[] = groups_get_group_name($session->groupid);
}
$parts[] = $DB->get_field('presence_room', 'name', ['id' => $session->roomid]);

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_presence/qr_screen', [
    'course' => format_string($course->fullname),
    'label' => implode(' · ', array_map('format_string', $parts)),
    'pollurl' => (new moodle_url($PAGE->url, ['poll' => 1, 'sesskey' => sesskey()]))->out(false),
]);
echo $OUTPUT->footer();
