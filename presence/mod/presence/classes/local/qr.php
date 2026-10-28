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
 * Rotating QR codes shown on the classroom screen, and marks from students who scan them.
 *
 * A code is "<window>.<mac>": the 10-second window it was shown in, signed with the session
 * secret. The scan page notes when the browser first opened the link; the gap from the
 * window's start is flagged when it is long, because a photo of the code forwarded to a
 * friend is opened late. Locations stay on the devices: the classroom screen puts its fix
 * in the link's fragment, which browsers never send, and the phone sends only the distance.
 */
final class qr {
    /** Seconds each code is shown for. */
    public const WINDOW = 10;

    /** The code for a window. */
    public static function token(\stdClass $session, int $window): string {
        return $window . '.' . substr(hash_hmac('sha256', "qr|$window", hex2bin($session->secret)), 0, 16);
    }

    /** The window a code was shown in, or null if this session did not show it while live. */
    public static function window_of(\stdClass $session, string $token): ?int {
        $window = session_manager::nonce_minute($token); // Same "<int>.<mac>" shape as nonces.
        if ($window === null || empty($session->secret) || !$session->startedat) {
            return null;
        }
        $at = $window * self::WINDOW;
        if ($at < $session->startedat - self::WINDOW || $at > ($session->endedat ?: time())) {
            return null;
        }
        return hash_equals(self::token($session, $window), $token) ? $window : null;
    }

    /** Signature binding the time a browser first opened a code to that code. */
    public static function opened_mac(\stdClass $session, string $token, int $openedat): string {
        return hash_hmac('sha256', "opened|$token|$openedat", hex2bin($session->secret));
    }

    /** Seconds between a code appearing and the link being opened, above which the mark is flagged. */
    public static function max_gap(): int {
        return (int)(get_config('mod_presence', 'qrmaxgap') ?: 20);
    }

    /**
     * Records a mark from a scanned code.
     *
     * @param \stdClass $session live session
     * @param int $userid student, already checked for mod/presence:mark
     * @param string $token the code scanned
     * @param int $openedat when this browser first opened the link
     * @param float|null $distance metres from the classroom screen, worked out on the phone
     * @param float|null $accuracy metres, the worse of the two location fixes
     * @param int $now
     * @return bool false when the student had already marked this slot
     */
    public static function record(\stdClass $session, int $userid, string $token, int $openedat,
            ?float $distance, ?float $accuracy, int $now): bool {
        global $DB;
        if ($session->status !== 'live') {
            throw new \moodle_exception('sessionnotlive', 'mod_presence');
        }
        $window = self::window_of($session, $token);
        if ($window === null) {
            throw new \moodle_exception('qrinvalid', 'mod_presence');
        }
        $courseid = (int)$DB->get_field('presence', 'course', ['id' => $session->presenceid], MUST_EXIST);
        if ($DB->record_exists('presence_mark', ['userid' => $userid, 'courseid' => $courseid,
                'slotstart' => $session->slotstart])) {
            return false;
        }
        $gap = max(0, $openedat - $window * self::WINDOW);
        $payload = ['v' => 1, 'qr' => ['token' => $token, 'gap' => $gap],
            'proximity' => $distance === null ? null : ['distance_m' => round($distance), 'acc_m' => round($accuracy ?? 0)]];

        $transaction = $DB->start_delegated_transaction();
        $DB->insert_record('presence_mark', (object)['sessionid' => $session->id, 'userid' => $userid,
            'courseid' => $courseid, 'slotstart' => $session->slotstart, 'deviceid' => 0, 'provisionalat' => $now,
            'flagged' => (int)($gap > self::max_gap())]);
        $checkid = $DB->insert_record('presence_check', (object)['sessionid' => $session->id, 'userid' => $userid,
            'kind' => 'mark', 'dueat' => $now, 'receivedat' => $now, 'evidenceid' => 0]);
        $evidence = (object)['sessionid' => $session->id, 'deviceid' => 0, 'checkid' => $checkid,
            'payload' => json_encode($payload), 'signature' => '', 'sigkind' => 'qr', 'receivedat' => $now];
        $evidence->verdicts = json_encode(scorer::evaluate_evidence($evidence, (object)['id' => 0], $session));
        $evidenceid = $DB->insert_record('presence_evidence', $evidence);
        $DB->set_field('presence_check', 'evidenceid', $evidenceid, ['id' => $checkid]);
        if ($gap > self::max_gap()) {
            $DB->insert_record('presence_flag', (object)['userid' => $userid, 'sessionid' => $session->id,
                'kind' => 'qrlate', 'detail' => get_string('qrlatedetail', 'mod_presence', $gap), 'status' => 'open',
                'timecreated' => $now]);
        }
        $transaction->allow_commit();
        return true;
    }
}
