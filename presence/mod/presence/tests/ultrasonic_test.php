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

use mod_presence\local\ultrasonic;

/**
 * @covers \mod_presence\local\ultrasonic
 */
final class ultrasonic_test extends \advanced_testcase {
    public function test_token_round_trips_through_fsk_bits(): void {
        $session = (object)['secret' => str_repeat('ab', 32)];
        $token = ultrasonic::token($session, 12345);
        $this->assertMatchesRegularExpression('/^12345\.[0-9a-f]{16}$/', $token);
        $bits = ultrasonic::bits($token);
        $this->assertSame($token, ultrasonic::token_from_bits($bits));
        $this->assertSame($token, ultrasonic::token_from_bits('0000' . $bits . '1111'));
    }

    public function test_bands(): void {
        $phone = ultrasonic::band('phone');
        $this->assertSame(8000, $phone['f0']);
        $this->assertSame(9000, $phone['f1']);
        $bits = ultrasonic::bits(ultrasonic::token((object)['secret' => str_repeat('ab', 32)], 99));
        // Compact frame: sync+len+12-byte payload+crc = 15 bytes = 120 bits.
        $this->assertSame(120, strlen($bits));
        $high = ultrasonic::band('high');
        $this->assertSame(18000, $high['f0']);
        $this->assertSame(19000, $high['f1']);
    }
}
