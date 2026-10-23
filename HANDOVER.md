# Presence: Handover

Oct 23, 2026 · @Aravind

This folder holds everything for the anti-proxy attendance and exit-test system. It is
self-contained and can be moved anywhere. No code has been written yet. This file records
how the design was reached, what was decided, why, and what is still open, so someone
picking it up doesn't have to redo the reasoning.

| File | What it is |
| --- | --- |
| `HANDOVER.md` | This file: the reasoning and decisions |
| [`DESIGN.md`](DESIGN.md) | The system design. Architecture and interfaces for everything, plus a detailed design of sub-project 1 (the Moodle plugin core). It is the input to the implementation plan |
| [`PLAN-1-plugin-core.md`](PLAN-1-plugin-core.md) | Task-by-task implementation plan for sub-project 1, the Moodle plugin core, with full code and tests. It lists nine small deviations from `DESIGN.md` settled during planning |
| [`ORIGINAL_BRIEF.md`](ORIGINAL_BRIEF.md) | The anti-proxy brainstorming handover this work started from. Unchanged. Where it and `DESIGN.md` disagree, `DESIGN.md` wins (see "What changed from the brief") |

Read this file first, then `DESIGN.md`. `ORIGINAL_BRIEF.md` is the background on *why*
each presence technique was chosen.

---

## 1. The problem

Teachers want lecture attendance to be digital, and the main goal is to stop **proxy
marking**: one student marking for an absent friend. The usual patterns are:

- logging into the friend's account on your own phone,
- forwarding a code or screenshot over WhatsApp,
- carrying the friend's phone into class.

Later a second feature was added: **exit tests**. These are short in-class MCQ quizzes the
teacher can trigger at any point, which only students physically in the room can take.

The brief fixed these constraints, and every decision below respects them:

- **No extra hardware.** No beacons, NFC readers, door tablets or cameras.
- **No manual teacher work.** No headcounts or roll-call spot checks.
- **Students relay fast.** Anything that can be forwarded as a screenshot or code within
  seconds is defeated.
- **Large rooms.** Halls can exceed 20 m, so a short-range check from the teacher's phone
  alone isn't enough.
- **One campus Wi-Fi mesh.** One SSID covers the whole campus, so Wi-Fi name or IP range
  can't tell rooms apart.

## 2. How presence is proven (from the brief, kept)

The brief already chose the techniques. They are summarised here because every later
decision builds on them.

- **Identity: is this the right student?**
  - **Device binding:** one device per account, one account per device. Changing device
    needs admin approval, which kills "log in as a friend on my phone".
  - **Strong biometric** to sign each mark.
  - **A selfie** (see decision 10).
- **Presence: is this phone in the room?**
  - **A rotating ultrasonic token** (18–20 kHz) played through the room speakers. Phone
    mics decode it, and WhatsApp audio strips those frequencies, so it can't be relayed.
  - **A BLE mesh:** each phone detects nearby phones, and a phone counts only if a chain of
    detections leads back to the teacher's phone. Room size stops mattering, and a group
    in a hostel forms an island with no path to the teacher.
  - **Relative location:** GPS/Wi-Fi position, visible access points (BSSIDs) and air
    pressure (for the floor), all compared with the teacher's phone, not a fixed geofence.
- **Continuity: are they still there?** The app silently re-checks presence 2–3 times at
  random during the lecture. Attendance becomes a **presence score** (the share of checks
  passed) instead of a single tick.
- **Hardening:** device attestation (Play Integrity / App Attest) blocks rooted phones,
  emulators and mock locations. Sensor sanity checks and anomaly detection run afterwards.

## 3. Decisions

Each entry gives the question, the options weighed, what was chosen, and why. Where
reversing a decision later would be expensive, that is called out.

### D1. Where it lives: a Moodle plugin

**Options:** a tool launched from Moodle over LTI (reusing the OAE backend's LTI 1.3
handshake), a standalone system with its own login and roster, or a native Moodle plugin
in PHP.

**Chosen:** a native Moodle plugin.

**Why:** courses, enrolments, groups, teachers, grades and calendars already live in
Moodle. A plugin uses them directly instead of syncing them. Attendance and exit-test
results land in the gradebook teachers already use.

**Consequence:** the backend is PHP inside Moodle, not Python. The OAE repo's FastAPI/LTI
code isn't reused.

### D2. A new activity module, not an extension of mod_attendance

**Background:** mod_attendance is a mature community plugin that many Moodle sites run.
It has sessions, student self-marking, QR/password/IP restrictions, reports and gradebook
integration.

**Options:** add a companion plugin on top of mod_attendance, fork it, or write a new
activity module.

**Chosen:** a new activity module, `mod_presence`. The deciding instruction was "whichever
requires the most effort and the deepest integration. Development speed is not a
priority."

**Why:**
- mod_attendance's model doesn't fit the rules here. It ties a session to one group, but
  the brief requires that a student can mark into *any* section's session of their
  subject. It has no presence score, device binding or evidence log, so we would be
  working against it, and every one of its releases could break the add-on.
- Forking means owning a merge burden forever.
- A new module can use every Moodle core API natively: gradebook, activity completion,
  calendar, events/logs, messaging, the Privacy API (GDPR export and deletion of
  biometric-adjacent data), backup/restore, capabilities, and scheduled and ad-hoc tasks.
- mod_attendance stays useful as a reference for features teachers expect.

### D3. App: React Native on Android and iOS

**Options:** one cross-platform codebase, two native apps, or Android first.

**Chosen:** React Native for both platforms.

**Why:** one codebase for the UI and logic, both platforms covered.

**Consequence:** the hard parts can't be done in JavaScript. They become native modules
(Kotlin and Swift):
- the ultrasonic decoder, using Android's `UNPROCESSED` mic source and 48 kHz recording,
- BLE advertising and scanning,
- hardware-backed keys with biometric binding,
- attestation,
- reading Wi-Fi BSSIDs and the barometer.

The official Moodle mobile app is not usable here. It is Ionic/Cordova and can't do any of
the above.

**Platform limit:** iOS restricts background BLE and mic use. On iOS students keep the app
open during the lecture and answer re-checks in the foreground. Android uses a foreground
service.

### D4. In the room: classroom PC + the teacher's phone

**Two roles are needed:** something to *play* the ultrasonic signal, and an *anchor* for
the BLE mesh (the device every chain must lead back to).

**Options:** classroom PC + phone, phone only, or a mix that varies by room.

**Chosen:** every room has a PC on the room speakers, and the teacher has a phone.

**Why:**
- **The PC plays the ultrasonic signal.** Phone and laptop speakers are too weak for the
  back of a 20 m hall. Room speakers usually reproduce 18–20 kHz. The teacher opens a
  Moodle page and the browser plays it with the Web Audio API, so nothing needs
  installing.
  - The brief warns that the lecturer's wireless mic and PA system usually cut above
    ~15 kHz, so the signal must go to the speakers directly, not through the mic chain.
- **The teacher's phone is the BLE anchor.** It runs the same app in teacher mode, and its
  own location, Wi-Fi and pressure are the reference for the students' readings.

**If this turns out false for some rooms:** room test mode records what each room can do.
Rooms without a PC would fall back to the phone playing the signal, with the mesh carrying
the back rows. This is not designed in detail yet.

### D5. Face matching runs on a self-hosted service on campus

**Options:** a self-hosted service, on-device matching, or a cloud API (AWS Rekognition,
Azure Face).

**Chosen:** a small self-hosted "face sidecar" service next to Moodle, using open-source
models.

**Why:**
- Biometric images never leave the institution.
- Moodle's Privacy API covers export and deletion.
- On-device matching was rejected because a tampered app could simply lie about the
  result.
- A cloud API was rejected because the data would leave campus and need consent and a
  data-processing agreement.

Only Moodle calls the sidecar. The phone never talks to it directly.

### D6. Sessions come from a timetable import

**Options:** an admin imports the timetable, teachers set up recurring sessions, or ad hoc
start in class.

**Chosen:** an admin imports the semester timetable (CSV: course, section/group, room,
weekday, times, teacher, term dates) once per semester.

**Why:** "no manual teacher work". Sessions exist ahead of time, and the teacher only taps
Start in the room.

### D7. Presence is decided when the session closes ("approach A")

This is the most important architectural decision, and the most **expensive to reverse**.

**Options:**
- **A. Evidence log, scored at close.** The phone sends signed evidence at the mark and at
  each re-check. Moodle checks the cheap things on receipt, and scores everything once the
  session closes.
- **B. Live verdict per mark.** Every check is judged at the moment of marking.
- **C. External verifier.** A separate Python service owns the scoring and Moodle stores
  results.

**Chosen:** A. The user asked for no more questions at this point, and A was the
recommendation.

**Why:**
- **The BLE mesh can't be judged per student.** Whether your phone has a chain back to
  the teacher depends on everyone else's phones reporting. The first students to mark
  have no mesh yet. So B would need a waiting period or re-evaluation anyway, which turns
  it into a worse version of A.
- **Evidence can queue.** On flaky Wi-Fi, bundles wait on the phone and upload later.
- **Everything stays in Moodle.** C pushes core logic outside the plugin, against D2.
  The face sidecar is the one exception, because it is ML.
- **Rescoring is safe.** Evidence is stored raw, so a bug in a check can be fixed and the
  session rescored.

**Student experience:** "provisionally marked" straight away, final result later.

### D8. Policy defaults, all site settings

| Setting | Default | Why it's a setting |
| --- | --- | --- |
| Presence threshold | 70% of checks passed | Policy, not engineering. Suggested by the brief |
| One mark per student per course per | lecture slot | The brief left slot vs day open. Per slot is stricter and matches how lectures run |
| Fallback code rotation | 10 s | See D12 |

The brief's open question on random selfie rate (10–20%) is gone; see D10.

### D9. Two hardware keys per device

This came out of writing the design, not from a question.

**Problem:** the brief wants a biometric on every mark *and* silent background re-checks,
but a silent check can't ask for a fingerprint.

**Solution:** the app creates two keys in secure hardware (Android Keystore/StrongBox, iOS
Secure Enclave) when the device is bound.
- **Bio key.** Usable only after a strong (Class 3) biometric, with no PIN fallback. It
  signs marks. It is **invalidated if a new fingerprint or face is enrolled**, which
  closes the "enrol my friend's finger" trick for anything enrolled after onboarding.
- **Background key.** No prompt. It signs silent re-checks.

**Why this matters:** Moodle can verify a bio-key signature, so the biometric becomes proof
the server checks, not just a client-side gate. When the bio key is invalidated, the device
must re-bind, with a selfie and admin approval.

### D10. A selfie is mandatory on every submission

**Brief's position:** biometric on every mark, selfies on a random 10–20% of marks, and
forced selfies when something is flagged.

**Changed to:** a selfie with liveness on **every attendance mark and every exit-test
submission**, plus the onboarding selfie matched against the ID-card photo.

**Why:** the user's call. It closes the brief's known gaps directly, instead of relying on
deterrence by sampling:
- the friend carrying an absent student's phone,
- a friend's fingerprint or face enrolled before the app was installed.

**Not on silent re-checks:** they can't stop the student for a photo, so they rely on the
other checks.

**Cost:** one face match per student per lecture. D11 handles that.

### D11. Face matching runs slowly in the background, with a progress bar

**Problem raised by D10:** a 300-student hall marking within minutes means 300 matches in
a burst.

**Insight (from the user):** matching doesn't need to be instant. Teachers rarely review
attendance or exit tests the same hour, or even the same day.

**Chosen:**
- Moodle stores each selfie and queues one ad-hoc task per match.
- The sidecar works through the queue at its own pace, so it is sized for the **daily
  total, not the peak**. That makes much cheaper hardware enough.
- A session has a `matching` stage between scoring and closed. Everything except the
  selfie is already scored at that point.
- The teacher's report shows provisional results and a **progress bar** per session (for
  example "Face checks: 212 / 300"). Grades become final when it reaches the end.

### D12. Exit tests: the flow and why each step is there

The user described the flow, and it was refined in two rounds of correction.

**The user's flow:**
1. The teacher launches the quiz from the app at any point in the lecture.
2. The quiz **downloads at that moment**, in class, encrypted. Not before class.
3. A **rotating code**, like a 2FA code that changes every 30 s, unlocks it.
4. Students switch on **plane mode** and attempt it.
5. Answers **upload** when plane mode goes off.

**Why offline:** both reasons apply. It stops lookups and messaging on that phone during
the attempt. It also makes the attempt immune to bad Wi-Fi, since only the tiny download
and upload need the network, and an MCQ quiz is a few KB.

**Problems found, and the fixes agreed:**

| Problem | Fix |
| --- | --- |
| A 30 s code shown or spoken can be relayed. Typing 6 digits into WhatsApp takes ~5 s. The brief rejected rotating QR codes for exactly this reason | **Gate the download on presence.** The app must pass the ultrasonic or BLE check before Moodle hands over the quiz, so someone outside never gets the file and a relayed code unlocks nothing |
| Typing codes is friction, and still relayable in principle | **Play the 30 s code over ultrasonic.** The phone applies it automatically. It can't go through WhatsApp, and it works in plane mode because it only needs the mic |
| Some phones fail both ultrasonic and BLE | **Projector fallback with faster rotation** (10 s, a setting). The student types it, and it is both presence proof and unlock. It is the weakest route, so it is backed by the mandatory selfie (D10) and tracked (D13) |
| The phone's clock can be faked while offline | **Stamp each answer** with the ultrasonic token heard at that moment (or the fallback code typed), signed with the device key. Moodle rejects answers stamped outside the quiz window and uploads after the deadline |
| Plane mode can't truly be enforced | **Accepted.** Android can read plane mode, iOS can only see "no network", and neither stops a second device such as a laptop. It reduces cheating rather than preventing it |

**Also decided:**
- Questions are single-correct and multi-correct MCQs. Polls come later.
- Answers are auto-marked on upload.
- Exit tests get their own grade item, separate from attendance.
- The selfie on submission is taken offline with the answers and matched in the background
  (D11).

### D13. Fallback use is tracked per room, not just per student

**Concern (from the user):** some rooms may simply have unstable speakers, which would make
many honest students use the fallback.

**Chosen:**
- Each room keeps a fallback rate: the share of submissions there that used the projector
  code, over recent sessions.
- **A room above the threshold** is flagged for unreliable speakers. Room test mode is
  re-run, and students aren't blamed for using the fallback *in that room*.
- **A student is flagged** when they use the fallback often in rooms where others don't,
  or when their phone has passed ultrasonic or BLE before. Either points at the person,
  not the room.

## 4. What changed from the brief

| Brief | Now | Decision |
| --- | --- | --- |
| Random selfies on 10–20% of marks, forced on flags | A selfie on every mark and exit-test submission | D10 |
| Face matching assumed to be per mark | Background queue with a progress bar | D11 |
| Attendance only | Attendance + exit tests | D12 |
| "Room speakers or the teacher's phone" | PC on room speakers, the teacher's phone as BLE anchor | D4 |
| Biometric on every mark (silent re-checks unaddressed) | Two keys: bio for marks, background for re-checks | D9 |
| Open question: per slot or per day | Per slot (setting) | D8 |
| Open question: where face matching runs | Self-hosted campus sidecar | D5 |

The brief's accepted techniques, rejected approaches (rotating QR, teacher-only BLE beacon,
Wi-Fi SSID/IP checks, fixed beacons, NFC, cameras, class photos, headcounts, roll calls)
and known gaps all still stand.

## 5. Rejected along the way

| Idea | Why rejected |
| --- | --- |
| LTI tool reusing the OAE FastAPI backend | Weaker Moodle integration than a plugin (D1) |
| Building on or forking mod_attendance | Its session model fights the cross-section rule. Merge burden (D2) |
| Using the official Moodle mobile app | Can't do BLE mesh, raw mic access, attestation or biometric keys (D3) |
| Live per-mark verdicts | The mesh needs everyone's reports first (D7) |
| A separate Python verifier service | Moves core logic out of Moodle (D7) |
| On-device or cloud face matching | Tamperable, or data leaves campus (D5) |
| Downloading the exit test before class | The user's correction: it downloads at launch, gated by presence (D12) |
| A spoken or projected 30 s unlock code as the main route | Relayable within the window (D12) |
| Sizing the face service for peak load | Unnecessary once matching is async (D11) |

## 6. Risks and limits to keep in mind

- **Approach A is foundational.** Switching to live verdicts later would mean redesigning
  scoring, the app's status screens and the evidence flow.
- **"Every room has a PC on speakers" (D4) is unverified.** Room test
  mode will tell, and the phone-only fallback isn't designed yet.
- **iOS will always be weaker.** Students must keep the app in the foreground, and plane
  mode can't be detected directly.
- **The fallback route is the weak point** for both attendance and exit tests. It relies on
  the selfie plus D13's tracking.
- **Plane mode reduces cheating rather than preventing it.** A second device defeats it.
- **The biometric gap before install.** Enrolments made before the app was installed can't
  be detected. The mandatory selfie (D10) covers this.
- **Privacy load is real.** The system stores selfies, ID-photo embeddings, location and
  Wi-Fi scans. Retention periods and consent wording need institutional sign-off before
  launch.

## 7. Open questions

- Room fallback-rate threshold, and the window it is measured over.
- How multi-correct MCQs are marked: all-or-nothing or partial credit.
- Exit-test upload deadline after the quiz window.
- Selfie and evidence retention periods. Evidence defaults to 180 days, and selfies aren't
  decided.
- What happens in rooms with no PC on speakers (phone-only emitter design).
- Whether polls reuse the exit-test flow unchanged, minus marking.

## 8. Build order and next step

1. **Plugin core**, detailed in `DESIGN.md`: timetable, sessions, devices, evidence,
   scoring framework, web services, gradebook, privacy, reports.
2. **App shell:** login, binding, attestation, the two keys, the evidence queue.
3. **Ultrasonic:** the emitter page, the decoder, room test mode, the onboarding loopback
   test.
4. **BLE mesh + location.**
5. **Selfie:** the face sidecar, ID-card enrolment, per-submission selfies, the
   background queue and progress bar.
6. **Anomaly detection,** including fallback tracking (D13).
7. **Exit tests.** Needs 1–3 and 5.

After 1–3 the two most common proxies are already blocked: logging in as a friend, and
relaying a code.

**Next step:** write the implementation plan for sub-project 1 from `DESIGN.md`. Its code
will live in this folder too, as a Moodle plugin directory (`mod/presence/`) installable
into a Moodle 4.4 dev instance.

## 9. Relation to the OAE repo

This work started inside the OAE (curriculum analyzer) repo, but shares no code with it.
OAE previously had a FastAPI backend launched from Moodle over LTI 1.3, which parsed
uploaded answer scripts. That backend was restored to `moodle_integration/` in the OAE repo
for reference. Its Docker Compose file (Moodle 4.4 + MariaDB + Redis) is a handy dev
Moodle for this plugin too. Nothing here depends on it.
