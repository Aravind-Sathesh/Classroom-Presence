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
 * Open/close behaviour shared by the dropdown and the date picker: one popover open at a
 * time, closed by a click outside or by Escape, focus returned to the trigger.
 *
 * @module     mod_presence/popover
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

let current = null;

document.addEventListener('pointerdown', e => {
    if (current && !current.root.contains(e.target)) {
        current.close(false);
    }
});

/**
 * Wires a trigger button to its popover.
 *
 * @param {HTMLElement} root the .presence-picker element
 * @param {Function} onOpen called after the popover is shown, to move focus into it
 * @returns {{open: Function, close: Function, isOpen: Function}}
 */
export const attach = (root, onOpen) => {
    const trigger = root.querySelector('.presence-trigger');
    const pop = root.querySelector('.presence-popover');
    const api = {
        root,
        isOpen: () => !pop.hidden,
        open() {
            if (current && current !== api) {
                current.close(false);
            }
            pop.hidden = false;
            trigger.setAttribute('aria-expanded', 'true');
            current = api;
            onOpen();
        },
        close(refocus = true) {
            pop.hidden = true;
            trigger.setAttribute('aria-expanded', 'false');
            if (current === api) {
                current = null;
            }
            if (refocus) {
                trigger.focus();
            }
        },
    };
    trigger.addEventListener('click', () => (api.isOpen() ? api.close() : api.open()));
    pop.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            e.preventDefault();
            api.close();
        }
    });
    pop.addEventListener('focusout', e => {
        if (e.relatedTarget && !root.contains(e.relatedTarget)) {
            api.close(false);
        }
    });
    return api;
};

/**
 * Sets the picker's hidden input and submits the form it sits in.
 *
 * @param {HTMLElement} root the .presence-picker element
 * @param {string} value
 */
export const submit = (root, value) => {
    root.querySelector('input[type="hidden"]').value = value;
    root.closest('form').requestSubmit();
};
