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

namespace mod_presence\task;

use mod_presence\local\session_manager;

/**
 * Ends live sessions that a teacher forgot to end.
 */
class close_sessions extends \core\task\scheduled_task {
    public function get_name() {
        return get_string('taskclosesessions', 'mod_presence');
    }

    public function execute() {
        global $DB;
        $now = time();
        $ids = $DB->get_fieldset_select('presence_session', 'id', "status = 'live' AND slotend < ?",
            [$now - session_manager::AUTO_CLOSE_AFTER]);
        foreach ($ids as $id) {
            session_manager::end((int)$id, 0, $now);
        }
    }
}
