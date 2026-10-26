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
 * Attendance percentage per student, and the gradebook values derived from it.
 */
final class grades {
    /**
     * Share of the student's lectures they were present for.
     *
     * The denominator is the closed sessions for the student's own groups plus ungrouped
     * ones. The numerator is present marks in any closed session of the instance (marking in
     * another section counts), capped at the denominator.
     *
     * @param int $presenceid
     * @param int $userid
     * @return float|null 0–100, or null when there is nothing closed to count yet
     */
    public static function attended_percent(int $presenceid, int $userid): ?float {
        global $DB;
        $expected = $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {presence_session} s
              WHERE s.presenceid = :presenceid AND s.status = 'closed'
                AND (s.groupid = 0 OR s.groupid IN (SELECT gm.groupid FROM {groups_members} gm WHERE gm.userid = :userid))",
            ['presenceid' => $presenceid, 'userid' => $userid]);
        if (!$expected) {
            return null;
        }
        $present = $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {presence_mark} m
               JOIN {presence_session} s ON s.id = m.sessionid
              WHERE s.presenceid = :presenceid AND s.status = 'closed' AND m.userid = :userid AND m.present = 1",
            ['presenceid' => $presenceid, 'userid' => $userid]);
        return 100.0 * min($present, $expected) / $expected;
    }

    /**
     * Gradebook values for one student or every student who can mark.
     *
     * @param \stdClass $presence instance record (needs id, course, grade)
     * @param int $userid 0 for everyone
     * @return array<int, \stdClass> keyed by user id, each {userid, rawgrade}
     */
    public static function compute(\stdClass $presence, int $userid = 0): array {
        $cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
        $userids = $userid ? [$userid]
            : array_keys(get_enrolled_users(\context_module::instance($cm->id), 'mod/presence:mark', 0, 'u.id'));
        $grades = [];
        // ponytail: two count queries per student; batch into one grouped query if a course passes ~2000 students.
        foreach ($userids as $id) {
            $percent = self::attended_percent((int)$presence->id, (int)$id);
            $grades[$id] = (object)[
                'userid' => $id,
                'rawgrade' => $percent === null ? null : $percent * $presence->grade / 100,
            ];
        }
        return $grades;
    }
}
