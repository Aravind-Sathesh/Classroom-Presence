# Anti-Proxy Attendance: System Design

Oct 23, 2026 · @Aravind · Source: [original brief](ORIGINAL_BRIEF.md) · Reasoning: [HANDOVER.md](HANDOVER.md)

This spec turns the handover's accepted approaches into a buildable system. It fixes the
architecture and the interfaces between the parts, and details sub-project 1 (the Moodle
plugin core) far enough to plan. Sub-projects 2–7 get their own spec when they come up.

## Decisions

| Topic | Decision |
| --- | --- |
| Where it lives | A new Moodle activity module, `mod_presence`, built on Moodle core APIs. It does not depend on mod_attendance |
| Moodle version | 5.3 LTS (changed from 4.4 on Oct 23, 2026 for Boost's native light/dark colour modes on Bootstrap 5.3). PHP 8.3+ |
| Names | The site is "Moodle \| BITS Hyderabad". The activity module is shown as "Classroom Presence" (component `mod_presence`) |
| Look | Boost's own light, dark and system colour modes. Plugin pages use Bootstrap 5 components and theme colours, with no palette of their own |
| Sign-in | Google (OAuth 2) for students and teachers, linked to the Moodle account with the same verified email. Sign-in never creates accounts. The admin keeps a password login |
| Student/teacher app | One React Native app (Android + iOS), with Kotlin/Swift native modules for audio, BLE, keystore and attestation |
| In the room | The classroom PC plays the ultrasonic signal from a Moodle page (Web Audio). The teacher's phone runs the app in teacher mode as the BLE anchor |
| Face matching | A self-hosted sidecar service on campus. Images never leave the institution. Matching runs slowly in the background, and the teacher sees its progress |
| Sessions | Admin imports the semester timetable once. The teacher taps Start in the room |
| Deciding presence | Evidence log, scored at close (approach A, below) |
| Selfie | Required on every submission: each attendance mark and each exit-test submission. Not on silent re-checks, which can't prompt the student |
| Exit tests | In-class MCQ quizzes the teacher triggers at any point, attempted offline. Restricted to students who pass presence. See sub-project 7 |
| Policy defaults (site settings) | Presence threshold 70%. One mark per student per course per slot. Fallback code rotation 10 s |

**Approach A.** At the initial mark and at each random re-check, the phone sends Moodle a
signed evidence bundle. Moodle verifies the cheap parts on receipt: attestation, signature
and ultrasonic token. The student sees "provisionally marked". When the session closes, an
ad-hoc task builds the BLE mesh graph, runs the location checks, computes each presence
score, writes grades and raises flags. The mesh can only be judged once everyone has
reported, so this is the only order that works. Bundles can also queue on flaky Wi-Fi.

## Moodle mapping

- **Subject = course.** "Enrolled in the subject" means enrolled in the course.
- **Section = group.** Sections are a timetable label only. A student can mark into any
  active session of their course, whichever group it was scheduled for. That is the
  handover's section rule.
- **One mark per (user, course, slot).** This is a unique DB index, so marking in two
  sections at the same slot fails at the database rather than in app code.
- **Room capacity cap.** Optional per room. Marks above capacity are accepted but flagged.
- **Grade.** One grade item per activity instance: the percentage of the course's closed
  sessions the student was present for.

## Components

```
 Classroom PC browser          Teacher phone (app, teacher mode)
 /mod/presence/emit.php        BLE anchor + its own evidence
        │ ultrasonic                    │ BLE
        ▼                               ▼
 Student phone (app) ── signed evidence bundles ──► Moodle: mod_presence
                                                      │  external functions (web services)
                                                      │  ad-hoc + scheduled tasks
                                                      ▼
                                              Face sidecar (HTTP, campus-only)
```

| Unit | Owns | Talks to |
| --- | --- | --- |
| `mod_presence` | Timetable, sessions, devices, evidence, scoring, flags, grades, privacy | App via web services. Face sidecar via server-side HTTP |
| Emitter page | Playing the rotating token through room speakers | Moodle (teacher's browser session) for the session secret |
| RN app | Binding, biometric signing, attestation, decoding, BLE, sensors, selfie capture | Moodle web services only |
| Face sidecar | Enrolment embedding, liveness, 1:1 match | Called only by Moodle |

## Sub-projects and order

1. **Plugin core.** Detailed below. Everything plugs into it.
2. **App shell.** Login, device binding, attestation, biometric keys, evidence queue.
3. **Ultrasonic.** Emitter page, decoder native module, room test mode, loopback test.
4. **BLE mesh + location.** Ephemeral IDs, scanning, the reachability scorer, BSSID/barometer/cluster checks.
5. **Selfie.** Face sidecar, ID-card enrolment, a selfie with liveness on every mark and
   every exit-test submission.
6. **Anomaly detection.** Paired devices, sensor sanity, marking patterns, fallback-code
   use per student and per room.
7. **Exit tests.** In-class offline MCQ quizzes. Outlined below. Polls come later.

After 1–3, the two most common proxies are blocked: logging in as a friend, and relaying a
code. Sub-projects 4–6 close the gaps the handover lists. Sub-project 7 needs 1–3 and 5.

**Selfie load.** A selfie on every mark means one face match per student per lecture,
arriving in bursts of hundreds. Matching doesn't have to be instant, because teachers
rarely look at attendance or exit-test results the same hour, or even the same day. So
Moodle stores each selfie and queues one ad-hoc task per match. The sidecar works through
the queue at whatever pace its hardware allows, and is sized for the daily total, not the
peak. The teacher's report shows a progress bar per session (for example "Face checks:
212 / 300") until the queue for that session is empty.

## Sub-project 1: plugin core

### Data model

Moodle table names have a 28-character limit with prefix, so the names stay short.

| Table | Key fields | Notes |
| --- | --- | --- |
| `presence` | course, name, grade, timemodified | Activity instance. One per course is expected |
| `presence_room` | name, capacity, ultrasonic_ok, tested_at, fallback_rate, fallback_flagged | Filled by room test mode (sub-project 3). `fallback_rate` is the share of submissions in the room that used the fallback code, over recent sessions |
| `presence_session` | presenceid, groupid, roomid, slotstart, slotend, teacherid, status (scheduled/live/scoring/matching/closed), secret, started_at, ended_at | Created by timetable import. `secret` is 32 random bytes, set at Start |
| `presence_device` | userid, platform, model, pubkey_bio, pubkey_bg, blekey, attest_status, route (ultrasonic/mesh), status (pending/active/revoked), approvedby | One active device per user, one user per device |
| `presence_mark` | sessionid, userid, courseid, slotstart, deviceid, provisional_at, score, present, flagged | Unique on (userid, courseid, slotstart) |
| `presence_check` | sessionid, userid, kind (mark/recheck), due_at, received_at, evidenceid, passed | Re-check times are drawn at Start and stay server-side |
| `presence_evidence` | sessionid, deviceid, checkid, payload (JSON), signature, sigkind (bio/bg), received_at, verdicts (JSON) | Raw bundle plus per-check verdicts, kept for audit and rescoring |
| `presence_flag` | userid, sessionid, kind, detail, status (open/cleared/confirmed), until | Feeds teacher review and admin device decisions |
| `presence_model` | platform, model, tries, ultrasonic_hits | Per phone model, so a new phone on a known-bad model starts on mesh |

### Session lifecycle

1. **Import.** An admin page (`timetable_import.php`, capability
   `mod/presence:importtimetable`) takes a CSV with columns course shortname, group
   idnumber, room, weekday, start, end, teacher username, term start and term end. It
   expands the CSV into `presence_session` rows for the term. Re-importing upserts on
   (course, group, slotstart) and never touches sessions that are already live or closed.
2. **Start.** The teacher taps Start in the app (`start_session`) or on the Moodle page.
   Start is allowed from 10 minutes before the slot to the slot's end. It sets `secret`,
   draws 2–3 random re-check times inside the slot, sets the session `live`, and opens
   `emit.php` for the classroom PC.
3. **Mark.** A student's app calls `submit_evidence` with kind `mark`. Moodle writes
   `presence_mark` with provisional status. Any check failure on receipt (attestation,
   signature, token) is stored as a verdict, never as an error, so scoring still sees it.
4. **Re-checks.** While live, the app polls `get_pending_checks` every 20 s. A due check is
   answered silently with the background key.
5. **Close.** The teacher taps End, or a scheduled task closes the session at slot end
   plus 10 min. The session moves to `scoring` and an ad-hoc task scores it (below).
   Bundles signed before close are accepted up to 10 min after it. Later bundles are
   rejected.
6. **Matching.** Every check except the selfie is scored. The session waits here while
   queued face matches finish in the background. The report shows provisional results and
   a progress bar for the face checks.
7. **Closed.** The last face match has landed. Scores are final, grades and completion
   update, and flags notify the teacher.

### Keys and signatures

When a device is bound, the app creates two hardware-backed keypairs. On Android these
live in Keystore (StrongBox where present). On iOS they live in the Secure Enclave.

- **Bio key.** Use requires a Class 3 biometric. There is no PIN fallback. The key is
  invalidated on new enrolments (`setInvalidatedByBiometricEnrollment(true)` /
  `.biometryCurrentSet`). It signs `mark` bundles, so the server sees proof that the
  biometric passed. When the bio key is invalidated, signing fails. The app re-binds, which
  forces a selfie (sub-project 5) and admin approval.
- **Background key.** No user presence is required. It signs `recheck` bundles, because a
  silent re-check can't prompt for a fingerprint.

Moodle also issues a `blekey`, the secret behind the device's rotating BLE IDs
(sub-project 4).

A bundle's signature covers the canonical JSON of its payload. The payload always carries
session id, check id, device id, client time and a server nonce from the last poll, which
stops replays.

### Evidence bundle (v1)

```json
{
  "v": 1, "session": 812, "check": 3301, "device": 77, "nonce": "…", "client_time": 1792400000,
  "attestation": "<Play Integrity / App Attest token>",
  "ultrasonic": {"window": 358480000, "token": "9f3a1c02", "snr_db": 14.2},
  "ble": [{"id": "<16-byte eph id, hex>", "rssi": -61, "t": 1792399998}],
  "wifi": [{"bssid": "a4:…", "rssi": -58}],
  "location": {"lat": 0, "lon": 0, "acc_m": 30, "src": "fused"},
  "pressure_hpa": 1008.42,
  "motion": {"accel_var": 0.013},
  "selfie": null
}
```

Fields that belong to later sub-projects may be absent. Scoring treats an absent check as
"not evaluated", not as a failure, until that sub-project is switched on in site settings.
That way sub-project 1 ships and is testable on its own.

### Scoring (ad-hoc task at close)

For each check point (the mark plus each re-check), these are the enabled checks:

| Check | Pass rule | Sub-project |
| --- | --- | --- |
| Attestation | Verified and not stale (≤ 5 min) | 2 |
| Signature | Valid for the device's bio/background key as required | 1 |
| Ultrasonic | Token equals the HMAC of the session secret for the window, within ±1 window. Skipped for devices routed to mesh | 3 |
| Mesh | The device has a path to the teacher's device in the sighting graph for that check | 4 |
| Location | Within 100 m of the teacher's fix, BSSID overlap with the teacher or a mesh neighbour, pressure within 0.4 hPa of the teacher (about one floor) | 4 |
| Cluster | The connected component's mean location is within 100 m of the teacher | 4 |
| Selfie | Liveness passes and the face matches the enrolled student. Applies to the mark check point only, not silent re-checks. Scored when its background match finishes, not at close | 5 |

A check point passes when every enabled check passes. A missed re-check counts as failed.
`score = passed / scheduled`. The student is `present` when score ≥ the threshold. Sub-project
1 ships the framework and the signature check. Every other check is a class implementing
one small `check` interface, registered by each later sub-project. This interface is
justified: six implementations are planned.

### Web services (service `presence_mobile`)

The app gets a token from `login/token.php?service=presence_mobile`. Every function checks
the device binding as well as capabilities.

| Function | Who | Purpose |
| --- | --- | --- |
| `mod_presence_register_device` | student, teacher | Submit public keys, model, attestation. Creates a pending or active device |
| `mod_presence_get_active_sessions` | student | Live sessions in the user's enrolled courses |
| `mod_presence_start_session` / `end_session` | teacher | Lifecycle |
| `mod_presence_get_pending_checks` | student, teacher | Due checks plus a fresh nonce |
| `mod_presence_submit_evidence` | student, teacher | Store a bundle and return provisional verdicts |
| `mod_presence_get_my_status` | student | Marks, scores, open flags |

### Capabilities

`addinstance`, `view`, `mark` (student), `managesessions` (teacher), `viewreports`,
`reviewflags`, `approvedevices` and `importtimetable` (both system context, admin).

### Moodle integration points

- **Events.** `session_started`, `session_closed`, `mark_submitted`, `device_registered`,
  `device_approved` and `flag_raised` go to the standard log.
- **Gradebook and completion.** `presence_update_grades`. Completion rule: "attended at
  least N% of sessions".
- **Calendar.** Sessions show as course events after import.
- **Messaging.** Message providers `flag_raised` (teacher) and `device_pending` (admin).
- **Privacy API.** Exports and deletes devices, marks, evidence and flags. Evidence older
  than the retention setting (default 180 days) is purged by a scheduled task. Selfies are
  covered in sub-project 5.
- **Backup/restore.** Activity settings and sessions. Devices and evidence are personal
  data and are excluded.
- **Reports.** A teacher report per course: session × student matrix, scores, flags, and
  a face-check progress bar for sessions still in `matching`. A CSV export uses the
  dataformat API.

### Errors

- Validation at the web-service boundary: param types, the device belongs to the caller,
  the session is live, the check belongs to the session.
- Duplicate marks hit the unique index. They are caught and returned as "already marked".
- A failing scoring task leaves the session in `scoring` and retries through Moodle's ad-hoc
  task backoff. A teacher can trigger rescoring from the report, which is safe because the
  evidence is kept raw.

### Testing

- **PHPUnit.** Timetable expansion, the unique-mark rule, signature verification with test
  keys, nonce replay, scoring aggregation with stub checks, and the privacy provider.
- **Behat.** Import a timetable, start and end a session, approve a device, view the report.
- **Web-service tests.** Each external function, with wrong-device and wrong-session cases.

## Sub-project 7 outline: exit tests

Detailed in its own spec later. These are the agreed rules.

- **What.** A short quiz of single-correct and multi-correct MCQs, created on an
  activity in advance and triggered by the teacher at any point in a live session. Polls
  come later.
- **Launch and download.** When the teacher launches, students' apps must pass a presence
  check (ultrasonic or BLE, as for attendance) before Moodle hands them the quiz,
  encrypted. Someone outside the room never gets the file.
- **Unlock.** A rotating code (30 s) unlocks the quiz. It is played over ultrasonic, so the
  phone applies it with no typing and it can't be relayed over WhatsApp.
- **Fallback for phones where ultrasonic and BLE both fail.** The projector shows a code
  that rotates faster (10 s, site setting). The student types it, and it serves as both
  presence proof and unlock. A selfie is required on every submission anyway, and
  fallback use is tracked (below).
- **Offline attempt.** The student switches on plane mode and answers. Each answer is
  stamped with the ultrasonic token heard at that moment (or the fallback code typed) and
  signed with the device key, because the phone clock can't be trusted offline. Plane mode
  is checked on Android. On iOS only "no network" can be checked. Either way it covers
  only that phone, so it reduces cheating rather than preventing it.
- **Marking.** Answers are auto-marked on upload. Exit tests get their own grade item,
  separate from attendance. The selfie check finishes in the background as for attendance,
  and the teacher sees the same progress bar.
- **Submission.** A selfie is taken offline with the answers. Everything uploads when the
  network returns. Moodle rejects answers stamped outside the quiz window and submissions
  received after the upload deadline (site setting).
- **Fallback tracking.** Fallback use is recorded per student and per room. A room whose
  fallback rate rises above a threshold is flagged as having unreliable speakers: room
  test mode is re-run, and students in that room aren't flagged for using the fallback
  there. A student who uses the fallback often in rooms where others don't, or whose
  phone has passed ultrasonic or BLE before, is flagged.

## Platform notes carried forward

iOS can't advertise BLE or record in the background reliably. On iOS the app asks students
to keep it open during the lecture and answers re-checks in the foreground. Android uses a
foreground service. Permissions: Bluetooth, microphone, and location (location is needed to
read BSSIDs).

## Out of scope

Additional hardware, manual teacher checks, and real-time face-match results.
