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
 * Classroom lookup and creation.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_presence\local;

/**
 * Classrooms are shared across courses and identified by name.
 */
final class rooms {
    /**
     * Id of the room with this name, creating it if it doesn't exist yet.
     *
     * @param string $name room name as written in the timetable
     * @param int|null $capacity seats, if known
     * @return int room id
     */
    public static function get_or_create(string $name, ?int $capacity = null): int {
        global $DB;
        $name = trim($name);
        if ($id = $DB->get_field('presence_room', 'id', ['name' => $name])) {
            return (int)$id;
        }
        return (int)$DB->insert_record('presence_room', (object)[
            'name' => $name, 'capacity' => $capacity, 'ultrasonicok' => 0, 'testedat' => 0,
            'fallbackrate' => 0, 'fallbackflagged' => 0, 'timemodified' => time(),
        ]);
    }
}
