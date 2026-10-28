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
 * Attendance report: one session at a time, a column per check.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require('../../config.php');

use mod_presence\local\check\proximity_check;
use mod_presence\local\qr;
use mod_presence\local\report;

$id = required_param('id', PARAM_INT);
$date = optional_param('date', '', PARAM_RAW);
$sessionid = optional_param('sessionid', 0, PARAM_INT);
$filter = optional_param('filter', 'all', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);

$cm = get_coursemodule_from_id('presence', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$presence = $DB->get_record('presence', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:viewreports', $context);

// Default to the latest day with a started session. Invalid dates fall back the same way.
$dates = report::session_dates((int)$presence->id);
$tz = core_date::get_user_timezone_object();
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz) : false;
if (!$day || $day->format('Y-m-d') !== $date) {
    $day = new DateTimeImmutable($dates ? end($dates) : 'today', $tz);
    $day = $day->setTime(0, 0);
}
$date = $day->format('Y-m-d');
$filter = $filter === 'review' ? 'review' : 'all';

$sessions = report::sessions_between((int)$presence->id, $day->getTimestamp(), $day->modify('+1 day')->getTimestamp());
$session = $sessions[$sessionid] ?? (reset($sessions) ?: null);

$url = new moodle_url('/mod/presence/report.php', ['id' => $cm->id, 'date' => $date]);
if ($session) {
    $url->param('sessionid', $session->id);
}
$PAGE->set_url($url);
$PAGE->set_title(get_string('report', 'mod_presence') . ' | ' . format_string($presence->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('report');
$PAGE->activityheader->disable();

$timefmt = get_string('strftimetime24', 'langconfig');
$sessionlabel = function(stdClass $s) use ($DB, $timefmt): string {
    $parts = [userdate($s->slotstart, $timefmt) . '–' . userdate($s->slotend, $timefmt)];
    if ($s->groupid) {
        $parts[] = groups_get_group_name($s->groupid);
    }
    $parts[] = $DB->get_field('presence_room', 'name', ['id' => $s->roomid]);
    return implode(' · ', array_map('format_string', $parts));
};

$rows = $session ? report::rows($session, $presence, $context) : [];
$verdictwords = fn(string $v): string => get_string('verdict_' . $v, 'mod_presence');
$resultwords = fn(string $r): string => get_string('result_' . $r, 'mod_presence');
// Under the QR and location verdicts: seconds from the code appearing to the link opening, and
// metres from the classroom screen. [text, whether it needs the teacher's attention].
$notes = function(array $row): array {
    if (!$row['qr']) {
        return [];
    }
    $notes = ['qr' => [get_string('numseconds', 'core', $row['qr']['gap']), $row['qr']['gap'] > qr::max_gap()]];
    if ($p = $row['qr']['proximity']) {
        $notes['location'] = [get_string('qrdistance', 'mod_presence', $p),
            $p->distance_m > proximity_check::radius() + $p->acc_m];
    }
    return $notes;
};

if ($download !== '' && $session) {
    $columns = [get_string('student', 'mod_presence'), get_string('idnumber'), get_string('group'),
        get_string('marked', 'mod_presence')];
    foreach (report::CHECKS as $key) {
        $columns[] = get_string('check_' . $key, 'mod_presence');
    }
    array_push($columns, get_string('rechecks', 'mod_presence'), get_string('result', 'mod_presence'),
        get_string('device', 'mod_presence'));
    $data = [];
    foreach ($rows as $row) {
        $line = [fullname($row['user']), $row['user']->idnumber, implode(', ', $row['groups'])];
        if ($row['mark']) {
            $line[] = userdate($row['mark']->provisionalat, $timefmt);
            $rownotes = $notes($row);
            foreach ($row['verdicts'] as $key => $v) {
                $line[] = $verdictwords($v) . (isset($rownotes[$key]) ? ' (' . $rownotes[$key][0] . ')' : '');
            }
            $line[] = implode('/', $row['rechecks']);
        } else {
            $line = array_merge($line, array_fill(0, count(report::CHECKS) + 2, ''));
        }
        $line[] = $resultwords($row['result']);
        $line[] = $row['mark'] && $row['device'] ? $row['device']->model : '';
        $data[] = $line;
    }
    \core\dataformat::download_data('attendance-' . $date, $download, $columns, new ArrayIterator($data));
    die();
}

// Template data.
$tablerows = [];
$markedcount = 0;
$presentcount = 0;
$reviewcount = 0;
foreach ($rows as $row) {
    $user = $row['user'];
    $markedcount += $row['mark'] ? 1 : 0;
    $presentcount += $row['result'] === 'present' ? 1 : 0;
    $reviewcount += $row['review'] ? 1 : 0;
    if ($filter === 'review' && !$row['review']) {
        continue;
    }
    $marked = false;
    if ($row['mark']) {
        $picture = new user_picture($user);
        $picture->size = 200;
        [$passed, $total] = $row['rechecks'];
        $marked = [
            'time' => userdate($row['mark']->provisionalat, $timefmt),
            'enrolurl' => $picture->get_url($PAGE)->out(false),
            'selfieurl' => $row['selfie'] ? moodle_url::make_pluginfile_url($context->id, 'mod_presence', 'selfie',
                $row['selfie']->get_itemid(), $row['selfie']->get_filepath(), $row['selfie']->get_filename())->out(false) : '',
            'checks' => array_values(array_map(fn($v, $key) => [$v => true, 'note' => $notes($row)[$key][0] ?? '',
                'notebad' => $notes($row)[$key][1] ?? false], $row['verdicts'], array_keys($row['verdicts']))),
            'rechecks' => $total ? "$passed/$total" : '–',
            'recheckfail' => $session->status !== 'live' && $passed < $total,
            'device' => $row['device'] ? format_string($row['device']->model)
                : ($row['qr'] ? get_string('qrbrowser', 'mod_presence') : '–'),
            'devicepending' => $row['device'] && $row['device']->status !== 'active',
        ];
    }
    $tablerows[] = [
        'name' => fullname($user),
        'idnumber' => s($user->idnumber),
        'group' => implode(', ', $row['groups']),
        'marked' => $marked,
        'result' => $resultwords($row['result']),
        'resultclass' => ['absent' => 'text-danger fw-semibold', 'provisional' => 'text-body-secondary',
            'notmarked' => 'text-body-secondary'][$row['result']] ?? '',
    ];
}

$summary = false;
if ($session) {
    [$done, $total] = report::progress((int)$session->id);
    $summary = [
        'status' => get_string('status_' . $session->status, 'mod_presence'),
        'live' => $session->status === 'live',
        'marked' => get_string('xofy', 'mod_presence', (object)['x' => $markedcount, 'y' => count($rows)]),
        'present' => $session->status === 'closed' ? $presentcount : '–',
        'review' => $reviewcount,
        'progress' => $total ? ['done' => $done, 'total' => $total, 'percent' => (int)round(100 * $done / $total)] : false,
    ];
}

$sessionoptions = array_map(fn($s) => ['value' => $s->id, 'label' => $sessionlabel($s),
    'selected' => $session && $s->id == $session->id], array_values($sessions));
$filteroptions = array_map(fn($v) => ['value' => $v, 'label' => get_string('filter_' . $v, 'mod_presence'),
    'selected' => $v === $filter], ['all', 'review']);

$templatecontext = [
    'formaction' => (new moodle_url('/mod/presence/report.php'))->out(false),
    'cmid' => $cm->id,
    'date' => [
        'id' => 'presence-date', 'name' => 'date', 'label' => get_string('date'), 'value' => $date,
        'valuelabel' => userdate($day->getTimestamp(), '%a, %d %b %Y'),
        'today' => userdate(time(), '%Y-%m-%d', 99, false), 'marked' => implode(',', $dates),
    ],
    'session' => [
        'id' => 'presence-session', 'name' => 'sessionid', 'label' => get_string('session', 'mod_presence'),
        'value' => $session->id ?? '', 'valuelabel' => $session ? $sessionlabel($session) : get_string('none'),
        'options' => $sessionoptions,
    ],
    'filter' => [
        'id' => 'presence-filter', 'name' => 'filter', 'label' => get_string('show'), 'value' => $filter,
        'valuelabel' => get_string('filter_' . $filter, 'mod_presence'), 'options' => $filteroptions,
    ],
    'downloadurl' => $session ? (new moodle_url($url, ['download' => 'csv']))->out(false) : '',
    'summary' => $summary,
    'rows' => $tablerows,
    'empty' => get_string(!$session ? 'nosessionsondate' : ($filter === 'review' ? 'noreviewneeded' : 'nostudents'),
        'mod_presence'),
];

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_presence'));
echo $OUTPUT->render_from_template('mod_presence/report', $templatecontext);
echo $OUTPUT->footer();
