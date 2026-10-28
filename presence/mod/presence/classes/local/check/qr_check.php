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

use mod_presence\local\qr;

/**
 * A mark from the website carries a QR code this session showed while live. How late the
 * link was opened is a flag for the teacher, not a failure.
 */
final class qr_check implements check {
    public function name(): string {
        return 'qr';
    }

    public function enabled(): bool {
        return true;
    }

    public function evaluate(\stdClass $evidence, \stdClass $device, \stdClass $session): string {
        if ($evidence->sigkind !== 'qr') {
            return self::SKIP;
        }
        $token = json_decode($evidence->payload)->qr->token ?? '';
        return qr::window_of($session, (string)$token) !== null ? self::PASS : self::FAIL;
    }
}
