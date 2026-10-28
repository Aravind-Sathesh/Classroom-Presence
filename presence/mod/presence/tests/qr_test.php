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

namespace mod_presence;

use mod_presence\local\qr;
use mod_presence\local\scorer;
use mod_presence\local\session_manager;

/**
 * @covers \mod_presence\local\qr
 * @covers \mod_presence\local\check\qr_check
 * @covers \mod_presence\local\check\proximity_check
 */
final class qr_test extends \advanced_testcase {
    public function test_tokens_round_trip_and_reject_tampered_or_foreign_codes(): void {
        $this->resetAfterTest();
        [$session] = $this->live_session();
        $window = intdiv(time(), qr::WINDOW);
        $token = qr::token($session, $window);

        $this->assertSame($window, qr::window_of($session, $token));
        $this->assertNull(qr::window_of($session, $token . '0'));
        $this->assertNull(qr::window_of($session, qr::token($session, $window + 100)));  // From the future.
        $other = clone $session;
        $other->secret = str_repeat('cd', 32);
        $this->assertNull(qr::window_of($other, $token));
    }

    public function test_quick_scan_nearby_marks_cleanly_and_scores_present(): void {
        global $DB;
        $this->resetAfterTest();
        [$session, $student] = $this->live_session();
        $window = intdiv(time(), qr::WINDOW);

        $this->assertTrue(qr::record($session, $student->id, qr::token($session, $window),
            $window * qr::WINDOW + 6, 18.0, 30.0, time()));

        $mark = $DB->get_record('presence_mark', ['sessionid' => $session->id, 'userid' => $student->id], '*', MUST_EXIST);
        $this->assertEquals(0, $mark->flagged);
        $evidence = $DB->get_record('presence_evidence', ['sessionid' => $session->id], '*', MUST_EXIST);
        $this->assertSame(['signature' => 'skip', 'qr' => 'pass', 'location' => 'pass'], json_decode($evidence->verdicts, true));
        $this->assertSame(0, $DB->count_records('presence_flag'));

        session_manager::end($session->id, 0, time());
        $this->assertSame('closed', scorer::score_session($session->id));
        $this->assertEquals(1, $DB->get_field('presence_mark', 'present', ['id' => $mark->id]));
    }

    public function test_late_open_is_flagged_far_phone_fails_and_second_scan_is_refused(): void {
        global $DB;
        $this->resetAfterTest();
        [$session, $student] = $this->live_session();
        $session->startedat -= 300;
        $DB->update_record('presence_session', $session);
        $window = intdiv(time(), qr::WINDOW) - 6;
        $token = qr::token($session, $window);

        $this->assertTrue(qr::record($session, $student->id, $token, $window * qr::WINDOW + 60, 900.0, 40.0, time()));
        $this->assertFalse(qr::record($session, $student->id, $token, time(), 5.0, 5.0, time()));

        $this->assertEquals(1, $DB->get_field('presence_mark', 'flagged', ['sessionid' => $session->id]));
        $this->assertSame('qrlate', $DB->get_field('presence_flag', 'kind', ['sessionid' => $session->id]));
        $verdicts = json_decode($DB->get_field('presence_evidence', 'verdicts', ['sessionid' => $session->id]), true);
        $this->assertSame('fail', $verdicts['location']);
        $this->assertSame(1, $DB->count_records('presence_mark'));
    }

    public function test_coarse_or_missing_location_is_not_evaluated(): void {
        global $DB;
        $this->resetAfterTest();
        [$session, $student] = $this->live_session();
        $other = $this->getDataGenerator()->create_and_enrol(get_course($DB->get_field('presence', 'course',
            ['id' => $session->presenceid])), 'student');
        $token = qr::token($session, intdiv(time(), qr::WINDOW));

        qr::record($session, $student->id, $token, time(), 3000.0, 5000.0, time());
        qr::record($session, $other->id, $token, time(), null, null, time());

        foreach ($DB->get_fieldset_select('presence_evidence', 'verdicts', 'sessionid = ?', [$session->id]) as $v) {
            $this->assertSame('skip', json_decode($v, true)['location']);
        }
    }

    /** @return array{0: \stdClass, 1: \stdClass} live session, enrolled student */
    private function live_session(): array {
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $presence = $dg->create_module('presence', ['course' => $course->id]);
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $student = $dg->create_and_enrol($course, 'student');
        $session = $dg->get_plugin_generator('mod_presence')->create_session([
            'presenceid' => $presence->id, 'slotstart' => time() - 120, 'teacherid' => $teacher->id]);
        return [session_manager::start($session->id, $teacher->id, time()), $student];
    }
}
