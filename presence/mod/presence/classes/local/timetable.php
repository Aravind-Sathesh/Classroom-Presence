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
 * Semester timetable import.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_presence\local;

/**
 * Semester timetable import: one CSV row becomes one session per week of the term.
 */
final class timetable {
    /** Required CSV header, in order. */
    public const COLUMNS = ['course', 'group', 'room', 'weekday', 'start', 'end', 'teacher', 'termstart', 'termend'];

    private const WEEKDAYS = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];

    /**
     * Every occurrence of a weekly slot within the term.
     *
     * @param string $weekday Mon..Sun (first three letters are enough, any case)
     * @param string $start HH:MM
     * @param string $end HH:MM, after $start
     * @param string $termstart YYYY-MM-DD
     * @param string $termend YYYY-MM-DD, on or after $termstart
     * @param \DateTimeZone $tz timezone the times are written in
     * @return array<int, array{0: int, 1: int}> [slotstart, slotend] pairs
     */
    public static function expand(string $weekday, string $start, string $end, string $termstart,
            string $termend, \DateTimeZone $tz): array {
        $dow = self::WEEKDAYS[strtolower(substr(trim($weekday), 0, 3))] ?? null;
        if ($dow === null) {
            throw new \InvalidArgumentException("Unknown weekday '$weekday'");
        }
        foreach ([$start, $end] as $time) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                throw new \InvalidArgumentException("Time '$time' must be HH:MM");
            }
        }
        if ($end <= $start) {
            throw new \InvalidArgumentException('End time must be after start time');
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $termstart, $tz);
        $last = \DateTimeImmutable::createFromFormat('!Y-m-d', $termend, $tz);
        if (!$day || !$last || $last < $day) {
            throw new \InvalidArgumentException('Term dates must be YYYY-MM-DD with the end on or after the start');
        }
        $slots = [];
        for (; $day <= $last; $day = $day->modify('+1 day')) {
            if ((int)$day->format('N') !== $dow) {
                continue;
            }
            $date = $day->format('Y-m-d');
            $slots[] = [
                (new \DateTimeImmutable("$date $start", $tz))->getTimestamp(),
                (new \DateTimeImmutable("$date $end", $tz))->getTimestamp(),
            ];
        }
        return $slots;
    }

    /**
     * Imports a timetable CSV. Rows are independent: a bad row is reported and skipped.
     * Re-importing updates scheduled sessions in place and never touches started ones.
     *
     * @param string $csv file contents, header row first
     * @return array{created: int, updated: int, skipped: int, errors: array<int, string>} errors keyed by line number
     */
    public static function import(string $csv): array {
        global $DB;
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $tz = \core_date::get_server_timezone_object();
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));
        $header = array_map(fn($h) => strtolower(trim($h)), str_getcsv((string)array_shift($lines)));
        if ($header !== self::COLUMNS) {
            $result['errors'][1] = 'Header must be: ' . implode(',', self::COLUMNS);
            return $result;
        }
        foreach ($lines as $i => $line) {
            $lineno = $i + 2;
            if (trim($line) === '') {
                continue;
            }
            $cells = array_map('trim', str_getcsv($line));
            if (count($cells) !== count(self::COLUMNS)) {
                $result['errors'][$lineno] = 'Expected ' . count(self::COLUMNS) . ' columns';
                continue;
            }
            $row = array_combine(self::COLUMNS, $cells);
            try {
                [$presence, $groupid, $teacherid] = self::resolve($row);
                $slots = self::expand($row['weekday'], $row['start'], $row['end'], $row['termstart'], $row['termend'], $tz);
                $roomid = rooms::get_or_create($row['room']);
            } catch (\InvalidArgumentException $e) {
                $result['errors'][$lineno] = $e->getMessage();
                continue;
            }
            foreach ($slots as [$slotstart, $slotend]) {
                $key = ['presenceid' => $presence->id, 'groupid' => $groupid, 'slotstart' => $slotstart];
                $existing = $DB->get_record('presence_session', $key);
                if ($existing && $existing->status !== 'scheduled') {
                    $result['skipped']++;
                    continue;
                }
                $session = (object)($key + ['slotend' => $slotend, 'roomid' => $roomid, 'teacherid' => $teacherid]);
                if ($existing) {
                    $session->id = $existing->id;
                    $session->eventid = $existing->eventid;
                    $DB->update_record('presence_session', $session);
                    $result['updated']++;
                } else {
                    $session->status = 'scheduled';
                    $session->eventid = 0;
                    $session->id = $DB->insert_record('presence_session', $session);
                    $result['created']++;
                }
                self::sync_event($session, $presence);
            }
        }
        return $result;
    }

    /**
     * Creates or updates the calendar event for one session.
     *
     * @param \stdClass $session needs id, groupid, slotstart, slotend, eventid
     * @param \stdClass $presence needs id, course, name
     */
    public static function sync_event(\stdClass $session, \stdClass $presence): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $event = (object)[
            'name' => get_string('sessionevent', 'mod_presence', format_string($presence->name)),
            'description' => '',
            'format' => FORMAT_HTML,
            'courseid' => $presence->course,
            'groupid' => $session->groupid,
            'userid' => 0,
            'modulename' => 'presence',
            'instance' => $presence->id,
            'eventtype' => 'session',
            'type' => CALENDAR_EVENT_TYPE_STANDARD,
            'timestart' => $session->slotstart,
            'timeduration' => $session->slotend - $session->slotstart,
            'visible' => 1,
        ];
        if (!empty($session->eventid) && $DB->record_exists('event', ['id' => $session->eventid])) {
            $event->id = $session->eventid;
            \calendar_event::load($session->eventid)->update($event, false);
            return;
        }
        $created = \calendar_event::create($event, false);
        $DB->set_field('presence_session', 'eventid', $created->id, ['id' => $session->id]);
    }

    /**
     * Re-creates calendar events for every scheduled session of an instance (used after restore).
     *
     * @param int $presenceid
     */
    public static function sync_events_for_instance(int $presenceid): void {
        global $DB;
        $presence = $DB->get_record('presence', ['id' => $presenceid], '*', MUST_EXIST);
        foreach ($DB->get_records('presence_session', ['presenceid' => $presenceid, 'status' => 'scheduled']) as $session) {
            self::sync_event($session, $presence);
        }
    }

    /**
     * Looks up the course's Presence instance, the group and the teacher for one row.
     *
     * @param array<string, string> $row
     * @return array{0: \stdClass, 1: int, 2: int} [presence, groupid, teacherid]
     */
    private static function resolve(array $row): array {
        global $CFG, $DB;
        $course = $DB->get_record('course', ['shortname' => $row['course']], 'id');
        if (!$course) {
            throw new \InvalidArgumentException("Unknown course '{$row['course']}'");
        }
        $presences = $DB->get_records('presence', ['course' => $course->id], 'id', '*', 0, 1);
        if (!$presences) {
            throw new \InvalidArgumentException("Course '{$row['course']}' has no Presence activity");
        }
        $groupid = 0;
        if ($row['group'] !== '') {
            $groupid = (int)$DB->get_field('groups', 'id', ['courseid' => $course->id, 'idnumber' => $row['group']]);
            if (!$groupid) {
                throw new \InvalidArgumentException("Unknown group '{$row['group']}' in course '{$row['course']}'");
            }
        }
        $teacherid = (int)$DB->get_field('user', 'id',
            ['username' => $row['teacher'], 'deleted' => 0, 'mnethostid' => $CFG->mnet_localhost_id]);
        if (!$teacherid) {
            throw new \InvalidArgumentException("Unknown teacher '{$row['teacher']}'");
        }
        if ($row['room'] === '') {
            throw new \InvalidArgumentException('Room is required');
        }
        return [reset($presences), $groupid, $teacherid];
    }
}
