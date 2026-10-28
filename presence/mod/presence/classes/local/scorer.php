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

namespace mod_presence\local;

use mod_presence\local\check\check;
use mod_presence\local\check\registry;

/**
 * Turns stored evidence into verdicts, check-point results and presence scores.
 */
final class scorer {
    /**
     * Runs every enabled check on one bundle.
     *
     * @return array<string, string> check name => result
     */
    public static function evaluate_evidence(\stdClass $evidence, \stdClass $device, \stdClass $session): array {
        $verdicts = [];
        foreach (registry::enabled() as $check) {
            $verdicts[$check->name()] = $check->evaluate($evidence, $device, $session);
        }
        return $verdicts;
    }

    /**
     * One result for a check point: any fail fails it, otherwise any pending keeps it pending.
     *
     * @param array<string, string> $verdicts
     * @return string check::PASS, check::FAIL or check::PENDING
     */
    public static function combine(array $verdicts): string {
        if (in_array(check::FAIL, $verdicts, true)) {
            return check::FAIL;
        }
        if (in_array(check::PENDING, $verdicts, true)) {
            return check::PENDING;
        }
        return check::PASS;
    }

    /**
     * Scores every mark in an ended session. Safe to re-run: evidence is re-evaluated from raw.
     *
     * @param int $sessionid
     * @return string new status: 'matching' while any check is pending, otherwise 'closed'
     */
    public static function score_session(int $sessionid): string {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
        $threshold = (float)(get_config('mod_presence', 'threshold') ?: 70);
        $anypending = false;
        foreach ($DB->get_records('presence_mark', ['sessionid' => $sessionid]) as $mark) {
            $checks = $DB->get_records_select('presence_check', 'sessionid = ? AND userid = ? AND dueat <= ?',
                [$sessionid, $mark->userid, $session->endedat]);
            $passed = 0;
            $pending = false;
            foreach ($checks as $checkpoint) {
                $result = check::FAIL;
                $evidence = $checkpoint->evidenceid
                    ? $DB->get_record('presence_evidence', ['id' => $checkpoint->evidenceid]) : false;
                if ($evidence) {
                    // Marks from the website's QR code have no bound device.
                    $device = $evidence->deviceid
                        ? $DB->get_record('presence_device', ['id' => $evidence->deviceid], '*', MUST_EXIST)
                        : (object)['id' => 0];
                    $verdicts = self::evaluate_evidence($evidence, $device, $session);
                    $DB->set_field('presence_evidence', 'verdicts', json_encode($verdicts), ['id' => $evidence->id]);
                    $result = self::combine($verdicts);
                }
                $DB->set_field('presence_check', 'passed',
                    $result === check::PENDING ? null : (int)($result === check::PASS), ['id' => $checkpoint->id]);
                $passed += (int)($result === check::PASS);
                $pending = $pending || $result === check::PENDING;
            }
            $mark->score = $checks ? $passed / count($checks) : 0.0;
            $mark->present = $pending ? null : (int)($mark->score * 100 >= $threshold);
            $DB->update_record('presence_mark', $mark);
            $anypending = $anypending || $pending;
        }
        $status = $anypending ? 'matching' : 'closed';
        $DB->set_field('presence_session', 'status', $status, ['id' => $sessionid]);
        if ($status === 'closed') {
            self::finalise($session, $session->status === 'closed');
        }
        return $status;
    }

    /** Grades, completion and the closed event once a session has no pending checks. */
    private static function finalise(\stdClass $session, bool $wasclosed): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/presence/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $presence = $DB->get_record('presence', ['id' => $session->presenceid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        presence_update_grades($presence);
        $completion = new \completion_info(get_course($presence->course));
        if ($completion->is_enabled($cm) == COMPLETION_TRACKING_AUTOMATIC) {
            foreach (array_keys(get_enrolled_users($context, 'mod/presence:mark', 0, 'u.id')) as $userid) {
                $completion->update_state($cm, COMPLETION_UNKNOWN, (int)$userid);
            }
        }
        if (!$wasclosed) {
            \mod_presence\event\session_closed::create(['objectid' => $session->id, 'context' => $context])->trigger();
        }
    }
}
