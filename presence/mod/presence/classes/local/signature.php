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
 * ECDSA P-256 keys and signatures as sent by the app: base64 DER SubjectPublicKeyInfo keys,
 * base64 DER signatures over SHA-256 of the exact payload bytes.
 */
final class signature {
    /**
     * Whether this is a P-256 public key.
     *
     * @param string $spki base64 DER SubjectPublicKeyInfo
     * @return bool
     */
    public static function is_p256_key(string $spki): bool {
        $key = self::public_key($spki);
        if (!$key) {
            return false;
        }
        $details = openssl_pkey_get_details($key);
        return $details['type'] === OPENSSL_KEYTYPE_EC && ($details['ec']['curve_name'] ?? '') === 'prime256v1';
    }

    /**
     * Whether $signature is a valid signature of $data by $spki.
     *
     * @param string $spki base64 DER SubjectPublicKeyInfo
     * @param string $data exact bytes that were signed
     * @param string $signature base64 DER ECDSA signature
     * @return bool
     */
    public static function verify(string $spki, string $data, string $signature): bool {
        $key = self::public_key($spki);
        $raw = base64_decode($signature, true);
        if (!$key || $raw === false || $raw === '') {
            return false;
        }
        return openssl_verify($data, $raw, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    private static function public_key(string $spki): ?\OpenSSLAsymmetricKey {
        $der = base64_decode($spki, true);
        if ($der === false || $der === '') {
            return null;
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        return openssl_pkey_get_public($pem) ?: null;
    }
}
