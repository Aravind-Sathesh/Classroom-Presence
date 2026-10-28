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
 * Classroom screen: draws the rotating QR code. This screen's location goes in the link's
 * fragment, which the phone reads and browsers never send to Moodle.
 *
 * @module     mod_presence/qr
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import QR from 'mod_presence/qrcode';

const draw = (svg, text) => {
    const {modules} = QR.create(text, {errorCorrectionLevel: 'M'});
    const size = modules.size;
    let path = '';
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            if (modules.get(y, x)) {
                path += `M${x + 4} ${y + 4}h1v1h-1z`;
            }
        }
    }
    svg.setAttribute('viewBox', `0 0 ${size + 8} ${size + 8}`);
    svg.innerHTML = `<rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="${path}"/>`;
};

/**
 * Starts polling for codes.
 *
 * @param {string} pollurl returns {live, url, expires (ms), marked}
 */
export const init = (pollurl) => {
    const root = document.getElementById('presence-qr');
    const svg = root.querySelector('svg');
    const showLocation = (state) => root.querySelectorAll('[data-location]')
        .forEach((el) => (el.hidden = el.dataset.location !== state));
    let fix = '';
    let shown = '';

    if (navigator.geolocation) {
        navigator.geolocation.watchPosition((p) => {
            fix = `#${p.coords.latitude.toFixed(5)},${p.coords.longitude.toFixed(5)},${Math.round(p.coords.accuracy)}`;
            root.querySelector('[data-accuracy]').textContent = `±${Math.round(p.coords.accuracy)} m`;
            showLocation('ok');
        }, () => showLocation(fix ? 'ok' : 'none'), {enableHighAccuracy: true});
    } else {
        showLocation('none');
    }
    navigator.wakeLock?.request('screen').catch(() => null);

    const tick = async() => {
        let wait = 2000;
        try {
            const code = await (await fetch(pollurl)).json();
            if (!code.live) {
                svg.remove();
                root.querySelector('[data-ended]').hidden = false;
                return;
            }
            root.querySelector('[data-marked]').textContent = code.marked;
            wait = code.expires;
            if (code.url + fix !== shown) {
                shown = code.url + fix;
                draw(svg, shown);
            }
        } catch (e) {
            // Keep the last code up and try again shortly.
        }
        setTimeout(tick, wait + 50);
    };
    tick();
};
