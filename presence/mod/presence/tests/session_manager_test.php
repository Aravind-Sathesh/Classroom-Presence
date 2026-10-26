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

use mod_presence\local\session_manager;

/**
 * @covers \mod_presence\local\session_manager
 * @covers \mod_presence\task\close_sessions
 */
final class session_manager_test extends \advanced_testcase {
    public function test_start_makes_the_session_live_with_secret_and_rechecks(): void {
        $this->resetAfterTest();
        $f = $this->fixture(time() + 300);
        $sink = $this->redirectEvents();

        $session = session_manager::start($f->session->id, $f->teacher->id, time());

        $this->assertSame('live', $session->status);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $session->secret);
        $times = session_manager::recheck_times($session);
        $this->assertGreaterThanOrEqual(2, count($times));
        $this->assertLessThanOrEqual(3, count($times));
        foreach ($times as $t) {
            $this->assertGreaterThanOrEqual($f->session->slotstart + 300, $t);
            $this->assertLessThanOrEqual($f->session->slotend - 300, $t);
        }
        $started = array_filter($sink->get_events(), fn($e) => $e instanceof event\session_started);
        $this->assertCount(1, $started);
    }

    public function test_start_is_refused_outside_the_window_twice_or_without_capability(): void {
        $this->resetAfterTest();
        $f = $this->fixture(time() + 3600);
        try {
            session_manager::start($f->session->id, $f->teacher->id, time());
            $this->fail('Started an hour early');
        } catch (\moodle_exception $e) {
            $this->assertSame('sessionoutsidewindow', $e->errorcode);
        }
        $now = $f->session->slotstart;
        try {
            session_manager::start($f->session->id, $f->student->id, $now);
            $this->fail('Student started a session');
        } catch (\required_capability_exception $e) {
            // Moodle 5.3 puts the capability lang string in the message, not the capability name.
            $this->assertStringContainsString('Start and end sessions', $e->getMessage());
        }
        session_manager::start($f->session->id, $f->teacher->id, $now);
        $this->expectExceptionObject(new \moodle_exception('sessionnotscheduled', 'mod_presence'));
        session_manager::start($f->session->id, $f->teacher->id, $now);
    }

    public function test_short_slot_gets_no_rechecks(): void {
        $this->assertSame([], session_manager::draw_rechecks(1000, 1500));
    }

    public function test_end_queues_scoring_after_the_grace_period(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture(time());
        session_manager::start($f->session->id, $f->teacher->id, time());
        $now = time() + 1200;

        session_manager::end($f->session->id, $f->teacher->id, $now);

        $session = $DB->get_record('presence_session', ['id' => $f->session->id]);
        $this->assertSame('scoring', $session->status);
        $this->assertEquals($now, $session->endedat);
        $tasks = \core\task\manager::get_adhoc_tasks('\\mod_presence\\task\\score_session');
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assertEquals($now + session_manager::GRACE, $task->get_next_run_time());
        $this->assertEquals($f->session->id, $task->get_custom_data()->sessionid);
    }

    public function test_nonce_round_trip_and_rejections(): void {
        $this->resetAfterTest();
        $f = $this->fixture(time());
        $now = time();
        $session = session_manager::start($f->session->id, $f->teacher->id, $now);

        $nonce = session_manager::nonce($session, 7, $now);
        $this->assertTrue(session_manager::verify_nonce($session, 7, $nonce, $now + 30));
        $this->assertSame(intdiv($now, 60), session_manager::nonce_minute($nonce));
        $this->assertFalse(session_manager::verify_nonce($session, 8, $nonce, $now));        // Other device.
        $this->assertFalse(session_manager::verify_nonce($session, 7, $nonce . 'x', $now));  // Tampered.
        $this->assertFalse(session_manager::verify_nonce($session, 7, 'garbage', $now));
        $future = session_manager::nonce($session, 7, $now + 600);
        $this->assertFalse(session_manager::verify_nonce($session, 7, $future, $now));      // From the future.
        $session->endedat = $now + 120;
        $late = session_manager::nonce($session, 7, $now + 300);
        $this->assertFalse(session_manager::verify_nonce($session, 7, $late, $now + 400));  // After the end.
    }

    public function test_accepting(): void {
        $now = 100000;
        $this->assertTrue(session_manager::accepting((object)['status' => 'live', 'endedat' => 0], $now));
        $this->assertTrue(session_manager::accepting((object)['status' => 'scoring', 'endedat' => $now - 599], $now));
        $this->assertFalse(session_manager::accepting((object)['status' => 'scoring', 'endedat' => $now - 601], $now));
        $this->assertFalse(session_manager::accepting((object)['status' => 'scheduled', 'endedat' => 0], $now));
        $this->assertFalse(session_manager::accepting((object)['status' => 'closed', 'endedat' => $now], $now));
    }

    public function test_close_sessions_task_ends_overdue_live_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture(time() - 7200);
        $DB->update_record('presence_session', (object)['id' => $f->session->id, 'status' => 'live',
            'startedat' => time() - 7200, 'secret' => str_repeat('ab', 32)]);

        (new task\close_sessions())->execute();

        $this->assertSame('scoring', $DB->get_field('presence_session', 'status', ['id' => $f->session->id]));
    }

    private function fixture(int $slotstart): \stdClass {
        $dg = $this->getDataGenerator();
        $f = new \stdClass();
        $f->course = $dg->create_course();
        $f->presence = $dg->create_module('presence', ['course' => $f->course->id]);
        $f->teacher = $dg->create_and_enrol($f->course, 'editingteacher');
        $f->student = $dg->create_and_enrol($f->course, 'student');
        $f->session = $dg->get_plugin_generator('mod_presence')->create_session([
            'presenceid' => $f->presence->id, 'slotstart' => $slotstart, 'slotend' => $slotstart + 3000,
            'teacherid' => $f->teacher->id,
        ]);
        return $f;
    }
}
