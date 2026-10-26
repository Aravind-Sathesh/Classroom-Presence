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
 * mod_form.php
 *
 * @package    mod_presence
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings form for a Presence activity.
 */
class mod_presence_mod_form extends moodleform_mod {
    public function definition() {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();
        $this->standard_grading_coursemodule_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $group = [
            $mform->createElement('checkbox', 'completionattendedenabled' . $suffix, '',
                get_string('completionattended', 'mod_presence')),
            $mform->createElement('text', 'completionattended' . $suffix, '', ['size' => 3]),
        ];
        $mform->setType('completionattended' . $suffix, PARAM_INT);
        $mform->addGroup($group, 'completionattendedgroup' . $suffix,
            get_string('completionattendedgroup', 'mod_presence'), ' ', false);
        $mform->disabledIf('completionattended' . $suffix, 'completionattendedenabled' . $suffix, 'notchecked');
        return ['completionattendedgroup' . $suffix];
    }

    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionattendedenabled' . $suffix]) && $data['completionattended' . $suffix] > 0;
    }

    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $suffix = $this->get_suffix();
        $defaultvalues['completionattendedenabled' . $suffix] = !empty($defaultvalues['completionattended' . $suffix]) ? 1 : 0;
        if (empty($defaultvalues['completionattended' . $suffix])) {
            $defaultvalues['completionattended' . $suffix] = 70;
        }
    }

    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $auto = !empty($data->{'completion' . $suffix}) && $data->{'completion' . $suffix} == COMPLETION_TRACKING_AUTOMATIC;
            if (empty($data->{'completionattendedenabled' . $suffix}) || !$auto) {
                $data->{'completionattended' . $suffix} = 0;
            }
        }
    }
}
