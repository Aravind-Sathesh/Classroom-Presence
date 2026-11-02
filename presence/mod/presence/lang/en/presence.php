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

/**
 * presence.php
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['attendedsummary'] = 'Attended {$a->x} of {$a->y} sessions ({$a->percent}%).';
$string['check_attestation'] = 'Attestation';
$string['check_capacity'] = 'Capacity';
$string['check_location'] = 'Location';
$string['check_qr'] = 'QR code';
$string['check_selfie'] = 'Face';
$string['check_signature'] = 'Signature';
$string['check_ultrasonic'] = 'Ultrasonic';
$string['choosedate'] = 'Choose date';
$string['compareselfie'] = 'Compare selfie for {$a}';
$string['completionattended'] = 'Attended at least this percentage of lectures';
$string['completionattendedgroup'] = 'Require attendance';
$string['completiondetail:attended'] = 'Attend at least {$a}% of lectures';
$string['device'] = 'Device';
$string['devicepending'] = 'Awaiting approval';
$string['didnotmark'] = 'Did not mark';
$string['downloadcsv'] = 'Download CSV';
$string['endsession'] = 'End session';
$string['enrolmentphoto'] = 'Enrolment photo';
$string['eventsessionclosed'] = 'Session closed';
$string['eventsessionstarted'] = 'Session started';
$string['facechecks'] = 'Face checks';
$string['filter_all'] = 'All students';
$string['filter_review'] = 'Needs review';
$string['marked'] = 'Marked';
$string['markfromapp'] = 'Attendance is marked from the Classroom Presence app, or by scanning the QR code on the classroom screen.';
$string['modulename'] = 'Classroom Presence';
$string['modulename_help'] = 'Anti-proxy attendance. Students mark from the Classroom Presence mobile app, and Moodle scores each lecture when it closes.';
$string['modulenameplural'] = 'Classroom Presence activities';
$string['needsreview'] = 'Needs review';
$string['nextmonth'] = 'Next month';
$string['nomarks'] = 'No attendance recorded yet.';
$string['noreviewneeded'] = 'No students need review in this session.';
$string['noselfie'] = 'No selfie for the mark at {$a}';
$string['nosessionsondate'] = 'No sessions were held on this date.';
$string['nosessionstoday'] = 'No sessions are scheduled for today.';
$string['nostudents'] = 'No students are enrolled in this session.';
$string['pluginadministration'] = 'Classroom Presence administration';
$string['pluginname'] = 'Classroom Presence';
$string['presence:addinstance'] = 'Add a Classroom Presence activity';
$string['presence:approvedevices'] = 'Approve device changes';
$string['presence:importtimetable'] = 'Import the timetable';
$string['presence:managesessions'] = 'Start and end sessions';
$string['presence:mark'] = 'Mark attendance';
$string['presence:reviewflags'] = 'Review flags';
$string['presence:view'] = 'View Classroom Presence';
$string['presence:viewreports'] = 'View attendance reports';
$string['present'] = 'Present';
$string['previousmonth'] = 'Previous month';
$string['qralready'] = 'You had already marked this lecture.';
$string['qrbrowser'] = 'Browser (QR code)';
$string['qrchecking'] = 'Checking that you are in the classroom…';
$string['qrcode'] = 'QR code';
$string['qrdistance'] = '{$a->distance_m} m (±{$a->acc_m} m)';
$string['qrdenied'] = '<p class="fw-semibold">Allow location to mark attendance.</p><p>Your browser blocked location for this site. Allow it, choose <b>Precise</b>, then try again.</p><ul><li><b>iPhone:</b> Settings › Privacy &amp; Security › Location Services › Safari Websites (or your browser): <b>While Using the App</b>, and <b>Precise Location</b> on.</li><li><b>Android:</b> tap the icon next to the address bar › Permissions › Location: <b>Allow</b>. In Settings › Location › App location permissions › Chrome, turn on <b>Use precise location</b>.</li></ul>';
$string['qrimprecise'] = '<p class="fw-semibold">Your phone shared only an approximate location.</p><p>Attendance needs your precise location. It stays on this phone; only your distance from the classroom screen is sent.</p><ul><li><b>iPhone:</b> Settings › Privacy &amp; Security › Location Services › Safari Websites (or your browser): turn on <b>Precise Location</b>.</li><li><b>Android:</b> Settings › Location › App location permissions › Chrome (or your browser): turn on <b>Use precise location</b>. Check that Location is on.</li></ul>';
$string['qrinvalid'] = 'This QR code is not from a live session of this course. Scan the code on the classroom screen again.';
$string['qrlatedetail'] = 'Opened the link {$a} s after the code was shown';
$string['qrlocationnone'] = 'This screen\'s location is unavailable, so distance is not checked.';
$string['qrlocationok'] = 'Distance from this screen is worked out on each phone. This screen\'s location is accurate to';
$string['qrlocationpending'] = 'Getting this screen\'s location…';
$string['qrmarked'] = 'You are marked for this lecture. It stays provisional until the lecture closes.';
$string['qrmarking'] = 'Marking attendance';
$string['qrmarkme'] = 'Mark me present';
$string['qrmaxgap'] = 'QR code: late-open flag (seconds)';
$string['qrmaxgap_desc'] = 'A mark is flagged for review when its QR link is opened more than this many seconds after the code appeared. That is typical of a photo of the code forwarded to someone outside the room. Codes change every 10 seconds.';
$string['qrprivacy'] = 'Your location stays on this phone. Only your distance from the classroom screen is sent.';
$string['qrradius'] = 'QR code: classroom radius (metres)';
$string['qrradius_desc'] = 'A phone farther than this from the classroom screen, beyond the accuracy of the two location fixes, fails the location check. Fixes less accurate than this are not evaluated. Desktop locations are often coarse.';
$string['qrscanhint'] = 'Scan with your phone camera. The code changes every 10 seconds.';
$string['qrshow'] = 'Show QR code';
$string['qrtryagain'] = 'Try again';
$string['rechecks'] = 'Re-checks';
$string['report'] = 'Attendance report';
$string['reportlegend'] = '✓ passed · ✗ failed · – not evaluated. Under QR code: seconds from the code appearing to the link opening. Under Location: distance from the classroom screen. Select a selfie to compare it with the enrolment photo.';
$string['result'] = 'Result';
$string['result_absent'] = 'Absent';
$string['result_notmarked'] = 'Not marked';
$string['result_present'] = 'Present';
$string['result_provisional'] = 'Provisional';
$string['retentiondays'] = 'Evidence retention (days)';
$string['retentiondays_desc'] = 'Raw evidence bundles older than this are deleted. Sessions older than this can no longer be rescored.';
$string['room'] = 'Room';
$string['selfie'] = 'Selfie';
$string['selfieat'] = 'Selfie at {$a}';
$string['session'] = 'Session';
$string['sessionevent'] = '{$a} lecture';
$string['sessionnotlive'] = 'This session is not live.';
$string['sessionnotscheduled'] = 'This session has already been started or closed.';
$string['sessionoutsidewindow'] = 'A session can be started from 10 minutes before its slot until the slot ends.';
$string['settings'] = 'Settings';
$string['startsession'] = 'Start session';
$string['status_closed'] = 'Closed';
$string['status_live'] = 'Live';
$string['status_matching'] = 'Matching faces';
$string['status_scheduled'] = 'Scheduled';
$string['status_scoring'] = 'Scoring';
$string['student'] = 'Student';
$string['taskclosesessions'] = 'Close overdue Presence sessions';
$string['threshold'] = 'Presence threshold (%)';
$string['threshold_desc'] = 'A student counts as present when at least this share of a lecture\'s check points passed.';
$string['timetablecolumns'] = 'Columns';
$string['timetableerror'] = 'Line {$a->line}: {$a->message}';
$string['timetablefile'] = 'Timetable CSV';
$string['timetableimport'] = 'Import timetable';
$string['timetableresult'] = 'Created {$a->created}, updated {$a->updated}, skipped {$a->skipped} (already started).';
$string['todaysessions'] = 'Today\'s sessions';
$string['ultrasonic'] = 'Ultrasonic';
$string['ultrasonicband_high'] = '18–19 kHz (high band)';
$string['ultrasonicband_phone'] = '8–9 kHz (phone demo)';
$string['ultrasonicclickplay'] = 'Volume up → press Play until the button says Stop (spectrum must move). You should hear a soft high beep pattern. Keep it on Stop; first phone decode often takes 20–40 s.';
$string['ultrasonichttps'] = 'This phone needs HTTPS for the microphone. On the laptop run: cloudflared tunnel --url http://localhost:8000 — then open the Listen link from that https://… address.';
$string['ultrasoniclisten'] = 'Listen on phone';
$string['ultrasoniclistenhint'] = 'On the phone (over HTTPS), open';
$string['ultrasonicnosignal'] = 'No signal';
$string['ultrasonicplay'] = 'Play';
$string['ultrasonicprivacy'] = 'Audio stays on this phone. The token is decoded here and is not a gradebook mark.';
$string['ultrasonicshow'] = 'Show ultrasonic';
$string['ultrasonicspectrum'] = 'Spectrum';
$string['ultrasonicstartlisten'] = 'Start listening';
$string['ultrasonicstop'] = 'Stop';
$string['ultrasonicstudenthint'] = 'A live lecture is playing an ultrasonic code. Open Listen on this phone (use the HTTPS site URL), allow the microphone, and hold it near the classroom speakers.';
$string['ultrasonicexpires'] = 'Changes in';
$string['verdict_fail'] = 'Failed';
$string['verdict_pass'] = 'Passed';
$string['verdict_pending'] = 'Pending';
$string['verdict_skip'] = 'Not evaluated';
$string['xofy'] = '{$a->x} of {$a->y}';
