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
 * Tests for timetable import and room lookup.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_presence;

use mod_presence\local\rooms;
use mod_presence\local\timetable;

/**
 * Tests for \mod_presence\local\timetable and \mod_presence\local\rooms.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(timetable::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(rooms::class)]
final class timetable_test extends \advanced_testcase {
    private const CSV_HEADER = "course,group,room,weekday,start,end,teacher,termstart,termend\n";

    public function test_expand_gives_one_slot_per_matching_weekday(): void {
        $tz = new \DateTimeZone('Asia/Kolkata');
        // 2026-11-02 and 2026-11-16 are Mondays.
        $slots = timetable::expand('Mon', '09:00', '09:50', '2026-11-02', '2026-11-16', $tz);
        $this->assertCount(3, $slots);
        $this->assertSame((new \DateTimeImmutable('2026-11-02 09:00', $tz))->getTimestamp(), $slots[0][0]);
        $this->assertSame(3000, $slots[0][1] - $slots[0][0]);
        $this->assertSame(14 * DAYSECS, $slots[2][0] - $slots[0][0]);
    }

    public function test_expand_rejects_bad_input(): void {
        $tz = new \DateTimeZone('UTC');
        foreach ([
            ['Funday', '09:00', '09:50', '2026-11-02', '2026-11-16'],
            ['Mon', '9am', '09:50', '2026-11-02', '2026-11-16'],
            ['Mon', '10:00', '09:00', '2026-11-02', '2026-11-16'],
            ['Mon', '09:00', '09:50', '2026-11-16', '2026-11-02'],
        ] as $args) {
            try {
                timetable::expand(...[...$args, $tz]);
                $this->fail('Expected rejection for ' . implode(',', $args));
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_import_creates_then_upserts_and_skips_started_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setTimezone('Asia/Kolkata');
        [$presence] = $this->setup_course();
        $row = "EEE F342,S1,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-16\n";

        $result = timetable::import(self::CSV_HEADER . $row);
        $this->assertSame(['created' => 3, 'updated' => 0, 'skipped' => 0, 'errors' => []], $result);
        $this->assertSame(3, $DB->count_records('event', ['modulename' => 'presence', 'instance' => $presence->id]));
        $sessions = array_values($DB->get_records('presence_session', ['presenceid' => $presence->id], 'slotstart'));
        $this->assertNotEmpty($sessions[0]->eventid);

        // Moving the room updates every scheduled session in place.
        $result = timetable::import(self::CSV_HEADER . str_replace('LT-1', 'LT-2', $row));
        $this->assertSame(['created' => 0, 'updated' => 3, 'skipped' => 0, 'errors' => []], $result);
        $lt2 = $DB->get_field('presence_room', 'id', ['name' => 'LT-2']);
        $this->assertSame(3, $DB->count_records('presence_session', ['roomid' => $lt2]));
        $this->assertSame(3, $DB->count_records('event', ['modulename' => 'presence', 'instance' => $presence->id]));

        // A session that already started is never touched.
        $DB->set_field('presence_session', 'status', 'live', ['id' => $sessions[0]->id]);
        $result = timetable::import(self::CSV_HEADER . $row);
        $this->assertSame(['created' => 0, 'updated' => 2, 'skipped' => 1, 'errors' => []], $result);
        $this->assertEquals($lt2, $DB->get_field('presence_session', 'roomid', ['id' => $sessions[0]->id]));
    }

    public function test_import_reports_row_errors_and_keeps_going(): void {
        $this->resetAfterTest();
        $this->setup_course();
        $csv = self::CSV_HEADER
            . "NOPE,S1,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-02\n"
            . "EEE F342,S9,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-02\n"
            . "EEE F342,S1,LT-1,Mon,09:00,09:50,ghost,2026-11-02,2026-11-02\n"
            . "EEE F342,S1,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-02\n";
        $result = timetable::import($csv);
        $this->assertSame(1, $result['created']);
        $this->assertStringContainsString('Unknown course', $result['errors'][2]);
        $this->assertStringContainsString('Unknown group', $result['errors'][3]);
        $this->assertStringContainsString('Unknown teacher', $result['errors'][4]);
    }

    public function test_import_rejects_wrong_header(): void {
        $this->resetAfterTest();
        $result = timetable::import("course,room\nX,Y\n");
        $this->assertSame(0, $result['created']);
        $this->assertArrayHasKey(1, $result['errors']);
    }

    /** @return array{0: \stdClass} the presence instance */
    private function setup_course(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['shortname' => 'EEE F342']);
        $presence = $gen->create_module('presence', ['course' => $course->id]);
        $gen->create_group(['courseid' => $course->id, 'idnumber' => 'S1', 'name' => 'S1']);
        $gen->create_user(['username' => 'prof']);
        return [$presence];
    }
}
