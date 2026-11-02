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
 * Phone listener: recover an FSK ultrasonic token from the microphone.
 *
 * @module     mod_presence/ultrasonic_listen
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const OVERSAMPLE = 4;

/**
 * @param {number[]} bytes
 * @returns {number}
 */
const crc8 = (bytes) => {
    let crc = 0;
    for (const b of bytes) {
        crc ^= b;
        for (let i = 0; i < 8; i++) {
            crc = (crc & 0x80) ? ((crc << 1) ^ 0x07) & 0xff : (crc << 1) & 0xff;
        }
    }
    return crc;
};

/**
 * Format 12-byte compact payload as "<window>.<mac>".
 *
 * @param {number[]} bytes
 * @returns {string|null}
 */
const tokenFromPayload = (bytes) => {
    if (bytes.length !== 12) {
        return null;
    }
    const win = ((bytes[0] << 24) | (bytes[1] << 16) | (bytes[2] << 8) | bytes[3]) >>> 0;
    let mac = '';
    for (let i = 4; i < 12; i++) {
        mac += bytes[i].toString(16).padStart(2, '0');
    }
    return win + '.' + mac;
};

/**
 * @param {string} bits
 * @returns {string|null}
 */
const tokenFromBits = (bits) => {
    bits = bits.replace(/[^01]/g, '');
    const n = bits.length;
    for (let start = 0; start + 16 <= n; start++) {
        let sync = 0;
        for (let i = 0; i < 8; i++) {
            sync = (sync << 1) | (bits[start + i] === '1' ? 1 : 0);
        }
        if (sync !== 0xAA) {
            continue;
        }
        let len = 0;
        for (let i = 0; i < 8; i++) {
            len = (len << 1) | (bits[start + 8 + i] === '1' ? 1 : 0);
        }
        // Compact wire payload is always 12 bytes (uint32 window + 8-byte mac).
        const need = 8 + 8 + 8 * len + 8;
        if (len !== 12 || start + need > n) {
            continue;
        }
        const body = [];
        for (let i = 0; i < 1 + len; i++) {
            let byte = 0;
            for (let j = 0; j < 8; j++) {
                byte = (byte << 1) | (bits[start + 8 + i * 8 + j] === '1' ? 1 : 0);
            }
            body.push(byte);
        }
        let crc = 0;
        for (let i = 0; i < 8; i++) {
            crc = (crc << 1) | (bits[start + 16 + 8 * len + i] === '1' ? 1 : 0);
        }
        if (crc !== crc8(body)) {
            continue;
        }
        return tokenFromPayload(body.slice(1));
    }
    return null;
};

/**
 * @param {string} soft
 * @param {number} phase
 * @returns {string}
 */
const hardBitsFromPhase = (soft, phase) => {
    let out = '';
    for (let i = phase; i + OVERSAMPLE <= soft.length; i += OVERSAMPLE) {
        let ones = 0;
        for (let j = 0; j < OVERSAMPLE; j++) {
            if (soft[i + j] === '1') {
                ones++;
            }
        }
        out += ones * 2 >= OVERSAMPLE ? '1' : '0';
    }
    return out;
};

/**
 * @param {string} soft
 * @returns {string}
 */
const invertSoft = (soft) => soft.replace(/0/g, 'x').replace(/1/g, '0').replace(/x/g, '1');

/**
 * @param {Float32Array} samples
 * @param {number} sampleRate
 * @param {number} freq
 * @returns {number}
 */
const goertzelPower = (samples, sampleRate, freq) => {
    const n = samples.length;
    if (n < 16) {
        return 0;
    }
    const k = Math.round((freq * n) / sampleRate);
    const omega = (2 * Math.PI * k) / n;
    const coeff = 2 * Math.cos(omega);
    let s0 = 0;
    let s1 = 0;
    let s2 = 0;
    for (let i = 0; i < n; i++) {
        s0 = samples[i] + coeff * s1 - s2;
        s2 = s1;
        s1 = s0;
    }
    const real = s1 - s2 * Math.cos(omega);
    const imag = s2 * Math.sin(omega);
    return real * real + imag * imag;
};

/**
 * @param {HTMLCanvasElement} canvas
 * @param {AnalyserNode} analyser
 * @param {number} f0
 * @param {number} f1
 */
const paintSpectrum = (canvas, analyser, f0, f1) => {
    const ctx = canvas.getContext('2d');
    const {width, height} = canvas;
    const data = new Uint8Array(analyser.frequencyBinCount);
    analyser.getByteFrequencyData(data);
    const nyquist = analyser.context.sampleRate / 2;
    const lo = Math.max(0, Math.floor((f0 - 1500) / nyquist * data.length));
    const hi = Math.min(data.length - 1, Math.ceil((f1 + 1500) / nyquist * data.length));
    ctx.fillStyle = getComputedStyle(canvas).getPropertyValue('--bs-body-bg') || '#111';
    ctx.fillRect(0, 0, width, height);
    const span = Math.max(1, hi - lo);
    for (let i = lo; i <= hi; i++) {
        const x = ((i - lo) / span) * width;
        const h = (data[i] / 255) * height;
        const freq = i / data.length * nyquist;
        const near = Math.abs(freq - f0) < 100 || Math.abs(freq - f1) < 100;
        ctx.fillStyle = near ? '#198754' : '#6c757d';
        ctx.fillRect(x, height - h, Math.max(1, width / span), h);
    }
};

/**
 * @param {{f0: number, f1: number, bitMs: number, band: string, secure: boolean}} config
 */
export const init = (config) => {
    const root = document.getElementById('presence-ultrasonic-listen');
    const canvas = root.querySelector('[data-spectrum]');
    const listenBtn = root.querySelector('[data-listen]');
    const stopBtn = root.querySelector('[data-stoplisten]');
    const tokenEl = root.querySelector('[data-token]');
    const stateEl = root.querySelector('[data-state]');
    const httpsWarn = root.querySelector('[data-httpswarn]');

    if (!config.secure && location.protocol !== 'https:' && location.hostname !== 'localhost') {
        httpsWarn.hidden = false;
    }

    const bitMs = config.bitMs || 160;
    const softMs = bitMs / OVERSAMPLE;

    let audioCtx = null;
    let analyser = null;
    let stream = null;
    let listening = false;
    let raf = 0;
    let softBuffer = '';
    let lastSoft = 0;
    let lastSoftBit = '0';
    let lastToken = '';
    let silentMs = 0;
    let timeDomain = null;

    const setListening = (on) => {
        listening = on;
        listenBtn.hidden = on;
        stopBtn.hidden = !on;
    };

    const stop = () => {
        if (raf) {
            cancelAnimationFrame(raf);
            raf = 0;
        }
        if (stream) {
            stream.getTracks().forEach((t) => t.stop());
            stream = null;
        }
        analyser = null;
        timeDomain = null;
        if (audioCtx) {
            audioCtx.close().catch(() => null);
            audioCtx = null;
        }
        setListening(false);
        stateEl.textContent = stateEl.dataset.idle || 'Not listening.';
    };

    const tryDecode = () => {
        const candidates = [softBuffer, invertSoft(softBuffer)];
        for (const soft of candidates) {
            for (let phase = 0; phase < OVERSAMPLE; phase++) {
                const token = tokenFromBits(hardBitsFromPhase(soft, phase));
                if (token) {
                    lastToken = token;
                    tokenEl.textContent = token;
                    stateEl.textContent = stateEl.dataset.got || 'Token from microphone';
                    // Drop trailing bits so the next frame starts clean (avoids one-shot lock).
                    softBuffer = '';
                    lastSoft = 0;
                    return true;
                }
            }
        }
        return false;
    };

    const loop = (now) => {
        if (!listening || !analyser || !timeDomain) {
            return;
        }
        analyser.getFloatTimeDomainData(timeDomain);
        paintSpectrum(canvas, analyser, config.f0, config.f1);

        const rate = audioCtx.sampleRate;
        const e0 = goertzelPower(timeDomain, rate, config.f0);
        const e1 = goertzelPower(timeDomain, rate, config.f1);
        const signal = Math.max(e0, e1);
        if (signal < 1e-4) {
            silentMs += now - (lastSoft || now);
            // Emitter inter-frame gap: wipe the buffer so a noisy pass cannot poison the next.
            if (silentMs > bitMs * 0.75) {
                lastSoft = 0;
                softBuffer = '';
            }
            if (silentMs > 1500) {
                stateEl.textContent = lastToken
                    ? ((stateEl.dataset.got || 'Token from microphone') + ' — waiting for next…')
                    : (stateEl.dataset.nosignal || 'No signal');
            }
        } else {
            silentMs = 0;
            if (!lastSoft) {
                lastSoft = now;
            }
            // Mobile tabs throttle rAF; never flood identical catch-up samples.
            if (now - lastSoft > softMs * 3) {
                lastSoft = now - softMs;
            }
            if (now - lastSoft >= softMs) {
                const ratio = e1 / (e0 + 1e-12);
                if (ratio > 1.25) {
                    lastSoftBit = '1';
                } else if (ratio < 0.8) {
                    lastSoftBit = '0';
                }
                softBuffer += lastSoftBit;
                lastSoft += softMs;
                if (softBuffer.length > OVERSAMPLE * 2500) {
                    softBuffer = softBuffer.slice(-(OVERSAMPLE * 1800));
                }
                tryDecode();
            }
            const hard = Math.floor(softBuffer.length / OVERSAMPLE);
            if (!lastToken) {
                stateEl.textContent = (stateEl.dataset.hearing || 'Hearing carriers…') +
                    (hard ? ` (${hard} bits)` : '');
            } else if (hard > 20) {
                stateEl.textContent = (stateEl.dataset.got || 'Token from microphone') +
                    ` — relocking (${hard} bits)…`;
            }
        }
        raf = requestAnimationFrame(loop);
    };

    listenBtn.addEventListener('click', async() => {
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                audio: {
                    echoCancellation: false,
                    noiseSuppression: false,
                    autoGainControl: false,
                    channelCount: 1,
                },
            });
        } catch (e) {
            stateEl.textContent = stateEl.dataset.denied || 'Microphone permission denied.';
            httpsWarn.hidden = config.secure;
            return;
        }
        try {
            audioCtx = new (window.AudioContext || window.webkitAudioContext)({sampleRate: 48000});
        } catch (e) {
            audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        }
        if (audioCtx.state === 'suspended') {
            await audioCtx.resume();
        }
        const source = audioCtx.createMediaStreamSource(stream);
        analyser = audioCtx.createAnalyser();
        analyser.fftSize = 2048;
        analyser.smoothingTimeConstant = 0;
        source.connect(analyser);
        timeDomain = new Float32Array(analyser.fftSize);
        softBuffer = '';
        lastSoft = 0;
        lastSoftBit = '0';
        lastToken = '';
        silentMs = 0;
        setListening(true);
        stateEl.textContent = stateEl.dataset.listening || 'Listening…';
        raf = requestAnimationFrame(loop);
    });

    stopBtn.addEventListener('click', stop);

    stateEl.dataset.idle = 'Not listening.';
    stateEl.dataset.nosignal = stateEl.textContent;
};
