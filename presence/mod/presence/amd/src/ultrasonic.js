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
 * Laptop emitter: plays a rotating near-ultrasonic FSK token and shows a spectrum.
 *
 * @module     mod_presence/ultrasonic
 * @copyright  2026 Aravind Sathesh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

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
        const near = Math.abs(freq - f0) < 80 || Math.abs(freq - f1) < 80;
        ctx.fillStyle = near ? '#0d6efd' : '#6c757d';
        ctx.fillRect(x, height - h, Math.max(1, width / span), h);
    }
};

/**
 * @param {HTMLCanvasElement} canvas
 */
const paintIdle = (canvas) => {
    const ctx = canvas.getContext('2d');
    const {width, height} = canvas;
    ctx.fillStyle = getComputedStyle(canvas).getPropertyValue('--bs-body-bg') || '#111';
    ctx.fillRect(0, 0, width, height);
    ctx.fillStyle = '#adb5bd';
    ctx.font = '20px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText('Not playing — press Play', width / 2, height / 2);
};

/**
 * Poll against this page's path so tunnel/localhost wwwroot cannot break fetch.
 *
 * @returns {string}
 */
const pagePollUrl = () => {
    const u = new URL(window.location.href);
    u.searchParams.set('poll', '1');
    return u.pathname + u.search;
};

/**
 * @param {string} pollurl
 * @param {Object} [bootstrap]
 */
export const initEmitter = (pollurl, bootstrap = {}) => {
    const root = document.getElementById('presence-ultrasonic');
    const canvas = root.querySelector('[data-spectrum]');
    const playBtn = root.querySelector('[data-play]');
    const stopBtn = root.querySelector('[data-stop]');
    const status = root.querySelector('[data-status]');
    const tokenEl = root.querySelector('[data-token]');
    const expiresEl = root.querySelector('[data-expires]');
    const listenWrap = root.querySelector('[data-listenwrap]');
    const listenLink = root.querySelector('[data-listenurl]');
    const resolvedPoll = pagePollUrl();

    let audioCtx = null;
    let oscillator = null;
    let gain = null;
    let analyser = null;
    let playing = false;
    let bits = bootstrap.bits || '';
    let bitMs = bootstrap.bitMs || 160;
    let f0 = bootstrap.f0 || 8000;
    let f1 = bootstrap.f1 || 9000;
    let scheduleTimer = 0;
    let raf = 0;
    let frameEpoch = 0;

    let schedule = Array.isArray(bootstrap.schedule) ? bootstrap.schedule.slice() : [];
    let scheduleIndex = 0;
    let windowMs = bootstrap.windowMs || 40000;
    let sliceEndsAt = Date.now() + (bootstrap.expires || windowMs);

    const setListenUrl = (url) => {
        if (!url) {
            return;
        }
        try {
            const lu = new URL(url, window.location.href);
            listenLink.href = window.location.origin + lu.pathname + lu.search;
        } catch (e) {
            listenLink.href = url;
        }
        listenWrap.hidden = false;
    };

    const applySlot = (slot, expiresMs) => {
        if (!slot) {
            return false;
        }
        const bitsChanged = slot.bits && slot.bits !== bits;
        bits = slot.bits || '';
        tokenEl.textContent = slot.token || '—';
        sliceEndsAt = Date.now() + Math.max(0, expiresMs);
        expiresEl.textContent = Math.max(0, Math.ceil(expiresMs / 1000));
        playBtn.disabled = !bits;
        if (bitsChanged && playing) {
            scheduleFrame(++frameEpoch);
        }
        return true;
    };

    const ingestPayload = (data) => {
        if (!data || !data.live) {
            return false;
        }
        f0 = data.f0 || f0;
        f1 = data.f1 || f1;
        bitMs = data.bitMs || bitMs;
        windowMs = data.windowMs || windowMs;
        if (Array.isArray(data.schedule) && data.schedule.length) {
            schedule = data.schedule.slice();
            scheduleIndex = 0;
        }
        setListenUrl(data.listenurl);
        const slot = schedule[scheduleIndex] || {token: data.token, bits: data.bits};
        return applySlot(slot, data.expires || windowMs);
    };

    ingestPayload(bootstrap);
    paintIdle(canvas);
    setListenUrl(bootstrap.listenurl);

    // Local rotation — works even when the tunnel poll request fails.
    setInterval(() => {
        if (!schedule.length) {
            return;
        }
        const left = sliceEndsAt - Date.now();
        expiresEl.textContent = Math.max(0, Math.ceil(left / 1000));
        if (left > 0) {
            return;
        }
        if (scheduleIndex + 1 >= schedule.length) {
            expiresEl.textContent = '0';
            return;
        }
        scheduleIndex += 1;
        applySlot(schedule[scheduleIndex], windowMs);
    }, 200);

    const setPlaying = (on) => {
        playing = on;
        playBtn.hidden = on;
        stopBtn.hidden = !on;
        if (!on) {
            paintIdle(canvas);
        }
    };

    const clearOsc = () => {
        if (scheduleTimer) {
            clearTimeout(scheduleTimer);
            scheduleTimer = 0;
        }
        if (raf) {
            cancelAnimationFrame(raf);
            raf = 0;
        }
        if (oscillator) {
            try {
                oscillator.stop();
            } catch (e) {
                // Already stopped.
            }
            oscillator.disconnect();
            oscillator = null;
        }
        if (gain) {
            gain.disconnect();
            gain = null;
        }
        analyser = null;
    };

    const stopAudio = () => {
        clearOsc();
        setPlaying(false);
    };

    const paintLoop = () => {
        if (!playing || !analyser) {
            return;
        }
        paintSpectrum(canvas, analyser, f0, f1);
        raf = requestAnimationFrame(paintLoop);
    };

    /**
     * @param {number} epoch
     */
    const scheduleFrame = (epoch) => {
        if (!playing || !oscillator || !gain || !bits.length || epoch !== frameEpoch) {
            return;
        }
        const sec = bitMs / 1000;
        const gap = 0.5;
        // Send the same frame twice, then silence — phone often needs a clean second pass.
        const repeats = 2;
        const t0 = audioCtx.currentTime + 0.02;
        oscillator.frequency.cancelScheduledValues(t0);
        gain.gain.cancelScheduledValues(t0);
        gain.gain.setValueAtTime(1.0, t0);
        for (let r = 0; r < repeats; r++) {
            const base = t0 + r * bits.length * sec;
            for (let i = 0; i < bits.length; i++) {
                oscillator.frequency.setValueAtTime(bits[i] === '1' ? f1 : f0, base + i * sec);
            }
        }
        const end = t0 + repeats * bits.length * sec;
        gain.gain.setValueAtTime(0.0001, end);
        const waitMs = Math.max(50, (repeats * bits.length * bitMs) + gap * 1000 - 20);
        scheduleTimer = setTimeout(() => scheduleFrame(epoch), waitMs);
    };

    const startAudio = async() => {
        if (!bits) {
            status.textContent = 'Waiting for a live session…';
            return;
        }
        try {
            audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)({sampleRate: 48000});
        } catch (e) {
            audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        }
        if (audioCtx.state === 'suspended') {
            await audioCtx.resume();
        }
        clearOsc();
        setPlaying(true);
        gain = audioCtx.createGain();
        gain.gain.value = 1.0;
        analyser = audioCtx.createAnalyser();
        analyser.fftSize = 2048;
        oscillator = audioCtx.createOscillator();
        oscillator.type = 'sine';
        oscillator.frequency.value = f0;
        oscillator.connect(gain);
        gain.connect(analyser);
        analyser.connect(audioCtx.destination);
        oscillator.start();
        status.textContent = 'Playing… leave this on Stop until the phone shows the code.';
        frameEpoch++;
        scheduleFrame(frameEpoch);
        raf = requestAnimationFrame(paintLoop);
    };

    playBtn.addEventListener('click', () => startAudio());
    stopBtn.addEventListener('click', () => {
        stopAudio();
        status.textContent = 'Stopped.';
    });

    const poll = async() => {
        let wait = 5000;
        try {
            const res = await fetch(resolvedPoll, {
                credentials: 'same-origin',
                headers: {Accept: 'application/json'},
                cache: 'no-store',
            });
            const text = await res.text();
            const data = JSON.parse(text);
            if (!data.live) {
                stopAudio();
                root.querySelector('[data-ended]').hidden = false;
                tokenEl.textContent = '—';
                listenWrap.hidden = true;
                playBtn.disabled = true;
                schedule = [];
                return;
            }
            ingestPayload(data);
            wait = Math.min(10000, Math.max(2000, data.expires || 5000));
            if (!playing) {
                status.textContent = status.dataset.idlehint ||
                    'Volume up → press Play until it says Stop. Keep it playing.';
            }
        } catch (e) {
            // Schedule already rotates locally; poll is only a refill.
            if (!playing && schedule.length) {
                status.textContent = 'Token schedule active offline. Press Play and keep it on Stop.';
            } else if (!playing) {
                status.textContent = 'Could not refresh token… Press Play anyway if a code is shown.';
            }
        }
        setTimeout(poll, wait);
    };
    status.dataset.idlehint = status.textContent;
    poll();
    navigator.wakeLock?.request('screen').catch(() => null);
};
