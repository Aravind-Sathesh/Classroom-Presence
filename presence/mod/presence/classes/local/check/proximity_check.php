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
 * The phone was near the classroom screen when it scanned the QR code. The phone works out
 * the distance itself, so neither location reaches the server. Fixes too coarse to judge
 * (desktop locations often come from the IP address) are not evaluated.
 */
final class proximity_check implements check {
    public function name(): string {
        return 'location';
    }

    public function enabled(): bool {
        return true;
    }

    public function evaluate(\stdClass $evidence, \stdClass $device, \stdClass $session): string {
        $proximity = json_decode($evidence->payload)->proximity ?? null;
        if ($evidence->sigkind !== 'qr' || !$proximity) {
            return self::SKIP;
        }
        $radius = self::radius();
        if ($proximity->acc_m > $radius) {
            return self::SKIP;
        }
        return $proximity->distance_m <= $radius + $proximity->acc_m ? self::PASS : self::FAIL;
    }

    /** Metres from the classroom screen that still count as in the room. */
    public static function radius(): int {
        return (int)(get_config('mod_presence', 'qrradius') ?: 100);
    }
}
