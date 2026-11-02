<?php
define('CLI_SCRIPT', true);
require dirname(__DIR__, 4) . '/config.php';

use mod_presence\local\ultrasonic;

$session = (object)['secret' => str_repeat('ab', 32)];
$token = ultrasonic::token($session, 12345);
$bits = ultrasonic::bits($token);
$back = ultrasonic::token_from_bits($bits);
$back2 = ultrasonic::token_from_bits('0000' . $bits . '1111');

echo "token={$token}\n";
echo "bits=" . strlen($bits) . "\n";
echo "roundtrip=" . ($back === $token ? 'ok' : "FAIL got {$back}") . "\n";
echo "padded=" . ($back2 === $token ? 'ok' : "FAIL got {$back2}") . "\n";
echo "band=" . json_encode(ultrasonic::band('phone')) . "\n";
