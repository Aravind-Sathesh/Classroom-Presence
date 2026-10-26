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

namespace mod_presence\completion;

use core_completion\activity_custom_completion;

/**
 * Completion rule: attended at least N% of lectures.
 */
class custom_completion extends activity_custom_completion {
    public function get_state(string $rule): int {
        $this->validate_rule($rule);
        $required = (int)($this->cm->customdata['customcompletionrules']['completionattended'] ?? 0);
        $percent = \mod_presence\local\grades::attended_percent((int)$this->cm->instance, $this->userid);
        return ($percent !== null && $percent >= $required) ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    public static function get_defined_custom_rules(): array {
        return ['completionattended'];
    }

    public function get_custom_rule_descriptions(): array {
        $required = $this->cm->customdata['customcompletionrules']['completionattended'] ?? 0;
        return ['completionattended' => get_string('completiondetail:attended', 'mod_presence', $required)];
    }

    public function get_sort_order(): array {
        return ['completionattended'];
    }
}
