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

use mod_presence\local\grades;

/**
 * @covers \mod_presence\local\grades
 * @covers \mod_presence\completion\custom_completion
 */
final class grades_test extends \advanced_testcase {
    public function test_percent_counts_own_group_sessions_and_caps_cross_section_marks(): void {
        $this->resetAfterTest();
        $f = $this->fixture();
        // s1 (group A): present in A1, absent in A2.
        $f->gen->create_mark(['sessionid' => $f->a1->id, 'userid' => $f->s1->id, 'present' => 1, 'score' => 1]);
        $f->gen->create_mark(['sessionid' => $f->a2->id, 'userid' => $f->s1->id, 'present' => 0, 'score' => 0]);
        // s2 (group B): attended B1.
        $f->gen->create_mark(['sessionid' => $f->b1->id, 'userid' => $f->s2->id, 'present' => 1, 'score' => 1]);
        // s3 (group A): attended A1, A2 and another section's B1. The cap keeps it at 100.
        foreach ([$f->a1, $f->a2, $f->b1] as $s) {
            $f->gen->create_mark(['sessionid' => $s->id, 'userid' => $f->s3->id, 'present' => 1, 'score' => 1]);
        }
        $this->assertEqualsWithDelta(50.0, grades::attended_percent($f->presence->id, $f->s1->id), 0.001);
        $this->assertEqualsWithDelta(100.0, grades::attended_percent($f->presence->id, $f->s2->id), 0.001);
        $this->assertEqualsWithDelta(100.0, grades::attended_percent($f->presence->id, $f->s3->id), 0.001);
        $this->assertNull(grades::attended_percent($f->presence->id, $f->nogroup->id));
    }

    public function test_compute_scales_to_grade_max_and_ignores_open_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $f->gen->create_mark(['sessionid' => $f->a1->id, 'userid' => $f->s1->id, 'present' => 1, 'score' => 1]);
        $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupa->id,
            'slotstart' => time(), 'status' => 'live']);
        $DB->set_field('presence', 'grade', 10, ['id' => $f->presence->id]);
        $presence = $DB->get_record('presence', ['id' => $f->presence->id]);

        $grades = grades::compute($presence, $f->s1->id);
        $this->assertEqualsWithDelta(5.0, $grades[$f->s1->id]->rawgrade, 0.001);
    }

    public function test_custom_completion_uses_the_percentage(): void {
        $this->resetAfterTest();
        $f = $this->fixture(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionattended' => 60]);
        $f->gen->create_mark(['sessionid' => $f->a1->id, 'userid' => $f->s1->id, 'present' => 1, 'score' => 1]);
        $f->gen->create_mark(['sessionid' => $f->b1->id, 'userid' => $f->s2->id, 'present' => 1, 'score' => 1]);
        $cm = get_fast_modinfo($f->course)->get_cm($f->presence->cmid);

        $s1 = new completion\custom_completion($cm, (int)$f->s1->id);
        $s2 = new completion\custom_completion($cm, (int)$f->s2->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $s1->get_state('completionattended')); // 50% < 60%.
        $this->assertSame(COMPLETION_COMPLETE, $s2->get_state('completionattended'));   // 100%.
    }

    /**
     * Course with groups A and B, three closed sessions (A1, A2 for A, B1 for B), and four students:
     * s1, s3 in A, s2 in B, nogroup in neither.
     */
    private function fixture(array $presenceoptions = []): \stdClass {
        $dg = $this->getDataGenerator();
        $f = new \stdClass();
        $f->course = $dg->create_course(['enablecompletion' => 1]);
        $f->gen = $dg->get_plugin_generator('mod_presence');
        $f->presence = $dg->create_module('presence', ['course' => $f->course->id] + $presenceoptions);
        $f->groupa = $dg->create_group(['courseid' => $f->course->id]);
        $f->groupb = $dg->create_group(['courseid' => $f->course->id]);
        foreach (['s1' => $f->groupa, 's2' => $f->groupb, 's3' => $f->groupa, 'nogroup' => null] as $name => $group) {
            $f->$name = $dg->create_and_enrol($f->course, 'student');
            if ($group) {
                $dg->create_group_member(['groupid' => $group->id, 'userid' => $f->$name->id]);
            }
        }
        $t = time() - WEEKSECS;
        $f->a1 = $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupa->id, 'slotstart' => $t, 'status' => 'closed']);
        $f->a2 = $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupa->id, 'slotstart' => $t + DAYSECS, 'status' => 'closed']);
        $f->b1 = $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupb->id, 'slotstart' => $t + 2 * DAYSECS, 'status' => 'closed']);
        return $f;
    }
}
