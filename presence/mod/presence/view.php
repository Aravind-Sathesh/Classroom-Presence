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
 * view.php
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_presence\local\report;
use mod_presence\local\session_manager;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$cm = get_coursemodule_from_id('presence', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$presence = $DB->get_record('presence', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:view', $context);

$PAGE->set_url('/mod/presence/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($presence->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('limitedwidth');

if ($action === 'start' || $action === 'end') {
    require_sesskey();
    require_capability('mod/presence:managesessions', $context);
    $sessionid = required_param('sessionid', PARAM_INT);
    $DB->get_record('presence_session', ['id' => $sessionid, 'presenceid' => $presence->id], 'id', MUST_EXIST);
    try {
        if ($action === 'start') {
            session_manager::start($sessionid, (int)$USER->id, time());
        } else {
            session_manager::end($sessionid, (int)$USER->id, time());
        }
    } catch (moodle_exception $e) {
        redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($PAGE->url);
}

$timefmt = get_string('strftimetime24', 'langconfig');
$groupname = fn(int $groupid): string => $groupid ? format_string(groups_get_group_name($groupid)) : '–';

echo $OUTPUT->header();

if (has_capability('mod/presence:managesessions', $context)) {
    $midnight = usergetmidnight(time());
    $sessions = $DB->get_records_select('presence_session', 'presenceid = ? AND slotstart >= ? AND slotstart < ?',
        [$presence->id, $midnight, usergetmidnight($midnight + DAYSECS + 2 * HOURSECS)], 'slotstart');
    $rows = [];
    foreach ($sessions as $session) {
        $button = false;
        if ($session->status === 'scheduled' || $session->status === 'live') {
            $start = $session->status === 'scheduled';
            $button = [
                'url' => $PAGE->url->out(false), 'sesskey' => sesskey(), 'sessionid' => $session->id,
                'name' => $start ? 'start' : 'end', 'primary' => $start,
                'label' => get_string($start ? 'startsession' : 'endsession', 'mod_presence'),
            ];
        }
        $rows[] = [
            'time' => userdate($session->slotstart, $timefmt) . '–' . userdate($session->slotend, $timefmt),
            'group' => $groupname((int)$session->groupid),
            'room' => format_string($DB->get_field('presence_room', 'name', ['id' => $session->roomid])),
            'status' => get_string('status_' . $session->status, 'mod_presence'),
            'live' => $session->status === 'live',
            'action' => $button,
            'qrurl' => $session->status === 'live'
                ? (new moodle_url('/mod/presence/qr.php', ['sessionid' => $session->id]))->out(false) : '',
            'ultrasonicurl' => $session->status === 'live'
                ? (new moodle_url('/mod/presence/ultrasonic.php', ['sessionid' => $session->id]))->out(false) : '',
        ];
    }
    echo $OUTPUT->render_from_template('mod_presence/view_teacher', ['sessions' => $rows]);
}

if (has_capability('mod/presence:mark', $context, null, false)) {
    $sessions = report::student_sessions($presence, (int)$USER->id);
    $rows = [];
    $liveultrasonic = [];
    foreach ($sessions as $session) {
        if (!$session->markid) {
            $result = $session->status === 'live' ? 'notmarked' : 'absent';
        } else {
            $result = $session->present === null ? 'provisional' : ($session->present ? 'present' : 'absent');
        }
        $listenurl = '';
        if ($session->status === 'live') {
            $listenurl = (new moodle_url('/mod/presence/ultrasonic_listen.php', [
                'sessionid' => $session->id,
            ]))->out(false);
            $liveultrasonic[] = [
                'url' => $listenurl,
                'label' => userdate($session->slotstart, $timefmt) . ' · ' . $groupname((int)$session->groupid),
            ];
        }
        $rows[] = [
            'date' => userdate($session->slotstart, '%a, %d %b %Y'),
            'time' => userdate($session->slotstart, $timefmt),
            'group' => $groupname((int)$session->groupid),
            'result' => get_string('result_' . $result, 'mod_presence'),
            'resultclass' => ['absent' => 'text-danger fw-semibold', 'provisional' => 'text-body-secondary',
                'notmarked' => 'text-body-secondary'][$result] ?? '',
            'listenurl' => $listenurl,
        ];
    }
    [$present, $expected] = report::student_attendance($sessions);
    $summary = $expected ? get_string('attendedsummary', 'mod_presence',
        (object)['x' => $present, 'y' => $expected, 'percent' => (int)round(100 * $present / $expected)]) : '';
    echo $OUTPUT->render_from_template('mod_presence/view_student', [
        'marks' => $rows,
        'summary' => $summary,
        'liveultrasonic' => $liveultrasonic,
        'hasliveultrasonic' => !empty($liveultrasonic),
    ]);
}

echo $OUTPUT->footer();
