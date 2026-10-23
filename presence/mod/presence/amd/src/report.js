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
 * Attendance report: opens the enrolment photo and the selfie side by side.
 *
 * @module     mod_presence/report
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {get_string as getString} from 'core/str';

export const init = () => {
    const dialog = document.getElementById('presence-compare');
    document.getElementById('presence-report').addEventListener('click', async e => {
        const button = e.target.closest('.presence-selfie');
        if (!button) {
            return;
        }
        const {name, time, enrol, selfie} = button.dataset;
        dialog.querySelector('[data-name]').textContent = name;
        dialog.querySelector('[data-enrol]').src = enrol;
        const img = dialog.querySelector('[data-selfie]');
        img.hidden = !selfie;
        img.src = selfie;
        dialog.querySelector('[data-time]').textContent = await getString(selfie ? 'selfieat' : 'noselfie', 'mod_presence', time);
        dialog.showModal();
    });
};
