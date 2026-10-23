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
 * lib_test.php
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_presence;

/**
 * Tests for the activity lifecycle callbacks in lib.php.
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('presence_delete_instance')]
final class lib_test extends \advanced_testcase {
    public function test_create_and_delete_instance_removes_sessions(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/presence/lib.php');
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_presence_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_presence');
        $presence = $gen->create_instance(['course' => $course->id]);
        $session = $gen->create_session(['presenceid' => $presence->id]);
        $student = $this->getDataGenerator()->create_user();
        $gen->create_mark(['sessionid' => $session->id, 'userid' => $student->id]);

        $this->assertTrue($DB->record_exists('presence', ['id' => $presence->id]));
        $this->assertEquals(100, $DB->get_field('presence', 'grade', ['id' => $presence->id]));

        $this->assertTrue(presence_delete_instance($presence->id));

        $this->assertFalse($DB->record_exists('presence', ['id' => $presence->id]));
        $this->assertFalse($DB->record_exists('presence_session', ['id' => $session->id]));
        $this->assertFalse($DB->record_exists('presence_mark', ['sessionid' => $session->id]));
    }

    public function test_generator_device_keys_sign_and_verify(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        /** @var \mod_presence_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_presence');
        $device = $gen->create_device($user->id);

        $sig = base64_decode(\mod_presence_generator::sign($device->privbio, 'hello'));
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($device->pubkeybio, 64, "\n") . "-----END PUBLIC KEY-----\n";
        $this->assertSame(1, openssl_verify('hello', $sig, $pem, OPENSSL_ALGO_SHA256));
        $this->assertSame('active', $device->status);
    }
}
