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
 * Custom date picker (WAI-ARIA date picker dialog pattern) for templates/datepicker.mustache.
 * Weeks start on Monday. Days that have sessions get a dot.
 *
 * @module     mod_presence/datepicker
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {attach, submit} from 'mod_presence/popover';

const iso = d => [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-');
const parse = s => {
    const [y, m, d] = s.split('-').map(Number);
    return new Date(y, m - 1, d);
};
const weekday = d => (d.getDay() + 6) % 7;

/**
 * @param {string} id the picker element's id
 */
export const init = id => {
    const root = document.getElementById(id);
    const {value, today} = root.dataset;
    const marked = new Set(root.dataset.marked.split(',').filter(Boolean));
    const title = root.querySelector('[aria-live]');
    const grid = root.querySelector('.presence-grid');
    const lang = document.documentElement.lang || undefined;
    const long = new Intl.DateTimeFormat(lang, {weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'});
    const month = new Intl.DateTimeFormat(lang, {month: 'long', year: 'numeric'});
    const dow = new Intl.DateTimeFormat(lang, {weekday: 'short'});
    let focus = parse(value);

    const render = () => {
        const first = new Date(focus.getFullYear(), focus.getMonth(), 1);
        const day = new Date(first);
        day.setDate(1 - weekday(first));
        title.textContent = month.format(first);
        grid.replaceChildren();
        for (let i = 0; i < 7; i++) {
            const span = document.createElement('span');
            span.className = 'presence-dow';
            span.setAttribute('aria-hidden', 'true');
            span.textContent = dow.format(new Date(2026, 0, 5 + i)).slice(0, 2);
            grid.append(span);
        }
        const want = iso(focus);
        for (let i = 0; i < 42; i++, day.setDate(day.getDate() + 1)) {
            const key = iso(day);
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'presence-day'
                + (day.getMonth() === first.getMonth() ? '' : ' presence-out')
                + (key === today ? ' presence-today' : '')
                + (marked.has(key) ? ' presence-has' : '');
            b.textContent = day.getDate();
            b.dataset.date = key;
            b.tabIndex = key === want ? 0 : -1;
            b.setAttribute('aria-pressed', key === value ? 'true' : 'false');
            b.setAttribute('aria-label', long.format(day));
            grid.append(b);
        }
    };
    const moveTo = d => {
        focus = d;
        render();
        grid.querySelector(`[data-date="${iso(focus)}"]`).focus();
    };
    const choose = key => {
        popover.close();
        if (key !== value) {
            submit(root, key);
        }
    };
    const popover = attach(root, () => moveTo(parse(value)));

    root.querySelector('.presence-popover').addEventListener('click', e => {
        const t = e.target.closest('button');
        if (!t) {
            return;
        }
        if (t.dataset.date) {
            choose(t.dataset.date);
        } else if (t.dataset.step) {
            focus = new Date(focus.getFullYear(), focus.getMonth() + Number(t.dataset.step), 1);
            render();
        } else if ('today' in t.dataset) {
            choose(today);
        }
    });
    grid.addEventListener('keydown', e => {
        if (!e.target.dataset.date) {
            return;
        }
        const y = focus.getFullYear();
        const m = focus.getMonth();
        const d = focus.getDate();
        const moves = {
            ArrowLeft: new Date(y, m, d - 1),
            ArrowRight: new Date(y, m, d + 1),
            ArrowUp: new Date(y, m, d - 7),
            ArrowDown: new Date(y, m, d + 7),
            PageUp: new Date(y, m - 1, d),
            PageDown: new Date(y, m + 1, d),
            Home: new Date(y, m, d - weekday(focus)),
            End: new Date(y, m, d + 6 - weekday(focus)),
        };
        if (e.key in moves) {
            e.preventDefault();
            moveTo(moves[e.key]);
        }
    });
};
