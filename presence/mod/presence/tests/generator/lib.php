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
 * lib.php
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Data generator for mod_presence. Writes rows directly so tests can set up any state.
 */
class mod_presence_generator extends testing_module_generator {
    /** @var int rooms created so far, for unique default names */
    private int $roomcount = 0;

    public function create_instance($record = null, ?array $options = null) {
        $record = (object)(array)$record;
        $record->grade = $record->grade ?? 100;
        $record->completionattended = $record->completionattended ?? 0;
        return parent::create_instance($record, (array)$options);
    }

    public function create_room(array $record = []): stdClass {
        global $DB;
        $this->roomcount++;
        $room = (object)array_merge([
            'name' => 'Room ' . $this->roomcount, 'capacity' => null, 'ultrasonicok' => 0, 'testedat' => 0,
            'fallbackrate' => 0, 'fallbackflagged' => 0, 'timemodified' => time(),
        ], $record);
        $room->id = $DB->insert_record('presence_room', $room);
        return $room;
    }

    public function create_session(array $record): stdClass {
        global $DB;
        if (empty($record['roomid'])) {
            $record['roomid'] = $this->create_room()->id;
        }
        $start = $record['slotstart'] ?? time();
        $session = (object)array_merge([
            'groupid' => 0, 'slotstart' => $start, 'slotend' => $start + 3000, 'teacherid' => 0,
            'status' => 'scheduled', 'secret' => null, 'rechecks' => null,
            'startedat' => 0, 'endedat' => 0, 'eventid' => 0,
        ], $record);
        $session->id = $DB->insert_record('presence_session', $session);
        return $session;
    }

    public function create_device(int $userid, array $record = []): stdClass {
        global $DB;
        $bio = self::new_key();
        $bg = self::new_key();
        $pubbio = self::spki($bio);
        $device = (object)array_merge([
            'userid' => $userid, 'platform' => 'android', 'model' => 'Pixel 8',
            'pubkeybio' => $pubbio, 'pubkeybg' => self::spki($bg), 'pubkeyhash' => hash('sha256', $pubbio),
            'blekey' => bin2hex(random_bytes(32)), 'atteststatus' => 'unchecked', 'route' => 'ultrasonic',
            'status' => 'active', 'approvedby' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ], $record);
        $device->id = $DB->insert_record('presence_device', $device);
        $device->privbio = $bio;
        $device->privbg = $bg;
        return $device;
    }

    public function create_mark(array $record): stdClass {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $record['sessionid']], '*', MUST_EXIST);
        $courseid = $DB->get_field('presence', 'course', ['id' => $session->presenceid], MUST_EXIST);
        $mark = (object)array_merge([
            'courseid' => $courseid, 'slotstart' => $session->slotstart, 'deviceid' => 0,
            'provisionalat' => time(), 'score' => null, 'present' => null, 'flagged' => 0,
        ], $record);
        $mark->id = $DB->insert_record('presence_mark', $mark);
        return $mark;
    }

    /** New P-256 private key. */
    public static function new_key(): OpenSSLAsymmetricKey {
        return openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    }

    /** Base64 DER SubjectPublicKeyInfo for a key, the format the app sends. */
    public static function spki(OpenSSLAsymmetricKey $key): string {
        return preg_replace('/-----[A-Z ]+-----|\s/', '', openssl_pkey_get_details($key)['key']);
    }

    /** Base64 DER ECDSA-SHA256 signature, the format the app sends. */
    public static function sign(OpenSSLAsymmetricKey $key, string $data): string {
        openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }
}
