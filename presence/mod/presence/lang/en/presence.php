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
$string['markfromapp'] = 'Attendance is marked from the Classroom Presence app.';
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
$string['rechecks'] = 'Re-checks';
$string['report'] = 'Attendance report';
$string['reportlegend'] = '✓ passed · ✗ failed · – not evaluated. Select a selfie to compare it with the enrolment photo.';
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
$string['verdict_fail'] = 'Failed';
$string['verdict_pass'] = 'Passed';
$string['verdict_pending'] = 'Pending';
$string['verdict_skip'] = 'Not evaluated';
$string['xofy'] = '{$a->x} of {$a->y}';
