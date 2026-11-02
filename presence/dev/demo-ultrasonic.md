# Ultrasonic desk demo (laptop → phone)

Professor-facing proof that a **rotating presence token** can leave the laptop speakers
and be recovered on a phone microphone using browser DSP. This is **not** full PLAN-1
sub-project 3 (no native decoder APK, no attendance grade from ultrasound yet).

For humans: follow **Quick demo**. For coding agents: also read **Architecture**,
**Protocol**, **Files**, and **Do not break**.

---

## Quick demo

### Prerequisites

- Moodle + `mod_presence` running (`dev/mdc.ps1 up -d` on Windows, or `dev/mdc up -d`).
- Plugin upgraded / caches purged after pulling this work:
  ```bash
  dev/mdc exec webserver php admin/cli/upgrade.php --non-interactive
  # Moodle 5.3 volume layout may use public/:
  #   php public/admin/cli/upgrade.php --non-interactive
  dev/mdc exec webserver php admin/cli/purge_caches.php
  ```
- Seeded teacher login (e.g. `teacher` / `Teacher1!`).
- **HTTPS** for the phone mic (browsers block `getUserMedia` on plain LAN HTTP).

### HTTPS tunnel (required for phone)

```bash
cloudflared tunnel --url http://localhost:8000
```

1. Copy the `https://….trycloudflare.com` URL.
2. Open Moodle on the **laptop** via that **https://** URL (not `http://localhost:8000`).
3. Patch wwwroot once if redirects jump back to localhost:
   ```bash
   # From presence/ with Docker up — see patch-tunnel-wwwroot.php
   dev/mdc exec webserver php /path/to/patch   # or apply the same snippet in config.php
   ```
   `dev/patch-tunnel-wwwroot.php` inserts a `*.trycloudflare.com` / ngrok branch that sets
   `$CFG->wwwroot` and `$CFG->sslproxy = true` from `HTTP_HOST`.

### Run

1. Teacher: Attendance → **Start session** → **Show ultrasonic**.
2. Laptop: volume up, **built-in speakers** (not Bluetooth headphones), phone ~0.5 m away.
3. Press **Play**. The button must stay on **Stop**. Spectrum must move. You should hear a
   soft high beep pattern (**8 / 9 kHz**). If the canvas says **Not playing — press Play**,
   sound is off.
4. Phone (same https site, student or teacher): **Listen on phone** / **Start listening**,
   allow mic. Keep laptop playing. Decode often takes **~20–40 s** (one framed pass ≈ 20 s;
   token window is **60 s**).
5. Phone shows the same `window.mac` string as the laptop — decoded from **audio only**,
   not fetched from the server.
6. Mute laptop → phone loses lock / shows no signal.

Student attendance view also shows a **Start listening** CTA when a session is live.

---

## What success looks like

| Device | Good | Bad |
|--------|------|-----|
| Laptop | Button **Stop**, moving spectrum, code changes every ~60 s | **Play** still showing, “Not playing” |
| Phone | Status → token string matching laptop | Stuck on “Hearing carriers” forever, or “No signal” |

Intermittent lock (works once, then fails) was often leftover bit-buffer junk after a
partial frame; current JS clears the buffer on silence and after each successful CRC.

---

## Architecture (agent map)

```
Teacher browser (ultrasonic.php)
  └─ AMD mod_presence/ultrasonic
       ├─ bootstrap / schedule: token + FSK bit string from PHP
       ├─ Play: Web Audio oscillator, FSK 8 kHz / 9 kHz
       └─ optional poll: refill schedule (page also rotates schedule locally)

Acoustic path: laptop speakers ──► air ──► phone mic

Phone browser (ultrasonic_listen.php)
  └─ AMD mod_presence/ultrasonic_listen
       ├─ getUserMedia (needs HTTPS)
       ├─ Goertzel energy at f0/f1 → soft bits → majority vote
       └─ find sync 0xAA + CRC-8 → display token
```

**Important:** the listen page never GETs the live token from Moodle. Matching strings mean
the acoustic modem worked.

---

## Protocol

| Piece | Value |
|-------|--------|
| Token shape | `<window>.<16 hex mac>` — HMAC of session secret + window |
| Token lifetime | `ultrasonic::WINDOW` = **60** seconds |
| Wire payload | Binary: `uint32` window + 8-byte mac (12 bytes), not ASCII |
| Frame | `0xAA` + `len` + payload + CRC-8 (poly 0x07) → **120 bits** |
| Modulation | FSK: bit0 = **f0**, bit1 = **f1**, MSB first |
| Phone band (default) | f0=**8000**, f1=**9000**, bitMs=**160** |
| High band (`?freq=high`) | 18 / 19 kHz — often fails on phone browsers |
| Emitter | Schedules each frame **twice**, then ~0.5 s silence (resync gap) |

Round-trip check (in Docker):

```bash
dev/mdc exec webserver php public/mod/presence/cli/check_ultrasonic_roundtrip.php
```

PHPUnit: `mod/presence/tests/ultrasonic_test.php`.

---

## Files

| Path | Role |
|------|------|
| `mod/presence/classes/local/ultrasonic.php` | Token, band, frame, bits, CRC, decode |
| `mod/presence/ultrasonic.php` | Teacher emitter page + JSON poll + bootstrap schedule |
| `mod/presence/ultrasonic_listen.php` | Phone listen page (config JSON only: f0/f1/bitMs) |
| `mod/presence/amd/src/ultrasonic.js` | Emitter UI + Web Audio FSK |
| `mod/presence/amd/src/ultrasonic_listen.js` | Mic + Goertzel + bit sync + CRC |
| `mod/presence/amd/build/ultrasonic*.min.js` | What Moodle loads (rebuild after src edits) |
| `mod/presence/templates/ultrasonic_*.mustache` | UI shells |
| `mod/presence/view.php` + student/teacher templates | Live-session Listen / Show ultrasonic CTAs |
| `dev/build-ultrasonic-amd.js` | `node dev/build-ultrasonic-amd.js` → amd/build |
| `dev/patch-tunnel-wwwroot.php` | One-shot config.php patch for Cloudflare/ngrok |

After editing `amd/src/*.js`:

```bash
node presence/dev/build-ultrasonic-amd.js
# then purge Moodle caches so jsrev refreshes
```

Bump `$plugin->version` in `version.php` when shipping PHP/template/string changes, then
run `admin/cli/upgrade.php`.

---

## Tunnel / wwwroot pitfalls

- Phone on `https://….trycloudflare.com` while laptop on `http://localhost:8000` → redirects
  and broken cookies. **Both** devices must use the tunnel URL (or another shared HTTPS origin).
- Poll used to fail behind the tunnel when wwwroot disagreed with the browser host. Emitter
  now (1) polls `pathname + ?poll=1` on the **current** origin, (2) embeds a multi-window
  **schedule** so the token still rotates every 60 s if poll fails.
- Define `AJAX_SCRIPT` when `poll=1` so login failures return JSON, not HTML redirects.

---

## Do not break (agent guardrails)

- Do **not** make the listen page fetch the token from the server to “fix” demos — that
  destroys the acoustic proof.
- Keep default carriers in the **flat phone-mic region** (~≤10 kHz). 15–19 kHz is hostile
  in Chromium/WebKit getUserMedia.
- Frame duration must stay well under `WINDOW` (prefer ≥2 full frames per window). Changing
  `BIT_MS` or payload size without adjusting `WINDOW` causes “hearing carriers, no code”.
- Always rebuild `amd/build/*.min.js` after `amd/src` edits; Moodle does not load `src/` in
  production mode.
- Same-device Bluetooth headphones on the laptop = phone hears nothing useful.

---

## Related PLAN-1 note

Full ultrasonic attendance (SP3) may later use a native decoder and marking path. This demo
only proves **speaker → mic → same rotating code** in stock mobile browsers over HTTPS.
