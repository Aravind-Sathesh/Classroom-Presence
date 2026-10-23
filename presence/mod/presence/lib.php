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
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION => true,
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
    if (!$DB->record_exists('presence', ['id' => $id])) {
        return false;
    }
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
