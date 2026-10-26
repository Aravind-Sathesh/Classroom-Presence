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

/**
 * Session lifecycle (scheduled → live → scoring → matching/closed), nonces and re-check times.
 */
final class session_manager {
    /** Seconds before the slot a teacher may start it. */
    public const START_EARLY = 600;
    /** Seconds after the slot a live session is closed automatically. */
    public const AUTO_CLOSE_AFTER = 600;
    /** Seconds after the end that queued bundles signed before the end are still accepted. */
    public const GRACE = 600;
    /** Seconds after a re-check is due that it can still be answered. */
    public const ANSWER_WINDOW = 120;
    /** Re-checks stay this far from the slot edges. */
    private const RECHECK_MARGIN = 300;

    /**
     * Starts a scheduled session.
     *
     * @param int $sessionid
     * @param int $userid teacher starting it; needs mod/presence:managesessions
     * @param int $now
     * @return \stdClass the live session record
     */
    public static function start(int $sessionid, int $userid, int $now): \stdClass {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
        $context = self::context_for($session);
        require_capability('mod/presence:managesessions', $context, $userid);
        if ($session->status !== 'scheduled') {
            throw new \moodle_exception('sessionnotscheduled', 'mod_presence');
        }
        if ($now < $session->slotstart - self::START_EARLY || $now > $session->slotend) {
            throw new \moodle_exception('sessionoutsidewindow', 'mod_presence');
        }
        $session->status = 'live';
        $session->secret = bin2hex(random_bytes(32));
        $session->rechecks = implode(',', self::draw_rechecks(max($now, (int)$session->slotstart), (int)$session->slotend));
        $session->startedat = $now;
        $DB->update_record('presence_session', $session);
        \mod_presence\event\session_started::create(
            ['objectid' => $session->id, 'context' => $context, 'userid' => $userid])->trigger();
        return $session;
    }

    /**
     * Ends a live session and queues scoring for the end of the grace period.
     *
     * @param int $sessionid
     * @param int $userid teacher ending it, or 0 when the system closes it
     * @param int $now
     */
    public static function end(int $sessionid, int $userid, int $now): void {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
        if ($userid) {
            require_capability('mod/presence:managesessions', self::context_for($session), $userid);
        }
        if ($session->status !== 'live') {
            throw new \moodle_exception('sessionnotlive', 'mod_presence');
        }
        $DB->update_record('presence_session', (object)['id' => $session->id, 'status' => 'scoring', 'endedat' => $now]);
        $task = new \mod_presence\task\score_session();
        $task->set_custom_data(['sessionid' => (int)$session->id]);
        $task->set_next_run_time($now + self::GRACE);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Two or three random times inside [from + margin, to - margin], or none if the window is too short.
     *
     * @return int[] sorted timestamps
     */
    public static function draw_rechecks(int $from, int $to): array {
        $low = $from + self::RECHECK_MARGIN;
        $high = $to - self::RECHECK_MARGIN;
        if ($high - $low < 60) {
            return [];
        }
        $times = [];
        for ($i = random_int(2, 3); $i > 0; $i--) {
            $times[] = random_int($low, $high);
        }
        sort($times);
        return $times;
    }

    /** @return int[] the session's re-check timestamps */
    public static function recheck_times(\stdClass $session): array {
        return array_map('intval', array_filter(explode(',', (string)$session->rechecks)));
    }

    /** Module context of the activity a session belongs to. */
    public static function context_for(\stdClass $session): \context_module {
        $cm = get_coursemodule_from_instance('presence', $session->presenceid, 0, false, MUST_EXIST);
        return \context_module::instance($cm->id);
    }

    /** Whether the session takes evidence right now: live, or within the grace period after the end. */
    public static function accepting(\stdClass $session, int $now): bool {
        return $session->status === 'live'
            || ($session->status === 'scoring' && $now <= $session->endedat + self::GRACE);
    }

    /**
     * Nonce the app must put in its next bundle: "<minute>.<hmac>", bound to session, device and minute.
     */
    public static function nonce(\stdClass $session, int $deviceid, int $now): string {
        return self::nonce_for_minute($session, $deviceid, intdiv($now, 60));
    }

    /**
     * Whether a nonce was issued by this session for this device, between its start and its end (or now).
     */
    public static function verify_nonce(\stdClass $session, int $deviceid, string $nonce, int $now): bool {
        $minute = self::nonce_minute($nonce);
        if ($minute === null || empty($session->secret)) {
            return false;
        }
        $latest = $session->endedat ?: $now;
        $at = $minute * 60;
        if ($at < $session->startedat - 60 || $at > $latest) {
            return false;
        }
        return hash_equals(self::nonce_for_minute($session, $deviceid, $minute), $nonce);
    }

    /** The minute a nonce was issued in, or null if it isn't shaped like a nonce. */
    public static function nonce_minute(string $nonce): ?int {
        $parts = explode('.', $nonce, 2);
        return (count($parts) === 2 && ctype_digit($parts[0])) ? (int)$parts[0] : null;
    }

    private static function nonce_for_minute(\stdClass $session, int $deviceid, int $minute): string {
        return $minute . '.' . hash_hmac('sha256', "$deviceid|$minute", hex2bin($session->secret));
    }
}
