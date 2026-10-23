# Digital Attendance: Anti-Proxy Design Handover

Oct 22, 2026 · @Aravind

## Problem and constraints

Teachers want lecture attendance to be digital, and the main goal is to minimize proxy marking. The common proxy patterns are logging into an absent friend's account on one's own phone, forwarding codes or screenshots over WhatsApp, and carrying a friend's phone to class.

Constraints established during brainstorming:

- **No additional hardware.** No beacons, NFC readers, door tablets or cameras.
- **No manual teacher work.** Headcounts, roll-call spot checks and similar steps were rejected.
- **Students relay fast.** Anything that can be forwarded as a screenshot or code within seconds is defeated.
- **Large rooms.** Classrooms can exceed 20 m, so short-range checks from the teacher's phone alone are insufficient.
- **Single campus Wi-Fi mesh.** One SSID covers the whole campus, so SSID or IP-range checks can't tell rooms apart.

## Section handling

Attendance belongs to the student, the subject and the lecture slot, not the section, so a student can mark from any section of a subject they're enrolled in.

- A teacher creates a session for a subject and time slot. Any student enrolled in that subject can mark into any active session for it.
- Allow one mark per student per subject per slot (or per day), which blocks marking in two sections for double credit.
- Optional: cap marks per session at the room's capacity to catch mass proxying.

## Accepted approaches

### Presence: rotating ultrasonic token

The teacher's device emits a session-bound token at about 18 to 20 kHz that rotates every few seconds, and student phones decode it with their microphones. It needs no extra hardware.

- **Relay resistance.** WhatsApp voice notes and calls use voice-tuned compression that strips frequencies above roughly 8 kHz, and record-send-play takes longer than the rotation window. A custom full-band streaming app could relay it, but that takes real effort and the mesh and location checks still catch it.
- **Big rooms.** Play the signal from the classroom computer through the room speakers, which usually reproduce up to 18 to 20 kHz; this can run in the browser using the Web Audio API. The professor's wireless mic is unlikely to work, because mics, PA amplifiers and feedback suppressors usually cut frequencies above about 15 kHz.
- **Room test mode.** Run once per room: the teacher plays the signal and a few back-row phones confirm detection. Store the result per room.
- **Audibility.** Many people under 25 hear 17 to 18 kHz as a faint whine. Use low amplitude, short bursts or spread-spectrum encoding.
- **Echo.** Use reverb-tolerant modulation such as chirps or frequency-shift keying (FSK) rather than single tones.

### Presence: peer BLE mesh anchored to the teacher, plus relative location

Every student's phone broadcasts and listens over BLE. A student counts as present only if a chain of phone-to-phone detections leads back to the teacher's device, so room size doesn't matter. A group sitting in a hostel forms an island with no path to the teacher and is rejected.

Location adds a second check:

- **Relative location.** Compare each student's fused location (GPS plus Wi-Fi positioning) with the teacher's device rather than a fixed geofence. Both see similar indoor errors of 20 to 50 m, so a fix clearly in another building is flagged.
- **BSSID fingerprint.** The campus shares one SSID, but each mesh access point has its own BSSID. Comparing visible BSSIDs on the student's and teacher's phones distinguishes buildings. Reading BSSIDs requires the location permission.
- **Barometer.** The pressure difference against the teacher's phone gives the floor.
- **Cluster check.** Compute the average location of each connected mesh cluster and reject the whole cluster if it is far from the teacher.

### Weak-microphone phones

Some phones have poor high-frequency response. Detect them in two stages and route them to the mesh check instead of ultrasonic.

- **Onboarding.** Run a loopback test (the app plays a 17 to 20 kHz sweep through its own speaker and records it), confirm 48 kHz recording support, and request Android's `UNPROCESSED` audio source to avoid noise suppression stripping high frequencies.
- **Runtime.** Track each device's detection success rate across lectures and switch it to mesh after a few failures. Aggregate by phone model so new students on a known-bad model skip ultrasonic from day one.

### Identity

- **Device binding.** One account per device and one device per account, with admin approval to change devices. This removes the most common proxy, logging in as a friend on one's own phone.
- **Biometric unlock and random selfies.** Covered in the identity verification section below.

### Continuous verification

- **Random background re-checks.** The app silently re-verifies presence (ultrasonic or BLE) at 2 or 3 random points during the lecture. This catches students who mark and leave, or who briefly hold a friend's phone.
- **Presence score.** Attendance becomes the fraction of checks passed, with a threshold such as 70%, instead of a single binary mark.

### Hardening and detection

- **Device integrity attestation.** Use Play Integrity or App Attest to block rooted phones, emulators, mock-location apps and modified APKs.
- **Sensor sanity checks.** Flag an accelerometer that stays perfectly still for hours, or identical sensor fingerprints across supposedly different devices.
- **Anomaly detection.** Flag one device or IP marking for several accounts, pairs who always mark within a second of each other, and impossible location jumps.

## Rejected approaches

| Approach | Reason rejected |
| --- | --- |
| Rotating QR on projector | Students relay screenshots faster than the rotation window |
| BLE beacon from teacher's phone only | Range of about 10 to 20 m; classrooms can be larger |
| Campus Wi-Fi SSID or IP check | Whole campus is one mesh; can't tell rooms apart |
| Fixed BLE beacons per room | Additional hardware |
| NFC tap at the door | Additional hardware |
| Seat NFC tags | Additional hardware |
| Classroom camera or CCTV matching | Additional hardware |
| Class photo face matching | Doesn't work for big classes |
| Headcount reconciliation | Too manual for the teacher |
| Random roll-call spot checks | Too manual for the teacher |

## Identity verification

Recommendation: OS biometric on every mark, plus selfies sampled at random and forced on flags. Selfie-only remains the fallback if the biometric step is dropped.

OS biometrics only prove that someone enrolled on that phone authenticated, not who. A student can enroll a friend's fingerprint (Android and iOS Touch ID) or a Face ID alternate appearance (Settings → Face ID & Passcode → Set Up an Alternate Appearance), then hand over the phone.

**Biometric hardening**

- Invalidate the key on new enrollments: Android `setInvalidatedByBiometricEnrollment(true)`, iOS `.biometryCurrentSet`. Adding a face or finger after onboarding breaks the key and forces a selfie plus re-verification.
- Accept only Class 3 (strong) biometrics on Android, and disable fallback to PIN or passcode.
- Remaining gap: enrollments made before the app was installed can't be detected. Random selfies cover it.

**Selfie**

- At onboarding, match the selfie against the ID card photo, with admin approval.
- Random selfies with liveness on 10 to 20% of marks.
- Forced selfies when the presence score is low, an anomaly is flagged, or the biometric key is invalidated.

|  | Biometric | Selfie |
| --- | --- | --- |
| Proves | The phone's owner, or someone they enrolled, holds it | The actual student |
| Speed | Instant, offline | A few seconds per mark |
| Cost | None | Server compute for face matching and liveness |
| Weakness | Pre-onboarding enrollments | Good deepfake or replay attacks |

Selfie-only at 100% coverage works but is much heavier on students and servers. Sampling only works as a deterrent because biometric gates every mark in between.

## Known gaps

| Gap | Mitigation |
| --- | --- |
| A friend carries an absent student's bound phone into class; mesh, ultrasonic and location all pass | Paired-device detection (near-identical motion, very strong BLE signal between the two, marks within seconds, repeated across lectures); random selfies; once flagged, mandatory selfies for both accounts for a period |
| Friend's fingerprint or face enrolled before onboarding | Random and forced selfies |
| Full-band audio relay app | Mesh anchored to the teacher, plus relative location |
| Phones with weak high-frequency microphones | Onboarding loopback test and runtime tracking; route to mesh |
| Ultrasonic too quiet at the back of large halls | Play through room speakers; room test mode; mesh as fallback |

## Platform constraints

iOS heavily limits BLE advertising and microphone access while an app is in the background, so the mesh and random re-checks work far better on Android.

- **iOS.** Plan for "keep the app open during lecture" or short foreground prompts for each re-check.
- **Permissions.** Bluetooth, microphone and location (also needed to read BSSIDs).
- **Android audio.** Prefer the `UNPROCESSED` audio source where supported.

## Recommended stack

**One-time setup**

1. Device binding, with admin approval for device changes.
2. Onboarding selfie matched to the ID card photo.
3. Onboarding ultrasonic loopback test.
4. Room test mode per classroom.

**Each mark**

1. Device integrity attestation.
2. Strong biometric, with the key invalidated on new enrollments.
3. Rotating ultrasonic token, or the mesh for weak-microphone phones.
4. Peer BLE mesh anchored to the teacher, plus relative location, BSSID and barometer checks.
5. Selfie on 10 to 20% of marks at random, or when forced by a flag.

**During and after the lecture**

1. Random background re-checks feeding the presence score.
2. Anomaly detection, including paired-device detection.
3. Sensor sanity checks.

## Open questions

- [ ] Presence score threshold (70% suggested).
- [ ] Exact random selfie rate (10 to 20% suggested).
- [ ] Does every classroom have a computer connected to speakers?
- [ ] Is iOS support required, given the background limits?
- [ ] Where are face matching and liveness run, and what are the privacy and data retention policies?
- [ ] One mark per subject per slot, or per day?
