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

use mod_presence\local\signature;

/**
 * @covers \mod_presence\local\signature
 */
final class signature_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->getDataGenerator()->get_plugin_generator('mod_presence'); // Loads the generator class.
    }

    public function test_valid_signature_verifies(): void {
        $key = \mod_presence_generator::new_key();
        $sig = \mod_presence_generator::sign($key, '{"v":1}');
        $this->assertTrue(signature::verify(\mod_presence_generator::spki($key), '{"v":1}', $sig));
    }

    public function test_tampered_data_wrong_key_and_garbage_fail(): void {
        $key = \mod_presence_generator::new_key();
        $other = \mod_presence_generator::new_key();
        $sig = \mod_presence_generator::sign($key, '{"v":1}');
        $this->assertFalse(signature::verify(\mod_presence_generator::spki($key), '{"v":2}', $sig));
        $this->assertFalse(signature::verify(\mod_presence_generator::spki($other), '{"v":1}', $sig));
        $this->assertFalse(signature::verify('not base64!!', '{"v":1}', $sig));
        $this->assertFalse(signature::verify(\mod_presence_generator::spki($key), '{"v":1}', 'AAAA'));
    }

    public function test_only_p256_keys_are_accepted(): void {
        $this->assertTrue(signature::is_p256_key(\mod_presence_generator::spki(\mod_presence_generator::new_key())));
        $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertFalse(signature::is_p256_key(\mod_presence_generator::spki($rsa)));
        $p384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        $this->assertFalse(signature::is_p256_key(\mod_presence_generator::spki($p384)));
        $this->assertFalse(signature::is_p256_key(''));
    }
}
