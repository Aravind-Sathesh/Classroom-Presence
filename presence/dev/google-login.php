<?php
// "Log in with Google" for the dev site: a Google OAuth 2 issuer, the OAuth 2 auth plugin,
// and the seeded `student` and `teacher` accounts given your Google emails. A Google sign-in
// is linked to the existing account with the same verified email; nobody else gets in,
// because sign-in can't create accounts and only your emails' domains are accepted.
// The admin keeps its password login.
//
// Run (any variable can be left out and set later; re-running is safe):
//   dev/mdc exec -T -e STUDENT_EMAIL=you@hyderabad.bits-pilani.ac.in -e TEACHER_EMAIL=you@gmail.com \
//     -e GOOGLE_CLIENT_ID=... -e GOOGLE_CLIENT_SECRET=... webserver php < dev/google-login.php
//
// Without the client variables, paste the ID and secret into Site administration > Server >
// OAuth 2 services > Google instead. Google's redirect URI: http://localhost:8000/admin/oauth2callback.php

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

use core\oauth2\api;
use core\oauth2\issuer;

\core\session\manager::set_user(get_admin());

$emails = array_filter(['student' => getenv('STUDENT_EMAIL'), 'teacher' => getenv('TEACHER_EMAIL')]);
foreach ($emails as $username => $email) {
    if (!validate_email($email)) {
        cli_error("Not an email address for $username: $email");
    }
}

$issuer = issuer::get_record(['servicetype' => 'google']) ?: api::create_standard_issuer('google');
// Google verifies email ownership, so an existing account is linked by email without a
// confirmation email (the dev stack has no mail server).
$issuer->set('requireconfirmation', 0);
$issuer->set('showonloginpage', issuer::LOGINONLY);
if ($emails) {
    $issuer->set('alloweddomains', implode(',', array_unique(array_map(fn($e) => substr(strrchr($e, '@'), 1), $emails))));
}
if (getenv('GOOGLE_CLIENT_ID') && getenv('GOOGLE_CLIENT_SECRET')) {
    $issuer->set('clientid', getenv('GOOGLE_CLIENT_ID'));
    $issuer->set('clientsecret', getenv('GOOGLE_CLIENT_SECRET'));
}
$issuer->set('enabled', 1);
$issuer->update();

$auths = array_filter(explode(',', (string)get_config('core', 'auth')));
if (!in_array('oauth2', $auths)) {
    $auths[] = 'oauth2';
    set_config('auth', implode(',', $auths));
}
set_config('authpreventaccountcreation', 1);

foreach ($emails as $username => $email) {
    $DB->set_field('user', 'email', core_text::strtolower($email), ['username' => $username]);
}

purge_caches();
echo 'Google issuer ' . ($issuer->is_configured() ? 'ready' : 'created; add its client ID and secret') .
    '. Allowed domains: ' . ($issuer->get('alloweddomains') ?: 'any') . ".\n";
foreach ($emails as $username => $email) {
    echo "  $username -> $email\n";
}
