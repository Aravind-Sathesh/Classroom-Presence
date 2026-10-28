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
 * Scan page: works out on the phone how far it is from the classroom screen, then marks the
 * student. Only the distance and its accuracy are sent; neither location leaves its device.
 * When the classroom screen has a location, the phone must share a precise one: an approximate
 * fix or a refusal stops the mark and says how to switch Precise Location on.
 *
 * @module     mod_presence/scan
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Great-circle distance in metres.
 *
 * @param {number} lat1
 * @param {number} lon1
 * @param {number} lat2
 * @param {number} lon2
 * @returns {number}
 */
const metres = (lat1, lon1, lat2, lon2) => {
    const rad = Math.PI / 180;
    const a = Math.sin((lat2 - lat1) * rad / 2) ** 2
        + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin((lon2 - lon1) * rad / 2) ** 2;
    return 12742000 * Math.asin(Math.sqrt(a));
};

// ponytail: "approximate" location reports about 2 km on Android and more on iOS; precise fixes
// indoors are usually under 200 m. Tune if precise phones in big halls get turned away.
const PRECISE = 1000;

export const init = () => {
    const form = document.getElementById('presence-scan');
    // The fragment is "lat,lon,accuracy". Signing in loses it, so scan.php keeps it in this tab.
    let fix = location.hash.slice(1);
    try {
        fix = fix || sessionStorage.getItem('presence-fix') || '';
    } catch (e) {
        // Storage blocked: mark without a distance.
    }
    const [lat, lon, accuracy] = fix.split(',').map(Number);
    const submit = () => form.requestSubmit();
    if (!fix || [lat, lon, accuracy].some(Number.isNaN) || !navigator.geolocation) {
        submit();
        return;
    }
    const block = (reason) => {
        form.querySelectorAll('[data-state]').forEach((el) => (el.hidden = el.dataset.state !== reason));
    };
    navigator.geolocation.getCurrentPosition((p) => {
        if (p.coords.accuracy > PRECISE) {
            block('imprecise');
            return;
        }
        form.elements.distance.value = Math.round(metres(lat, lon, p.coords.latitude, p.coords.longitude));
        form.elements.accuracy.value = Math.round(Math.max(accuracy, p.coords.accuracy));
        submit();
    }, (e) => block(e.code === e.PERMISSION_DENIED ? 'denied' : 'imprecise'),
    {enableHighAccuracy: true, timeout: 20000, maximumAge: 0});
};
