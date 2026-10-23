<?php
// Demo data for the dev site: one course, a teacher, fourteen students in two sections,
// and a week of lectures with marks, check verdicts, re-checks, flags and selfies.
// Also turns on Boost's colour modes. Verdicts for checks that later sub-projects own (face,
// attestation, ultrasonic, location) are filled in so every report column has something to show.
//
// Run: dev/mdc exec -T webserver php < dev/seed.php
// Logins: teacher / Teacher1!   student / Student1!   (admin / test from the install)

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->libdir . '/gdlib.php');

// Boost's light/dark colour modes are experimental in 5.3 and off by default. 'auto' follows the device.
set_config('enablecolourmodes', 1, 'theme_boost');
set_config('defaultcolourmode', 'auto', 'theme_boost');
// The login page has no setting for its promo panel; drop it and give the form the full width.
set_config('scss', ".pagelayout-login .login-layout-left { display: none !important; }\n"
    . ".pagelayout-login .login-layout-right { flex: 0 0 100%; max-width: 100%; }", 'theme_boost');

if ($DB->record_exists('course', ['shortname' => 'EEE F342'])) {
    echo "Already seeded.\n";
    exit(0);
}

/** Grey head-and-shoulders placeholder, varied by seed. Returns a PNG path. */
function portrait(int $seed): string {
    mt_srand($seed);
    $im = imagecreatetruecolor(200, 250);
    $g = mt_rand(52, 78);
    $f = mt_rand(125, 165);
    imagefilledrectangle($im, 0, 0, 200, 250, imagecolorallocate($im, $g, $g, $g));
    $fg = imagecolorallocate($im, $f, $f, $f);
    $x = 100 + mt_rand(-14, 14);
    $r = mt_rand(40, 50);
    imagefilledellipse($im, $x, 100 + mt_rand(-8, 8), 2 * $r, (int)(2.3 * $r), $fg);
    imagefilledellipse($im, $x, 290, mt_rand(200, 240), 210, $fg);
    $path = make_request_directory() . "/portrait-$seed.png";
    imagepng($im, $path);
    return $path;
}

$dg = new testing_data_generator();
$gen = $dg->get_plugin_generator('mod_presence');
$tz = core_date::get_user_timezone_object();
$at = fn(int $daysago, string $time): int =>
    (new DateTimeImmutable("today $time", $tz))->modify("-$daysago days")->getTimestamp();

$course = $dg->create_course(['fullname' => 'Signals and Systems', 'shortname' => 'EEE F342']);
$teacher = $dg->create_user(['username' => 'teacher', 'password' => 'Teacher1!', 'firstname' => 'Tara',
    'lastname' => 'Krishnan', 'email' => 'teacher@example.com']);
$dg->enrol_user($teacher->id, $course->id, 'editingteacher');
$groups = [];
foreach (['L1', 'L2'] as $name) {
    $groups[$name] = $dg->create_group(['courseid' => $course->id, 'name' => $name]);
}

$people = [
    ['Ananya', 'Iyer', 'L1'], ['Arjun', 'Rao', 'L1'], ['Kavya', 'Menon', 'L1'], ['Rohan', 'Mehta', 'L1'],
    ['Sam', 'Student', 'L1'], ['Priya', 'Nair', 'L1'], ['Vikram', 'Shah', 'L1'], ['Meera', 'Pillai', 'L1'],
    ['Nikhil', 'Joshi', 'L1'], ['Divya', 'Reddy', 'L1'], ['Ishaan', 'Gupta', 'L2'], ['Sneha', 'Kulkarni', 'L2'],
    ['Aditya', 'Verma', 'L2'], ['Lakshmi', 'Subramanian', 'L2'],
];
$models = [['android', 'Google Pixel 8'], ['android', 'Samsung Galaxy S24'], ['ios', 'Apple iPhone 15'],
    ['android', 'OnePlus 12'], ['ios', 'Apple iPhone 14']];
$students = [];
foreach ($people as $i => [$first, $last, $group]) {
    $user = $dg->create_user([
        'username' => $last === 'Student' ? 'student' : strtolower($first),
        'password' => 'Student1!', 'firstname' => $first, 'lastname' => $last,
        'email' => strtolower($first) . '@example.com', 'idnumber' => sprintf('2023A3PS%04d', 101 + 23 * $i),
    ]);
    $dg->enrol_user($user->id, $course->id, 'student');
    $dg->create_group_member(['groupid' => $groups[$group]->id, 'userid' => $user->id]);
    $iconid = process_new_icon(context_user::instance($user->id), 'user', 'icon', 0, portrait($i + 1));
    $DB->set_field('user', 'picture', $iconid, ['id' => $user->id]);
    [$platform, $model] = $models[$i % count($models)];
    $device = $gen->create_device($user->id, ['platform' => $platform, 'model' => $model,
        'status' => $first === 'Rohan' ? 'pending' : 'active']);
    $students[] = ['user' => $user, 'group' => $group, 'device' => $device, 'seed' => $i + 1];
}

$presence = $dg->create_module('presence', ['course' => $course->id, 'name' => 'Attendance', 'intro' => '']);
$context = context_module::instance($presence->cmid);
$rooms = [];
foreach (['LT-1', 'LT-3', 'F-102'] as $name) {
    $rooms[$name] = $gen->create_room(['name' => $name, 'capacity' => 120])->id;
}

// [days ago, start, group, room, status]
$plan = [
    [0, '09:00', 'L1', 'LT-1', 'live'], [0, '11:00', 'L2', 'LT-3', 'scheduled'],
    [0, '14:00', 'L1', 'F-102', 'scheduled'], [1, '09:00', 'L1', 'LT-1', 'matching'],
    [1, '11:00', 'L2', 'LT-3', 'matching'], [2, '09:00', 'L1', 'LT-1', 'closed'],
    [3, '09:00', 'L1', 'LT-1', 'closed'], [3, '11:00', 'L2', 'LT-3', 'closed'],
    [6, '09:00', 'L1', 'LT-1', 'closed'], [7, '09:00', 'L1', 'LT-1', 'closed'],
];

mt_srand(42);
$chance = fn(float $p): bool => mt_rand() / mt_getrandmax() < $p;
$fs = get_file_storage();
foreach ($plan as [$daysago, $start, $group, $room, $status]) {
    $slotstart = $at($daysago, $start);
    $live = $status === 'live';
    $session = $gen->create_session([
        'presenceid' => $presence->id, 'groupid' => $groups[$group]->id, 'roomid' => $rooms[$room],
        'slotstart' => $slotstart, 'slotend' => $slotstart + 50 * MINSECS, 'teacherid' => $teacher->id,
        'status' => $status, 'secret' => $status === 'scheduled' ? null : bin2hex(random_bytes(32)),
        'startedat' => $status === 'scheduled' ? 0 : $slotstart - 2 * MINSECS,
        'endedat' => in_array($status, ['scheduled', 'live']) ? 0 : $slotstart + 50 * MINSECS,
    ]);
    if ($status === 'scheduled') {
        continue;
    }
    foreach ($students as $s) {
        if ($s['group'] !== $group || $chance(0.08)) {
            continue;
        }
        $userid = $s['user']->id;
        $markedat = $slotstart + mt_rand(0, 9 * 60);
        $face = $live || ($status === 'matching' && $chance(0.45)) ? 'pending' : ($chance(0.07) ? 'fail' : 'pass');
        $verdicts = [
            'selfie' => $face,
            'signature' => $chance(0.03) ? 'fail' : 'pass',
            'attestation' => $chance(0.04) ? 'fail' : 'pass',
            'ultrasonic' => $chance(0.06) ? 'fail' : 'pass',
            'location' => $chance(0.04) ? 'fail' : 'pass',
        ];
        $checkid = $DB->insert_record('presence_check', (object)['sessionid' => $session->id, 'userid' => $userid,
            'kind' => 'mark', 'dueat' => $markedat, 'receivedat' => $markedat, 'evidenceid' => 0, 'passed' => null]);
        $evidenceid = $DB->insert_record('presence_evidence', (object)['sessionid' => $session->id,
            'deviceid' => $s['device']->id, 'checkid' => $checkid, 'payload' => '{}', 'signature' => '',
            'sigkind' => 'bio', 'receivedat' => $markedat, 'verdicts' => json_encode($verdicts)]);
        $markpassed = in_array('pending', $verdicts, true) ? null : (int)!in_array('fail', $verdicts, true);
        $DB->update_record('presence_check', (object)['id' => $checkid, 'evidenceid' => $evidenceid, 'passed' => $markpassed]);
        $fs->create_file_from_pathname(['contextid' => $context->id, 'component' => 'mod_presence',
            'filearea' => 'selfie', 'itemid' => $evidenceid, 'filepath' => '/', 'filename' => 'selfie.png'],
            portrait($face === 'fail' ? 100 + $s['seed'] : $s['seed']));
        mt_srand(crc32("$session->id-$userid"));

        $passed = (int)($markpassed === 1);
        $due = $live ? 1 : 3;
        for ($k = 1; $k <= $due; $k++) {
            $ok = $chance(0.93);
            $DB->insert_record('presence_check', (object)['sessionid' => $session->id, 'userid' => $userid,
                'kind' => 'recheck', 'dueat' => $slotstart + 15 * MINSECS * $k, 'receivedat' => $ok ? $slotstart + 15 * MINSECS * $k : 0,
                'evidenceid' => 0, 'passed' => $live ? null : (int)$ok]);
            $passed += (int)$ok;
        }
        $final = $status === 'closed';
        $score = $passed / ($due + 1);
        $gen->create_mark(['sessionid' => $session->id, 'userid' => $userid, 'deviceid' => $s['device']->id,
            'provisionalat' => $markedat, 'score' => $final ? $score : null,
            'present' => $final ? (int)($score >= 0.7) : null]);
        if ($chance(0.03)) {
            $DB->insert_record('presence_flag', (object)['userid' => $userid, 'sessionid' => $session->id,
                'kind' => 'overcapacity', 'detail' => "Room $room holds 120", 'status' => 'open', 'untiltime' => 0,
                'timecreated' => $markedat]);
        }
    }
}
echo "Seeded course EEE F342 with activity 'Attendance' (cmid {$presence->cmid}).\n";
