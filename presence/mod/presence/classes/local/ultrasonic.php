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
 * Rotating near-ultrasonic tokens for the professor desk demo (laptop speakers → phone mic).
 *
 * Wire format is a compact binary frame (not ASCII) so one pass fits in ~20 s over speakers.
 * Encoding is FSK: bit 0 = f0, bit 1 = f1, framed with sync 0xAA and CRC-8.
 */
final class ultrasonic {
    /** Seconds each token is valid for (phone decode often needs ~40 s; keep margin). */
    public const WINDOW = 60;

    /** Milliseconds each FSK bit is held (slower = more reliable over speakers → mic). */
    public const BIT_MS = 160;

    /**
     * The token for a window: "<window>.<mac>", same shape as QR/nonces.
     *
     * @param \stdClass $session needs secret
     * @param int $window
     * @return string
     */
    public static function token(\stdClass $session, int $window): string {
        return $window . '.' . substr(hash_hmac('sha256', "ultrasonic|$window", hex2bin($session->secret)), 0, 16);
    }

    /**
     * FSK carrier pair for a named band.
     *
     * @param string $band 'phone' (default) or 'high'
     * @return array{name: string, f0: int, f1: int, bitMs: int}
     */
    public static function band(string $band = 'phone'): array {
        $band = $band === 'high' ? 'high' : 'phone';
        if ($band === 'high') {
            return ['name' => 'high', 'f0' => 18000, 'f1' => 19000, 'bitMs' => self::BIT_MS];
        }
        // Inside the flat iPhone-mic band (~100 Hz–10 kHz); avoids the 15 kHz+ roll-off.
        return ['name' => 'phone', 'f0' => 8000, 'f1' => 9000, 'bitMs' => self::BIT_MS];
    }

    /**
     * Compact binary payload for a token: uint32 window + 8-byte mac.
     *
     * @param string $token
     * @return string binary length 12
     */
    public static function payload(string $token): string {
        if (!preg_match('/^(\d+)\.([0-9a-f]{16})$/i', $token, $m)) {
            throw new \coding_exception('Ultrasonic token has unexpected shape');
        }
        return pack('N', (int)$m[1]) . hex2bin(strtolower($m[2]));
    }

    /**
     * Format a 12-byte payload back into "<window>.<mac>".
     *
     * @param string $payload
     * @return string|null
     */
    public static function token_from_payload(string $payload): ?string {
        if (strlen($payload) !== 12) {
            return null;
        }
        $parts = unpack('Nwin/H16mac', $payload);
        if ($parts === false) {
            return null;
        }
        return $parts['win'] . '.' . $parts['mac'];
    }

    /**
     * Raw frame bytes for a token: sync, length, binary payload, CRC-8.
     *
     * @param string $token
     * @return string binary
     */
    public static function frame(string $token): string {
        $payload = self::payload($token);
        $body = chr(strlen($payload)) . $payload;
        return "\xAA" . $body . chr(self::crc8($body));
    }

    /**
     * Bit string ('0'/'1') for the FSK modulator, MSB first per byte.
     *
     * @param string $token
     * @return string
     */
    public static function bits(string $token): string {
        $out = '';
        foreach (str_split(self::frame($token)) as $byte) {
            $v = ord($byte);
            for ($i = 7; $i >= 0; $i--) {
                $out .= (($v >> $i) & 1) ? '1' : '0';
            }
        }
        return $out;
    }

    /**
     * CRC-8 (poly 0x07) over $data.
     *
     * @param string $data
     * @return int 0–255
     */
    public static function crc8(string $data): int {
        $crc = 0;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= ord($data[$i]);
            for ($b = 0; $b < 8; $b++) {
                $crc = ($crc & 0x80) ? (($crc << 1) ^ 0x07) & 0xff : ($crc << 1) & 0xff;
            }
        }
        return $crc;
    }

    /**
     * Decode a bit string back to a token, or null if no valid frame is found.
     *
     * @param string $bits '0'/'1' characters
     * @return string|null
     */
    public static function token_from_bits(string $bits): ?string {
        $bits = preg_replace('/[^01]/', '', $bits);
        $n = strlen($bits);
        if ($n < 24) {
            return null;
        }
        for ($start = 0; $start + 16 <= $n; $start++) {
            $sync = 0;
            for ($i = 0; $i < 8; $i++) {
                $sync = ($sync << 1) | (int)$bits[$start + $i];
            }
            if ($sync !== 0xAA) {
                continue;
            }
            $len = 0;
            for ($i = 0; $i < 8; $i++) {
                $len = ($len << 1) | (int)$bits[$start + 8 + $i];
            }
            // Compact binary payload is always 12 bytes.
            if ($len !== 12 || $start + 8 + 8 + 8 * $len + 8 > $n) {
                continue;
            }
            $bodybits = substr($bits, $start + 8, 8 + 8 * $len);
            $body = '';
            for ($i = 0; $i < strlen($bodybits); $i += 8) {
                $byte = 0;
                for ($j = 0; $j < 8; $j++) {
                    $byte = ($byte << 1) | (int)$bodybits[$i + $j];
                }
                $body .= chr($byte);
            }
            $crc = 0;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc << 1) | (int)$bits[$start + 16 + 8 * $len + $i];
            }
            if ($crc !== self::crc8($body)) {
                continue;
            }
            $token = self::token_from_payload(substr($body, 1));
            if ($token !== null) {
                return $token;
            }
        }
        return null;
    }
}
