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

namespace mod_presence\local\check;

/**
 * The checks that run on every evidence bundle. Later sub-projects add their class to the list.
 */
final class registry {
    /** @var check[]|null replaces the list in unit tests */
    private static ?array $override = null;

    /**
     * Checks switched on for this site.
     *
     * @return check[]
     */
    public static function enabled(): array {
        $checks = self::$override ?? [new signature_check(), new qr_check(), new proximity_check()];
        return array_values(array_filter($checks, fn(check $check) => $check->enabled()));
    }

    /**
     * Replaces the check list. Unit tests only; pass null to restore it.
     *
     * @param check[]|null $checks
     */
    public static function override_for_testing(?array $checks): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('override_for_testing() is for unit tests only');
        }
        self::$override = $checks;
    }
}
