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
 * Classroom / laptop screen: plays a rotating near-ultrasonic token through the speakers.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Poll must be AJAX so a missing login returns JSON, not an HTML redirect (breaks fetch).
if (!empty($_GET['poll'])) {
    define('AJAX_SCRIPT', true);
}

require('../../config.php');

use mod_presence\local\ultrasonic;

$sessionid = required_param('sessionid', PARAM_INT);
$poll = optional_param('poll', 0, PARAM_BOOL);
$bandname = optional_param('freq', 'phone', PARAM_ALPHA);

$session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
$presence = $DB->get_record('presence', ['id' => $session->presenceid], '*', MUST_EXIST);
$cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
$course = get_course($cm->course);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:managesessions', $context);

$band = ultrasonic::band($bandname);

/**
 * Build upcoming token slots so the browser can rotate even if poll fails.
 *
 * @param \stdClass $session
 * @param float $now
 * @param int $count
 * @return array
 */
$build_schedule = static function(\stdClass $session, float $now, int $count = 45): array {
    $window = (int)floor($now / ultrasonic::WINDOW);
    $out = [];
    for ($i = 0; $i < $count; $i++) {
        $w = $window + $i;
        $token = ultrasonic::token($session, $w);
        $out[] = [
            'window' => $w,
            'token' => $token,
            'bits' => ultrasonic::bits($token),
        ];
    }
    return $out;
};

$now = microtime(true);
$window = (int)floor($now / ultrasonic::WINDOW);
$live = $session->status === 'live' && !empty($session->secret);
$expires = (int)ceil((($window + 1) * ultrasonic::WINDOW - $now) * 1000);
$listenurl = (new moodle_url('/mod/presence/ultrasonic_listen.php', [
    'sessionid' => $session->id, 'freq' => $band['name'],
]))->out(false);

if ($poll) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode([
        'live' => $live,
        'token' => $live ? ultrasonic::token($session, $window) : '',
        'bits' => $live ? ultrasonic::bits(ultrasonic::token($session, $window)) : '',
        'expires' => $expires,
        'windowMs' => ultrasonic::WINDOW * 1000,
        'schedule' => $live ? $build_schedule($session, $now) : [],
        'f0' => $band['f0'],
        'f1' => $band['f1'],
        'bitMs' => $band['bitMs'],
        'band' => $band['name'],
        'listenurl' => $listenurl,
    ]);
    die;
}

$PAGE->set_url('/mod/presence/ultrasonic.php', ['sessionid' => $session->id, 'freq' => $band['name']]);
$PAGE->set_title(get_string('ultrasonic', 'mod_presence') . ' | ' . format_string($course->fullname));
$PAGE->set_pagelayout('popup');

$timefmt = get_string('strftimetime24', 'langconfig');
$parts = [userdate($session->slotstart, $timefmt) . '–' . userdate($session->slotend, $timefmt)];
if ($session->groupid) {
    $parts[] = groups_get_group_name($session->groupid);
}
$parts[] = $DB->get_field('presence_room', 'name', ['id' => $session->roomid]);

$bootstrap = [
    'live' => $live,
    'token' => $live ? ultrasonic::token($session, $window) : '',
    'bits' => $live ? ultrasonic::bits(ultrasonic::token($session, $window)) : '',
    'expires' => $expires,
    'windowMs' => ultrasonic::WINDOW * 1000,
    'schedule' => $live ? $build_schedule($session, $now) : [],
    'f0' => $band['f0'],
    'f1' => $band['f1'],
    'bitMs' => $band['bitMs'],
    'band' => $band['name'],
    'listenurl' => $listenurl,
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_presence/ultrasonic_screen', [
    'course' => format_string($course->fullname),
    'label' => implode(' · ', array_map('format_string', $parts)),
    'bandlabel' => get_string('ultrasonicband_' . $band['name'], 'mod_presence'),
    'pollurl' => (new moodle_url('/mod/presence/ultrasonic.php', [
        'sessionid' => $session->id,
        'freq' => $band['name'],
        'poll' => 1,
    ]))->out(false),
    'bootstrap' => json_encode($bootstrap),
    'token' => $bootstrap['token'] !== '' ? $bootstrap['token'] : '—',
    'expires' => $live ? max(1, (int)ceil($bootstrap['expires'] / 1000)) : '—',
    'listenurl' => $bootstrap['listenurl'],
    'live' => $live,
]);
echo $OUTPUT->footer();
