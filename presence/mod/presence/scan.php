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
 * Where a scanned QR code leads: marks the student into the live session.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use core\output\notification;
use mod_presence\local\qr;

$sessionid = required_param('s', PARAM_INT);
$token = required_param('t', PARAM_RAW_TRIMMED);
$go = optional_param('go', 0, PARAM_BOOL);

$session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
$presence = $DB->get_record('presence', ['id' => $session->presenceid], '*', MUST_EXIST);
$cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
$course = get_course($cm->course);
$viewurl = new moodle_url('/mod/presence/view.php', ['id' => $cm->id]);
$url = new moodle_url('/mod/presence/scan.php', ['s' => $session->id, 't' => $token]);
if (!preg_match('/^\d+\.[0-9a-f]{16}$/', $token)) {
    throw new moodle_exception('qrinvalid', 'mod_presence');
}

// Note when this browser first opened this code, before signing in adds a delay. It goes in a
// cookie rather than the URL, so a friend sent the link later can't reuse the early time.
$cookie = 'MOODLEPRESENCE' . $session->id;
[$cookietoken, $openedat, $mac] = array_pad(explode('|', $_COOKIE[$cookie] ?? ''), 3, '');
if ($session->secret && !($cookietoken === $token && ctype_digit($openedat)
        && hash_equals(qr::opened_mac($session, $token, (int)$openedat), $mac))) {
    $openedat = (string)time();
    setcookie($cookie, implode('|', [$token, $openedat, qr::opened_mac($session, $token, (int)$openedat)]),
        ['expires' => time() + HOURSECS, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

// Signing in drops the link's fragment, which holds the classroom screen's location. Keep it in this tab first.
if ((!isloggedin() || isguestuser()) && !$go) {
    $next = (new moodle_url($url, ['go' => 1]))->out(false);
    echo '<!DOCTYPE html><meta name="viewport" content="width=device-width">'
        . html_writer::script("try { sessionStorage.setItem('presence-fix', location.hash.slice(1)); } catch (e) {}\n"
            . 'location.replace(' . json_encode($next) . ');')
        . html_writer::link($next, get_string('continue'));
    die();
}

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:mark', $context);

if (data_submitted() && confirm_sesskey()) {
    $number = fn(string $name): ?float => is_numeric($v = optional_param($name, '', PARAM_RAW)) ? (float)$v : null;
    try {
        $marked = qr::record($session, (int)$USER->id, $token, (int)$openedat, $number('distance'), $number('accuracy'), time());
        redirect($viewurl, get_string($marked ? 'qrmarked' : 'qralready', 'mod_presence'), null,
            $marked ? notification::NOTIFY_SUCCESS : notification::NOTIFY_INFO);
    } catch (moodle_exception $e) {
        redirect($viewurl, $e->getMessage(), null, notification::NOTIFY_ERROR);
    }
}

$PAGE->set_url($url);
$PAGE->set_title(get_string('qrmarking', 'mod_presence'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('limitedwidth');
$PAGE->activityheader->disable();

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_presence/scan', ['action' => $url->out(false), 'sesskey' => sesskey(),
    'blocked' => array_map(fn($state) => ['state' => $state, 'action' => $url->out(false),
        'message' => get_string('qr' . $state, 'mod_presence')], ['imprecise', 'denied'])]);
echo $OUTPUT->footer();
