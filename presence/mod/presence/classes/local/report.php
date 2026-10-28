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
 * Data behind the attendance report and the student view.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_presence\local;

/**
 * Data behind the attendance report and the student view.
 */
final class report {
    /** Verdict keys shown as report columns, in order. Capacity comes from flags, not verdicts. */
    public const CHECKS = ['selfie', 'signature', 'attestation', 'ultrasonic', 'qr', 'location', 'capacity'];

    /**
     * Sessions that have started and whose slot begins in [$from, $to).
     *
     * @return \stdClass[] keyed by id, earliest first
     */
    public static function sessions_between(int $presenceid, int $from, int $to): array {
        global $DB;
        return $DB->get_records_select('presence_session',
            "presenceid = ? AND status <> 'scheduled' AND slotstart >= ? AND slotstart < ?",
            [$presenceid, $from, $to], 'slotstart');
    }

    /**
     * ISO dates (in the viewer's timezone) that have at least one started session, oldest first.
     *
     * @return string[]
     */
    public static function session_dates(int $presenceid): array {
        global $DB;
        $starts = $DB->get_fieldset_select('presence_session', 'slotstart',
            "presenceid = ? AND status <> 'scheduled'", [$presenceid]);
        sort($starts);
        return array_values(array_unique(array_map(fn($t) => userdate($t, '%Y-%m-%d', 99, false), $starts)));
    }

    /**
     * How many answered check points have a final result. Drives the face-check progress bar.
     *
     * @return array{0: int, 1: int} [done, total]
     */
    public static function progress(int $sessionid): array {
        global $DB;
        $total = $DB->count_records_select('presence_check', 'sessionid = ? AND evidenceid > 0', [$sessionid]);
        $done = $DB->count_records_select('presence_check', 'sessionid = ? AND evidenceid > 0 AND passed IS NOT NULL',
            [$sessionid]);
        return [$done, $total];
    }

    /**
     * One row per student expected in the session or who marked into it.
     *
     * Each row: user, groups (names), mark (or null), verdicts (CHECKS key => pass|fail|skip|pending),
     * qr (the QR code's gap and proximity from the mark's payload, or null for app marks),
     * rechecks [passed, total], device (or null), selfie (stored_file or null), review (bool),
     * result (present|absent|provisional|notmarked).
     *
     * @return array[]
     */
    public static function rows(\stdClass $session, \stdClass $presence, \context_module $context): array {
        global $DB;
        $sessionid = (int)$session->id;
        $marks = $DB->get_records('presence_mark', ['sessionid' => $sessionid], '',
            'userid, id, deviceid, provisionalat, score, present, flagged');

        $markchecks = [];
        $rechecks = [];
        foreach ($DB->get_records('presence_check', ['sessionid' => $sessionid]) as $check) {
            if ($check->kind === 'mark') {
                $markchecks[$check->userid] = $check;
            } else {
                $rechecks[$check->userid][0] = ($rechecks[$check->userid][0] ?? 0) + (int)($check->passed == 1);
                $rechecks[$check->userid][1] = ($rechecks[$check->userid][1] ?? 0) + 1;
            }
        }
        $evidenceids = array_filter(array_map(fn($c) => (int)$c->evidenceid, $markchecks));
        $verdicts = $evidenceids ? $DB->get_records_list('presence_evidence', 'id', $evidenceids, '', 'id, verdicts, payload') : [];
        $deviceids = array_filter(array_map(fn($m) => (int)$m->deviceid, $marks));
        $devices = $deviceids ? $DB->get_records_list('presence_device', 'id', $deviceids, '', 'id, platform, model, status') : [];
        $flags = [];
        foreach ($DB->get_records('presence_flag', ['sessionid' => $sessionid, 'status' => 'open'], '', 'id, userid, kind') as $f) {
            $flags[$f->userid][$f->kind] = true;
        }
        $selfies = [];
        foreach (get_file_storage()->get_area_files($context->id, 'mod_presence', 'selfie', false, 'id', false) as $file) {
            $selfies[$file->get_itemid()] = $file;
        }

        $expected = $session->groupid ? array_flip(array_keys(groups_get_members($session->groupid, 'u.id'))) : null;
        $groupnames = array_map(fn($g) => format_string($g->name), groups_get_all_groups($presence->course));
        $live = $session->status === 'live';

        $rows = [];
        $users = get_enrolled_users($context, 'mod/presence:mark', 0, 'u.*', 'u.lastname, u.firstname');
        foreach ($users as $user) {
            $mark = $marks[$user->id] ?? null;
            if (!$mark && $expected !== null && !isset($expected[$user->id])) {
                continue;
            }
            $usergroups = groups_get_user_groups($presence->course, $user->id)[0];
            $row = [
                'user' => $user,
                'groups' => array_values(array_intersect_key($groupnames, array_flip($usergroups))),
                'mark' => $mark,
            ];
            if ($mark) {
                $check = $markchecks[$user->id] ?? null;
                $evidence = $check ? ($verdicts[$check->evidenceid] ?? null) : null;
                $stored = $evidence ? (array)json_decode((string)$evidence->verdicts, true) : [];
                $payload = $evidence ? json_decode($evidence->payload) : null;
                $row['qr'] = isset($payload->qr) ? ['gap' => (int)$payload->qr->gap,
                    'proximity' => $payload->proximity ?? null] : null;
                $row['verdicts'] = [];
                foreach (self::CHECKS as $key) {
                    $row['verdicts'][$key] = $key === 'capacity'
                        ? (isset($flags[$user->id]['overcapacity']) ? 'fail' : 'pass')
                        : ($stored[$key] ?? 'skip');
                }
                $row['rechecks'] = $rechecks[$user->id] ?? [0, 0];
                $row['device'] = $devices[$mark->deviceid] ?? null;
                $row['selfie'] = $check ? ($selfies[$check->evidenceid] ?? null) : null;
                $row['result'] = $mark->present === null ? 'provisional' : ($mark->present ? 'present' : 'absent');
                $missed = !$live && $row['rechecks'][0] < $row['rechecks'][1];
                $row['review'] = in_array('fail', $row['verdicts'], true) || $missed || !empty($flags[$user->id])
                    || ($row['device'] && $row['device']->status !== 'active');
            } else {
                $row['result'] = $live ? 'notmarked' : 'absent';
                $row['review'] = !$live;
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Started sessions a student was expected at (their section, or ungrouped) or marked into,
     * newest first. Each has `expected` (bool), `markid` and `present` (null while provisional).
     *
     * @return \stdClass[]
     */
    public static function student_sessions(\stdClass $presence, int $userid): array {
        global $DB;
        $groupids = array_merge([0], groups_get_user_groups($presence->course, $userid)[0]);
        $sessions = $DB->get_records_sql(
            "SELECT s.id, s.slotstart, s.groupid, s.status, m.id AS markid, m.present
               FROM {presence_session} s
          LEFT JOIN {presence_mark} m ON m.sessionid = s.id AND m.userid = ?
              WHERE s.presenceid = ? AND s.status <> 'scheduled'
           ORDER BY s.slotstart DESC", [$userid, $presence->id]);
        foreach ($sessions as $id => $session) {
            $session->expected = in_array((int)$session->groupid, $groupids);
            if (!$session->expected && !$session->markid) {
                unset($sessions[$id]);
            }
        }
        return $sessions;
    }

    /**
     * Present marks over closed sessions the student was expected at, capped at that count
     * (plan deviation 7).
     *
     * @param \stdClass[] $sessions from student_sessions()
     * @return array{0: int, 1: int} [present, expected]
     */
    public static function student_attendance(array $sessions): array {
        // ponytail: duplicates the grade rule; use the grades class once Task 5 lands.
        $closed = array_filter($sessions, fn($s) => $s->status === 'closed');
        $expected = count(array_filter($closed, fn($s) => $s->expected));
        $present = count(array_filter($closed, fn($s) => $s->markid && $s->present));
        return [min($present, $expected), $expected];
    }
}
