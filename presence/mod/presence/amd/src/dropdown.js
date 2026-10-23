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
 * Custom select (WAI-ARIA listbox pattern) for templates/dropdown.mustache.
 *
 * @module     mod_presence/dropdown
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {attach, submit} from 'mod_presence/popover';

/**
 * @param {string} id the picker element's id
 */
export const init = id => {
    const root = document.getElementById(id);
    const list = root.querySelector('[role="listbox"]');
    const items = [...list.querySelectorAll('[role="option"]')];
    let active = 0;

    const highlight = i => {
        active = Math.max(0, Math.min(items.length - 1, i));
        items.forEach((li, j) => li.classList.toggle('presence-active', j === active));
        list.setAttribute('aria-activedescendant', items[active].id);
        items[active].scrollIntoView({block: 'nearest'});
    };
    const popover = attach(root, () => {
        highlight(Math.max(0, items.findIndex(li => li.getAttribute('aria-selected') === 'true')));
        list.focus();
    });
    const choose = i => {
        popover.close();
        if (items[i].getAttribute('aria-selected') !== 'true') {
            submit(root, items[i].dataset.value);
        }
    };

    root.querySelector('.presence-trigger').addEventListener('keydown', e => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            popover.open();
        }
    });
    list.addEventListener('keydown', e => {
        const moves = {ArrowDown: active + 1, ArrowUp: active - 1, Home: 0, End: items.length - 1};
        if (e.key in moves) {
            e.preventDefault();
            highlight(moves[e.key]);
        } else if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            choose(active);
        } else if (e.key === 'Tab') {
            popover.close(false);
        }
    });
    list.addEventListener('click', e => {
        const li = e.target.closest('[role="option"]');
        if (li) {
            choose(items.indexOf(li));
        }
    });
    list.addEventListener('mousemove', e => {
        const li = e.target.closest('[role="option"]');
        if (li) {
            highlight(items.indexOf(li));
        }
    });
};
