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
 * Site settings and admin pages for Classroom Presence.
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/** @var admin_root $ADMIN */
/** @var \core\plugininfo\mod $module */
$hidden = $module->is_enabled() === false;
$ADMIN->add('modsettings', new admin_category('modpresencefolder', new lang_string('pluginname', 'mod_presence'), $hidden));

$settings = new admin_settingpage($section, get_string('settings', 'mod_presence'), 'moodle/site:config', $hidden);
if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtext('mod_presence/threshold',
        get_string('threshold', 'mod_presence'), get_string('threshold_desc', 'mod_presence'), 70, PARAM_INT));
    $settings->add(new admin_setting_configtext('mod_presence/retentiondays',
        get_string('retentiondays', 'mod_presence'), get_string('retentiondays_desc', 'mod_presence'), 180, PARAM_INT));
    $settings->add(new admin_setting_configtext('mod_presence/qrmaxgap',
        get_string('qrmaxgap', 'mod_presence'), get_string('qrmaxgap_desc', 'mod_presence'), 20, PARAM_INT));
    $settings->add(new admin_setting_configtext('mod_presence/qrradius',
        get_string('qrradius', 'mod_presence'), get_string('qrradius_desc', 'mod_presence'), 100, PARAM_INT));
}
$ADMIN->add('modpresencefolder', $settings);
$ADMIN->add('modpresencefolder', new admin_externalpage('mod_presence_timetable',
    new lang_string('timetableimport', 'mod_presence'), new moodle_url('/mod/presence/timetable_import.php'),
    'mod/presence:importtimetable', $hidden));

// Settings are added to the folder above, so Moodle must not add the page again.
$settings = null;
