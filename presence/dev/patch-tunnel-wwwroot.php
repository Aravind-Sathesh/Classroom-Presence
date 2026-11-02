<?php
$path = '/var/www/html/config.php';
$text = file_get_contents($path);
if (strpos($text, 'trycloudflare.com') !== false) {
    fwrite(STDOUT, "Already patched\n");
    exit(0);
}

$replacement = <<<'PHP'
} else if (!empty($_SERVER['HTTP_HOST']) && (
        strpos($_SERVER['HTTP_HOST'], '.trycloudflare.com') !== false
        || strpos($_SERVER['HTTP_HOST'], '.ngrok') !== false
    )) {
    // Phone / public HTTPS tunnel (cloudflared, ngrok).
    $CFG->wwwroot = 'https://' . preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']);
    $CFG->sslproxy = true;
} else {
    // Docker deployment.
PHP;

$needles = [
    "} else {\n    // Docker deployment.",
    "} else {\r\n    // Docker deployment.",
];
$found = false;
foreach ($needles as $needle) {
    if (strpos($text, $needle) !== false) {
        $text = str_replace($needle, $replacement, $text);
        $found = true;
        break;
    }
}
if (!$found) {
    fwrite(STDERR, "Could not find Docker deployment block\n");
    exit(1);
}
file_put_contents($path, $text);
fwrite(STDOUT, "Patched config.php for Cloudflare/ngrok tunnels\n");
