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
 * Tests for the attendance report and student view data.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_presence;

use mod_presence\local\report;

/**
 * Tests for \mod_presence\local\report.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(report::class)]
final class report_test extends \advanced_testcase {
    public function test_rows_and_student_view_count_absences_and_other_sections(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('mod_presence');
        $course = $dg->create_course();
        $presence = $dg->create_module('presence', ['course' => $course->id]);
        $groupa = $dg->create_group(['courseid' => $course->id]);
        $groupb = $dg->create_group(['courseid' => $course->id]);
        $present = $dg->create_and_enrol($course, 'student');
        $missing = $dg->create_and_enrol($course, 'student');
        $visitor = $dg->create_and_enrol($course, 'student');
        $dg->create_group_member(['groupid' => $groupa->id, 'userid' => $present->id]);
        $dg->create_group_member(['groupid' => $groupa->id, 'userid' => $missing->id]);
        $dg->create_group_member(['groupid' => $groupb->id, 'userid' => $visitor->id]);
        $a = $gen->create_session(['presenceid' => $presence->id, 'groupid' => $groupa->id,
            'slotstart' => time() - DAYSECS, 'status' => 'closed']);
        $b = $gen->create_session(['presenceid' => $presence->id, 'groupid' => $groupb->id,
            'slotstart' => time() - DAYSECS + 3600, 'status' => 'closed']);
        $gen->create_mark(['sessionid' => $a->id, 'userid' => $present->id, 'score' => 1, 'present' => 1]);
        // Marked into the other section's lecture: shows in that report, still absent from their own.
        $gen->create_mark(['sessionid' => $a->id, 'userid' => $visitor->id, 'score' => 1, 'present' => 1]);

        $rows = [];
        foreach (report::rows($a, $presence, \context_module::instance($presence->cmid)) as $row) {
            $rows[$row['user']->id] = $row;
        }
        $this->assertSame(['present', false], [$rows[$present->id]['result'], $rows[$present->id]['review']]);
        $this->assertSame(['absent', true], [$rows[$missing->id]['result'], $rows[$missing->id]['review']]);
        $this->assertSame('present', $rows[$visitor->id]['result']);

        $sessions = report::student_sessions($presence, (int)$missing->id);
        $this->assertSame([(int)$a->id], array_map('intval', array_keys($sessions)));
        $this->assertSame([0, 1], report::student_attendance($sessions));

        $sessions = report::student_sessions($presence, (int)$visitor->id);
        $this->assertCount(2, $sessions);
        $this->assertSame([1, 1], report::student_attendance($sessions));
    }
}
