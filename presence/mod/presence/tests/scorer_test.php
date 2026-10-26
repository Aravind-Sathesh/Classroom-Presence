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

use mod_presence\local\check\check;
use mod_presence\local\check\registry;
use mod_presence\local\scorer;

/**
 * @covers \mod_presence\local\scorer
 * @covers \mod_presence\local\check\signature_check
 */
final class scorer_test extends \advanced_testcase {
    protected function tearDown(): void {
        registry::override_for_testing(null);
        parent::tearDown();
    }

    public function test_all_check_points_signed_correctly_means_present_and_graded(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $this->add_checkpoint($f, 'recheck', $f->session->slotstart + 900, $f->device->privbg);
        $sink = $this->redirectEvents();

        $this->assertSame('closed', scorer::score_session($f->session->id));

        $mark = $DB->get_record('presence_mark', ['id' => $f->mark->id]);
        $this->assertEqualsWithDelta(1.0, $mark->score, 0.0001);
        $this->assertEquals(1, $mark->present);
        $this->assertSame(0, $DB->count_records('presence_check', ['sessionid' => $f->session->id, 'passed' => 0]));
        $grade = grade_get_grades($f->course->id, 'mod', 'presence', $f->presence->id, $f->student->id);
        $this->assertEqualsWithDelta(100.0, $grade->items[0]->grades[$f->student->id]->grade, 0.001);
        $closed = array_filter($sink->get_events(), fn($e) => $e instanceof event\session_closed);
        $this->assertCount(1, $closed);
    }

    public function test_missed_recheck_and_wrong_key_count_as_failed(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $this->add_checkpoint($f, 'recheck', $f->session->slotstart + 900, null);              // Missed.
        $this->add_checkpoint($f, 'recheck', $f->session->slotstart + 1800, $f->device->privbio); // Wrong key.

        scorer::score_session($f->session->id);

        $mark = $DB->get_record('presence_mark', ['id' => $f->mark->id]);
        $this->assertEqualsWithDelta(1 / 3, $mark->score, 0.0001);
        $this->assertEquals(0, $mark->present);
    }

    public function test_check_points_due_after_the_end_are_ignored(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $this->add_checkpoint($f, 'recheck', $f->session->endedat + 60, null); // Teacher ended early.

        scorer::score_session($f->session->id);

        $this->assertEquals(1, $DB->get_field('presence_mark', 'present', ['id' => $f->mark->id]));
    }

    public function test_pending_check_holds_the_session_in_matching_until_rescored(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $pending = new class implements check {
            public function name(): string {
                return 'selfie';
            }
            public function enabled(): bool {
                return true;
            }
            public function evaluate(\stdClass $evidence, \stdClass $device, \stdClass $session): string {
                return check::PENDING;
            }
        };
        registry::override_for_testing([$pending]);
        $sink = $this->redirectEvents();

        $this->assertSame('matching', scorer::score_session($f->session->id));
        $this->assertNull($DB->get_field('presence_mark', 'present', ['id' => $f->mark->id]));
        $this->assertSame('matching', $DB->get_field('presence_session', 'status', ['id' => $f->session->id]));

        registry::override_for_testing(null);
        $this->assertSame('closed', scorer::score_session($f->session->id));
        $this->assertEquals(1, $DB->get_field('presence_mark', 'present', ['id' => $f->mark->id]));
        $closed = array_filter($sink->get_events(), fn($e) => $e instanceof event\session_closed);
        $this->assertCount(1, $closed);
    }

    public function test_combine(): void {
        $this->assertSame(check::PASS, scorer::combine(['a' => check::PASS, 'b' => check::SKIP]));
        $this->assertSame(check::FAIL, scorer::combine(['a' => check::PENDING, 'b' => check::FAIL]));
        $this->assertSame(check::PENDING, scorer::combine(['a' => check::PASS, 'b' => check::PENDING]));
        $this->assertSame(check::PASS, scorer::combine([]));
    }

    private function fixture(): \stdClass {
        $dg = $this->getDataGenerator();
        $f = new \stdClass();
        $f->course = $dg->create_course();
        $f->gen = $dg->get_plugin_generator('mod_presence');
        $f->presence = $dg->create_module('presence', ['course' => $f->course->id]);
        $f->student = $dg->create_and_enrol($f->course, 'student');
        $start = time() - 7200;
        $f->session = $f->gen->create_session(['presenceid' => $f->presence->id, 'slotstart' => $start,
            'slotend' => $start + 3000, 'status' => 'scoring', 'startedat' => $start, 'endedat' => $start + 3000,
            'secret' => str_repeat('ab', 32)]);
        $f->device = $f->gen->create_device($f->student->id);
        $f->mark = $f->gen->create_mark(['sessionid' => $f->session->id, 'userid' => $f->student->id,
            'deviceid' => $f->device->id]);
        return $f;
    }

    /** Adds a check point; signs its evidence with $key, or leaves it unanswered when $key is null. */
    private function add_checkpoint(\stdClass $f, string $kind, int $dueat, ?\OpenSSLAsymmetricKey $key): void {
        global $DB;
        $checkid = $DB->insert_record('presence_check', (object)['sessionid' => $f->session->id,
            'userid' => $f->student->id, 'kind' => $kind, 'dueat' => $dueat, 'receivedat' => 0,
            'evidenceid' => 0, 'passed' => null]);
        if ($key === null) {
            return;
        }
        $payload = json_encode(['v' => 1, 'kind' => $kind, 'session' => (int)$f->session->id,
            'device' => (int)$f->device->id, 'check' => (int)$checkid]);
        $evidenceid = $DB->insert_record('presence_evidence', (object)['sessionid' => $f->session->id,
            'deviceid' => $f->device->id, 'checkid' => $checkid, 'payload' => $payload,
            'signature' => \mod_presence_generator::sign($key, $payload),
            'sigkind' => $kind === 'mark' ? 'bio' : 'bg', 'receivedat' => $dueat, 'verdicts' => '']);
        $DB->set_field('presence_check', 'evidenceid', $evidenceid, ['id' => $checkid]);
    }
}
