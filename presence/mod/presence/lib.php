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
 * lib.php
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Features this module supports.
 *
 * @param string $feature FEATURE_xx constant
 * @return mixed true/false, a purpose constant, or null when unknown
 */
function presence_supports(string $feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_GRADE_HAS_GRADE, FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_OTHER,
        default => null,
    };
}

/**
 * Creates a Presence instance.
 *
 * @param stdClass $data form data
 * @param mod_presence_mod_form|null $mform
 * @return int new instance id
 */
function presence_add_instance(stdClass $data, $mform = null): int {
    global $DB;
    $data->timemodified = time();
    $data->id = $DB->insert_record('presence', $data);
    presence_grade_item_update($data);
    return $data->id;
}

/**
 * Updates a Presence instance.
 *
 * @param stdClass $data form data
 * @param mod_presence_mod_form|null $mform
 * @return bool
 */
function presence_update_instance(stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    $DB->update_record('presence', $data);
    presence_grade_item_update($data);
    return true;
}

/**
 * Deletes a Presence instance and everything recorded under it.
 *
 * @param int $id instance id
 * @return bool
 */
function presence_delete_instance(int $id): bool {
    global $DB;
    if (!$presence = $DB->get_record('presence', ['id' => $id])) {
        return false;
    }
    presence_grade_item_delete($presence);
    $sessionids = $DB->get_fieldset_select('presence_session', 'id', 'presenceid = ?', [$id]);
    if ($sessionids) {
        [$in, $params] = $DB->get_in_or_equal($sessionids);
        foreach (['presence_evidence', 'presence_check', 'presence_mark', 'presence_flag'] as $table) {
            $DB->delete_records_select($table, "sessionid $in", $params);
        }
    }
    $DB->delete_records('presence_session', ['presenceid' => $id]);
    $DB->delete_records('event', ['modulename' => 'presence', 'instance' => $id]);
    $DB->delete_records('presence', ['id' => $id]);
    return true;
}

/**
 * Adds the attendance report to the activity's secondary navigation.
 *
 * @param settings_navigation $settings
 * @param navigation_node $node the activity's node
 */
function presence_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if ($cm && has_capability('mod/presence:viewreports', $cm->context)) {
        $node->add(get_string('report', 'mod_presence'), new moodle_url('/mod/presence/report.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING, null, 'presencereport');
    }
}

/**
 * Serves selfies to people who can see the report.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args itemid (evidence id), then path and filename
 * @param bool $forcedownload
 * @param array $options
 * @return bool false when the file is not found or not allowed
 */
function presence_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    if ($context->contextlevel != CONTEXT_MODULE || $filearea !== 'selfie') {
        return false;
    }
    require_login($course, false, $cm);
    require_capability('mod/presence:viewreports', $context);
    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_presence', 'selfie', $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Creates or updates the grade item, and optionally writes grades.
 *
 * @param stdClass $presence instance record (form data during add/update)
 * @param array|string|null $grades grade objects, 'reset', or null
 * @return int GRADE_UPDATE_xx
 */
function presence_grade_item_update(stdClass $presence, $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $params = ['itemname' => $presence->name];
    if (isset($presence->cmidnumber)) {
        $params['idnumber'] = $presence->cmidnumber;
    }
    if ($presence->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = $presence->grade;
        $params['grademin'] = 0;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/presence', $presence->course, 'mod', 'presence', $presence->id, 0, $grades, $params);
}

/**
 * Recomputes attendance grades.
 *
 * @param stdClass $presence instance record
 * @param int $userid 0 for every student
 * @param bool $nullifnone unused, kept for the core callback signature
 */
function presence_update_grades(stdClass $presence, int $userid = 0, bool $nullifnone = true): void {
    presence_grade_item_update($presence, \mod_presence\local\grades::compute($presence, $userid));
}

/**
 * Deletes the grade item.
 *
 * @param stdClass $presence instance record
 * @return int GRADE_UPDATE_xx
 */
function presence_grade_item_delete(stdClass $presence): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/presence', $presence->course, 'mod', 'presence', $presence->id, 0, null, ['deleted' => 1]);
}

/**
 * Course module info, including the completion rule value for custom_completion.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function presence_get_coursemodule_info($coursemodule) {
    global $DB;
    $presence = $DB->get_record('presence', ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionattended');
    if (!$presence) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $presence->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('presence', $presence, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionattended'] = $presence->completionattended;
    }
    return $info;
}
