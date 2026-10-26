# Presence Plugin Core (Sub-project 1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build `mod_presence`, a Moodle 5.3 activity module that imports the timetable,
runs lecture sessions, binds student devices, accepts signed evidence bundles, scores each
session when it closes, and writes attendance to the gradebook.

**Architecture:** A standard Moodle activity module. Domain logic lives in small classes
under `classes/local/` (timetable, sessions, devices, evidence, scoring), each unit-tested
on its own. Thin web-service classes under `classes/external/` and a few PHP pages sit on
top. Scoring runs as an ad-hoc task after the session closes. Checks plug into the scorer
through a small `check` interface: sub-project 1 ships only the signature check, and later
sub-projects add the rest.

**Tech Stack:** PHP 8.3+, Moodle 5.3 core APIs (DML, XMLDB, events, tasks, gradebook,
completion, calendar, messaging, Privacy API, backup/restore, external API), the PHP
OpenSSL extension (ECDSA P-256), PHPUnit and Behat through moodle-docker.

**Spec:** [DESIGN.md](DESIGN.md), section "Sub-project 1: plugin core". The reasoning behind
it is in [HANDOVER.md](HANDOVER.md).

## Global Constraints

- Moodle **5.3** (`$plugin->requires = 2026100500`). PHP **8.3+**. Since Moodle 5.1 the web root is
  `public/`, so the plugin is mounted at `public/mod/presence`; `dev/test` maps `mod/...` paths there.
- Component `mod_presence`. All plugin code lives in `presence/mod/presence/`. Run every
  command in this plan from the `presence/` folder.
- No new third-party dependencies. Crypto uses PHP's built-in `openssl_*` functions only.
- Device keys are **ECDSA P-256** (`prime256v1`), sent as base64 DER SubjectPublicKeyInfo.
  Signatures are base64 DER ECDSA over SHA-256, the format Android Keystore and iOS Secure
  Enclave produce by default.
- Timing constants (in `session_manager`): start allowed **600 s** before slot start, until
  slot end. Auto-close **600 s** after slot end. Grace for queued bundles **600 s** after
  end. Re-check answer window **120 s** after it is due.
- Site-setting defaults: presence threshold **70**%, evidence retention **180** days.
- Session statuses: `scheduled`, `live`, `scoring`, `matching`, `closed`.
- Check results: `pass`, `fail`, `skip`, `pending`.
- Every PHP file starts with `<?php`, then this exact header, then a file docblock with
  `@package mod_presence`, `@copyright 2026 Aravind Sathesh` and
  `@license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later`:

```php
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
```

  The code blocks below omit this header to save space. Add it to every PHP file you
  create.
- Language strings: every task lists the strings it adds. Append them to
  `mod/presence/lang/en/presence.php` and keep the file sorted alphabetically by key.
- Whenever a task changes a file under `db/`, it bumps `$plugin->version` in
  `version.php` to the value the task gives. `dev/test` then rebuilds the test site.

## Deviations from DESIGN.md

These were settled while writing this plan. Task 14 copies them into DESIGN.md.

1. **Field names have no underscores** (Moodle's convention): `pubkey_bio` becomes
   `pubkeybio`, `slot_start` becomes `slotstart`, and so on. `presence_flag.until` becomes
   `untiltime` to stay clear of reserved words.
2. **`presence_session` gains `rechecks`** (comma-separated re-check timestamps drawn at
   Start) and **`eventid`** (its calendar event).
3. **Signatures cover the exact payload bytes the app sends,** not a canonical
   re-serialisation. JSON float formatting differs between JavaScript and PHP, so
   re-serialising would break valid signatures.
4. **Nonces are stateless:** `"<minute>.<HMAC(secret, device|minute)>"`. Moodle stores
   nothing per poll. Replay is blocked because each check point accepts exactly one
   evidence bundle (a unique index on `presence_evidence.checkid`), and the nonce's minute
   proves when the bundle was signed.
5. **The payload gains `"kind": "mark" | "recheck"`.** `check` is required only for
   re-checks, because a mark has no check id until Moodle creates it.
6. **Teacher anchor evidence moves to sub-project 4.** That is the first place it is used.
   In sub-project 1, `submit_evidence` and `get_pending_checks` serve students only.
7. **The attendance grade's denominator** is the student's own group sessions plus
   ungrouped sessions that are closed. The numerator is their present marks in any section,
   capped at the denominator. This is the brief's "attendance belongs to the student and
   slot, not the section".
8. **A device is identified by its key pair** until attestation lands (sub-project 2).
   Reinstalling the app creates new keys, which counts as a new device and goes to admin
   approval.
9. **`emit.php` (the classroom PC player) is sub-project 3.**
10. **Moodle 5.3 instead of 4.4.** Boost 5.3 has native light/dark colour modes, so plugin pages use
    Bootstrap 5 components and theme colours and carry no colour palette of their own.
    Moodle 5.3 runs PHPUnit 11: tests declare coverage with attributes
    (`#[\PHPUnit\Framework\Attributes\CoversClass(...)]`, `CoversFunction`) instead of `@covers`.
11. **The pages from Task 11 were built early, to a different design.** The report shows one session
    at a time (custom date and session pickers), a row per student and a column per check, with the
    selfie beside the enrolment photo, a "Needs review" filter and CSV download. `report` has
    `sessions_between`, `session_dates`, `progress`, `rows`, `student_sessions` and
    `student_attendance` instead of `matrix`, `cell` and `student_marks`; `tests/report_test.php`
    covers them. Still to build in Task 11: rescore (`can_rescore`, `rescore`), the device approval
    page and the Behat flow. View's Start/End buttons post to `view.php`, which handles them once
    `session_manager` exists (Task 7).
12. **Check names are report columns.** The report reads evidence verdicts by key: `selfie`,
    `signature`, `attestation`, `ultrasonic`, `location`. Each later check's `name()` must use these.
    The capacity column comes from open `overcapacity` flags. Mesh and cluster have no column yet.
13. **Selfies are files** in the module context, area `selfie`, item id = evidence id, served by
    `presence_pluginfile` to `viewreports` only. Task 12's privacy provider must export and delete them.

## File Structure

```
presence/
  dev/                          moodle-docker wrapper scripts (Task 1)
    README.md  mdc  test  behat  local.yml  apache.conf  build-js
    seed.php  google-login.php    demo data, Google sign-in (dev only)
  mod/presence/
    version.php  lib.php  mod_form.php  settings.php  styles.css
    view.php  index.php  report.php  devices.php  timetable_import.php
    pix/monologo.svg
    templates/  view_teacher view_student report dropdown datepicker (.mustache)
    amd/src/    popover.js dropdown.js datepicker.js report.js  (built into amd/build by dev/build-js)
    lang/en/presence.php
    db/install.xml  access.php  tasks.php  messages.php  services.php
    classes/
      local/
        rooms.php            room lookup/creation by name
        timetable.php        CSV parse, weekly expansion, upsert, calendar sync
        session_manager.php  start/end/accepting, nonces, re-check draw, constants
        signature.php        P-256 key validation and signature verification
        grades.php           attendance percentage and gradebook values
        scorer.php           per-evidence verdicts and whole-session scoring
        devices.php          register/approve/reject, active device lookup
        flags.php            raise a flag, notify reviewers
        evidence.php         evidence intake (marks and re-checks)
        report.php           teacher matrix, progress, rescore rules
        check/check.php           interface + result constants
        check/registry.php        enabled checks
        check/signature_check.php the one check sub-project 1 ships
      form/timetable_form.php
      completion/custom_completion.php
      event/  session_started.php session_closed.php mark_submitted.php
              device_registered.php device_approved.php flag_raised.php
      task/   score_session.php close_sessions.php purge_evidence.php
      external/ register_device.php get_active_sessions.php start_session.php
                end_session.php get_pending_checks.php submit_evidence.php
                get_my_status.php
      privacy/provider.php
    backup/moodle2/ backup_presence_activity_task.class.php
                    backup_presence_stepslib.php
                    restore_presence_activity_task.class.php
                    restore_presence_stepslib.php
    tests/
      generator/lib.php  generator/behat_mod_presence_generator.php
      fixtures/timetable.csv
      lib_test.php timetable_test.php signature_test.php grades_test.php
      scorer_test.php session_manager_test.php devices_test.php flags_test.php
      evidence_test.php external_test.php report_test.php privacy_test.php
      backup_test.php
      behat/timetable_import.feature  behat/session_flow.feature
```

---

### Task 1: Dev environment, plugin skeleton and full schema

**Files:**
- Create: `dev/README.md`, `dev/mdc`, `dev/test`, `dev/behat`, `dev/local.yml`
- Create: `mod/presence/version.php`, `lib.php`, `mod_form.php`, `view.php`, `index.php`,
  `pix/monologo.svg`, `lang/en/presence.php`, `db/install.xml`, `db/access.php`
- Create: `mod/presence/tests/generator/lib.php`
- Test: `mod/presence/tests/lib_test.php`

**Interfaces:**
- Produces: all nine tables (later tasks never change the schema).
- Produces: `presence_add_instance(stdClass $data, $mform = null): int`,
  `presence_update_instance(stdClass $data, $mform = null): bool`,
  `presence_delete_instance(int $id): bool`, `presence_supports(string $feature)`.
- Produces: the generator `mod_presence_generator` with `create_instance($record, $options)`,
  `create_room(array $record = []): stdClass`, `create_session(array $record): stdClass`,
  `create_device(int $userid, array $record = []): stdClass` (adds the non-DB properties
  `privbio` and `privbg`, both `OpenSSLAsymmetricKey`), `create_mark(array $record): stdClass`,
  `static spki(OpenSSLAsymmetricKey $key): string` and
  `static sign(OpenSSLAsymmetricKey $key, string $data): string`.

- [x] **Step 1: Set up moodle-docker (one-time)**

```bash
mkdir -p ~/moodle-dev
git clone --depth 1 -b MOODLE_503_STABLE https://github.com/moodle/moodle.git ~/moodle-dev/moodle
git clone https://github.com/moodlehq/moodle-docker.git ~/moodle-dev/moodle-docker
cp ~/moodle-dev/moodle-docker/config.docker-template.php ~/moodle-dev/moodle/config.php
```

- [x] **Step 2: Write the dev scripts**

Moodle 5.1+ serves only `public/`, so the plugin mounts at `public/mod/presence` and Apache gets
its own vhost. `dev/seed.php` (demo data) and `dev/google-login.php` (Google sign-in) are dev
conveniences documented in the README; they are not part of this task.

`dev/local.yml`:

```yaml
services:
  webserver:
    volumes:
      - "${PRESENCE_DIR}/mod/presence:/var/www/html/public/mod/presence"
      - "${PRESENCE_DIR}/dev/apache.conf:/etc/apache2/sites-enabled/000-default.conf"
```

`dev/apache.conf`:

```apache
# Moodle 5.1+ serves only the public/ folder; r.php routes paths that aren't files.
<VirtualHost *:80>
    DocumentRoot /var/www/html/public
    <Directory /var/www/html/public>
        AllowOverride All
        Require all granted
        FallbackResource /r.php
    </Directory>
</VirtualHost>
```

`dev/mdc`:

```sh
#!/bin/sh
# moodle-docker-compose with this plugin mounted at mod/presence.
# MOODLE_DEV is the folder that holds moodle/ and moodle-docker/.
set -e
: "${MOODLE_DEV:=$HOME/moodle-dev}"
PRESENCE_DIR="$(cd "$(dirname "$0")/.." && pwd)"
export PRESENCE_DIR
export MOODLE_DOCKER_WWWROOT="$MOODLE_DEV/moodle"
export MOODLE_DOCKER_DB="${MOODLE_DOCKER_DB:-pgsql}"
export MOODLE_DOCKER_PHP_VERSION="${MOODLE_DOCKER_PHP_VERSION:-8.3}"
cp "$PRESENCE_DIR/dev/local.yml" "$MOODLE_DEV/moodle-docker/local.yml"
exec "$MOODLE_DEV/moodle-docker/bin/moodle-docker-compose" "$@"
```

`dev/test`:

```sh
#!/bin/sh
# Rebuilds the PHPUnit site when the plugin version changed, then runs tests.
# Usage: dev/test [path-or-phpunit-args...]   (default: all mod_presence tests)
set -e
DIR="$(cd "$(dirname "$0")" && pwd)"
"$DIR/mdc" exec -T webserver php public/admin/tool/phpunit/cli/init.php >/dev/null \
  || { "$DIR/mdc" exec -T webserver php public/admin/tool/phpunit/cli/util.php --drop >/dev/null \
       && "$DIR/mdc" exec -T webserver php public/admin/tool/phpunit/cli/init.php >/dev/null; }
[ $# -eq 0 ] && set -- --testsuite mod_presence_testsuite
# Plugin code lives under public/ since Moodle 5.1; accept paths with or without it.
for arg; do case "$arg" in mod/*) arg="public/$arg" ;; esac; set -- "$@" "$arg"; shift; done
exec "$DIR/mdc" exec -T webserver vendor/bin/phpunit "$@"
```

`dev/behat`:

```sh
#!/bin/sh
# Rebuilds the Behat site if needed and runs the mod_presence features.
set -e
DIR="$(cd "$(dirname "$0")" && pwd)"
"$DIR/mdc" exec -T -u www-data webserver php public/admin/tool/behat/cli/init.php >/dev/null
exec "$DIR/mdc" exec -T -u www-data webserver php public/admin/tool/behat/cli/run.php --tags=@mod_presence "$@"
```

`dev/build-js`:

```sh
#!/bin/sh
# Builds mod/presence/amd/build with Moodle's grunt. Grunt ignores symlinked plugins, so this
# builds from a temporary copy inside the Moodle checkout.
# Needs Node 22 (nvm use 22) and `npm ci` once in $MOODLE_DEV/moodle.
#
# The copy goes into the folder the web container bind-mounts the plugin over. Only its
# contents are touched: deleting the folder itself breaks the mount until a restart.
set -e
: "${MOODLE_DEV:=$HOME/moodle-dev}"
DIR="$(cd "$(dirname "$0")/.." && pwd)"
TMP="$MOODLE_DEV/moodle/public/mod/presence"
mkdir -p "$TMP"
find "$TMP" -mindepth 1 -delete
cp -R "$DIR/mod/presence/." "$TMP/"
(cd "$TMP" && npx grunt amd)
rm -rf "$DIR/mod/presence/amd/build"
cp -R "$TMP/amd/build" "$DIR/mod/presence/amd/build"
find "$TMP" -mindepth 1 -delete
```

`dev/README.md`:

````markdown
# Dev environment

Needs Docker, plus a Moodle 5.3 checkout and moodle-docker side by side in `~/moodle-dev`
(set `MOODLE_DEV` to use another folder). See Task 1 of PLAN-1-plugin-core.md for the
one-time clone.

```bash
chmod +x dev/mdc dev/test dev/behat
dev/mdc up -d                                   # start Postgres, web server, Selenium
dev/mdc exec webserver php admin/cli/install_database.php --agree-license \
  --fullname="Moodle | BITS Hyderabad" --shortname="Moodle | BITS Hyderabad" --adminpass=test --adminemail=admin@example.com
dev/test                                        # all PHPUnit tests
dev/test mod/presence/tests/timetable_test.php  # one file
dev/behat                                       # Behat features tagged @mod_presence
dev/mdc exec webserver php admin/cli/upgrade.php --non-interactive   # after a version bump
dev/mdc down
dev/mdc exec -T webserver php < dev/seed.php     # demo course, students and a week of sessions
dev/mdc exec -T -e STUDENT_EMAIL=... -e TEACHER_EMAIL=... webserver php < dev/google-login.php   # Google sign-in
dev/build-js                                    # rebuild amd/build (needs `nvm use 22`, `npm ci` in moodle/)
dev/mdc exec webserver php admin/cli/purge_caches.php   # after changing styles, templates or strings
```

The dev site is at http://localhost:8000. Logins: admin / test, and after seeding
teacher / Teacher1! and student / Student1! (or Google, see dev/google-login.php).
````

Run:

```bash
chmod +x dev/mdc dev/test dev/behat dev/build-js
dev/mdc up -d
```

Expected: `docker ps` shows the webserver, db and selenium containers running.

- [x] **Step 3: Write the failing test**

`mod/presence/tests/lib_test.php`:

```php
namespace mod_presence;

/**
 * Tests for the activity lifecycle callbacks in lib.php.
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('presence_delete_instance')]
final class lib_test extends \advanced_testcase {
    public function test_create_and_delete_instance_removes_sessions(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/presence/lib.php');
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_presence_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_presence');
        $presence = $gen->create_instance(['course' => $course->id]);
        $session = $gen->create_session(['presenceid' => $presence->id]);
        $student = $this->getDataGenerator()->create_user();
        $gen->create_mark(['sessionid' => $session->id, 'userid' => $student->id]);

        $this->assertTrue($DB->record_exists('presence', ['id' => $presence->id]));
        $this->assertEquals(100, $DB->get_field('presence', 'grade', ['id' => $presence->id]));

        $this->assertTrue(presence_delete_instance($presence->id));

        $this->assertFalse($DB->record_exists('presence', ['id' => $presence->id]));
        $this->assertFalse($DB->record_exists('presence_session', ['id' => $session->id]));
        $this->assertFalse($DB->record_exists('presence_mark', ['sessionid' => $session->id]));
    }

    public function test_generator_device_keys_sign_and_verify(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        /** @var \mod_presence_generator $gen */
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_presence');
        $device = $gen->create_device($user->id);

        $sig = base64_decode(\mod_presence_generator::sign($device->privbio, 'hello'));
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($device->pubkeybio, 64, "\n") . "-----END PUBLIC KEY-----\n";
        $this->assertSame(1, openssl_verify('hello', $sig, $pem, OPENSSL_ALGO_SHA256));
        $this->assertSame('active', $device->status);
    }
}
```

- [x] **Step 4: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/lib_test.php`
Expected: FAIL. The test site can't install yet, because `mod/presence` has no `version.php`.

- [x] **Step 5: Write the plugin skeleton**

`mod/presence/version.php`:

```php
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'mod_presence';
$plugin->version = 2026102300;
$plugin->requires = 2026100500;
$plugin->maturity = MATURITY_ALPHA;
$plugin->release = '0.1.0';
```

`mod/presence/db/install.xml`:

```xml
<?xml version="1.0" encoding="UTF-8" ?>
<XMLDB PATH="mod/presence/db" VERSION="20261023" COMMENT="XMLDB file for mod_presence"
    xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
    xsi:noNamespaceSchemaLocation="../../../lib/xmldb/xmldb.xsd"
>
  <TABLES>
    <TABLE NAME="presence" COMMENT="One Presence activity per course.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="course" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="name" TYPE="char" LENGTH="255" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="intro" TYPE="text" NOTNULL="false" SEQUENCE="false"/>
        <FIELD NAME="introformat" TYPE="int" LENGTH="4" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="grade" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="100" SEQUENCE="false"/>
        <FIELD NAME="completionattended" TYPE="int" LENGTH="3" NOTNULL="true" DEFAULT="0" SEQUENCE="false" COMMENT="Percent of lectures needed for completion; 0 means off"/>
        <FIELD NAME="timemodified" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="course" UNIQUE="false" FIELDS="course"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_room" COMMENT="Classrooms, shared across courses.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="name" TYPE="char" LENGTH="255" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="capacity" TYPE="int" LENGTH="10" NOTNULL="false" SEQUENCE="false"/>
        <FIELD NAME="ultrasonicok" TYPE="int" LENGTH="1" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="testedat" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="fallbackrate" TYPE="number" LENGTH="5" DECIMALS="4" NOTNULL="true" DEFAULT="0" SEQUENCE="false" COMMENT="Share of recent submissions that used the fallback code"/>
        <FIELD NAME="fallbackflagged" TYPE="int" LENGTH="1" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="timemodified" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="name" UNIQUE="true" FIELDS="name"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_session" COMMENT="One lecture slot for one group, created by timetable import.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="presenceid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="groupid" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="roomid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="slotstart" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="slotend" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="teacherid" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="status" TYPE="char" LENGTH="10" NOTNULL="true" DEFAULT="scheduled" SEQUENCE="false"/>
        <FIELD NAME="secret" TYPE="char" LENGTH="64" NOTNULL="false" SEQUENCE="false" COMMENT="Hex of 32 random bytes, set at Start"/>
        <FIELD NAME="rechecks" TYPE="char" LENGTH="255" NOTNULL="false" SEQUENCE="false" COMMENT="Comma-separated re-check timestamps"/>
        <FIELD NAME="startedat" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="endedat" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="eventid" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
        <KEY NAME="presenceid" TYPE="foreign" FIELDS="presenceid" REFTABLE="presence" REFFIELDS="id"/>
        <KEY NAME="roomid" TYPE="foreign" FIELDS="roomid" REFTABLE="presence_room" REFFIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="presgroupslot" UNIQUE="true" FIELDS="presenceid, groupid, slotstart"/>
        <INDEX NAME="statusslotend" UNIQUE="false" FIELDS="status, slotend"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_device" COMMENT="Phones bound to users.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="userid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="platform" TYPE="char" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="model" TYPE="char" LENGTH="100" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="pubkeybio" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="pubkeybg" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="pubkeyhash" TYPE="char" LENGTH="64" NOTNULL="true" SEQUENCE="false" COMMENT="sha256 of pubkeybio"/>
        <FIELD NAME="blekey" TYPE="char" LENGTH="64" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="atteststatus" TYPE="char" LENGTH="20" NOTNULL="true" DEFAULT="unchecked" SEQUENCE="false"/>
        <FIELD NAME="route" TYPE="char" LENGTH="10" NOTNULL="true" DEFAULT="ultrasonic" SEQUENCE="false"/>
        <FIELD NAME="status" TYPE="char" LENGTH="10" NOTNULL="true" DEFAULT="pending" SEQUENCE="false"/>
        <FIELD NAME="approvedby" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="timecreated" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="timemodified" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="pubkeyhash" UNIQUE="true" FIELDS="pubkeyhash"/>
        <INDEX NAME="userstatus" UNIQUE="false" FIELDS="userid, status"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_mark" COMMENT="One attendance mark per student per course per slot.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="sessionid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="userid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="courseid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="slotstart" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="deviceid" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="provisionalat" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="score" TYPE="number" LENGTH="5" DECIMALS="4" NOTNULL="false" SEQUENCE="false"/>
        <FIELD NAME="present" TYPE="int" LENGTH="1" NOTNULL="false" SEQUENCE="false"/>
        <FIELD NAME="flagged" TYPE="int" LENGTH="1" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
        <KEY NAME="sessionid" TYPE="foreign" FIELDS="sessionid" REFTABLE="presence_session" REFFIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="usercourseslot" UNIQUE="true" FIELDS="userid, courseid, slotstart"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_check" COMMENT="Check points: the mark plus each re-check.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="sessionid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="userid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="kind" TYPE="char" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="dueat" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="receivedat" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="evidenceid" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="passed" TYPE="int" LENGTH="1" NOTNULL="false" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
        <KEY NAME="sessionid" TYPE="foreign" FIELDS="sessionid" REFTABLE="presence_session" REFFIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="sessionuser" UNIQUE="false" FIELDS="sessionid, userid"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_evidence" COMMENT="Raw signed evidence bundles, kept for audit and rescoring.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="sessionid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="deviceid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="checkid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="payload" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="signature" TYPE="text" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="sigkind" TYPE="char" LENGTH="4" NOTNULL="true" SEQUENCE="false" COMMENT="bio or bg"/>
        <FIELD NAME="receivedat" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="verdicts" TYPE="text" NOTNULL="false" SEQUENCE="false" COMMENT="JSON: check name to result"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
        <KEY NAME="sessionid" TYPE="foreign" FIELDS="sessionid" REFTABLE="presence_session" REFFIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="checkid" UNIQUE="true" FIELDS="checkid"/>
        <INDEX NAME="receivedat" UNIQUE="false" FIELDS="receivedat"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_flag" COMMENT="Suspicious events for teacher review.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="userid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="sessionid" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="kind" TYPE="char" LENGTH="30" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="detail" TYPE="text" NOTNULL="false" SEQUENCE="false"/>
        <FIELD NAME="status" TYPE="char" LENGTH="10" NOTNULL="true" DEFAULT="open" SEQUENCE="false"/>
        <FIELD NAME="untiltime" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="timecreated" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
        <KEY NAME="sessionid" TYPE="foreign" FIELDS="sessionid" REFTABLE="presence_session" REFFIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="userid" UNIQUE="false" FIELDS="userid"/>
      </INDEXES>
    </TABLE>
    <TABLE NAME="presence_model" COMMENT="Ultrasonic success per phone model.">
      <FIELDS>
        <FIELD NAME="id" TYPE="int" LENGTH="10" NOTNULL="true" SEQUENCE="true"/>
        <FIELD NAME="platform" TYPE="char" LENGTH="10" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="model" TYPE="char" LENGTH="100" NOTNULL="true" SEQUENCE="false"/>
        <FIELD NAME="tries" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
        <FIELD NAME="ultrasonichits" TYPE="int" LENGTH="10" NOTNULL="true" DEFAULT="0" SEQUENCE="false"/>
      </FIELDS>
      <KEYS>
        <KEY NAME="primary" TYPE="primary" FIELDS="id"/>
      </KEYS>
      <INDEXES>
        <INDEX NAME="platformmodel" UNIQUE="true" FIELDS="platform, model"/>
      </INDEXES>
    </TABLE>
  </TABLES>
</XMLDB>
```

`mod/presence/db/access.php`:

```php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'mod/presence:addinstance' => [
        'riskbitmask' => RISK_XSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSE,
        'archetypes' => ['editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW],
        'clonepermissionsfrom' => 'moodle/course:manageactivities',
    ],
    'mod/presence:view' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => [
            'student' => CAP_ALLOW, 'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW,
        ],
    ],
    'mod/presence:mark' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => ['student' => CAP_ALLOW],
    ],
    'mod/presence:managesessions' => [
        'captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => ['teacher' => CAP_ALLOW, 'editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW],
    ],
    'mod/presence:viewreports' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => ['teacher' => CAP_ALLOW, 'editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW],
    ],
    'mod/presence:reviewflags' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => ['teacher' => CAP_ALLOW, 'editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW],
    ],
    'mod/presence:approvedevices' => [
        'riskbitmask' => RISK_PERSONAL,
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
    'mod/presence:importtimetable' => [
        'riskbitmask' => RISK_DATALOSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => ['manager' => CAP_ALLOW],
    ],
];
```

`mod/presence/lib.php`:

```php
defined('MOODLE_INTERNAL') || die();

/**
 * Features this module supports.
 *
 * @param string $feature FEATURE_xx constant
 * @return mixed true/false, a purpose constant, or null when unknown
 */
function presence_supports(string $feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_OTHER,
        default => null,
    };
}

/**
 * Creates a Presence instance.
 *
 * @param stdClass $data form data
 * @param mod_presence_mod_form|null $mform
 * @return int new instance id
 */
function presence_add_instance(stdClass $data, $mform = null): int {
    global $DB;
    $data->timemodified = time();
    $data->id = $DB->insert_record('presence', $data);
    return $data->id;
}

/**
 * Updates a Presence instance.
 *
 * @param stdClass $data form data
 * @param mod_presence_mod_form|null $mform
 * @return bool
 */
function presence_update_instance(stdClass $data, $mform = null): bool {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    $DB->update_record('presence', $data);
    return true;
}

/**
 * Deletes a Presence instance and everything recorded under it.
 *
 * @param int $id instance id
 * @return bool
 */
function presence_delete_instance(int $id): bool {
    global $DB;
    if (!$DB->record_exists('presence', ['id' => $id])) {
        return false;
    }
    $sessionids = $DB->get_fieldset_select('presence_session', 'id', 'presenceid = ?', [$id]);
    if ($sessionids) {
        [$in, $params] = $DB->get_in_or_equal($sessionids);
        foreach (['presence_evidence', 'presence_check', 'presence_mark', 'presence_flag'] as $table) {
            $DB->delete_records_select($table, "sessionid $in", $params);
        }
    }
    $DB->delete_records('presence_session', ['presenceid' => $id]);
    $DB->delete_records('event', ['modulename' => 'presence', 'instance' => $id]);
    $DB->delete_records('presence', ['id' => $id]);
    return true;
}
```

`mod/presence/mod_form.php`:

```php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings form for a Presence activity.
 */
class mod_presence_mod_form extends moodleform_mod {
    public function definition() {
        $mform = $this->_form;
        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();
        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }
}
```

`mod/presence/view.php`:

```php
require('../../config.php');

$id = required_param('id', PARAM_INT);
$cm = get_coursemodule_from_id('presence', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$presence = $DB->get_record('presence', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:view', $context);

$PAGE->set_url('/mod/presence/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($presence->name));
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo $OUTPUT->footer();
```

`mod/presence/index.php`:

```php
require('../../config.php');

$id = required_param('id', PARAM_INT);
$course = get_course($id);
require_course_login($course);

$PAGE->set_url('/mod/presence/index.php', ['id' => $id]);
$PAGE->set_title(get_string('modulenameplural', 'mod_presence'));
$PAGE->set_heading(format_string($course->fullname));

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_presence'));
$table = new html_table();
$table->head = [get_string('name')];
foreach (get_all_instances_in_course('presence', $course) as $presence) {
    $url = new moodle_url('/mod/presence/view.php', ['id' => $presence->coursemodule]);
    $table->data[] = [html_writer::link($url, format_string($presence->name))];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
```

`mod/presence/pix/monologo.svg`:

```xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="#000" d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm-1 14-4-4 1.4-1.4 2.6 2.6 4.6-4.6L17 10z"/></svg>
```

`mod/presence/lang/en/presence.php`:

```php
defined('MOODLE_INTERNAL') || die();

$string['modulename'] = 'Classroom Presence';
$string['modulename_help'] = 'Anti-proxy attendance. Students mark from the Classroom Presence mobile app, and Moodle scores each lecture when it closes.';
$string['modulenameplural'] = 'Classroom Presence activities';
$string['pluginadministration'] = 'Classroom Presence administration';
$string['pluginname'] = 'Classroom Presence';
$string['presence:addinstance'] = 'Add a Classroom Presence activity';
$string['presence:approvedevices'] = 'Approve device changes';
$string['presence:importtimetable'] = 'Import the timetable';
$string['presence:managesessions'] = 'Start and end sessions';
$string['presence:mark'] = 'Mark attendance';
$string['presence:reviewflags'] = 'Review flags';
$string['presence:view'] = 'View Classroom Presence';
$string['presence:viewreports'] = 'View attendance reports';
```

`mod/presence/tests/generator/lib.php`:

```php
defined('MOODLE_INTERNAL') || die();

/**
 * Data generator for mod_presence. Writes rows directly so tests can set up any state.
 */
class mod_presence_generator extends testing_module_generator {
    /** @var int rooms created so far, for unique default names */
    private int $roomcount = 0;

    public function create_instance($record = null, ?array $options = null) {
        $record = (object)(array)$record;
        $record->grade = $record->grade ?? 100;
        $record->completionattended = $record->completionattended ?? 0;
        return parent::create_instance($record, (array)$options);
    }

    public function create_room(array $record = []): stdClass {
        global $DB;
        $this->roomcount++;
        $room = (object)array_merge([
            'name' => 'Room ' . $this->roomcount, 'capacity' => null, 'ultrasonicok' => 0, 'testedat' => 0,
            'fallbackrate' => 0, 'fallbackflagged' => 0, 'timemodified' => time(),
        ], $record);
        $room->id = $DB->insert_record('presence_room', $room);
        return $room;
    }

    public function create_session(array $record): stdClass {
        global $DB;
        if (empty($record['roomid'])) {
            $record['roomid'] = $this->create_room()->id;
        }
        $start = $record['slotstart'] ?? time();
        $session = (object)array_merge([
            'groupid' => 0, 'slotstart' => $start, 'slotend' => $start + 3000, 'teacherid' => 0,
            'status' => 'scheduled', 'secret' => null, 'rechecks' => null,
            'startedat' => 0, 'endedat' => 0, 'eventid' => 0,
        ], $record);
        $session->id = $DB->insert_record('presence_session', $session);
        return $session;
    }

    public function create_device(int $userid, array $record = []): stdClass {
        global $DB;
        $bio = self::new_key();
        $bg = self::new_key();
        $pubbio = self::spki($bio);
        $device = (object)array_merge([
            'userid' => $userid, 'platform' => 'android', 'model' => 'Pixel 8',
            'pubkeybio' => $pubbio, 'pubkeybg' => self::spki($bg), 'pubkeyhash' => hash('sha256', $pubbio),
            'blekey' => bin2hex(random_bytes(32)), 'atteststatus' => 'unchecked', 'route' => 'ultrasonic',
            'status' => 'active', 'approvedby' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ], $record);
        $device->id = $DB->insert_record('presence_device', $device);
        $device->privbio = $bio;
        $device->privbg = $bg;
        return $device;
    }

    public function create_mark(array $record): stdClass {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $record['sessionid']], '*', MUST_EXIST);
        $courseid = $DB->get_field('presence', 'course', ['id' => $session->presenceid], MUST_EXIST);
        $mark = (object)array_merge([
            'courseid' => $courseid, 'slotstart' => $session->slotstart, 'deviceid' => 0,
            'provisionalat' => time(), 'score' => null, 'present' => null, 'flagged' => 0,
        ], $record);
        $mark->id = $DB->insert_record('presence_mark', $mark);
        return $mark;
    }

    /** New P-256 private key. */
    public static function new_key(): OpenSSLAsymmetricKey {
        return openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    }

    /** Base64 DER SubjectPublicKeyInfo for a key, the format the app sends. */
    public static function spki(OpenSSLAsymmetricKey $key): string {
        return preg_replace('/-----[A-Z ]+-----|\s/', '', openssl_pkey_get_details($key)['key']);
    }

    /** Base64 DER ECDSA-SHA256 signature, the format the app sends. */
    public static function sign(OpenSSLAsymmetricKey $key, string $data): string {
        openssl_sign($data, $signature, $key, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }
}
```

- [x] **Step 6: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/lib_test.php`
Expected: PASS (2 tests).

- [x] **Step 7: Commit**

```bash
git add dev mod/presence
git commit -m "feat(presence): plugin skeleton, schema and dev environment"
```

---

### Task 2: Rooms, timetable import and calendar events

**Files:**
- Create: `mod/presence/classes/local/rooms.php`, `mod/presence/classes/local/timetable.php`
- Modify: `mod/presence/lang/en/presence.php` (strings below)
- Test: `mod/presence/tests/timetable_test.php`

**Interfaces:**
- Consumes: tables from Task 1.
- Produces: `\mod_presence\local\rooms::get_or_create(string $name, ?int $capacity = null): int`.
- Produces: `\mod_presence\local\timetable::COLUMNS` (array of 9 strings),
  `timetable::expand(string $weekday, string $start, string $end, string $termstart, string $termend, \DateTimeZone $tz): array`
  (a list of `[int $slotstart, int $slotend]`; throws `\InvalidArgumentException`),
  `timetable::import(string $csv): array` (`['created'=>int, 'updated'=>int, 'skipped'=>int, 'errors'=>array<int,string>]`),
  `timetable::sync_event(\stdClass $session, \stdClass $presence): void`,
  `timetable::sync_events_for_instance(int $presenceid): void`.

- [x] **Step 1: Write the failing test**

`mod/presence/tests/timetable_test.php`:

```php
namespace mod_presence;

use mod_presence\local\timetable;

/**
 * @covers \mod_presence\local\timetable
 * @covers \mod_presence\local\rooms
 */
final class timetable_test extends \advanced_testcase {
    private const CSV_HEADER = "course,group,room,weekday,start,end,teacher,termstart,termend\n";

    public function test_expand_gives_one_slot_per_matching_weekday(): void {
        $tz = new \DateTimeZone('Asia/Kolkata');
        // 2026-11-02 and 2026-11-16 are Mondays.
        $slots = timetable::expand('Mon', '09:00', '09:50', '2026-11-02', '2026-11-16', $tz);
        $this->assertCount(3, $slots);
        $this->assertSame((new \DateTimeImmutable('2026-11-02 09:00', $tz))->getTimestamp(), $slots[0][0]);
        $this->assertSame(3000, $slots[0][1] - $slots[0][0]);
        $this->assertSame(14 * DAYSECS, $slots[2][0] - $slots[0][0]);
    }

    public function test_expand_rejects_bad_input(): void {
        $tz = new \DateTimeZone('UTC');
        foreach ([
            ['Funday', '09:00', '09:50', '2026-11-02', '2026-11-16'],
            ['Mon', '9am', '09:50', '2026-11-02', '2026-11-16'],
            ['Mon', '10:00', '09:00', '2026-11-02', '2026-11-16'],
            ['Mon', '09:00', '09:50', '2026-11-16', '2026-11-02'],
        ] as $args) {
            try {
                timetable::expand(...[...$args, $tz]);
                $this->fail('Expected rejection for ' . implode(',', $args));
            } catch (\InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_import_creates_then_upserts_and_skips_started_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setTimezone('Asia/Kolkata');
        [$presence] = $this->setup_course();
        $row = "EEE F342,S1,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-16\n";

        $result = timetable::import(self::CSV_HEADER . $row);
        $this->assertSame(['created' => 3, 'updated' => 0, 'skipped' => 0, 'errors' => []], $result);
        $this->assertSame(3, $DB->count_records('event', ['modulename' => 'presence', 'instance' => $presence->id]));
        $sessions = array_values($DB->get_records('presence_session', ['presenceid' => $presence->id], 'slotstart'));
        $this->assertNotEmpty($sessions[0]->eventid);

        // Moving the room updates every scheduled session in place.
        $result = timetable::import(self::CSV_HEADER . str_replace('LT-1', 'LT-2', $row));
        $this->assertSame(['created' => 0, 'updated' => 3, 'skipped' => 0, 'errors' => []], $result);
        $lt2 = $DB->get_field('presence_room', 'id', ['name' => 'LT-2']);
        $this->assertSame(3, $DB->count_records('presence_session', ['roomid' => $lt2]));
        $this->assertSame(3, $DB->count_records('event', ['modulename' => 'presence', 'instance' => $presence->id]));

        // A session that already started is never touched.
        $DB->set_field('presence_session', 'status', 'live', ['id' => $sessions[0]->id]);
        $result = timetable::import(self::CSV_HEADER . $row);
        $this->assertSame(['created' => 0, 'updated' => 2, 'skipped' => 1, 'errors' => []], $result);
        $this->assertEquals($lt2, $DB->get_field('presence_session', 'roomid', ['id' => $sessions[0]->id]));
    }

    public function test_import_reports_row_errors_and_keeps_going(): void {
        $this->resetAfterTest();
        $this->setup_course();
        $csv = self::CSV_HEADER
            . "NOPE,S1,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-02\n"
            . "EEE F342,S9,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-02\n"
            . "EEE F342,S1,LT-1,Mon,09:00,09:50,ghost,2026-11-02,2026-11-02\n"
            . "EEE F342,S1,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-02\n";
        $result = timetable::import($csv);
        $this->assertSame(1, $result['created']);
        $this->assertStringContainsString('Unknown course', $result['errors'][2]);
        $this->assertStringContainsString('Unknown group', $result['errors'][3]);
        $this->assertStringContainsString('Unknown teacher', $result['errors'][4]);
    }

    public function test_import_rejects_wrong_header(): void {
        $this->resetAfterTest();
        $result = timetable::import("course,room\nX,Y\n");
        $this->assertSame(0, $result['created']);
        $this->assertArrayHasKey(1, $result['errors']);
    }

    /** @return array{0: \stdClass} the presence instance */
    private function setup_course(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['shortname' => 'EEE F342']);
        $presence = $gen->create_module('presence', ['course' => $course->id]);
        $gen->create_group(['courseid' => $course->id, 'idnumber' => 'S1', 'name' => 'S1']);
        $gen->create_user(['username' => 'prof']);
        return [$presence];
    }
}
```

- [x] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/timetable_test.php`
Expected: FAIL with `Class "mod_presence\local\timetable" not found`.

- [x] **Step 3: Write the implementation**

`mod/presence/classes/local/rooms.php`:

```php
namespace mod_presence\local;

/**
 * Classrooms are shared across courses and identified by name.
 */
final class rooms {
    /**
     * Id of the room with this name, creating it if it doesn't exist yet.
     *
     * @param string $name room name as written in the timetable
     * @param int|null $capacity seats, if known
     * @return int room id
     */
    public static function get_or_create(string $name, ?int $capacity = null): int {
        global $DB;
        $name = trim($name);
        if ($id = $DB->get_field('presence_room', 'id', ['name' => $name])) {
            return (int)$id;
        }
        return (int)$DB->insert_record('presence_room', (object)[
            'name' => $name, 'capacity' => $capacity, 'ultrasonicok' => 0, 'testedat' => 0,
            'fallbackrate' => 0, 'fallbackflagged' => 0, 'timemodified' => time(),
        ]);
    }
}
```

`mod/presence/classes/local/timetable.php`:

```php
namespace mod_presence\local;

/**
 * Semester timetable import: one CSV row becomes one session per week of the term.
 */
final class timetable {
    /** Required CSV header, in order. */
    public const COLUMNS = ['course', 'group', 'room', 'weekday', 'start', 'end', 'teacher', 'termstart', 'termend'];

    private const WEEKDAYS = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];

    /**
     * Every occurrence of a weekly slot within the term.
     *
     * @param string $weekday Mon..Sun (first three letters are enough, any case)
     * @param string $start HH:MM
     * @param string $end HH:MM, after $start
     * @param string $termstart YYYY-MM-DD
     * @param string $termend YYYY-MM-DD, on or after $termstart
     * @param \DateTimeZone $tz timezone the times are written in
     * @return array<int, array{0: int, 1: int}> [slotstart, slotend] pairs
     */
    public static function expand(string $weekday, string $start, string $end, string $termstart,
            string $termend, \DateTimeZone $tz): array {
        $dow = self::WEEKDAYS[strtolower(substr(trim($weekday), 0, 3))] ?? null;
        if ($dow === null) {
            throw new \InvalidArgumentException("Unknown weekday '$weekday'");
        }
        foreach ([$start, $end] as $time) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                throw new \InvalidArgumentException("Time '$time' must be HH:MM");
            }
        }
        if ($end <= $start) {
            throw new \InvalidArgumentException('End time must be after start time');
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $termstart, $tz);
        $last = \DateTimeImmutable::createFromFormat('!Y-m-d', $termend, $tz);
        if (!$day || !$last || $last < $day) {
            throw new \InvalidArgumentException('Term dates must be YYYY-MM-DD with the end on or after the start');
        }
        $slots = [];
        for (; $day <= $last; $day = $day->modify('+1 day')) {
            if ((int)$day->format('N') !== $dow) {
                continue;
            }
            $date = $day->format('Y-m-d');
            $slots[] = [
                (new \DateTimeImmutable("$date $start", $tz))->getTimestamp(),
                (new \DateTimeImmutable("$date $end", $tz))->getTimestamp(),
            ];
        }
        return $slots;
    }

    /**
     * Imports a timetable CSV. Rows are independent: a bad row is reported and skipped.
     * Re-importing updates scheduled sessions in place and never touches started ones.
     *
     * @param string $csv file contents, header row first
     * @return array{created: int, updated: int, skipped: int, errors: array<int, string>} errors keyed by line number
     */
    public static function import(string $csv): array {
        global $DB;
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => []];
        $tz = \core_date::get_server_timezone_object();
        $lines = preg_split('/\r\n|\n|\r/', trim($csv));
        $header = array_map(fn($h) => strtolower(trim($h)), str_getcsv((string)array_shift($lines)));
        if ($header !== self::COLUMNS) {
            $result['errors'][1] = 'Header must be: ' . implode(',', self::COLUMNS);
            return $result;
        }
        foreach ($lines as $i => $line) {
            $lineno = $i + 2;
            if (trim($line) === '') {
                continue;
            }
            $cells = array_map('trim', str_getcsv($line));
            if (count($cells) !== count(self::COLUMNS)) {
                $result['errors'][$lineno] = 'Expected ' . count(self::COLUMNS) . ' columns';
                continue;
            }
            $row = array_combine(self::COLUMNS, $cells);
            try {
                [$presence, $groupid, $teacherid] = self::resolve($row);
                $slots = self::expand($row['weekday'], $row['start'], $row['end'], $row['termstart'], $row['termend'], $tz);
                $roomid = rooms::get_or_create($row['room']);
            } catch (\InvalidArgumentException $e) {
                $result['errors'][$lineno] = $e->getMessage();
                continue;
            }
            foreach ($slots as [$slotstart, $slotend]) {
                $key = ['presenceid' => $presence->id, 'groupid' => $groupid, 'slotstart' => $slotstart];
                $existing = $DB->get_record('presence_session', $key);
                if ($existing && $existing->status !== 'scheduled') {
                    $result['skipped']++;
                    continue;
                }
                $session = (object)($key + ['slotend' => $slotend, 'roomid' => $roomid, 'teacherid' => $teacherid]);
                if ($existing) {
                    $session->id = $existing->id;
                    $session->eventid = $existing->eventid;
                    $DB->update_record('presence_session', $session);
                    $result['updated']++;
                } else {
                    $session->status = 'scheduled';
                    $session->eventid = 0;
                    $session->id = $DB->insert_record('presence_session', $session);
                    $result['created']++;
                }
                self::sync_event($session, $presence);
            }
        }
        return $result;
    }

    /**
     * Creates or updates the calendar event for one session.
     *
     * @param \stdClass $session needs id, groupid, slotstart, slotend, eventid
     * @param \stdClass $presence needs id, course, name
     */
    public static function sync_event(\stdClass $session, \stdClass $presence): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $event = (object)[
            'name' => get_string('sessionevent', 'mod_presence', format_string($presence->name)),
            'description' => '',
            'format' => FORMAT_HTML,
            'courseid' => $presence->course,
            'groupid' => $session->groupid,
            'userid' => 0,
            'modulename' => 'presence',
            'instance' => $presence->id,
            'eventtype' => 'session',
            'type' => CALENDAR_EVENT_TYPE_STANDARD,
            'timestart' => $session->slotstart,
            'timeduration' => $session->slotend - $session->slotstart,
            'visible' => 1,
        ];
        if (!empty($session->eventid) && $DB->record_exists('event', ['id' => $session->eventid])) {
            $event->id = $session->eventid;
            \calendar_event::load($session->eventid)->update($event, false);
            return;
        }
        $created = \calendar_event::create($event, false);
        $DB->set_field('presence_session', 'eventid', $created->id, ['id' => $session->id]);
    }

    /**
     * Re-creates calendar events for every scheduled session of an instance (used after restore).
     *
     * @param int $presenceid
     */
    public static function sync_events_for_instance(int $presenceid): void {
        global $DB;
        $presence = $DB->get_record('presence', ['id' => $presenceid], '*', MUST_EXIST);
        foreach ($DB->get_records('presence_session', ['presenceid' => $presenceid, 'status' => 'scheduled']) as $session) {
            self::sync_event($session, $presence);
        }
    }

    /**
     * Looks up the course's Presence instance, the group and the teacher for one row.
     *
     * @param array<string, string> $row
     * @return array{0: \stdClass, 1: int, 2: int} [presence, groupid, teacherid]
     */
    private static function resolve(array $row): array {
        global $CFG, $DB;
        $course = $DB->get_record('course', ['shortname' => $row['course']], 'id');
        if (!$course) {
            throw new \InvalidArgumentException("Unknown course '{$row['course']}'");
        }
        $presences = $DB->get_records('presence', ['course' => $course->id], 'id', '*', 0, 1);
        if (!$presences) {
            throw new \InvalidArgumentException("Course '{$row['course']}' has no Presence activity");
        }
        $groupid = 0;
        if ($row['group'] !== '') {
            $groupid = (int)$DB->get_field('groups', 'id', ['courseid' => $course->id, 'idnumber' => $row['group']]);
            if (!$groupid) {
                throw new \InvalidArgumentException("Unknown group '{$row['group']}' in course '{$row['course']}'");
            }
        }
        $teacherid = (int)$DB->get_field('user', 'id',
            ['username' => $row['teacher'], 'deleted' => 0, 'mnethostid' => $CFG->mnet_localhost_id]);
        if (!$teacherid) {
            throw new \InvalidArgumentException("Unknown teacher '{$row['teacher']}'");
        }
        if ($row['room'] === '') {
            throw new \InvalidArgumentException('Room is required');
        }
        return [reset($presences), $groupid, $teacherid];
    }
}
```

Add these strings:

```php
$string['sessionevent'] = '{$a} lecture';
```

- [x] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/timetable_test.php`
Expected: PASS (5 tests).

- [x] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): timetable import with weekly expansion and calendar events"
```

---

### Task 3: Timetable admin page, site settings and import Behat test

**Files:**
- Create: `mod/presence/settings.php`, `mod/presence/timetable_import.php`,
  `mod/presence/classes/form/timetable_form.php`
- Create: `mod/presence/tests/fixtures/timetable.csv`,
  `mod/presence/tests/behat/timetable_import.feature`
- Modify: `mod/presence/lang/en/presence.php`

**Interfaces:**
- Consumes: `timetable::import(string $csv): array`, `timetable::COLUMNS`.
- Produces: the site settings `mod_presence/threshold` (int, default 70) and
  `mod_presence/retentiondays` (int, default 180). Produces the admin category
  `modpresencefolder` and the admin external page `mod_presence_timetable`.

- [x] **Step 1: Write the failing Behat test**

`mod/presence/tests/fixtures/timetable.csv`:

```
course,group,room,weekday,start,end,teacher,termstart,termend
EEE F342,S1,LT-1,Mon,09:00,09:50,prof,2026-11-02,2026-11-16
```

`mod/presence/tests/behat/timetable_import.feature`:

```gherkin
@mod @mod_presence @_file_upload
Feature: Import the semester timetable
  In order to have lecture sessions without manual setup
  As an admin
  I need to import a timetable CSV

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Signals  | EEE F342  |
    And the following "activities" exist:
      | activity | name     | course   |
      | presence | Lectures | EEE F342 |
    And the following "users" exist:
      | username | firstname | lastname |
      | prof     | Ada       | Prof     |
    And the following "groups" exist:
      | name | course   | idnumber |
      | S1   | EEE F342 | S1       |

  Scenario: Admin imports a timetable and sees what was created
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > Presence > Import timetable" in site administration
    And I upload "mod/presence/tests/fixtures/timetable.csv" file to "Timetable CSV" filemanager
    When I press "Import timetable"
    Then I should see "Created 3, updated 0, skipped 0"
```

- [x] **Step 2: Run it to verify it fails**

Run: `dev/behat --name="Admin imports a timetable"`
Expected: FAIL. The navigation step can't find "Presence > Import timetable".

- [x] **Step 3: Write the settings, form and page**

`mod/presence/settings.php`:

```php
defined('MOODLE_INTERNAL') || die();

/** @var admin_root $ADMIN */
/** @var \core\plugininfo\mod $module */
$hidden = $module->is_enabled() === false;
$ADMIN->add('modsettings', new admin_category('modpresencefolder', new lang_string('pluginname', 'mod_presence'), $hidden));

$settings = new admin_settingpage($section, get_string('settings', 'mod_presence'), 'moodle/site:config', $hidden);
if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtext('mod_presence/threshold',
        get_string('threshold', 'mod_presence'), get_string('threshold_desc', 'mod_presence'), 70, PARAM_INT));
    $settings->add(new admin_setting_configtext('mod_presence/retentiondays',
        get_string('retentiondays', 'mod_presence'), get_string('retentiondays_desc', 'mod_presence'), 180, PARAM_INT));
}
$ADMIN->add('modpresencefolder', $settings);
$ADMIN->add('modpresencefolder', new admin_externalpage('mod_presence_timetable',
    new lang_string('timetableimport', 'mod_presence'), new moodle_url('/mod/presence/timetable_import.php'),
    'mod/presence:importtimetable', $hidden));

// Settings are added to the folder above, so Moodle must not add the page again.
$settings = null;
```

`mod/presence/classes/form/timetable_form.php`:

```php
namespace mod_presence\form;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');

/**
 * Upload form for the semester timetable CSV.
 */
class timetable_form extends \moodleform {
    protected function definition() {
        $mform = $this->_form;
        $mform->addElement('static', 'columns', get_string('timetablecolumns', 'mod_presence'),
            implode(',', \mod_presence\local\timetable::COLUMNS));
        $mform->addElement('filepicker', 'csvfile', get_string('timetablefile', 'mod_presence'), null,
            ['accepted_types' => ['.csv']]);
        $mform->addRule('csvfile', null, 'required');
        $this->add_action_buttons(false, get_string('timetableimport', 'mod_presence'));
    }
}
```

`mod/presence/timetable_import.php`:

```php
require('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('mod_presence_timetable');

$form = new \mod_presence\form\timetable_form();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('timetableimport', 'mod_presence'));
if ($form->get_data()) {
    $result = \mod_presence\local\timetable::import($form->get_file_content('csvfile'));
    echo $OUTPUT->notification(get_string('timetableresult', 'mod_presence', (object)$result), 'success');
    foreach ($result['errors'] as $line => $message) {
        echo $OUTPUT->notification(get_string('timetableerror', 'mod_presence',
            (object)['line' => $line, 'message' => s($message)]), 'error');
    }
}
$form->display();
echo $OUTPUT->footer();
```

Add these strings:

```php
$string['retentiondays'] = 'Evidence retention (days)';
$string['retentiondays_desc'] = 'Raw evidence bundles older than this are deleted. Sessions older than this can no longer be rescored.';
$string['settings'] = 'Settings';
$string['threshold'] = 'Presence threshold (%)';
$string['threshold_desc'] = 'A student counts as present when at least this share of a lecture\'s check points passed.';
$string['timetablecolumns'] = 'Columns';
$string['timetableerror'] = 'Line {$a->line}: {$a->message}';
$string['timetablefile'] = 'Timetable CSV';
$string['timetableimport'] = 'Import timetable';
$string['timetableresult'] = 'Created {$a->created}, updated {$a->updated}, skipped {$a->skipped} (already started).';
```

- [x] **Step 4: Run the Behat test and the unit tests**

Run: `dev/behat --name="Admin imports a timetable"`
Expected: PASS (1 scenario).

Run: `dev/test`
Expected: PASS (all tests so far).

- [x] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): timetable import page and site settings"
```

---

### Task 4: Signature verification

**Files:**
- Create: `mod/presence/classes/local/signature.php`
- Test: `mod/presence/tests/signature_test.php`

**Interfaces:**
- Consumes: the generator helpers `new_key()`, `spki()` and `sign()` from Task 1.
- Produces: `\mod_presence\local\signature::is_p256_key(string $spki): bool` and
  `signature::verify(string $spki, string $data, string $signature): bool`. Both take base64
  DER. Neither throws: malformed input returns false.

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/signature_test.php`:

```php
namespace mod_presence;

use mod_presence\local\signature;

/**
 * @covers \mod_presence\local\signature
 */
final class signature_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->getDataGenerator()->get_plugin_generator('mod_presence'); // Loads the generator class.
    }

    public function test_valid_signature_verifies(): void {
        $key = \mod_presence_generator::new_key();
        $sig = \mod_presence_generator::sign($key, '{"v":1}');
        $this->assertTrue(signature::verify(\mod_presence_generator::spki($key), '{"v":1}', $sig));
    }

    public function test_tampered_data_wrong_key_and_garbage_fail(): void {
        $key = \mod_presence_generator::new_key();
        $other = \mod_presence_generator::new_key();
        $sig = \mod_presence_generator::sign($key, '{"v":1}');
        $this->assertFalse(signature::verify(\mod_presence_generator::spki($key), '{"v":2}', $sig));
        $this->assertFalse(signature::verify(\mod_presence_generator::spki($other), '{"v":1}', $sig));
        $this->assertFalse(signature::verify('not base64!!', '{"v":1}', $sig));
        $this->assertFalse(signature::verify(\mod_presence_generator::spki($key), '{"v":1}', 'AAAA'));
    }

    public function test_only_p256_keys_are_accepted(): void {
        $this->assertTrue(signature::is_p256_key(\mod_presence_generator::spki(\mod_presence_generator::new_key())));
        $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $this->assertFalse(signature::is_p256_key(\mod_presence_generator::spki($rsa)));
        $p384 = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1']);
        $this->assertFalse(signature::is_p256_key(\mod_presence_generator::spki($p384)));
        $this->assertFalse(signature::is_p256_key(''));
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/signature_test.php`
Expected: FAIL with `Class "mod_presence\local\signature" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/local/signature.php`:

```php
namespace mod_presence\local;

/**
 * ECDSA P-256 keys and signatures as sent by the app: base64 DER SubjectPublicKeyInfo keys,
 * base64 DER signatures over SHA-256 of the exact payload bytes.
 */
final class signature {
    /**
     * Whether this is a P-256 public key.
     *
     * @param string $spki base64 DER SubjectPublicKeyInfo
     * @return bool
     */
    public static function is_p256_key(string $spki): bool {
        $key = self::public_key($spki);
        if (!$key) {
            return false;
        }
        $details = openssl_pkey_get_details($key);
        return $details['type'] === OPENSSL_KEYTYPE_EC && ($details['ec']['curve_name'] ?? '') === 'prime256v1';
    }

    /**
     * Whether $signature is a valid signature of $data by $spki.
     *
     * @param string $spki base64 DER SubjectPublicKeyInfo
     * @param string $data exact bytes that were signed
     * @param string $signature base64 DER ECDSA signature
     * @return bool
     */
    public static function verify(string $spki, string $data, string $signature): bool {
        $key = self::public_key($spki);
        $raw = base64_decode($signature, true);
        if (!$key || $raw === false || $raw === '') {
            return false;
        }
        return openssl_verify($data, $raw, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    private static function public_key(string $spki): ?\OpenSSLAsymmetricKey {
        $der = base64_decode($spki, true);
        if ($der === false || $der === '') {
            return null;
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        return openssl_pkey_get_public($pem) ?: null;
    }
}
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/signature_test.php`
Expected: PASS (3 tests).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): P-256 signature verification"
```

---

### Task 5: Attendance grades and activity completion

**Files:**
- Create: `mod/presence/classes/local/grades.php`,
  `mod/presence/classes/completion/custom_completion.php`
- Modify: `mod/presence/lib.php`, `mod/presence/mod_form.php`, `mod/presence/lang/en/presence.php`
- Test: `mod/presence/tests/grades_test.php`

**Interfaces:**
- Consumes: tables, generator (`create_session`, `create_mark`).
- Produces: `\mod_presence\local\grades::attended_percent(int $presenceid, int $userid): ?float`
  (0–100, null when the student has no closed sessions to count).
  `grades::compute(\stdClass $presence, int $userid = 0): array` returns
  `array<int, \stdClass{userid, rawgrade}>`.
- Produces in lib.php: `presence_grade_item_update(stdClass $presence, $grades = null): int`,
  `presence_update_grades(stdClass $presence, int $userid = 0, bool $nullifnone = true): void`,
  `presence_grade_item_delete(stdClass $presence): int`,
  `presence_get_coursemodule_info($coursemodule)`.

**Grade rule (Deviation 7):** the denominator is the closed sessions for groups the student
belongs to, plus closed ungrouped sessions. The numerator is the student's present marks in
any closed session of the instance, capped at the denominator. So attending another
section's lecture counts, and nobody goes over 100%.

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/grades_test.php`:

```php
namespace mod_presence;

use mod_presence\local\grades;

/**
 * @covers \mod_presence\local\grades
 * @covers \mod_presence\completion\custom_completion
 */
final class grades_test extends \advanced_testcase {
    public function test_percent_counts_own_group_sessions_and_caps_cross_section_marks(): void {
        $this->resetAfterTest();
        $f = $this->fixture();
        // s1 (group A): present in A1, absent in A2.
        $f->gen->create_mark(['sessionid' => $f->a1->id, 'userid' => $f->s1->id, 'present' => 1, 'score' => 1]);
        $f->gen->create_mark(['sessionid' => $f->a2->id, 'userid' => $f->s1->id, 'present' => 0, 'score' => 0]);
        // s2 (group B): attended B1.
        $f->gen->create_mark(['sessionid' => $f->b1->id, 'userid' => $f->s2->id, 'present' => 1, 'score' => 1]);
        // s3 (group A): attended A1, A2 and another section's B1. The cap keeps it at 100.
        foreach ([$f->a1, $f->a2, $f->b1] as $s) {
            $f->gen->create_mark(['sessionid' => $s->id, 'userid' => $f->s3->id, 'present' => 1, 'score' => 1]);
        }
        $this->assertEqualsWithDelta(50.0, grades::attended_percent($f->presence->id, $f->s1->id), 0.001);
        $this->assertEqualsWithDelta(100.0, grades::attended_percent($f->presence->id, $f->s2->id), 0.001);
        $this->assertEqualsWithDelta(100.0, grades::attended_percent($f->presence->id, $f->s3->id), 0.001);
        $this->assertNull(grades::attended_percent($f->presence->id, $f->nogroup->id));
    }

    public function test_compute_scales_to_grade_max_and_ignores_open_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $f->gen->create_mark(['sessionid' => $f->a1->id, 'userid' => $f->s1->id, 'present' => 1, 'score' => 1]);
        $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupa->id,
            'slotstart' => time(), 'status' => 'live']);
        $DB->set_field('presence', 'grade', 10, ['id' => $f->presence->id]);
        $presence = $DB->get_record('presence', ['id' => $f->presence->id]);

        $grades = grades::compute($presence, $f->s1->id);
        $this->assertEqualsWithDelta(5.0, $grades[$f->s1->id]->rawgrade, 0.001);
    }

    public function test_custom_completion_uses_the_percentage(): void {
        $this->resetAfterTest();
        $f = $this->fixture(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionattended' => 60]);
        $f->gen->create_mark(['sessionid' => $f->a1->id, 'userid' => $f->s1->id, 'present' => 1, 'score' => 1]);
        $f->gen->create_mark(['sessionid' => $f->b1->id, 'userid' => $f->s2->id, 'present' => 1, 'score' => 1]);
        $cm = get_fast_modinfo($f->course)->get_cm($f->presence->cmid);

        $s1 = new completion\custom_completion($cm, (int)$f->s1->id);
        $s2 = new completion\custom_completion($cm, (int)$f->s2->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $s1->get_state('completionattended')); // 50% < 60%.
        $this->assertSame(COMPLETION_COMPLETE, $s2->get_state('completionattended'));   // 100%.
    }

    /**
     * Course with groups A and B, three closed sessions (A1, A2 for A, B1 for B), and four students:
     * s1, s3 in A, s2 in B, nogroup in neither.
     */
    private function fixture(array $presenceoptions = []): \stdClass {
        $dg = $this->getDataGenerator();
        $f = new \stdClass();
        $f->course = $dg->create_course(['enablecompletion' => 1]);
        $f->gen = $dg->get_plugin_generator('mod_presence');
        $f->presence = $dg->create_module('presence', ['course' => $f->course->id] + $presenceoptions);
        $f->groupa = $dg->create_group(['courseid' => $f->course->id]);
        $f->groupb = $dg->create_group(['courseid' => $f->course->id]);
        foreach (['s1' => $f->groupa, 's2' => $f->groupb, 's3' => $f->groupa, 'nogroup' => null] as $name => $group) {
            $f->$name = $dg->create_and_enrol($f->course, 'student');
            if ($group) {
                $dg->create_group_member(['groupid' => $group->id, 'userid' => $f->$name->id]);
            }
        }
        $t = time() - WEEKSECS;
        $f->a1 = $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupa->id, 'slotstart' => $t, 'status' => 'closed']);
        $f->a2 = $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupa->id, 'slotstart' => $t + DAYSECS, 'status' => 'closed']);
        $f->b1 = $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $f->groupb->id, 'slotstart' => $t + 2 * DAYSECS, 'status' => 'closed']);
        return $f;
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/grades_test.php`
Expected: FAIL with `Class "mod_presence\local\grades" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/local/grades.php`:

```php
namespace mod_presence\local;

/**
 * Attendance percentage per student, and the gradebook values derived from it.
 */
final class grades {
    /**
     * Share of the student's lectures they were present for.
     *
     * The denominator is the closed sessions for the student's own groups plus ungrouped
     * ones. The numerator is present marks in any closed session of the instance (marking in
     * another section counts), capped at the denominator.
     *
     * @param int $presenceid
     * @param int $userid
     * @return float|null 0–100, or null when there is nothing closed to count yet
     */
    public static function attended_percent(int $presenceid, int $userid): ?float {
        global $DB;
        $expected = $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {presence_session} s
              WHERE s.presenceid = :presenceid AND s.status = 'closed'
                AND (s.groupid = 0 OR s.groupid IN (SELECT gm.groupid FROM {groups_members} gm WHERE gm.userid = :userid))",
            ['presenceid' => $presenceid, 'userid' => $userid]);
        if (!$expected) {
            return null;
        }
        $present = $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {presence_mark} m
               JOIN {presence_session} s ON s.id = m.sessionid
              WHERE s.presenceid = :presenceid AND s.status = 'closed' AND m.userid = :userid AND m.present = 1",
            ['presenceid' => $presenceid, 'userid' => $userid]);
        return 100.0 * min($present, $expected) / $expected;
    }

    /**
     * Gradebook values for one student or every student who can mark.
     *
     * @param \stdClass $presence instance record (needs id, course, grade)
     * @param int $userid 0 for everyone
     * @return array<int, \stdClass> keyed by user id, each {userid, rawgrade}
     */
    public static function compute(\stdClass $presence, int $userid = 0): array {
        $cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
        $userids = $userid ? [$userid]
            : array_keys(get_enrolled_users(\context_module::instance($cm->id), 'mod/presence:mark', 0, 'u.id'));
        $grades = [];
        // ponytail: two count queries per student; batch into one grouped query if a course passes ~2000 students.
        foreach ($userids as $id) {
            $percent = self::attended_percent((int)$presence->id, (int)$id);
            $grades[$id] = (object)[
                'userid' => $id,
                'rawgrade' => $percent === null ? null : $percent * $presence->grade / 100,
            ];
        }
        return $grades;
    }
}
```

`mod/presence/classes/completion/custom_completion.php`:

```php
namespace mod_presence\completion;

use core_completion\activity_custom_completion;

/**
 * Completion rule: attended at least N% of lectures.
 */
class custom_completion extends activity_custom_completion {
    public function get_state(string $rule): int {
        $this->validate_rule($rule);
        $required = (int)($this->cm->customdata['customcompletionrules']['completionattended'] ?? 0);
        $percent = \mod_presence\local\grades::attended_percent((int)$this->cm->instance, $this->userid);
        return ($percent !== null && $percent >= $required) ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    public static function get_defined_custom_rules(): array {
        return ['completionattended'];
    }

    public function get_custom_rule_descriptions(): array {
        $required = $this->cm->customdata['customcompletionrules']['completionattended'] ?? 0;
        return ['completionattended' => get_string('completiondetail:attended', 'mod_presence', $required)];
    }

    public function get_sort_order(): array {
        return ['completionattended'];
    }
}
```

In `mod/presence/lib.php`, replace `presence_supports()` with:

```php
function presence_supports(string $feature) {
    return match ($feature) {
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_GRADE_HAS_GRADE, FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_OTHER,
        default => null,
    };
}
```

In `presence_add_instance()`, add `presence_grade_item_update($data);` just before
`return $data->id;`. In `presence_update_instance()`, add `presence_grade_item_update($data);`
just before `return true;`. In `presence_delete_instance()`, replace the
`if (!$DB->record_exists(...)) { return false; }` block with:

```php
    if (!$presence = $DB->get_record('presence', ['id' => $id])) {
        return false;
    }
    presence_grade_item_delete($presence);
```

Append to `mod/presence/lib.php`:

```php
/**
 * Creates or updates the grade item, and optionally writes grades.
 *
 * @param stdClass $presence instance record (form data during add/update)
 * @param array|string|null $grades grade objects, 'reset', or null
 * @return int GRADE_UPDATE_xx
 */
function presence_grade_item_update(stdClass $presence, $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    $params = ['itemname' => $presence->name];
    if (isset($presence->cmidnumber)) {
        $params['idnumber'] = $presence->cmidnumber;
    }
    if ($presence->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = $presence->grade;
        $params['grademin'] = 0;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }
    return grade_update('mod/presence', $presence->course, 'mod', 'presence', $presence->id, 0, $grades, $params);
}

/**
 * Recomputes attendance grades.
 *
 * @param stdClass $presence instance record
 * @param int $userid 0 for every student
 * @param bool $nullifnone unused, kept for the core callback signature
 */
function presence_update_grades(stdClass $presence, int $userid = 0, bool $nullifnone = true): void {
    presence_grade_item_update($presence, \mod_presence\local\grades::compute($presence, $userid));
}

/**
 * Deletes the grade item.
 *
 * @param stdClass $presence instance record
 * @return int GRADE_UPDATE_xx
 */
function presence_grade_item_delete(stdClass $presence): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    return grade_update('mod/presence', $presence->course, 'mod', 'presence', $presence->id, 0, null, ['deleted' => 1]);
}

/**
 * Course module info, including the completion rule value for custom_completion.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function presence_get_coursemodule_info($coursemodule) {
    global $DB;
    $presence = $DB->get_record('presence', ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionattended');
    if (!$presence) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $presence->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('presence', $presence, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionattended'] = $presence->completionattended;
    }
    return $info;
}
```

In `mod/presence/mod_form.php`, add `$this->standard_grading_coursemodule_elements();` just
before `$this->standard_coursemodule_elements();`, and add these methods to the class:

```php
    public function add_completion_rules() {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $group = [
            $mform->createElement('checkbox', 'completionattendedenabled' . $suffix, '',
                get_string('completionattended', 'mod_presence')),
            $mform->createElement('text', 'completionattended' . $suffix, '', ['size' => 3]),
        ];
        $mform->setType('completionattended' . $suffix, PARAM_INT);
        $mform->addGroup($group, 'completionattendedgroup' . $suffix,
            get_string('completionattendedgroup', 'mod_presence'), ' ', false);
        $mform->disabledIf('completionattended' . $suffix, 'completionattendedenabled' . $suffix, 'notchecked');
        return ['completionattendedgroup' . $suffix];
    }

    public function completion_rule_enabled($data) {
        $suffix = $this->get_suffix();
        return !empty($data['completionattendedenabled' . $suffix]) && $data['completionattended' . $suffix] > 0;
    }

    public function data_preprocessing(&$defaultvalues) {
        parent::data_preprocessing($defaultvalues);
        $suffix = $this->get_suffix();
        $defaultvalues['completionattendedenabled' . $suffix] = !empty($defaultvalues['completionattended' . $suffix]) ? 1 : 0;
        if (empty($defaultvalues['completionattended' . $suffix])) {
            $defaultvalues['completionattended' . $suffix] = 70;
        }
    }

    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $suffix = $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $auto = !empty($data->{'completion' . $suffix}) && $data->{'completion' . $suffix} == COMPLETION_TRACKING_AUTOMATIC;
            if (empty($data->{'completionattendedenabled' . $suffix}) || !$auto) {
                $data->{'completionattended' . $suffix} = 0;
            }
        }
    }
```

Add these strings:

```php
$string['completionattended'] = 'Attended at least this percentage of lectures';
$string['completionattendedgroup'] = 'Require attendance';
$string['completiondetail:attended'] = 'Attend at least {$a}% of lectures';
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/grades_test.php`
Expected: PASS (3 tests).

Run: `dev/test`
Expected: PASS (all).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): attendance grades and completion rule"
```

---

### Task 6: Check framework, scorer and the scoring task

**Files:**
- Create: `mod/presence/classes/local/check/check.php`, `check/registry.php`,
  `check/signature_check.php`, `mod/presence/classes/local/scorer.php`,
  `mod/presence/classes/task/score_session.php`, `mod/presence/classes/event/session_closed.php`
- Modify: `mod/presence/lang/en/presence.php`
- Test: `mod/presence/tests/scorer_test.php`

**Interfaces:**
- Consumes: `signature::verify()`, `presence_update_grades()`, `grades`.
- Produces: the interface `\mod_presence\local\check\check` with the constants
  `PASS='pass'`, `FAIL='fail'`, `SKIP='skip'`, `PENDING='pending'` and the methods
  `name(): string`, `enabled(): bool`,
  `evaluate(\stdClass $evidence, \stdClass $device, \stdClass $session): string`.
- Produces: `\mod_presence\local\check\registry::enabled(): array` (`check[]`) and
  `registry::override_for_testing(?array $checks): void`.
- Produces: `\mod_presence\local\scorer::evaluate_evidence(\stdClass $evidence, \stdClass $device, \stdClass $session): array`
  (`array<string,string>`), `scorer::combine(array $verdicts): string`, and
  `scorer::score_session(int $sessionid): string` (returns the new status: `matching` or `closed`).
- Produces: the ad-hoc task `\mod_presence\task\score_session` (custom data `{sessionid}`) and
  the event `\mod_presence\event\session_closed`.

**Scoring rules:** a check point passes when no enabled check returns `fail` or `pending`.
`skip` counts as passing. A check point with no evidence fails. Check points due after
`endedat` are ignored. `score = passed / counted`. `present = score*100 >= threshold`, or
null while any check point is pending. Any pending check point leaves the session in
`matching`. Otherwise the session is `closed`: grades and completion update, and
`session_closed` fires the first time it closes.

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/scorer_test.php`:

```php
namespace mod_presence;

use mod_presence\local\check\check;
use mod_presence\local\check\registry;
use mod_presence\local\scorer;

/**
 * @covers \mod_presence\local\scorer
 * @covers \mod_presence\local\check\signature_check
 */
final class scorer_test extends \advanced_testcase {
    protected function tearDown(): void {
        registry::override_for_testing(null);
        parent::tearDown();
    }

    public function test_all_check_points_signed_correctly_means_present_and_graded(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $this->add_checkpoint($f, 'recheck', $f->session->slotstart + 900, $f->device->privbg);
        $sink = $this->redirectEvents();

        $this->assertSame('closed', scorer::score_session($f->session->id));

        $mark = $DB->get_record('presence_mark', ['id' => $f->mark->id]);
        $this->assertEqualsWithDelta(1.0, $mark->score, 0.0001);
        $this->assertEquals(1, $mark->present);
        $this->assertSame(0, $DB->count_records('presence_check', ['sessionid' => $f->session->id, 'passed' => 0]));
        $grade = grade_get_grades($f->course->id, 'mod', 'presence', $f->presence->id, $f->student->id);
        $this->assertEqualsWithDelta(100.0, $grade->items[0]->grades[$f->student->id]->grade, 0.001);
        $closed = array_filter($sink->get_events(), fn($e) => $e instanceof event\session_closed);
        $this->assertCount(1, $closed);
    }

    public function test_missed_recheck_and_wrong_key_count_as_failed(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $this->add_checkpoint($f, 'recheck', $f->session->slotstart + 900, null);              // Missed.
        $this->add_checkpoint($f, 'recheck', $f->session->slotstart + 1800, $f->device->privbio); // Wrong key.

        scorer::score_session($f->session->id);

        $mark = $DB->get_record('presence_mark', ['id' => $f->mark->id]);
        $this->assertEqualsWithDelta(1 / 3, $mark->score, 0.0001);
        $this->assertEquals(0, $mark->present);
    }

    public function test_check_points_due_after_the_end_are_ignored(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $this->add_checkpoint($f, 'recheck', $f->session->endedat + 60, null); // Teacher ended early.

        scorer::score_session($f->session->id);

        $this->assertEquals(1, $DB->get_field('presence_mark', 'present', ['id' => $f->mark->id]));
    }

    public function test_pending_check_holds_the_session_in_matching_until_rescored(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $this->add_checkpoint($f, 'mark', $f->session->slotstart + 60, $f->device->privbio);
        $pending = new class implements check {
            public function name(): string {
                return 'selfie';
            }
            public function enabled(): bool {
                return true;
            }
            public function evaluate(\stdClass $evidence, \stdClass $device, \stdClass $session): string {
                return check::PENDING;
            }
        };
        registry::override_for_testing([$pending]);
        $sink = $this->redirectEvents();

        $this->assertSame('matching', scorer::score_session($f->session->id));
        $this->assertNull($DB->get_field('presence_mark', 'present', ['id' => $f->mark->id]));
        $this->assertSame('matching', $DB->get_field('presence_session', 'status', ['id' => $f->session->id]));

        registry::override_for_testing(null);
        $this->assertSame('closed', scorer::score_session($f->session->id));
        $this->assertEquals(1, $DB->get_field('presence_mark', 'present', ['id' => $f->mark->id]));
        $closed = array_filter($sink->get_events(), fn($e) => $e instanceof event\session_closed);
        $this->assertCount(1, $closed);
    }

    public function test_combine(): void {
        $this->assertSame(check::PASS, scorer::combine(['a' => check::PASS, 'b' => check::SKIP]));
        $this->assertSame(check::FAIL, scorer::combine(['a' => check::PENDING, 'b' => check::FAIL]));
        $this->assertSame(check::PENDING, scorer::combine(['a' => check::PASS, 'b' => check::PENDING]));
        $this->assertSame(check::PASS, scorer::combine([]));
    }

    private function fixture(): \stdClass {
        $dg = $this->getDataGenerator();
        $f = new \stdClass();
        $f->course = $dg->create_course();
        $f->gen = $dg->get_plugin_generator('mod_presence');
        $f->presence = $dg->create_module('presence', ['course' => $f->course->id]);
        $f->student = $dg->create_and_enrol($f->course, 'student');
        $start = time() - 7200;
        $f->session = $f->gen->create_session(['presenceid' => $f->presence->id, 'slotstart' => $start,
            'slotend' => $start + 3000, 'status' => 'scoring', 'startedat' => $start, 'endedat' => $start + 3000,
            'secret' => str_repeat('ab', 32)]);
        $f->device = $f->gen->create_device($f->student->id);
        $f->mark = $f->gen->create_mark(['sessionid' => $f->session->id, 'userid' => $f->student->id,
            'deviceid' => $f->device->id]);
        return $f;
    }

    /** Adds a check point; signs its evidence with $key, or leaves it unanswered when $key is null. */
    private function add_checkpoint(\stdClass $f, string $kind, int $dueat, ?\OpenSSLAsymmetricKey $key): void {
        global $DB;
        $checkid = $DB->insert_record('presence_check', (object)['sessionid' => $f->session->id,
            'userid' => $f->student->id, 'kind' => $kind, 'dueat' => $dueat, 'receivedat' => 0,
            'evidenceid' => 0, 'passed' => null]);
        if ($key === null) {
            return;
        }
        $payload = json_encode(['v' => 1, 'kind' => $kind, 'session' => (int)$f->session->id,
            'device' => (int)$f->device->id, 'check' => (int)$checkid]);
        $evidenceid = $DB->insert_record('presence_evidence', (object)['sessionid' => $f->session->id,
            'deviceid' => $f->device->id, 'checkid' => $checkid, 'payload' => $payload,
            'signature' => \mod_presence_generator::sign($key, $payload),
            'sigkind' => $kind === 'mark' ? 'bio' : 'bg', 'receivedat' => $dueat, 'verdicts' => '']);
        $DB->set_field('presence_check', 'evidenceid', $evidenceid, ['id' => $checkid]);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/scorer_test.php`
Expected: FAIL with `Interface "mod_presence\local\check\check" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/local/check/check.php`:

```php
namespace mod_presence\local\check;

/**
 * One presence check run against an evidence bundle. Sub-project 1 ships the signature
 * check. Attestation, ultrasonic, mesh, location, cluster and selfie checks are added by
 * later sub-projects, each as one class listed in registry::enabled().
 */
interface check {
    /** The check passed. */
    public const PASS = 'pass';
    /** The check failed; the check point fails. */
    public const FAIL = 'fail';
    /** Not applicable to this bundle (e.g. ultrasonic for a mesh-routed phone); counts as passing. */
    public const SKIP = 'skip';
    /** The result is not known yet (e.g. a queued face match); the session waits in 'matching'. */
    public const PENDING = 'pending';

    /** Short identifier stored in evidence verdicts, e.g. 'signature'. */
    public function name(): string;

    /** Whether this check is switched on for the site. */
    public function enabled(): bool;

    /**
     * Judges one evidence bundle.
     *
     * @param \stdClass $evidence presence_evidence record
     * @param \stdClass $device presence_device record that sent it
     * @param \stdClass $session presence_session record
     * @return string one of the constants above
     */
    public function evaluate(\stdClass $evidence, \stdClass $device, \stdClass $session): string;
}
```

`mod/presence/classes/local/check/signature_check.php`:

```php
namespace mod_presence\local\check;

use mod_presence\local\signature;

/**
 * The bundle was signed by the device's biometric key (marks) or background key (re-checks).
 */
final class signature_check implements check {
    public function name(): string {
        return 'signature';
    }

    public function enabled(): bool {
        return true;
    }

    public function evaluate(\stdClass $evidence, \stdClass $device, \stdClass $session): string {
        $key = $evidence->sigkind === 'bio' ? $device->pubkeybio : $device->pubkeybg;
        return signature::verify($key, $evidence->payload, $evidence->signature) ? self::PASS : self::FAIL;
    }
}
```

`mod/presence/classes/local/check/registry.php`:

```php
namespace mod_presence\local\check;

/**
 * The checks that run on every evidence bundle. Later sub-projects add their class to the list.
 */
final class registry {
    /** @var check[]|null replaces the list in unit tests */
    private static ?array $override = null;

    /**
     * Checks switched on for this site.
     *
     * @return check[]
     */
    public static function enabled(): array {
        $checks = self::$override ?? [new signature_check()];
        return array_values(array_filter($checks, fn(check $check) => $check->enabled()));
    }

    /**
     * Replaces the check list. Unit tests only; pass null to restore it.
     *
     * @param check[]|null $checks
     */
    public static function override_for_testing(?array $checks): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('override_for_testing() is for unit tests only');
        }
        self::$override = $checks;
    }
}
```

`mod/presence/classes/local/scorer.php`:

```php
namespace mod_presence\local;

use mod_presence\local\check\check;
use mod_presence\local\check\registry;

/**
 * Turns stored evidence into verdicts, check-point results and presence scores.
 */
final class scorer {
    /**
     * Runs every enabled check on one bundle.
     *
     * @return array<string, string> check name => result
     */
    public static function evaluate_evidence(\stdClass $evidence, \stdClass $device, \stdClass $session): array {
        $verdicts = [];
        foreach (registry::enabled() as $check) {
            $verdicts[$check->name()] = $check->evaluate($evidence, $device, $session);
        }
        return $verdicts;
    }

    /**
     * One result for a check point: any fail fails it, otherwise any pending keeps it pending.
     *
     * @param array<string, string> $verdicts
     * @return string check::PASS, check::FAIL or check::PENDING
     */
    public static function combine(array $verdicts): string {
        if (in_array(check::FAIL, $verdicts, true)) {
            return check::FAIL;
        }
        if (in_array(check::PENDING, $verdicts, true)) {
            return check::PENDING;
        }
        return check::PASS;
    }

    /**
     * Scores every mark in an ended session. Safe to re-run: evidence is re-evaluated from raw.
     *
     * @param int $sessionid
     * @return string new status: 'matching' while any check is pending, otherwise 'closed'
     */
    public static function score_session(int $sessionid): string {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
        $threshold = (float)(get_config('mod_presence', 'threshold') ?: 70);
        $anypending = false;
        foreach ($DB->get_records('presence_mark', ['sessionid' => $sessionid]) as $mark) {
            $checks = $DB->get_records_select('presence_check', 'sessionid = ? AND userid = ? AND dueat <= ?',
                [$sessionid, $mark->userid, $session->endedat]);
            $passed = 0;
            $pending = false;
            foreach ($checks as $checkpoint) {
                $result = check::FAIL;
                $evidence = $checkpoint->evidenceid
                    ? $DB->get_record('presence_evidence', ['id' => $checkpoint->evidenceid]) : false;
                if ($evidence) {
                    $device = $DB->get_record('presence_device', ['id' => $evidence->deviceid], '*', MUST_EXIST);
                    $verdicts = self::evaluate_evidence($evidence, $device, $session);
                    $DB->set_field('presence_evidence', 'verdicts', json_encode($verdicts), ['id' => $evidence->id]);
                    $result = self::combine($verdicts);
                }
                $DB->set_field('presence_check', 'passed',
                    $result === check::PENDING ? null : (int)($result === check::PASS), ['id' => $checkpoint->id]);
                $passed += (int)($result === check::PASS);
                $pending = $pending || $result === check::PENDING;
            }
            $mark->score = $checks ? $passed / count($checks) : 0.0;
            $mark->present = $pending ? null : (int)($mark->score * 100 >= $threshold);
            $DB->update_record('presence_mark', $mark);
            $anypending = $anypending || $pending;
        }
        $status = $anypending ? 'matching' : 'closed';
        $DB->set_field('presence_session', 'status', $status, ['id' => $sessionid]);
        if ($status === 'closed') {
            self::finalise($session, $session->status === 'closed');
        }
        return $status;
    }

    /** Grades, completion and the closed event once a session has no pending checks. */
    private static function finalise(\stdClass $session, bool $wasclosed): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/presence/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $presence = $DB->get_record('presence', ['id' => $session->presenceid], '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('presence', $presence->id, $presence->course, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        presence_update_grades($presence);
        $completion = new \completion_info(get_course($presence->course));
        if ($completion->is_enabled($cm) == COMPLETION_TRACKING_AUTOMATIC) {
            foreach (array_keys(get_enrolled_users($context, 'mod/presence:mark', 0, 'u.id')) as $userid) {
                $completion->update_state($cm, COMPLETION_UNKNOWN, (int)$userid);
            }
        }
        if (!$wasclosed) {
            \mod_presence\event\session_closed::create(['objectid' => $session->id, 'context' => $context])->trigger();
        }
    }
}
```

`mod/presence/classes/task/score_session.php`:

```php
namespace mod_presence\task;

/**
 * Scores one session. Queued for the end of the grace period when a session ends, or
 * immediately when a teacher asks for a rescore.
 */
class score_session extends \core\task\adhoc_task {
    public function execute() {
        \mod_presence\local\scorer::score_session((int)$this->get_custom_data()->sessionid);
    }
}
```

`mod/presence/classes/event/session_closed.php`:

```php
namespace mod_presence\event;

/**
 * A session's scores became final.
 */
class session_closed extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'presence_session';
    }

    public static function get_name() {
        return get_string('eventsessionclosed', 'mod_presence');
    }

    public function get_description() {
        return "Presence session with id '{$this->objectid}' was scored and closed.";
    }

    public function get_url() {
        return new \moodle_url('/mod/presence/report.php', ['id' => $this->contextinstanceid]);
    }

    public static function get_objectid_mapping() {
        return ['db' => 'presence_session', 'restore' => 'presence_session'];
    }
}
```

Add these strings:

```php
$string['eventsessionclosed'] = 'Session closed';
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/scorer_test.php`
Expected: PASS (5 tests).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): pluggable checks and session scoring"
```

---

### Task 7: Session lifecycle, nonces and auto-close

**Files:**
- Create: `mod/presence/classes/local/session_manager.php`,
  `mod/presence/classes/event/session_started.php`,
  `mod/presence/classes/task/close_sessions.php`, `mod/presence/db/tasks.php`
- Modify: `mod/presence/version.php` (version `2026102301`), `mod/presence/lang/en/presence.php`
- Test: `mod/presence/tests/session_manager_test.php`

**Interfaces:**
- Consumes: the `score_session` task (Task 6).
- Produces: `\mod_presence\local\session_manager` with the constants `START_EARLY = 600`,
  `AUTO_CLOSE_AFTER = 600`, `GRACE = 600`, `ANSWER_WINDOW = 120`, and these methods:
  - `start(int $sessionid, int $userid, int $now): \stdClass` (the updated session; throws `moodle_exception`)
  - `end(int $sessionid, int $userid, int $now): void` (`$userid = 0` means the system and skips the capability check)
  - `draw_rechecks(int $from, int $to): array` (`int[]`, sorted)
  - `recheck_times(\stdClass $session): array` (`int[]`)
  - `context_for(\stdClass $session): \context_module`
  - `accepting(\stdClass $session, int $now): bool`
  - `nonce(\stdClass $session, int $deviceid, int $now): string`
  - `verify_nonce(\stdClass $session, int $deviceid, string $nonce, int $now): bool`
  - `nonce_minute(string $nonce): ?int`
- Produces: the event `\mod_presence\event\session_started` and the scheduled task
  `\mod_presence\task\close_sessions`.

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/session_manager_test.php`:

```php
namespace mod_presence;

use mod_presence\local\session_manager;

/**
 * @covers \mod_presence\local\session_manager
 * @covers \mod_presence\task\close_sessions
 */
final class session_manager_test extends \advanced_testcase {
    public function test_start_makes_the_session_live_with_secret_and_rechecks(): void {
        $this->resetAfterTest();
        $f = $this->fixture(time() + 300);
        $sink = $this->redirectEvents();

        $session = session_manager::start($f->session->id, $f->teacher->id, time());

        $this->assertSame('live', $session->status);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $session->secret);
        $times = session_manager::recheck_times($session);
        $this->assertGreaterThanOrEqual(2, count($times));
        $this->assertLessThanOrEqual(3, count($times));
        foreach ($times as $t) {
            $this->assertGreaterThanOrEqual($f->session->slotstart + 300, $t);
            $this->assertLessThanOrEqual($f->session->slotend - 300, $t);
        }
        $started = array_filter($sink->get_events(), fn($e) => $e instanceof event\session_started);
        $this->assertCount(1, $started);
    }

    public function test_start_is_refused_outside_the_window_twice_or_without_capability(): void {
        $this->resetAfterTest();
        $f = $this->fixture(time() + 3600);
        try {
            session_manager::start($f->session->id, $f->teacher->id, time());
            $this->fail('Started an hour early');
        } catch (\moodle_exception $e) {
            $this->assertSame('sessionoutsidewindow', $e->errorcode);
        }
        $now = $f->session->slotstart;
        try {
            session_manager::start($f->session->id, $f->student->id, $now);
            $this->fail('Student started a session');
        } catch (\required_capability_exception $e) {
            $this->assertStringContainsString('managesessions', $e->getMessage());
        }
        session_manager::start($f->session->id, $f->teacher->id, $now);
        $this->expectExceptionObject(new \moodle_exception('sessionnotscheduled', 'mod_presence'));
        session_manager::start($f->session->id, $f->teacher->id, $now);
    }

    public function test_short_slot_gets_no_rechecks(): void {
        $this->assertSame([], session_manager::draw_rechecks(1000, 1500));
    }

    public function test_end_queues_scoring_after_the_grace_period(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture(time());
        session_manager::start($f->session->id, $f->teacher->id, time());
        $now = time() + 1200;

        session_manager::end($f->session->id, $f->teacher->id, $now);

        $session = $DB->get_record('presence_session', ['id' => $f->session->id]);
        $this->assertSame('scoring', $session->status);
        $this->assertEquals($now, $session->endedat);
        $tasks = \core\task\manager::get_adhoc_tasks('\\mod_presence\\task\\score_session');
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assertEquals($now + session_manager::GRACE, $task->get_next_run_time());
        $this->assertEquals($f->session->id, $task->get_custom_data()->sessionid);
    }

    public function test_nonce_round_trip_and_rejections(): void {
        $this->resetAfterTest();
        $f = $this->fixture(time());
        $now = time();
        $session = session_manager::start($f->session->id, $f->teacher->id, $now);

        $nonce = session_manager::nonce($session, 7, $now);
        $this->assertTrue(session_manager::verify_nonce($session, 7, $nonce, $now + 30));
        $this->assertSame(intdiv($now, 60), session_manager::nonce_minute($nonce));
        $this->assertFalse(session_manager::verify_nonce($session, 8, $nonce, $now));        // Other device.
        $this->assertFalse(session_manager::verify_nonce($session, 7, $nonce . 'x', $now));  // Tampered.
        $this->assertFalse(session_manager::verify_nonce($session, 7, 'garbage', $now));
        $future = session_manager::nonce($session, 7, $now + 600);
        $this->assertFalse(session_manager::verify_nonce($session, 7, $future, $now));      // From the future.
        $session->endedat = $now + 120;
        $late = session_manager::nonce($session, 7, $now + 300);
        $this->assertFalse(session_manager::verify_nonce($session, 7, $late, $now + 400));  // After the end.
    }

    public function test_accepting(): void {
        $now = 100000;
        $this->assertTrue(session_manager::accepting((object)['status' => 'live', 'endedat' => 0], $now));
        $this->assertTrue(session_manager::accepting((object)['status' => 'scoring', 'endedat' => $now - 599], $now));
        $this->assertFalse(session_manager::accepting((object)['status' => 'scoring', 'endedat' => $now - 601], $now));
        $this->assertFalse(session_manager::accepting((object)['status' => 'scheduled', 'endedat' => 0], $now));
        $this->assertFalse(session_manager::accepting((object)['status' => 'closed', 'endedat' => $now], $now));
    }

    public function test_close_sessions_task_ends_overdue_live_sessions(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture(time() - 7200);
        $DB->update_record('presence_session', (object)['id' => $f->session->id, 'status' => 'live',
            'startedat' => time() - 7200, 'secret' => str_repeat('ab', 32)]);

        (new task\close_sessions())->execute();

        $this->assertSame('scoring', $DB->get_field('presence_session', 'status', ['id' => $f->session->id]));
    }

    private function fixture(int $slotstart): \stdClass {
        $dg = $this->getDataGenerator();
        $f = new \stdClass();
        $f->course = $dg->create_course();
        $f->presence = $dg->create_module('presence', ['course' => $f->course->id]);
        $f->teacher = $dg->create_and_enrol($f->course, 'editingteacher');
        $f->student = $dg->create_and_enrol($f->course, 'student');
        $f->session = $dg->get_plugin_generator('mod_presence')->create_session([
            'presenceid' => $f->presence->id, 'slotstart' => $slotstart, 'slotend' => $slotstart + 3000,
            'teacherid' => $f->teacher->id,
        ]);
        return $f;
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/session_manager_test.php`
Expected: FAIL with `Class "mod_presence\local\session_manager" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/local/session_manager.php`:

```php
namespace mod_presence\local;

/**
 * Session lifecycle (scheduled → live → scoring → matching/closed), nonces and re-check times.
 */
final class session_manager {
    /** Seconds before the slot a teacher may start it. */
    public const START_EARLY = 600;
    /** Seconds after the slot a live session is closed automatically. */
    public const AUTO_CLOSE_AFTER = 600;
    /** Seconds after the end that queued bundles signed before the end are still accepted. */
    public const GRACE = 600;
    /** Seconds after a re-check is due that it can still be answered. */
    public const ANSWER_WINDOW = 120;
    /** Re-checks stay this far from the slot edges. */
    private const RECHECK_MARGIN = 300;

    /**
     * Starts a scheduled session.
     *
     * @param int $sessionid
     * @param int $userid teacher starting it; needs mod/presence:managesessions
     * @param int $now
     * @return \stdClass the live session record
     */
    public static function start(int $sessionid, int $userid, int $now): \stdClass {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
        $context = self::context_for($session);
        require_capability('mod/presence:managesessions', $context, $userid);
        if ($session->status !== 'scheduled') {
            throw new \moodle_exception('sessionnotscheduled', 'mod_presence');
        }
        if ($now < $session->slotstart - self::START_EARLY || $now > $session->slotend) {
            throw new \moodle_exception('sessionoutsidewindow', 'mod_presence');
        }
        $session->status = 'live';
        $session->secret = bin2hex(random_bytes(32));
        $session->rechecks = implode(',', self::draw_rechecks(max($now, (int)$session->slotstart), (int)$session->slotend));
        $session->startedat = $now;
        $DB->update_record('presence_session', $session);
        \mod_presence\event\session_started::create(
            ['objectid' => $session->id, 'context' => $context, 'userid' => $userid])->trigger();
        return $session;
    }

    /**
     * Ends a live session and queues scoring for the end of the grace period.
     *
     * @param int $sessionid
     * @param int $userid teacher ending it, or 0 when the system closes it
     * @param int $now
     */
    public static function end(int $sessionid, int $userid, int $now): void {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
        if ($userid) {
            require_capability('mod/presence:managesessions', self::context_for($session), $userid);
        }
        if ($session->status !== 'live') {
            throw new \moodle_exception('sessionnotlive', 'mod_presence');
        }
        $DB->update_record('presence_session', (object)['id' => $session->id, 'status' => 'scoring', 'endedat' => $now]);
        $task = new \mod_presence\task\score_session();
        $task->set_custom_data(['sessionid' => (int)$session->id]);
        $task->set_next_run_time($now + self::GRACE);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Two or three random times inside [from + margin, to - margin], or none if the window is too short.
     *
     * @return int[] sorted timestamps
     */
    public static function draw_rechecks(int $from, int $to): array {
        $low = $from + self::RECHECK_MARGIN;
        $high = $to - self::RECHECK_MARGIN;
        if ($high - $low < 60) {
            return [];
        }
        $times = [];
        for ($i = random_int(2, 3); $i > 0; $i--) {
            $times[] = random_int($low, $high);
        }
        sort($times);
        return $times;
    }

    /** @return int[] the session's re-check timestamps */
    public static function recheck_times(\stdClass $session): array {
        return array_map('intval', array_filter(explode(',', (string)$session->rechecks)));
    }

    /** Module context of the activity a session belongs to. */
    public static function context_for(\stdClass $session): \context_module {
        $cm = get_coursemodule_from_instance('presence', $session->presenceid, 0, false, MUST_EXIST);
        return \context_module::instance($cm->id);
    }

    /** Whether the session takes evidence right now: live, or within the grace period after the end. */
    public static function accepting(\stdClass $session, int $now): bool {
        return $session->status === 'live'
            || ($session->status === 'scoring' && $now <= $session->endedat + self::GRACE);
    }

    /**
     * Nonce the app must put in its next bundle: "<minute>.<hmac>", bound to session, device and minute.
     */
    public static function nonce(\stdClass $session, int $deviceid, int $now): string {
        return self::nonce_for_minute($session, $deviceid, intdiv($now, 60));
    }

    /**
     * Whether a nonce was issued by this session for this device, between its start and its end (or now).
     */
    public static function verify_nonce(\stdClass $session, int $deviceid, string $nonce, int $now): bool {
        $minute = self::nonce_minute($nonce);
        if ($minute === null || empty($session->secret)) {
            return false;
        }
        $latest = $session->endedat ?: $now;
        $at = $minute * 60;
        if ($at < $session->startedat - 60 || $at > $latest) {
            return false;
        }
        return hash_equals(self::nonce_for_minute($session, $deviceid, $minute), $nonce);
    }

    /** The minute a nonce was issued in, or null if it isn't shaped like a nonce. */
    public static function nonce_minute(string $nonce): ?int {
        $parts = explode('.', $nonce, 2);
        return (count($parts) === 2 && ctype_digit($parts[0])) ? (int)$parts[0] : null;
    }

    private static function nonce_for_minute(\stdClass $session, int $deviceid, int $minute): string {
        return $minute . '.' . hash_hmac('sha256', "$deviceid|$minute", hex2bin($session->secret));
    }
}
```

`mod/presence/classes/event/session_started.php`:

```php
namespace mod_presence\event;

/**
 * A teacher started a session.
 */
class session_started extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'presence_session';
    }

    public static function get_name() {
        return get_string('eventsessionstarted', 'mod_presence');
    }

    public function get_description() {
        return "The user with id '{$this->userid}' started the presence session with id '{$this->objectid}'.";
    }

    public function get_url() {
        return new \moodle_url('/mod/presence/view.php', ['id' => $this->contextinstanceid]);
    }

    public static function get_objectid_mapping() {
        return ['db' => 'presence_session', 'restore' => 'presence_session'];
    }
}
```

`mod/presence/classes/task/close_sessions.php`:

```php
namespace mod_presence\task;

use mod_presence\local\session_manager;

/**
 * Ends live sessions that a teacher forgot to end.
 */
class close_sessions extends \core\task\scheduled_task {
    public function get_name() {
        return get_string('taskclosesessions', 'mod_presence');
    }

    public function execute() {
        global $DB;
        $now = time();
        $ids = $DB->get_fieldset_select('presence_session', 'id', "status = 'live' AND slotend < ?",
            [$now - session_manager::AUTO_CLOSE_AFTER]);
        foreach ($ids as $id) {
            session_manager::end((int)$id, 0, $now);
        }
    }
}
```

`mod/presence/db/tasks.php`:

```php
defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => 'mod_presence\task\close_sessions',
        'blocking' => 0,
        'minute' => '*/5',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
];
```

In `mod/presence/version.php`, set `$plugin->version = 2026102301;`.

Add these strings:

```php
$string['eventsessionstarted'] = 'Session started';
$string['sessionnotlive'] = 'This session is not live.';
$string['sessionnotscheduled'] = 'This session has already been started or closed.';
$string['sessionoutsidewindow'] = 'A session can be started from 10 minutes before its slot until the slot ends.';
$string['taskclosesessions'] = 'Close overdue Presence sessions';
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/session_manager_test.php`
Expected: PASS (7 tests).

Run: `dev/test`
Expected: PASS (all).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): session lifecycle, nonces and auto-close"
```

---

### Task 8: Device binding, flags and notifications

**Files:**
- Create: `mod/presence/classes/local/devices.php`, `mod/presence/classes/local/flags.php`,
  `mod/presence/classes/event/device_registered.php`, `device_approved.php`, `flag_raised.php`,
  `mod/presence/db/messages.php`
- Modify: `mod/presence/version.php` (version `2026102302`), `mod/presence/lang/en/presence.php`
- Test: `mod/presence/tests/devices_test.php`, `mod/presence/tests/flags_test.php`

**Interfaces:**
- Consumes: `signature::is_p256_key()`, `session_manager::context_for()`.
- Produces: `\mod_presence\local\devices` with these methods:
  - `register(int $userid, string $platform, string $model, string $pubkeybio, string $pubkeybg, int $now): \stdClass`
  - `approve(int $deviceid, int $adminid, int $now): void`
  - `reject(int $deviceid, int $adminid, int $now): void`
  - `active_for_user(int $userid): ?\stdClass`
- Produces: `\mod_presence\local\flags::raise(int $userid, int $sessionid, string $kind, string $detail, int $now): int`.
- Produces: the message providers `flag_raised` and `device_pending`.

**Rules:**
- A user's first device is active straight away.
- Any later device is `pending` and notifies the site admins. The old device keeps working
  until an admin approves the new one, and approval revokes the old one.
- Keys already bound to another user are refused.
- Re-registering the same keys returns the existing device.

- [ ] **Step 1: Write the failing tests**

`mod/presence/tests/devices_test.php`:

```php
namespace mod_presence;

use mod_presence\local\devices;

/**
 * @covers \mod_presence\local\devices
 */
final class devices_test extends \advanced_testcase {
    public function test_first_device_is_active_and_a_second_waits_for_an_admin(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $sink = $this->redirectMessages();

        $first = devices::register($user->id, 'android', 'Pixel 8', ...$this->keys());
        $this->assertSame('active', $first->status);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first->blekey);
        $this->assertSame(0, $sink->count());

        $second = devices::register($user->id, 'ios', 'iPhone 15', ...$this->keys());
        $this->assertSame('pending', $second->status);
        $messages = $sink->get_messages();
        $this->assertNotEmpty($messages);
        $this->assertSame('device_pending', $messages[0]->eventtype);
        $this->assertEquals($first->id, devices::active_for_user($user->id)->id);
    }

    public function test_same_keys_return_the_same_device_and_cannot_move_to_another_user(): void {
        $this->resetAfterTest();
        $alice = $this->getDataGenerator()->create_user();
        $bob = $this->getDataGenerator()->create_user();
        $keys = $this->keys();

        $device = devices::register($alice->id, 'android', 'Pixel 8', ...$keys);
        $this->assertEquals($device->id, devices::register($alice->id, 'android', 'Pixel 8', ...$keys)->id);

        $this->expectExceptionObject(new \moodle_exception('devicealreadybound', 'mod_presence'));
        devices::register($bob->id, 'android', 'Pixel 8', ...$keys);
    }

    public function test_bad_keys_and_platform_are_refused(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        [$bio, $bg] = array_slice($this->keys(), 0, 2);
        try {
            devices::register($user->id, 'android', 'Pixel 8', 'bm90IGEga2V5', $bg, time());
            $this->fail('Accepted a bad key');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidkey', $e->errorcode);
        }
        $this->expectException(\invalid_parameter_exception::class);
        devices::register($user->id, 'symbian', 'N95', $bio, $bg, time());
    }

    public function test_approve_revokes_the_old_device_and_reject_revokes_the_new_one(): void {
        global $DB;
        $this->resetAfterTest();
        $admin = get_admin();
        $user = $this->getDataGenerator()->create_user();
        $old = devices::register($user->id, 'android', 'Pixel 7', ...$this->keys());
        $new = devices::register($user->id, 'android', 'Pixel 8', ...$this->keys());
        $sink = $this->redirectEvents();

        devices::approve($new->id, $admin->id, time());

        $this->assertSame('active', $DB->get_field('presence_device', 'status', ['id' => $new->id]));
        $this->assertSame('revoked', $DB->get_field('presence_device', 'status', ['id' => $old->id]));
        $this->assertEquals($admin->id, $DB->get_field('presence_device', 'approvedby', ['id' => $new->id]));
        $this->assertInstanceOf(event\device_approved::class, $sink->get_events()[0]);

        $third = devices::register($user->id, 'android', 'Pixel 9', ...$this->keys());
        devices::reject($third->id, $admin->id, time());
        $this->assertSame('revoked', $DB->get_field('presence_device', 'status', ['id' => $third->id]));

        $this->expectExceptionObject(new \moodle_exception('devicenotpending', 'mod_presence'));
        devices::approve($third->id, $admin->id, time());
    }

    /** @return array{0: string, 1: string, 2: int} [pubkeybio, pubkeybg, now] */
    private function keys(): array {
        $this->getDataGenerator()->get_plugin_generator('mod_presence');
        return [\mod_presence_generator::spki(\mod_presence_generator::new_key()),
            \mod_presence_generator::spki(\mod_presence_generator::new_key()), time()];
    }
}
```

`mod/presence/tests/flags_test.php`:

```php
namespace mod_presence;

use mod_presence\local\flags;

/**
 * @covers \mod_presence\local\flags
 */
final class flags_test extends \advanced_testcase {
    public function test_raise_records_marks_and_notifies_reviewers(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $presence = $dg->create_module('presence', ['course' => $course->id]);
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $student = $dg->create_and_enrol($course, 'student');
        $gen = $dg->get_plugin_generator('mod_presence');
        $session = $gen->create_session(['presenceid' => $presence->id, 'status' => 'live']);
        $gen->create_mark(['sessionid' => $session->id, 'userid' => $student->id]);
        $messages = $this->redirectMessages();
        $events = $this->redirectEvents();

        $flagid = flags::raise($student->id, $session->id, 'overcapacity', 'Room LT-1 holds 1', time());

        $flag = $DB->get_record('presence_flag', ['id' => $flagid]);
        $this->assertSame('open', $flag->status);
        $this->assertSame('overcapacity', $flag->kind);
        $this->assertEquals(1, $DB->get_field('presence_mark', 'flagged', ['sessionid' => $session->id, 'userid' => $student->id]));
        $sent = $messages->get_messages();
        $this->assertCount(1, $sent);
        $this->assertEquals($teacher->id, $sent[0]->useridto);
        $this->assertSame('flag_raised', $sent[0]->eventtype);
        $this->assertInstanceOf(event\flag_raised::class, $events->get_events()[0]);
    }
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `dev/test mod/presence/tests/devices_test.php`
Expected: FAIL with `Class "mod_presence\local\devices" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/local/devices.php`:

```php
namespace mod_presence\local;

/**
 * One device per account and one account per device. Until attestation lands (sub-project 2),
 * a device is identified by its biometric public key.
 */
final class devices {
    /**
     * Registers a phone's keys for a user.
     *
     * @param int $userid
     * @param string $platform 'android' or 'ios'
     * @param string $model e.g. 'Pixel 8'
     * @param string $pubkeybio base64 DER P-256 key that needs a biometric to use
     * @param string $pubkeybg base64 DER P-256 key for silent re-checks
     * @param int $now
     * @return \stdClass the device record, 'active' for a first device and 'pending' otherwise
     */
    public static function register(int $userid, string $platform, string $model, string $pubkeybio,
            string $pubkeybg, int $now): \stdClass {
        global $DB;
        if (!in_array($platform, ['android', 'ios'], true)) {
            throw new \invalid_parameter_exception('platform must be android or ios');
        }
        if (!signature::is_p256_key($pubkeybio) || !signature::is_p256_key($pubkeybg)) {
            throw new \moodle_exception('invalidkey', 'mod_presence');
        }
        $hash = hash('sha256', $pubkeybio);
        if ($existing = $DB->get_record('presence_device', ['pubkeyhash' => $hash])) {
            if ((int)$existing->userid !== $userid) {
                throw new \moodle_exception('devicealreadybound', 'mod_presence');
            }
            return $existing;
        }
        $hasactive = $DB->record_exists('presence_device', ['userid' => $userid, 'status' => 'active']);
        $device = (object)[
            'userid' => $userid, 'platform' => $platform, 'model' => \core_text::substr($model, 0, 100),
            'pubkeybio' => $pubkeybio, 'pubkeybg' => $pubkeybg, 'pubkeyhash' => $hash,
            'blekey' => bin2hex(random_bytes(32)), 'atteststatus' => 'unchecked', 'route' => 'ultrasonic',
            'status' => $hasactive ? 'pending' : 'active', 'approvedby' => 0,
            'timecreated' => $now, 'timemodified' => $now,
        ];
        $device->id = $DB->insert_record('presence_device', $device);
        \mod_presence\event\device_registered::create(['objectid' => $device->id,
            'context' => \context_system::instance(), 'relateduserid' => $userid])->trigger();
        if ($hasactive) {
            self::notify_admins($device);
        }
        return $device;
    }

    /** Approves a pending device and revokes the user's other devices. */
    public static function approve(int $deviceid, int $adminid, int $now): void {
        global $DB;
        $device = self::pending($deviceid);
        $transaction = $DB->start_delegated_transaction();
        $DB->set_field_select('presence_device', 'status', 'revoked', 'userid = ? AND id <> ?', [$device->userid, $device->id]);
        $DB->update_record('presence_device', (object)['id' => $device->id, 'status' => 'active',
            'approvedby' => $adminid, 'timemodified' => $now]);
        $transaction->allow_commit();
        \mod_presence\event\device_approved::create(['objectid' => $device->id, 'userid' => $adminid,
            'context' => \context_system::instance(), 'relateduserid' => $device->userid])->trigger();
    }

    /** Rejects a pending device. */
    public static function reject(int $deviceid, int $adminid, int $now): void {
        global $DB;
        $device = self::pending($deviceid);
        $DB->update_record('presence_device', (object)['id' => $device->id, 'status' => 'revoked',
            'approvedby' => $adminid, 'timemodified' => $now]);
    }

    /** The user's active device, if any. */
    public static function active_for_user(int $userid): ?\stdClass {
        global $DB;
        return $DB->get_record('presence_device', ['userid' => $userid, 'status' => 'active']) ?: null;
    }

    private static function pending(int $deviceid): \stdClass {
        global $DB;
        $device = $DB->get_record('presence_device', ['id' => $deviceid], '*', MUST_EXIST);
        if ($device->status !== 'pending') {
            throw new \moodle_exception('devicenotpending', 'mod_presence');
        }
        return $device;
    }

    private static function notify_admins(\stdClass $device): void {
        $user = \core_user::get_user($device->userid);
        $url = new \moodle_url('/mod/presence/devices.php');
        foreach (get_admins() as $admin) {
            $message = new \core\message\message();
            $message->component = 'mod_presence';
            $message->name = 'device_pending';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $admin;
            $message->subject = get_string('devicependingsubject', 'mod_presence', fullname($user));
            $message->fullmessage = get_string('devicependingbody', 'mod_presence',
                (object)['user' => fullname($user), 'model' => $device->model, 'url' => $url->out(false)]);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $url;
            $message->contexturlname = get_string('devicespending', 'mod_presence');
            message_send($message);
        }
    }
}
```

`mod/presence/classes/local/flags.php`:

```php
namespace mod_presence\local;

/**
 * Suspicious marks for teachers to review.
 */
final class flags {
    /**
     * Records a flag, marks the student's mark as flagged and notifies the course's reviewers.
     *
     * @param int $userid student the flag is about
     * @param int $sessionid
     * @param string $kind short code, e.g. 'overcapacity'
     * @param string $detail human-readable explanation
     * @param int $now
     * @return int flag id
     */
    public static function raise(int $userid, int $sessionid, string $kind, string $detail, int $now): int {
        global $DB;
        $session = $DB->get_record('presence_session', ['id' => $sessionid], '*', MUST_EXIST);
        $context = session_manager::context_for($session);
        $id = $DB->insert_record('presence_flag', (object)['userid' => $userid, 'sessionid' => $sessionid,
            'kind' => $kind, 'detail' => $detail, 'status' => 'open', 'untiltime' => 0, 'timecreated' => $now]);
        $DB->set_field('presence_mark', 'flagged', 1, ['sessionid' => $sessionid, 'userid' => $userid]);
        \mod_presence\event\flag_raised::create(['objectid' => $id, 'context' => $context,
            'relateduserid' => $userid])->trigger();

        $student = \core_user::get_user($userid);
        $url = new \moodle_url('/mod/presence/report.php', ['id' => $context->instanceid]);
        foreach (get_users_by_capability($context, 'mod/presence:reviewflags') as $reviewer) {
            $message = new \core\message\message();
            $message->component = 'mod_presence';
            $message->name = 'flag_raised';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $reviewer;
            $message->subject = get_string('flagsubject', 'mod_presence', fullname($student));
            $message->fullmessage = get_string('flagbody', 'mod_presence',
                (object)['user' => fullname($student), 'kind' => $kind, 'detail' => $detail, 'url' => $url->out(false)]);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = $message->subject;
            $message->notification = 1;
            $message->contexturl = $url;
            $message->contexturlname = get_string('report', 'mod_presence');
            $message->courseid = $context->get_course_context()->instanceid;
            message_send($message);
        }
        return $id;
    }
}
```

`mod/presence/classes/event/device_registered.php`:

```php
namespace mod_presence\event;

/**
 * A user registered a phone.
 */
class device_registered extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'presence_device';
    }

    public static function get_name() {
        return get_string('eventdeviceregistered', 'mod_presence');
    }

    public function get_description() {
        return "The user with id '{$this->relateduserid}' registered the presence device with id '{$this->objectid}'.";
    }

    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }
}
```

`mod/presence/classes/event/device_approved.php`:

```php
namespace mod_presence\event;

/**
 * An admin approved a device change.
 */
class device_approved extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'presence_device';
    }

    public static function get_name() {
        return get_string('eventdeviceapproved', 'mod_presence');
    }

    public function get_description() {
        return "The user with id '{$this->userid}' approved the presence device with id '{$this->objectid}' "
            . "for the user with id '{$this->relateduserid}'.";
    }

    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }
}
```

`mod/presence/classes/event/flag_raised.php`:

```php
namespace mod_presence\event;

/**
 * A mark was flagged for review.
 */
class flag_raised extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'presence_flag';
    }

    public static function get_name() {
        return get_string('eventflagraised', 'mod_presence');
    }

    public function get_description() {
        return "Flag with id '{$this->objectid}' was raised about the user with id '{$this->relateduserid}'.";
    }

    public function get_url() {
        return new \moodle_url('/mod/presence/report.php', ['id' => $this->contextinstanceid]);
    }

    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }
}
```

`mod/presence/db/messages.php`:

```php
defined('MOODLE_INTERNAL') || die();

$messageproviders = [
    'flag_raised' => ['capability' => 'mod/presence:reviewflags'],
    'device_pending' => ['capability' => 'mod/presence:approvedevices'],
];
```

In `mod/presence/version.php`, set `$plugin->version = 2026102302;`.

Add these strings:

```php
$string['devicealreadybound'] = 'This phone is already bound to another account.';
$string['devicenotpending'] = 'This device is not waiting for approval.';
$string['devicependingbody'] = '{$a->user} registered a new phone ({$a->model}). Approve or reject it at {$a->url}';
$string['devicependingsubject'] = 'New phone waiting for approval: {$a}';
$string['devicespending'] = 'Devices waiting for approval';
$string['eventdeviceapproved'] = 'Device approved';
$string['eventdeviceregistered'] = 'Device registered';
$string['eventflagraised'] = 'Flag raised';
$string['flagbody'] = '{$a->user} was flagged ({$a->kind}): {$a->detail}. Review it at {$a->url}';
$string['flagsubject'] = 'Attendance flag: {$a}';
$string['invalidkey'] = 'Device keys must be P-256 public keys in base64 DER.';
$string['messageprovider:device_pending'] = 'Phones waiting for approval';
$string['messageprovider:flag_raised'] = 'Attendance flags';
$string['report'] = 'Report';
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/devices_test.php`
Expected: PASS (4 tests).

Run: `dev/test mod/presence/tests/flags_test.php`
Expected: PASS (1 test).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): device binding with admin approval, and flags"
```

---

### Task 9: Evidence intake

**Files:**
- Create: `mod/presence/classes/local/evidence.php`, `mod/presence/classes/event/mark_submitted.php`
- Modify: `mod/presence/lang/en/presence.php`
- Test: `mod/presence/tests/evidence_test.php`

**Interfaces:**
- Consumes: `session_manager` (`accepting`, `verify_nonce`, `nonce_minute`,
  `recheck_times`, `context_for`, `ANSWER_WINDOW`), `scorer::evaluate_evidence()`,
  `flags::raise()`.
- Produces: `\mod_presence\local\evidence::submit(int $userid, string $payload, string $signature, int $now): array`
  returns `['status' => 'accepted'|'already_marked', 'verdicts' => array<string,string>]`.
  It throws `moodle_exception` with one of these codes: `invalidpayload`, `devicenotactive`,
  `sessionnotaccepting`, `badnonce`, `badcheck`, `checkexpired`. It throws
  `required_capability_exception` when the user can't mark.

**Payload v1 (sub-project 1 fields):**
`{"v":1,"kind":"mark"|"recheck","session":int,"device":int,"nonce":string,"check":int (re-checks only),"client_time":int, ...}`.
Fields that belong to later sub-projects are stored raw and ignored for now.

**Rules:**
- The signature covers the exact payload string.
- A bad signature is stored as a `fail` verdict, not refused. Scoring still sees it.
- A mark creates its mark row, its own check point (due at the nonce's minute) and one
  check point per drawn re-check time.
- A re-check is accepted only once, and only if its nonce minute falls within
  `[dueat - 60, dueat + ANSWER_WINDOW]`. That lets the app queue the bundle offline and
  upload it later in the grace period.
- When the room's capacity is set and the marks exceed it, the new mark is flagged
  `overcapacity`.

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/evidence_test.php`:

```php
namespace mod_presence;

use mod_presence\local\evidence;
use mod_presence\local\session_manager;

/**
 * @covers \mod_presence\local\evidence
 */
final class evidence_test extends \advanced_testcase {
    public function test_mark_creates_mark_check_points_and_verdicts(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $events = $this->redirectEvents();

        $result = evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device));

        $this->assertSame(['status' => 'accepted', 'verdicts' => ['signature' => 'pass']], $result);
        $this->assertSame(1, $DB->count_records('presence_mark', ['sessionid' => $f->session->id]));
        $expected = 1 + count(session_manager::recheck_times($f->session));
        $this->assertSame($expected, $DB->count_records('presence_check', ['sessionid' => $f->session->id]));
        $markcheck = $DB->get_record('presence_check', ['sessionid' => $f->session->id, 'kind' => 'mark']);
        $this->assertNotEmpty($markcheck->evidenceid);
        $this->assertInstanceOf(event\mark_submitted::class, $events->get_events()[0]);
    }

    public function test_second_mark_in_the_same_slot_is_already_marked_even_in_another_section(): void {
        $this->resetAfterTest();
        $f = $this->fixture();
        $group = $this->getDataGenerator()->create_group(['courseid' => $f->course->id]);
        $other = $f->gen->create_session(['presenceid' => $f->presence->id, 'groupid' => $group->id,
            'slotstart' => $f->session->slotstart, 'teacherid' => $f->teacher->id]);
        $other = session_manager::start($other->id, $f->teacher->id, time());

        evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device));
        $result = evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device, ['session' => (int)$other->id], null, $other));

        $this->assertSame('already_marked', $result['status']);
    }

    public function test_wrong_key_is_stored_as_a_failed_verdict(): void {
        $this->resetAfterTest();
        $f = $this->fixture();
        $result = evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device, [], $f->device->privbg));
        $this->assertSame(['signature' => 'fail'], $result['verdicts']);
    }

    public function test_refusals(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $cases = [
            'invalidpayload' => fn() => evidence::submit($f->student->id, '{"v":2}', 'x', time()),
            'devicenotactive' => fn() => evidence::submit($f->other->id, ...$this->bundle($f, $f->other, $f->device)),
            'badnonce' => fn() => evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device, ['nonce' => '1.abc'])),
        ];
        foreach ($cases as $code => $call) {
            try {
                $call();
                $this->fail("Expected $code");
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        }
        $DB->set_field('presence_session', 'status', 'scheduled', ['id' => $f->session->id]);
        $this->expectExceptionObject(new \moodle_exception('sessionnotaccepting', 'mod_presence'));
        evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device));
    }

    public function test_pending_device_and_users_without_mark_capability_are_refused(): void {
        $this->resetAfterTest();
        $f = $this->fixture();
        $pending = $f->gen->create_device($f->other->id, ['status' => 'pending']);
        try {
            evidence::submit($f->other->id, ...$this->bundle($f, $f->other, $pending));
            $this->fail('Pending device accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('devicenotactive', $e->errorcode);
        }
        $teacherdevice = $f->gen->create_device($f->teacher->id);
        $this->expectException(\required_capability_exception::class);
        evidence::submit($f->teacher->id, ...$this->bundle($f, $f->teacher, $teacherdevice));
    }

    public function test_recheck_once_inside_its_window(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        $now = time();
        evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device));
        [$due, $late] = array_values($DB->get_records('presence_check',
            ['sessionid' => $f->session->id, 'kind' => 'recheck'], 'dueat', '*', 0, 2));
        $DB->set_field('presence_check', 'dueat', $now - 30, ['id' => $due->id]);
        $DB->set_field('presence_check', 'dueat', $now - 600, ['id' => $late->id]);
        $recheck = fn(int $checkid) => $this->bundle($f, $f->student, $f->device,
            ['kind' => 'recheck', 'check' => $checkid], $f->device->privbg);

        $this->assertSame('accepted', evidence::submit($f->student->id, ...$recheck($due->id))['status']);
        foreach (['badcheck' => $due->id, 'checkexpired' => $late->id] as $code => $checkid) {
            try {
                evidence::submit($f->student->id, ...$recheck($checkid));
                $this->fail("Expected $code");
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode);
            }
        }
    }

    public function test_bundle_signed_before_the_end_is_accepted_during_grace(): void {
        $this->resetAfterTest();
        $f = $this->fixture();
        $now = time();
        [$payload, $signature] = $this->bundle($f, $f->student, $f->device);
        session_manager::end($f->session->id, $f->teacher->id, $now);

        $result = evidence::submit($f->student->id, $payload, $signature, $now + 300);

        $this->assertSame('accepted', $result['status']);
    }

    public function test_marks_over_room_capacity_are_flagged(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture(1);
        $otherdevice = $f->gen->create_device($f->other->id);
        $this->redirectMessages();

        evidence::submit($f->student->id, ...$this->bundle($f, $f->student, $f->device));
        evidence::submit($f->other->id, ...$this->bundle($f, $f->other, $otherdevice));

        $this->assertTrue($DB->record_exists('presence_flag', ['userid' => $f->other->id, 'kind' => 'overcapacity']));
        $this->assertFalse($DB->record_exists('presence_flag', ['userid' => $f->student->id]));
    }

    /** Course with a teacher, two students (student has a device) and a live session. */
    private function fixture(?int $capacity = null): \stdClass {
        $dg = $this->getDataGenerator();
        $f = new \stdClass();
        $f->course = $dg->create_course();
        $f->gen = $dg->get_plugin_generator('mod_presence');
        $f->presence = $dg->create_module('presence', ['course' => $f->course->id]);
        $f->teacher = $dg->create_and_enrol($f->course, 'editingteacher');
        $f->student = $dg->create_and_enrol($f->course, 'student');
        $f->other = $dg->create_and_enrol($f->course, 'student');
        $room = $f->gen->create_room(['capacity' => $capacity]);
        $session = $f->gen->create_session(['presenceid' => $f->presence->id, 'roomid' => $room->id,
            'slotstart' => time(), 'teacherid' => $f->teacher->id]);
        $f->session = session_manager::start($session->id, $f->teacher->id, time());
        $f->device = $f->gen->create_device($f->student->id);
        return $f;
    }

    /** @return array{0: string, 1: string, 2: int} [payload, signature, now] */
    private function bundle(\stdClass $f, \stdClass $user, \stdClass $device, array $override = [],
            ?\OpenSSLAsymmetricKey $key = null, ?\stdClass $session = null): array {
        $session = $session ?? $f->session;
        $now = time();
        $payload = json_encode(array_merge(['v' => 1, 'kind' => 'mark', 'session' => (int)$session->id,
            'device' => (int)$device->id, 'nonce' => session_manager::nonce($session, (int)$device->id, $now),
            'client_time' => $now], $override));
        return [$payload, \mod_presence_generator::sign($key ?? $device->privbio, $payload), $now];
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/evidence_test.php`
Expected: FAIL with `Class "mod_presence\local\evidence" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/local/evidence.php`:

```php
namespace mod_presence\local;

/**
 * Accepts signed evidence bundles from the app: the first mark of a lecture, and re-checks.
 * Every check is evaluated on receipt so the app can show provisional verdicts. The final
 * score comes from scorer::score_session() after the session ends.
 */
final class evidence {
    /**
     * @param int $userid the web-service user
     * @param string $payload exact JSON string the app signed
     * @param string $signature base64 DER signature of $payload
     * @param int $now
     * @return array{status: string, verdicts: array<string, string>}
     */
    public static function submit(int $userid, string $payload, string $signature, int $now): array {
        global $DB;
        $data = json_decode($payload, true);
        if (!is_array($data) || ($data['v'] ?? null) !== 1 || !in_array($data['kind'] ?? null, ['mark', 'recheck'], true)
                || !is_int($data['session'] ?? null) || !is_int($data['device'] ?? null) || !is_string($data['nonce'] ?? null)) {
            throw new \moodle_exception('invalidpayload', 'mod_presence');
        }
        $device = $DB->get_record('presence_device', ['id' => $data['device']]);
        if (!$device || (int)$device->userid !== $userid || $device->status !== 'active') {
            throw new \moodle_exception('devicenotactive', 'mod_presence');
        }
        $session = $DB->get_record('presence_session', ['id' => $data['session']]);
        if (!$session || !session_manager::accepting($session, $now)) {
            throw new \moodle_exception('sessionnotaccepting', 'mod_presence');
        }
        if (!session_manager::verify_nonce($session, (int)$device->id, $data['nonce'], $now)) {
            throw new \moodle_exception('badnonce', 'mod_presence');
        }
        $signedat = session_manager::nonce_minute($data['nonce']) * 60;
        $ismark = $data['kind'] === 'mark';

        if ($ismark) {
            $context = session_manager::context_for($session);
            require_capability('mod/presence:mark', $context, $userid);
            $courseid = (int)$DB->get_field('presence', 'course', ['id' => $session->presenceid], MUST_EXIST);
            $markkey = ['userid' => $userid, 'courseid' => $courseid, 'slotstart' => $session->slotstart];
            if ($DB->record_exists('presence_mark', $markkey)) {
                return ['status' => 'already_marked', 'verdicts' => []];
            }
        } else {
            $check = self::open_recheck($session, $userid, $data, $signedat);
        }

        $transaction = $DB->start_delegated_transaction();
        if ($ismark) {
            $markid = $DB->insert_record('presence_mark', (object)($markkey + ['sessionid' => $session->id,
                'deviceid' => $device->id, 'provisionalat' => $now, 'score' => null, 'present' => null, 'flagged' => 0]));
            $checkid = self::add_checkpoint($session, $userid, 'mark', $signedat);
            foreach (session_manager::recheck_times($session) as $due) {
                self::add_checkpoint($session, $userid, 'recheck', $due);
            }
        } else {
            $checkid = (int)$check->id;
        }
        $evidence = (object)['sessionid' => $session->id, 'deviceid' => $device->id, 'checkid' => $checkid,
            'payload' => $payload, 'signature' => $signature, 'sigkind' => $ismark ? 'bio' : 'bg',
            'receivedat' => $now, 'verdicts' => ''];
        $evidence->id = $DB->insert_record('presence_evidence', $evidence);
        $verdicts = scorer::evaluate_evidence($evidence, $device, $session);
        $DB->set_field('presence_evidence', 'verdicts', json_encode($verdicts), ['id' => $evidence->id]);
        $DB->update_record('presence_check', (object)['id' => $checkid, 'receivedat' => $now, 'evidenceid' => $evidence->id]);
        $transaction->allow_commit();

        if ($ismark) {
            \mod_presence\event\mark_submitted::create(['objectid' => $markid, 'context' => $context,
                'relateduserid' => $userid])->trigger();
            self::check_capacity($session, $userid, $now);
        }
        return ['status' => 'accepted', 'verdicts' => $verdicts];
    }

    /** The unanswered re-check this bundle answers, if it was signed inside the check's window. */
    private static function open_recheck(\stdClass $session, int $userid, array $data, int $signedat): \stdClass {
        global $DB;
        $check = is_int($data['check'] ?? null) ? $DB->get_record('presence_check',
            ['id' => $data['check'], 'sessionid' => $session->id, 'userid' => $userid, 'kind' => 'recheck']) : false;
        if (!$check || $check->evidenceid) {
            throw new \moodle_exception('badcheck', 'mod_presence');
        }
        if ($signedat < $check->dueat - 60 || $signedat > $check->dueat + session_manager::ANSWER_WINDOW) {
            throw new \moodle_exception('checkexpired', 'mod_presence');
        }
        return $check;
    }

    private static function add_checkpoint(\stdClass $session, int $userid, string $kind, int $dueat): int {
        global $DB;
        return (int)$DB->insert_record('presence_check', (object)['sessionid' => $session->id, 'userid' => $userid,
            'kind' => $kind, 'dueat' => $dueat, 'receivedat' => 0, 'evidenceid' => 0, 'passed' => null]);
    }

    /** Flags a mark that takes the room over its capacity. */
    private static function check_capacity(\stdClass $session, int $userid, int $now): void {
        global $DB;
        $room = $DB->get_record('presence_room', ['id' => $session->roomid]);
        if (!$room || empty($room->capacity)) {
            return;
        }
        $count = $DB->count_records('presence_mark', ['sessionid' => $session->id]);
        if ($count > $room->capacity) {
            flags::raise($userid, (int)$session->id, 'overcapacity',
                get_string('flagovercapacity', 'mod_presence', (object)['room' => $room->name,
                    'capacity' => $room->capacity, 'count' => $count]), $now);
        }
    }
}
```

`mod/presence/classes/event/mark_submitted.php`:

```php
namespace mod_presence\event;

/**
 * A student marked attendance (provisionally).
 */
class mark_submitted extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'presence_mark';
    }

    public static function get_name() {
        return get_string('eventmarksubmitted', 'mod_presence');
    }

    public function get_description() {
        return "The user with id '{$this->relateduserid}' submitted the presence mark with id '{$this->objectid}'.";
    }

    public function get_url() {
        return new \moodle_url('/mod/presence/view.php', ['id' => $this->contextinstanceid]);
    }

    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }
}
```

Add these strings:

```php
$string['badcheck'] = 'This re-check doesn\'t exist or was already answered.';
$string['badnonce'] = 'The bundle\'s nonce is invalid or expired.';
$string['checkexpired'] = 'This re-check was not answered in time.';
$string['devicenotactive'] = 'This phone is not the active device for your account.';
$string['eventmarksubmitted'] = 'Attendance mark submitted';
$string['flagovercapacity'] = '{$a->count} marks in {$a->room}, which holds {$a->capacity}.';
$string['invalidpayload'] = 'The evidence bundle is malformed.';
$string['sessionnotaccepting'] = 'This session is not taking attendance right now.';
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/evidence_test.php`
Expected: PASS (8 tests).

Run: `dev/test`
Expected: PASS (all).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): evidence intake for marks and re-checks"
```

---

### Task 10: Web services for the app

**Files:**
- Create: `mod/presence/classes/external/register_device.php`, `get_active_sessions.php`,
  `start_session.php`, `end_session.php`, `get_pending_checks.php`, `submit_evidence.php`,
  `get_my_status.php`, `mod/presence/db/services.php`
- Modify: `mod/presence/version.php` (version `2026102303`)
- Test: `mod/presence/tests/external_test.php`

**Interfaces:**
- Consumes: `devices`, `session_manager`, `evidence`.
- Produces these functions, all in service `presence_mobile` (the app gets its token from
  `login/token.php?service=presence_mobile`):

| Function | Params | Returns |
| --- | --- | --- |
| `mod_presence_register_device` | platform, model, pubkeybio, pubkeybg | {deviceid, status, blekey} |
| `mod_presence_get_active_sessions` | none | [{sessionid, courseid, coursename, groupid, roomname, slotstart, slotend, nonce, marked}] |
| `mod_presence_start_session` | sessionid | {status} |
| `mod_presence_end_session` | sessionid | {status} |
| `mod_presence_get_pending_checks` | none | [{checkid, sessionid, dueat, expiresat, nonce}] |
| `mod_presence_submit_evidence` | payload, signature | {status, verdicts: [{check, result}]} |
| `mod_presence_get_my_status` | none | {deviceid, devicestatus, openflags, marks: [{sessionid, courseid, slotstart, score, present}]} |

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/external_test.php`:

```php
namespace mod_presence;

use core_external\external_api;
use mod_presence\external\end_session;
use mod_presence\external\get_active_sessions;
use mod_presence\external\get_my_status;
use mod_presence\external\get_pending_checks;
use mod_presence\external\register_device;
use mod_presence\external\start_session;
use mod_presence\external\submit_evidence;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * @covers \mod_presence\external\register_device
 * @covers \mod_presence\external\get_active_sessions
 * @covers \mod_presence\external\start_session
 * @covers \mod_presence\external\end_session
 * @covers \mod_presence\external\get_pending_checks
 * @covers \mod_presence\external\submit_evidence
 * @covers \mod_presence\external\get_my_status
 */
final class external_test extends \externallib_advanced_testcase {
    public function test_full_lecture_through_the_web_services(): void {
        global $DB;
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('mod_presence');
        $course = $dg->create_course(['fullname' => 'Signals']);
        $presence = $dg->create_module('presence', ['course' => $course->id]);
        $teacher = $dg->create_and_enrol($course, 'editingteacher');
        $student = $dg->create_and_enrol($course, 'student');
        $session = $gen->create_session(['presenceid' => $presence->id, 'slotstart' => time(), 'teacherid' => $teacher->id]);

        $this->setUser($teacher);
        $result = $this->call(start_session::class, ['sessionid' => $session->id]);
        $this->assertSame('live', $result['status']);

        $this->setUser($student);
        $bio = \mod_presence_generator::new_key();
        $bg = \mod_presence_generator::new_key();
        $device = $this->call(register_device::class, ['platform' => 'android', 'model' => 'Pixel 8',
            'pubkeybio' => \mod_presence_generator::spki($bio), 'pubkeybg' => \mod_presence_generator::spki($bg)]);
        $this->assertSame('active', $device['status']);

        $active = $this->call(get_active_sessions::class, []);
        $this->assertCount(1, $active);
        $this->assertSame('Signals', $active[0]['coursename']);
        $this->assertFalse($active[0]['marked']);

        $payload = json_encode(['v' => 1, 'kind' => 'mark', 'session' => (int)$session->id,
            'device' => $device['deviceid'], 'nonce' => $active[0]['nonce'], 'client_time' => time()]);
        $submitted = $this->call(submit_evidence::class, ['payload' => $payload,
            'signature' => \mod_presence_generator::sign($bio, $payload)]);
        $this->assertSame('accepted', $submitted['status']);
        $this->assertSame([['check' => 'signature', 'result' => 'pass']], $submitted['verdicts']);

        $this->assertSame([], $this->call(get_pending_checks::class, []));
        $recheck = $DB->get_records('presence_check', ['sessionid' => $session->id, 'kind' => 'recheck'], 'dueat', '*', 0, 1);
        $recheck = reset($recheck);
        $DB->set_field('presence_check', 'dueat', time() - 10, ['id' => $recheck->id]);
        $pending = $this->call(get_pending_checks::class, []);
        $this->assertCount(1, $pending);
        $this->assertEquals($recheck->id, $pending[0]['checkid']);

        $status = $this->call(get_my_status::class, []);
        $this->assertSame('active', $status['devicestatus']);
        $this->assertCount(1, $status['marks']);
        $this->assertNull($status['marks'][0]['present']);

        $this->setUser($teacher);
        $this->assertSame('scoring', $this->call(end_session::class, ['sessionid' => $session->id])['status']);
    }

    public function test_students_cannot_start_sessions(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $presence = $dg->create_module('presence', ['course' => $course->id]);
        $student = $dg->create_and_enrol($course, 'student');
        $session = $dg->get_plugin_generator('mod_presence')->create_session(['presenceid' => $presence->id]);
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        start_session::execute($session->id);
    }

    /** Calls an external function and cleans its return value like the web-service layer does. */
    private function call(string $class, array $args) {
        return external_api::clean_returnvalue($class::execute_returns(), $class::execute(...$args));
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/external_test.php`
Expected: FAIL with `Class "mod_presence\external\start_session" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/external/register_device.php`:

```php
namespace mod_presence\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_presence\local\devices;

/**
 * Binds the calling phone's keys to the current user.
 */
class register_device extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'platform' => new external_value(PARAM_ALPHA, 'android or ios'),
            'model' => new external_value(PARAM_TEXT, 'Phone model, e.g. Pixel 8'),
            'pubkeybio' => new external_value(PARAM_RAW, 'Base64 DER SubjectPublicKeyInfo of the biometric-bound P-256 key'),
            'pubkeybg' => new external_value(PARAM_RAW, 'Base64 DER SubjectPublicKeyInfo of the background P-256 key'),
        ]);
    }

    public static function execute(string $platform, string $model, string $pubkeybio, string $pubkeybg): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(),
            ['platform' => $platform, 'model' => $model, 'pubkeybio' => $pubkeybio, 'pubkeybg' => $pubkeybg]);
        self::validate_context(\context_system::instance());
        $device = devices::register((int)$USER->id, $params['platform'], $params['model'],
            $params['pubkeybio'], $params['pubkeybg'], time());
        return ['deviceid' => (int)$device->id, 'status' => $device->status, 'blekey' => $device->blekey];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'deviceid' => new external_value(PARAM_INT, 'Device id'),
            'status' => new external_value(PARAM_ALPHA, 'active, pending or revoked'),
            'blekey' => new external_value(PARAM_ALPHANUM, 'Hex secret behind the rotating BLE ids'),
        ]);
    }
}
```

`mod/presence/classes/external/get_active_sessions.php`:

```php
namespace mod_presence\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_presence\local\devices;
use mod_presence\local\session_manager;

/**
 * Live sessions in the user's courses, each with a fresh nonce for the user's device.
 */
class get_active_sessions extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    public static function execute(): array {
        global $DB, $USER;
        self::validate_context(\context_system::instance());
        $device = devices::active_for_user((int)$USER->id);
        if (!$device) {
            throw new \moodle_exception('devicenotactive', 'mod_presence');
        }
        $courseids = array_keys(enrol_get_users_courses($USER->id, true, 'id'));
        if (!$courseids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($courseids);
        $sessions = $DB->get_records_sql(
            "SELECT s.*, p.course, c.fullname AS coursename, r.name AS roomname
               FROM {presence_session} s
               JOIN {presence} p ON p.id = s.presenceid
               JOIN {course} c ON c.id = p.course
               JOIN {presence_room} r ON r.id = s.roomid
              WHERE s.status = 'live' AND p.course $in
           ORDER BY s.slotstart", $params);
        $now = time();
        $out = [];
        foreach ($sessions as $s) {
            $out[] = [
                'sessionid' => (int)$s->id,
                'courseid' => (int)$s->course,
                'coursename' => format_string($s->coursename),
                'groupid' => (int)$s->groupid,
                'roomname' => $s->roomname,
                'slotstart' => (int)$s->slotstart,
                'slotend' => (int)$s->slotend,
                'nonce' => session_manager::nonce($s, (int)$device->id, $now),
                'marked' => $DB->record_exists('presence_mark',
                    ['userid' => $USER->id, 'courseid' => $s->course, 'slotstart' => $s->slotstart]),
            ];
        }
        return $out;
    }

    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'coursename' => new external_value(PARAM_TEXT, 'Course name'),
            'groupid' => new external_value(PARAM_INT, 'Section (group) id, 0 for none'),
            'roomname' => new external_value(PARAM_TEXT, 'Room'),
            'slotstart' => new external_value(PARAM_INT, 'Slot start'),
            'slotend' => new external_value(PARAM_INT, 'Slot end'),
            'nonce' => new external_value(PARAM_RAW, 'Nonce for the next bundle'),
            'marked' => new external_value(PARAM_BOOL, 'Already marked for this slot'),
        ]));
    }
}
```

`mod/presence/classes/external/start_session.php`:

```php
namespace mod_presence\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_presence\local\session_manager;

/**
 * Teacher starts a scheduled session.
 */
class start_session extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['sessionid' => new external_value(PARAM_INT, 'Session id')]);
    }

    public static function execute(int $sessionid): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['sessionid' => $sessionid]);
        $session = $DB->get_record('presence_session', ['id' => $params['sessionid']], '*', MUST_EXIST);
        self::validate_context(session_manager::context_for($session));
        return ['status' => session_manager::start((int)$session->id, (int)$USER->id, time())->status];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['status' => new external_value(PARAM_ALPHA, 'New session status')]);
    }
}
```

`mod/presence/classes/external/end_session.php`:

```php
namespace mod_presence\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_presence\local\session_manager;

/**
 * Teacher ends a live session; scoring follows after the grace period.
 */
class end_session extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['sessionid' => new external_value(PARAM_INT, 'Session id')]);
    }

    public static function execute(int $sessionid): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['sessionid' => $sessionid]);
        $session = $DB->get_record('presence_session', ['id' => $params['sessionid']], '*', MUST_EXIST);
        self::validate_context(session_manager::context_for($session));
        session_manager::end((int)$session->id, (int)$USER->id, time());
        return ['status' => $DB->get_field('presence_session', 'status', ['id' => $session->id])];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['status' => new external_value(PARAM_ALPHA, 'New session status')]);
    }
}
```

`mod/presence/classes/external/get_pending_checks.php`:

```php
namespace mod_presence\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_presence\local\devices;
use mod_presence\local\session_manager;

/**
 * Re-checks that are due now. The app polls this every 20 seconds during a live session.
 */
class get_pending_checks extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    public static function execute(): array {
        global $DB, $USER;
        self::validate_context(\context_system::instance());
        $device = devices::active_for_user((int)$USER->id);
        if (!$device) {
            throw new \moodle_exception('devicenotactive', 'mod_presence');
        }
        $now = time();
        $rows = $DB->get_records_sql(
            "SELECT c.id, c.sessionid, c.dueat
               FROM {presence_check} c
               JOIN {presence_session} s ON s.id = c.sessionid
              WHERE c.userid = ? AND c.kind = 'recheck' AND c.evidenceid = 0
                AND s.status = 'live' AND c.dueat <= ? AND c.dueat >= ?",
            [$USER->id, $now, $now - session_manager::ANSWER_WINDOW]);
        $out = [];
        foreach ($rows as $row) {
            $session = $DB->get_record('presence_session', ['id' => $row->sessionid], '*', MUST_EXIST);
            $out[] = [
                'checkid' => (int)$row->id,
                'sessionid' => (int)$row->sessionid,
                'dueat' => (int)$row->dueat,
                'expiresat' => (int)$row->dueat + session_manager::ANSWER_WINDOW,
                'nonce' => session_manager::nonce($session, (int)$device->id, $now),
            ];
        }
        return $out;
    }

    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'checkid' => new external_value(PARAM_INT, 'Check id to put in the bundle'),
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
            'dueat' => new external_value(PARAM_INT, 'When it became due'),
            'expiresat' => new external_value(PARAM_INT, 'Last moment it can be signed'),
            'nonce' => new external_value(PARAM_RAW, 'Nonce for the bundle'),
        ]));
    }
}
```

`mod/presence/classes/external/submit_evidence.php`:

```php
namespace mod_presence\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_presence\local\evidence;

/**
 * Submits a signed evidence bundle (a mark or a re-check).
 */
class submit_evidence extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'payload' => new external_value(PARAM_RAW, 'Exact JSON string that was signed'),
            'signature' => new external_value(PARAM_RAW, 'Base64 DER ECDSA-SHA256 signature of payload'),
        ]);
    }

    public static function execute(string $payload, string $signature): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['payload' => $payload, 'signature' => $signature]);
        self::validate_context(\context_system::instance());
        $result = evidence::submit((int)$USER->id, $params['payload'], $params['signature'], time());
        $verdicts = [];
        foreach ($result['verdicts'] as $check => $outcome) {
            $verdicts[] = ['check' => $check, 'result' => $outcome];
        }
        return ['status' => $result['status'], 'verdicts' => $verdicts];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHAEXT, 'accepted or already_marked'),
            'verdicts' => new external_multiple_structure(new external_single_structure([
                'check' => new external_value(PARAM_ALPHANUMEXT, 'Check name'),
                'result' => new external_value(PARAM_ALPHA, 'pass, fail, skip or pending'),
            ])),
        ]);
    }
}
```

`mod/presence/classes/external/get_my_status.php`:

```php
namespace mod_presence\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * The student's device status, open flags and recent marks.
 */
class get_my_status extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    public static function execute(): array {
        global $DB, $USER;
        self::validate_context(\context_system::instance());
        $devices = $DB->get_records('presence_device', ['userid' => $USER->id], 'timecreated DESC', 'id, status', 0, 1);
        $device = reset($devices);
        $marks = [];
        foreach ($DB->get_records('presence_mark', ['userid' => $USER->id], 'slotstart DESC', '*', 0, 50) as $mark) {
            $marks[] = [
                'sessionid' => (int)$mark->sessionid,
                'courseid' => (int)$mark->courseid,
                'slotstart' => (int)$mark->slotstart,
                'score' => $mark->score === null ? null : (float)$mark->score,
                'present' => $mark->present === null ? null : (bool)$mark->present,
            ];
        }
        return [
            'deviceid' => $device ? (int)$device->id : 0,
            'devicestatus' => $device ? $device->status : 'none',
            'openflags' => $DB->count_records('presence_flag', ['userid' => $USER->id, 'status' => 'open']),
            'marks' => $marks,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'deviceid' => new external_value(PARAM_INT, 'Latest device id, 0 for none'),
            'devicestatus' => new external_value(PARAM_ALPHA, 'active, pending, revoked or none'),
            'openflags' => new external_value(PARAM_INT, 'Open flags about this user'),
            'marks' => new external_multiple_structure(new external_single_structure([
                'sessionid' => new external_value(PARAM_INT, 'Session id'),
                'courseid' => new external_value(PARAM_INT, 'Course id'),
                'slotstart' => new external_value(PARAM_INT, 'Slot start'),
                'score' => new external_value(PARAM_FLOAT, 'Presence score 0–1, null until scored'),
                'present' => new external_value(PARAM_BOOL, 'Final result, null until scored'),
            ])),
        ]);
    }
}
```

`mod/presence/db/services.php`:

```php
defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_presence_register_device' => [
        'classname' => 'mod_presence\external\register_device',
        'description' => 'Bind this phone\'s keys to the current user.',
        'type' => 'write',
    ],
    'mod_presence_get_active_sessions' => [
        'classname' => 'mod_presence\external\get_active_sessions',
        'description' => 'Live sessions in my courses, with nonces.',
        'type' => 'read',
    ],
    'mod_presence_start_session' => [
        'classname' => 'mod_presence\external\start_session',
        'description' => 'Start a scheduled session.',
        'type' => 'write',
    ],
    'mod_presence_end_session' => [
        'classname' => 'mod_presence\external\end_session',
        'description' => 'End a live session.',
        'type' => 'write',
    ],
    'mod_presence_get_pending_checks' => [
        'classname' => 'mod_presence\external\get_pending_checks',
        'description' => 'Re-checks due now, with nonces.',
        'type' => 'read',
    ],
    'mod_presence_submit_evidence' => [
        'classname' => 'mod_presence\external\submit_evidence',
        'description' => 'Submit a signed evidence bundle.',
        'type' => 'write',
    ],
    'mod_presence_get_my_status' => [
        'classname' => 'mod_presence\external\get_my_status',
        'description' => 'My device, flags and marks.',
        'type' => 'read',
    ],
];

$services = [
    'Presence mobile' => [
        'functions' => array_keys($functions),
        'shortname' => 'presence_mobile',
        'restrictedusers' => 0,
        'enabled' => 1,
        'downloadfiles' => 0,
        'uploadfiles' => 0,
    ],
];
```

In `mod/presence/version.php`, set `$plugin->version = 2026102303;`.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/external_test.php`
Expected: PASS (2 tests).

Run: `dev/test`
Expected: PASS (all).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): web services for the mobile app"
```

---

### Task 11: Teacher and student pages, the report, and device approval

**Files:**
- Create: `mod/presence/classes/local/report.php`, `mod/presence/report.php`, `mod/presence/devices.php`
- Create: `mod/presence/tests/generator/behat_mod_presence_generator.php`,
  `mod/presence/tests/behat/session_flow.feature`
- Modify: `mod/presence/view.php`, `mod/presence/settings.php`, `mod/presence/lang/en/presence.php`
- Test: `mod/presence/tests/report_test.php`

**Interfaces:**
- Consumes: `session_manager::start/end`, `devices::approve/reject`, the `score_session` task.
- Produces: `\mod_presence\local\report` with these methods:
  - `sessions(int $presenceid): array` (started sessions, newest first)
  - `progress(int $sessionid): array` (`[int $done, int $total]` over check points that have evidence)
  - `matrix(\stdClass $presence, \context_module $context): array`
    (`['sessions' => array, 'rows' => [['user' => \stdClass, 'cells' => array<int,string>]]]`)
  - `cell(?\stdClass $mark, \stdClass $session, bool $expected): string`
  - `can_rescore(\stdClass $session, int $now): bool`
  - `rescore(\stdClass $session): void`
  - `student_marks(int $presenceid, int $userid): array`
- Produces: the admin external page `mod_presence_devices`.

**What the pages show:**
- **Report page.** One column per started session, with its date, status and, while it's
  `matching`, a progress bar ("Face checks: 212 / 300"). One row per student. A blank cell
  means the student wasn't expected in that section and didn't mark there. "Absent" means
  they were expected and didn't mark. "Rescore" appears for scored sessions still inside
  the evidence-retention window.
- **View page.** Teachers see today's sessions with Start and End buttons. Students see
  their marks for this activity.

- [ ] **Step 1: Write the failing tests**

`mod/presence/tests/report_test.php`:

```php
namespace mod_presence;

use mod_presence\local\report;

/**
 * @covers \mod_presence\local\report
 */
final class report_test extends \advanced_testcase {
    public function test_matrix_marks_expected_absences_and_leaves_other_sections_blank(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('mod_presence');
        $course = $dg->create_course();
        $presence = $dg->create_module('presence', ['course' => $course->id]);
        $groupa = $dg->create_group(['courseid' => $course->id]);
        $groupb = $dg->create_group(['courseid' => $course->id]);
        $s1 = $dg->create_and_enrol($course, 'student');
        $s2 = $dg->create_and_enrol($course, 'student');
        $dg->create_group_member(['groupid' => $groupa->id, 'userid' => $s1->id]);
        $dg->create_group_member(['groupid' => $groupb->id, 'userid' => $s2->id]);
        $a1 = $gen->create_session(['presenceid' => $presence->id, 'groupid' => $groupa->id,
            'slotstart' => time() - DAYSECS, 'status' => 'closed', 'endedat' => time() - DAYSECS + 3000]);
        $b1 = $gen->create_session(['presenceid' => $presence->id, 'groupid' => $groupb->id,
            'slotstart' => time() - DAYSECS + 3600, 'status' => 'closed', 'endedat' => time() - DAYSECS + 6600]);
        $gen->create_mark(['sessionid' => $a1->id, 'userid' => $s1->id, 'score' => 1, 'present' => 1]);

        $matrix = report::matrix($presence, \context_module::instance($presence->cmid));

        $rows = [];
        foreach ($matrix['rows'] as $row) {
            $rows[$row['user']->id] = $row['cells'];
        }
        $this->assertSame('Present (100%)', $rows[$s1->id][$a1->id]);
        $this->assertSame('', $rows[$s1->id][$b1->id]);
        $this->assertSame('Absent', $rows[$s2->id][$b1->id]);
        $this->assertSame('', $rows[$s2->id][$a1->id]);
    }

    public function test_progress_counts_finished_check_points(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator()->get_plugin_generator('mod_presence');
        $course = $this->getDataGenerator()->create_course();
        $presence = $this->getDataGenerator()->create_module('presence', ['course' => $course->id]);
        $session = $gen->create_session(['presenceid' => $presence->id, 'status' => 'matching']);
        foreach ([[5, 1], [6, null], [0, null]] as [$evidenceid, $passed]) {
            $DB->insert_record('presence_check', (object)['sessionid' => $session->id, 'userid' => 1,
                'kind' => 'mark', 'dueat' => time(), 'receivedat' => 0, 'evidenceid' => $evidenceid, 'passed' => $passed]);
        }
        $this->assertSame([1, 2], report::progress($session->id));
    }

    public function test_can_rescore_only_scored_sessions_inside_retention(): void {
        $this->resetAfterTest();
        $now = time();
        set_config('retentiondays', 30, 'mod_presence');
        $this->assertTrue(report::can_rescore((object)['status' => 'closed', 'endedat' => $now - DAYSECS], $now));
        $this->assertTrue(report::can_rescore((object)['status' => 'matching', 'endedat' => $now], $now));
        $this->assertFalse(report::can_rescore((object)['status' => 'closed', 'endedat' => $now - 31 * DAYSECS], $now));
        $this->assertFalse(report::can_rescore((object)['status' => 'live', 'endedat' => 0], $now));
    }
}
```

`mod/presence/tests/generator/behat_mod_presence_generator.php`:

```php
/**
 * Behat data generator: "Given the following "mod_presence > sessions" exist".
 */
class behat_mod_presence_generator extends behat_generator_base {
    protected function get_creatable_entities(): array {
        return [
            'sessions' => [
                'singular' => 'session',
                'datagenerator' => 'session',
                'required' => ['presence', 'room', 'slotstart', 'slotend'],
            ],
        ];
    }

    /**
     * Turns the presence name, room name and teacher username into ids.
     *
     * @param array $data one table row
     * @return array record for mod_presence_generator::create_session()
     */
    protected function preprocess_session(array $data): array {
        global $DB;
        $data['presenceid'] = (int)$DB->get_field('presence', 'id', ['name' => $data['presence']], MUST_EXIST);
        $data['roomid'] = \mod_presence\local\rooms::get_or_create($data['room']);
        if (isset($data['teacher'])) {
            $data['teacherid'] = (int)$DB->get_field('user', 'id', ['username' => $data['teacher']], MUST_EXIST);
        }
        unset($data['presence'], $data['room'], $data['teacher']);
        return $data;
    }
}
```

`mod/presence/tests/behat/session_flow.feature`:

```gherkin
@mod @mod_presence
Feature: Teachers run a lecture session
  In order to take attendance without manual work
  As a teacher
  I need to start and end today's session and see it in the report

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Signals  | EEE F342  |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tess      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "course enrolments" exist:
      | user     | course   | role           |
      | teacher1 | EEE F342 | editingteacher |
      | student1 | EEE F342 | student        |
    And the following "activities" exist:
      | activity | name     | course   |
      | presence | Lectures | EEE F342 |
    And the following "mod_presence > sessions" exist:
      | presence | room | slotstart | slotend         | teacher  |
      | Lectures | LT-1 | ##now##   | ##+50 minutes## | teacher1 |

  Scenario: Teacher starts and ends today's session
    Given I am on the "Lectures" "presence activity" page logged in as "teacher1"
    And I should see "LT-1"
    When I press "Start session"
    Then I should see "Live"
    When I press "End session"
    Then I should see "Scoring"
    When I follow "Report"
    Then I should see "Sam Student"
    And I should see "Scoring"

  Scenario: Students are told to use the app
    Given I am on the "Lectures" "presence activity" page logged in as "student1"
    Then I should see "Attendance is marked from the Classroom Presence app."
    And I should not see "Start session"
```

- [ ] **Step 2: Run them to verify they fail**

Run: `dev/test mod/presence/tests/report_test.php`
Expected: FAIL with `Class "mod_presence\local\report" not found`.

Run: `dev/behat --name="Teacher starts and ends"`
Expected: FAIL. There is no "Start session" button yet.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/local/report.php`:

```php
namespace mod_presence\local;

/**
 * Data behind the teacher report and the student view.
 */
final class report {
    /** Sessions that have started, newest first. */
    public static function sessions(int $presenceid): array {
        global $DB;
        return $DB->get_records_select('presence_session', "presenceid = ? AND status <> 'scheduled'",
            [$presenceid], 'slotstart DESC');
    }

    /**
     * How many answered check points have a final result. Drives the progress bar while a
     * session waits in 'matching'.
     *
     * @return array{0: int, 1: int} [done, total]
     */
    public static function progress(int $sessionid): array {
        global $DB;
        $total = $DB->count_records_select('presence_check', 'sessionid = ? AND evidenceid > 0', [$sessionid]);
        $done = $DB->count_records_select('presence_check', 'sessionid = ? AND evidenceid > 0 AND passed IS NOT NULL',
            [$sessionid]);
        return [$done, $total];
    }

    /**
     * Student × session table.
     *
     * @return array{sessions: array, rows: array<int, array{user: \stdClass, cells: array<int, string>}>}
     */
    public static function matrix(\stdClass $presence, \context_module $context): array {
        global $DB;
        $sessions = self::sessions((int)$presence->id);
        $users = get_enrolled_users($context, 'mod/presence:mark', 0, 'u.*', 'u.lastname, u.firstname');
        $marks = [];
        if ($sessions) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($sessions));
            foreach ($DB->get_records_select('presence_mark', "sessionid $in", $params) as $mark) {
                $marks[$mark->userid][$mark->sessionid] = $mark;
            }
        }
        $rows = [];
        foreach ($users as $user) {
            $groupids = groups_get_user_groups($presence->course, $user->id)[0];
            $cells = [];
            foreach ($sessions as $session) {
                $expected = !$session->groupid || in_array($session->groupid, $groupids);
                $cells[$session->id] = self::cell($marks[$user->id][$session->id] ?? null, $session, $expected);
            }
            $rows[] = ['user' => $user, 'cells' => $cells];
        }
        return ['sessions' => $sessions, 'rows' => $rows];
    }

    /**
     * Text for one student in one session.
     *
     * @param \stdClass|null $mark the student's mark in this session
     * @param \stdClass $session
     * @param bool $expected whether the session was scheduled for the student's section
     * @return string
     */
    public static function cell(?\stdClass $mark, \stdClass $session, bool $expected): string {
        if (!$mark) {
            return ($expected && $session->status === 'closed') ? get_string('absent', 'mod_presence') : '';
        }
        if ($mark->present === null) {
            return get_string('provisional', 'mod_presence');
        }
        $text = get_string($mark->present ? 'presentscore' : 'absentscore', 'mod_presence', round($mark->score * 100));
        return $mark->flagged ? $text . ' ⚑' : $text;
    }

    /** Scored sessions can be rescored while their evidence is still kept. */
    public static function can_rescore(\stdClass $session, int $now): bool {
        $days = (int)(get_config('mod_presence', 'retentiondays') ?: 180);
        return in_array($session->status, ['matching', 'closed'], true) && $session->endedat >= $now - $days * DAYSECS;
    }

    /** Queues scoring to run again now. */
    public static function rescore(\stdClass $session): void {
        $task = new \mod_presence\task\score_session();
        $task->set_custom_data(['sessionid' => (int)$session->id]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /** A student's marks in one activity, newest first, with the session each belongs to. */
    public static function student_marks(int $presenceid, int $userid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT m.*, s.status AS sessionstatus
               FROM {presence_mark} m
               JOIN {presence_session} s ON s.id = m.sessionid
              WHERE s.presenceid = ? AND m.userid = ?
           ORDER BY m.slotstart DESC", [$presenceid, $userid]);
    }
}
```

Replace `mod/presence/view.php` with:

```php
require('../../config.php');

use mod_presence\local\report;
use mod_presence\local\session_manager;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$cm = get_coursemodule_from_id('presence', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$presence = $DB->get_record('presence', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:view', $context);

$PAGE->set_url('/mod/presence/view.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($presence->name));
$PAGE->set_heading(format_string($course->fullname));

if ($action === 'start' || $action === 'end') {
    require_sesskey();
    require_capability('mod/presence:managesessions', $context);
    $sessionid = required_param('sessionid', PARAM_INT);
    $DB->get_record('presence_session', ['id' => $sessionid, 'presenceid' => $presence->id], 'id', MUST_EXIST);
    try {
        if ($action === 'start') {
            session_manager::start($sessionid, (int)$USER->id, time());
        } else {
            session_manager::end($sessionid, (int)$USER->id, time());
        }
    } catch (moodle_exception $e) {
        redirect($PAGE->url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($PAGE->url);
}

echo $OUTPUT->header();

if (has_capability('mod/presence:managesessions', $context)) {
    echo $OUTPUT->heading(get_string('todaysessions', 'mod_presence'), 3);
    $midnight = usergetmidnight(time());
    $sessions = $DB->get_records_select('presence_session', 'presenceid = ? AND slotstart >= ? AND slotstart < ?',
        [$presence->id, $midnight, $midnight + DAYSECS], 'slotstart');
    if (!$sessions) {
        echo $OUTPUT->notification(get_string('nosessionstoday', 'mod_presence'), 'info');
    }
    $table = new html_table();
    $table->head = [get_string('time'), get_string('group'), get_string('room', 'mod_presence'),
        get_string('status'), ''];
    foreach ($sessions as $session) {
        $button = '';
        if ($session->status === 'scheduled' || $session->status === 'live') {
            $start = $session->status === 'scheduled';
            $button = $OUTPUT->single_button(new moodle_url($PAGE->url,
                ['action' => $start ? 'start' : 'end', 'sessionid' => $session->id]),
                get_string($start ? 'startsession' : 'endsession', 'mod_presence'));
        }
        $table->data[] = [
            userdate($session->slotstart, get_string('strftimetime')),
            $session->groupid ? groups_get_group_name($session->groupid) : '-',
            s($DB->get_field('presence_room', 'name', ['id' => $session->roomid])),
            get_string('status_' . $session->status, 'mod_presence'),
            $button,
        ];
    }
    echo html_writer::table($table);
}

if (has_capability('mod/presence:viewreports', $context)) {
    echo html_writer::link(new moodle_url('/mod/presence/report.php', ['id' => $cm->id]),
        get_string('report', 'mod_presence'));
}

if (has_capability('mod/presence:mark', $context, null, false)) {
    echo $OUTPUT->notification(get_string('markfromapp', 'mod_presence'), 'info');
    echo $OUTPUT->heading(get_string('yourmarks', 'mod_presence'), 3);
    $table = new html_table();
    $table->head = [get_string('date'), get_string('status')];
    foreach (report::student_marks((int)$presence->id, (int)$USER->id) as $mark) {
        $session = (object)['status' => $mark->sessionstatus];
        $table->data[] = [userdate($mark->slotstart), report::cell($mark, $session, true)];
    }
    echo html_writer::table($table);
}

echo $OUTPUT->footer();
```

`mod/presence/report.php`:

```php
require('../../config.php');

use mod_presence\local\report;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$download = optional_param('download', '', PARAM_ALPHA);
$cm = get_coursemodule_from_id('presence', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
$presence = $DB->get_record('presence', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/presence:viewreports', $context);

$url = new moodle_url('/mod/presence/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($presence->name));
$PAGE->set_heading(format_string($course->fullname));

if ($action === 'rescore') {
    require_sesskey();
    require_capability('mod/presence:managesessions', $context);
    $session = $DB->get_record('presence_session',
        ['id' => required_param('sessionid', PARAM_INT), 'presenceid' => $presence->id], '*', MUST_EXIST);
    if (!report::can_rescore($session, time())) {
        throw new moodle_exception('rescoretoolate', 'mod_presence', $url);
    }
    report::rescore($session);
    redirect($url, get_string('rescorequeued', 'mod_presence'));
}

$matrix = report::matrix($presence, $context);
$sessions = $matrix['sessions'];

if ($download !== '') {
    $columns = [get_string('fullname')];
    foreach ($sessions as $session) {
        $columns[] = userdate($session->slotstart, get_string('strftimedatetimeshort'));
    }
    $rows = array_map(fn($row) => array_merge([fullname($row['user'])], array_values($row['cells'])), $matrix['rows']);
    \core\dataformat::download_data('presence-' . $cm->id, $download, $columns, new ArrayIterator($rows));
    die();
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_presence'));

$canmanage = has_capability('mod/presence:managesessions', $context);
$table = new html_table();
$table->head = [get_string('fullname')];
foreach ($sessions as $session) {
    $head = userdate($session->slotstart, get_string('strftimedatetimeshort')) . html_writer::empty_tag('br')
        . get_string('status_' . $session->status, 'mod_presence');
    if ($session->status === 'matching') {
        [$done, $total] = report::progress((int)$session->id);
        $percent = $total ? (int)round(100 * $done / $total) : 100;
        $head .= html_writer::div(html_writer::div('', 'progress-bar', ['role' => 'progressbar',
            'style' => "width: {$percent}%", 'aria-valuenow' => $percent, 'aria-valuemin' => 0,
            'aria-valuemax' => 100]), 'progress my-1')
            . get_string('facechecks', 'mod_presence', (object)['done' => $done, 'total' => $total]);
    }
    if ($canmanage && report::can_rescore($session, time())) {
        $head .= $OUTPUT->single_button(new moodle_url($url, ['action' => 'rescore', 'sessionid' => $session->id]),
            get_string('rescore', 'mod_presence'), 'post', ['type' => 'secondary']);
    }
    $table->head[] = $head;
}
foreach ($matrix['rows'] as $row) {
    $table->data[] = array_merge([fullname($row['user'])], array_values($row['cells']));
}
echo html_writer::table($table);
echo $OUTPUT->download_dataformat_selector(get_string('download'), 'report.php', 'download', ['id' => $cm->id]);
echo $OUTPUT->footer();
```

`mod/presence/devices.php`:

```php
require('../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use mod_presence\local\devices;

admin_externalpage_setup('mod_presence_devices');

$action = optional_param('action', '', PARAM_ALPHA);
if ($action === 'approve' || $action === 'reject') {
    require_sesskey();
    $deviceid = required_param('deviceid', PARAM_INT);
    if ($action === 'approve') {
        devices::approve($deviceid, (int)$USER->id, time());
    } else {
        devices::reject($deviceid, (int)$USER->id, time());
    }
    redirect($PAGE->url);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('devicespending', 'mod_presence'));
$pending = $DB->get_records('presence_device', ['status' => 'pending'], 'timecreated');
if (!$pending) {
    echo $OUTPUT->notification(get_string('nopendingdevices', 'mod_presence'), 'info');
}
$table = new html_table();
$table->head = [get_string('user'), get_string('currentdevice', 'mod_presence'),
    get_string('newdevice', 'mod_presence'), get_string('date'), ''];
foreach ($pending as $device) {
    $current = devices::active_for_user((int)$device->userid);
    $buttons = '';
    foreach (['approve', 'reject'] as $choice) {
        $buttons .= $OUTPUT->single_button(new moodle_url($PAGE->url, ['action' => $choice, 'deviceid' => $device->id]),
            get_string($choice, 'mod_presence'), 'post', ['type' => $choice === 'approve' ? 'primary' : 'secondary']);
    }
    $table->data[] = [
        fullname(core_user::get_user($device->userid)),
        $current ? s("{$current->platform} {$current->model}") : '-',
        s("{$device->platform} {$device->model}"),
        userdate($device->timecreated),
        $buttons,
    ];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
```

In `mod/presence/settings.php`, add this just before `$settings = null;`:

```php
$ADMIN->add('modpresencefolder', new admin_externalpage('mod_presence_devices',
    new lang_string('devicespending', 'mod_presence'), new moodle_url('/mod/presence/devices.php'),
    'mod/presence:approvedevices', $hidden));
```

Add these strings:

```php
$string['absent'] = 'Absent';
$string['absentscore'] = 'Absent ({$a}%)';
$string['approve'] = 'Approve';
$string['currentdevice'] = 'Current phone';
$string['endsession'] = 'End session';
$string['facechecks'] = 'Face checks: {$a->done} / {$a->total}';
$string['markfromapp'] = 'Attendance is marked from the Classroom Presence app.';
$string['newdevice'] = 'New phone';
$string['nopendingdevices'] = 'No phones are waiting for approval.';
$string['nosessionstoday'] = 'No sessions are scheduled for today.';
$string['presentscore'] = 'Present ({$a}%)';
$string['provisional'] = 'Provisional';
$string['reject'] = 'Reject';
$string['rescore'] = 'Rescore';
$string['rescorequeued'] = 'Rescoring has been queued.';
$string['rescoretoolate'] = 'This session\'s evidence has been deleted, so it can no longer be rescored.';
$string['room'] = 'Room';
$string['startsession'] = 'Start session';
$string['status_closed'] = 'Closed';
$string['status_live'] = 'Live';
$string['status_matching'] = 'Matching faces';
$string['status_scheduled'] = 'Scheduled';
$string['status_scoring'] = 'Scoring';
$string['todaysessions'] = 'Today\'s sessions';
$string['yourmarks'] = 'Your marks';
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/report_test.php`
Expected: PASS (3 tests).

Run: `dev/behat`
Expected: PASS (3 scenarios: the import scenario and both session-flow scenarios).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): teacher view, report with progress, device approval page"
```

---

### Task 12: Privacy provider and evidence retention

**Files:**
- Create: `mod/presence/classes/privacy/provider.php`, `mod/presence/classes/task/purge_evidence.php`
- Modify: `mod/presence/db/tasks.php`, `mod/presence/version.php` (version `2026102304`),
  `mod/presence/lang/en/presence.php`
- Test: `mod/presence/tests/privacy_test.php`

**Interfaces:**
- Produces: `\mod_presence\privacy\provider`. Devices are reported in the system context.
  Marks, check points, evidence, flags and the teacher on a session are reported in the
  activity's module context.
- Produces: the scheduled task `\mod_presence\task\purge_evidence`, which runs daily and
  deletes evidence older than `retentiondays`.

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/privacy_test.php`:

```php
namespace mod_presence;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_presence\privacy\provider;

/**
 * @covers \mod_presence\privacy\provider
 * @covers \mod_presence\task\purge_evidence
 */
final class privacy_test extends \core_privacy\tests\provider_testcase {
    public function test_contexts_export_and_users(): void {
        $this->resetAfterTest();
        $f = $this->fixture();

        $contexts = provider::get_contexts_for_userid($f->s1->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$f->context->id, \context_system::instance()->id], $contexts);

        $this->export_context_data_for_user($f->s1->id, $f->context, 'mod_presence');
        $data = writer::with_context($f->context)->get_data([get_string('privacy:sessions', 'mod_presence'), $f->session->id]);
        $this->assertNotEmpty($data->mark);
        $this->assertSame('mark', $data->checks[0]->kind);
        $this->assertSame(1, $data->checks[0]->evidence->v);

        $userlist = new userlist($f->context, 'mod_presence');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$f->s1->id, $f->s2->id, $f->teacher->id], $userlist->get_userids());
    }

    public function test_delete_for_one_user_keeps_the_others(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();

        provider::delete_data_for_user(new approved_contextlist($f->s1, 'mod_presence',
            [$f->context->id, \context_system::instance()->id]));

        $this->assertFalse($DB->record_exists('presence_mark', ['userid' => $f->s1->id]));
        $this->assertFalse($DB->record_exists('presence_check', ['userid' => $f->s1->id]));
        $this->assertSame(0, $DB->count_records('presence_evidence'));
        $this->assertFalse($DB->record_exists('presence_device', ['userid' => $f->s1->id]));
        $this->assertTrue($DB->record_exists('presence_mark', ['userid' => $f->s2->id]));
    }

    public function test_delete_users_and_whole_context(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();

        provider::delete_data_for_users(new approved_userlist($f->context, 'mod_presence', [$f->teacher->id]));
        $this->assertEquals(0, $DB->get_field('presence_session', 'teacherid', ['id' => $f->session->id]));
        $this->assertTrue($DB->record_exists('presence_mark', ['userid' => $f->s1->id]));

        provider::delete_data_for_all_users_in_context($f->context);
        $this->assertSame(0, $DB->count_records('presence_mark'));
        $this->assertSame(0, $DB->count_records('presence_flag'));
    }

    public function test_purge_task_deletes_old_evidence_only(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->fixture();
        set_config('retentiondays', 30, 'mod_presence');
        $DB->insert_record('presence_evidence', (object)['sessionid' => $f->session->id, 'deviceid' => 0,
            'checkid' => 999, 'payload' => '{}', 'signature' => 'x', 'sigkind' => 'bio',
            'receivedat' => time() - 31 * DAYSECS, 'verdicts' => '']);

        (new task\purge_evidence())->execute();

        $this->assertSame(1, $DB->count_records('presence_evidence'));
        $this->assertFalse($DB->record_exists('presence_evidence', ['checkid' => 999]));
    }

    /** s1 has a device, a mark with one signed check point and a flag; s2 has a mark; teacher teaches. */
    private function fixture(): \stdClass {
        global $DB;
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('mod_presence');
        $f = new \stdClass();
        $course = $dg->create_course();
        $presence = $dg->create_module('presence', ['course' => $course->id]);
        $f->context = \context_module::instance($presence->cmid);
        $f->teacher = $dg->create_and_enrol($course, 'editingteacher');
        $f->s1 = $dg->create_and_enrol($course, 'student');
        $f->s2 = $dg->create_and_enrol($course, 'student');
        $f->session = $gen->create_session(['presenceid' => $presence->id, 'teacherid' => $f->teacher->id,
            'status' => 'closed']);
        $device = $gen->create_device($f->s1->id);
        $gen->create_mark(['sessionid' => $f->session->id, 'userid' => $f->s1->id, 'deviceid' => $device->id,
            'score' => 1, 'present' => 1]);
        $gen->create_mark(['sessionid' => $f->session->id, 'userid' => $f->s2->id]);
        $checkid = $DB->insert_record('presence_check', (object)['sessionid' => $f->session->id,
            'userid' => $f->s1->id, 'kind' => 'mark', 'dueat' => time(), 'receivedat' => time(),
            'evidenceid' => 0, 'passed' => 1]);
        $evidenceid = $DB->insert_record('presence_evidence', (object)['sessionid' => $f->session->id,
            'deviceid' => $device->id, 'checkid' => $checkid, 'payload' => '{"v":1}', 'signature' => 'x',
            'sigkind' => 'bio', 'receivedat' => time(), 'verdicts' => '{}']);
        $DB->set_field('presence_check', 'evidenceid', $evidenceid, ['id' => $checkid]);
        $DB->insert_record('presence_flag', (object)['userid' => $f->s1->id, 'sessionid' => $f->session->id,
            'kind' => 'overcapacity', 'detail' => 'x', 'status' => 'open', 'untiltime' => 0, 'timecreated' => time()]);
        return $f;
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/privacy_test.php`
Expected: FAIL with `Class "mod_presence\privacy\provider" not found`.

- [ ] **Step 3: Write the implementation**

`mod/presence/classes/privacy/provider.php`:

```php
namespace mod_presence\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Devices live in the system context. Everything recorded during lectures lives in the activity's context.
 */
class provider implements
        \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {

    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('presence_device', [
            'userid' => 'privacy:metadata:presence_device:userid',
            'platform' => 'privacy:metadata:presence_device:platform',
            'model' => 'privacy:metadata:presence_device:model',
            'pubkeybio' => 'privacy:metadata:presence_device:pubkeybio',
            'timecreated' => 'privacy:metadata:presence_device:timecreated',
        ], 'privacy:metadata:presence_device');
        $collection->add_database_table('presence_session', [
            'teacherid' => 'privacy:metadata:presence_session:teacherid',
        ], 'privacy:metadata:presence_session');
        $collection->add_database_table('presence_mark', [
            'userid' => 'privacy:metadata:presence_mark:userid',
            'score' => 'privacy:metadata:presence_mark:score',
            'present' => 'privacy:metadata:presence_mark:present',
            'provisionalat' => 'privacy:metadata:presence_mark:provisionalat',
        ], 'privacy:metadata:presence_mark');
        $collection->add_database_table('presence_check', [
            'userid' => 'privacy:metadata:presence_check:userid',
            'dueat' => 'privacy:metadata:presence_check:dueat',
            'passed' => 'privacy:metadata:presence_check:passed',
        ], 'privacy:metadata:presence_check');
        $collection->add_database_table('presence_evidence', [
            'payload' => 'privacy:metadata:presence_evidence:payload',
            'receivedat' => 'privacy:metadata:presence_evidence:receivedat',
        ], 'privacy:metadata:presence_evidence');
        $collection->add_database_table('presence_flag', [
            'userid' => 'privacy:metadata:presence_flag:userid',
            'kind' => 'privacy:metadata:presence_flag:kind',
            'detail' => 'privacy:metadata:presence_flag:detail',
        ], 'privacy:metadata:presence_flag');
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {context} ctx
               JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
               JOIN {modules} m ON m.id = cm.module AND m.name = 'presence'
               JOIN {presence_session} s ON s.presenceid = cm.instance
              WHERE s.teacherid = :u1
                 OR EXISTS (SELECT 1 FROM {presence_mark} mk WHERE mk.sessionid = s.id AND mk.userid = :u2)
                 OR EXISTS (SELECT 1 FROM {presence_flag} f WHERE f.sessionid = s.id AND f.userid = :u3)",
            ['contextlevel' => CONTEXT_MODULE, 'u1' => $userid, 'u2' => $userid, 'u3' => $userid]);
        if ($DB->record_exists('presence_device', ['userid' => $userid])) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_system) {
            $userlist->add_from_sql('userid', 'SELECT userid FROM {presence_device}', []);
            return;
        }
        $presenceid = self::presenceid($context);
        if (!$presenceid) {
            return;
        }
        $params = ['presenceid' => $presenceid];
        $userlist->add_from_sql('userid', 'SELECT mk.userid FROM {presence_mark} mk
            JOIN {presence_session} s ON s.id = mk.sessionid WHERE s.presenceid = :presenceid', $params);
        $userlist->add_from_sql('userid', 'SELECT f.userid FROM {presence_flag} f
            JOIN {presence_session} s ON s.id = f.sessionid WHERE s.presenceid = :presenceid', $params);
        $userlist->add_from_sql('teacherid', 'SELECT teacherid FROM {presence_session}
            WHERE presenceid = :presenceid AND teacherid > 0', $params);
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                $devices = array_values(array_map(fn($d) => (object)['platform' => $d->platform, 'model' => $d->model,
                    'status' => $d->status, 'timecreated' => transform::datetime($d->timecreated)],
                    $DB->get_records('presence_device', ['userid' => $userid])));
                writer::with_context($context)->export_data([get_string('privacy:devices', 'mod_presence')],
                    (object)['devices' => $devices]);
                continue;
            }
            $presenceid = self::presenceid($context);
            if (!$presenceid) {
                continue;
            }
            foreach ($DB->get_records('presence_session', ['presenceid' => $presenceid]) as $session) {
                $mark = $DB->get_record('presence_mark', ['sessionid' => $session->id, 'userid' => $userid]);
                $flags = $DB->get_records('presence_flag', ['sessionid' => $session->id, 'userid' => $userid]);
                $taught = (int)$session->teacherid === $userid;
                if (!$mark && !$flags && !$taught) {
                    continue;
                }
                $checks = $DB->get_records('presence_check', ['sessionid' => $session->id, 'userid' => $userid], 'dueat');
                $data = (object)[
                    'slotstart' => transform::datetime($session->slotstart),
                    'taught' => transform::yesno($taught),
                    'mark' => $mark ? (object)['score' => $mark->score, 'present' => $mark->present,
                        'provisionalat' => transform::datetime($mark->provisionalat)] : null,
                    'checks' => array_values(array_map(function($check) use ($DB) {
                        $evidence = $check->evidenceid ? $DB->get_record('presence_evidence', ['id' => $check->evidenceid]) : null;
                        return (object)['kind' => $check->kind, 'dueat' => transform::datetime($check->dueat),
                            'passed' => $check->passed, 'evidence' => $evidence ? json_decode($evidence->payload) : null];
                    }, $checks)),
                    'flags' => array_values(array_map(fn($f) => (object)['kind' => $f->kind, 'detail' => $f->detail,
                        'status' => $f->status], $flags)),
                ];
                writer::with_context($context)->export_data([get_string('privacy:sessions', 'mod_presence'), $session->id], $data);
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context instanceof \context_system) {
            $DB->delete_records('presence_device');
            return;
        }
        if ($presenceid = self::presenceid($context)) {
            self::delete_module_data($presenceid, null);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                $DB->delete_records('presence_device', ['userid' => $userid]);
            } else if ($presenceid = self::presenceid($context)) {
                self::delete_module_data($presenceid, [$userid]);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if ($context instanceof \context_system) {
            if ($userids) {
                [$in, $params] = $DB->get_in_or_equal($userids);
                $DB->delete_records_select('presence_device', "userid $in", $params);
            }
        } else if ($presenceid = self::presenceid($context)) {
            self::delete_module_data($presenceid, $userids);
        }
    }

    /** Presence instance id for a module context, or 0 if it isn't a Presence activity. */
    private static function presenceid(\context $context): int {
        if (!$context instanceof \context_module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('presence', $context->instanceid);
        return $cm ? (int)$cm->instance : 0;
    }

    /**
     * Deletes lecture data for some users (or everyone when null) and clears them as session teacher.
     *
     * @param int $presenceid
     * @param int[]|null $userids
     */
    private static function delete_module_data(int $presenceid, ?array $userids): void {
        global $DB;
        $sessionids = $DB->get_fieldset_select('presence_session', 'id', 'presenceid = ?', [$presenceid]);
        if (!$sessionids || $userids === []) {
            return;
        }
        [$sin, $params] = $DB->get_in_or_equal($sessionids, SQL_PARAMS_NAMED, 's');
        $uin = '';
        if ($userids !== null) {
            [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'u');
            $params += $uparams;
        }
        $userwhere = $userids === null ? '' : " AND userid $uin";
        $checkids = $DB->get_fieldset_select('presence_check', 'id', "sessionid $sin $userwhere", $params);
        if ($checkids) {
            [$cin, $cparams] = $DB->get_in_or_equal($checkids, SQL_PARAMS_NAMED, 'c');
            $DB->delete_records_select('presence_evidence', "checkid $cin", $cparams);
        }
        foreach (['presence_check', 'presence_mark', 'presence_flag'] as $table) {
            $DB->delete_records_select($table, "sessionid $sin $userwhere", $params);
        }
        $teacherwhere = $userids === null ? "id $sin" : "id $sin AND teacherid $uin";
        $DB->set_field_select('presence_session', 'teacherid', 0, $teacherwhere, $params);
    }
}
```

`mod/presence/classes/task/purge_evidence.php`:

```php
namespace mod_presence\task;

/**
 * Deletes raw evidence older than the retention setting. Scores already computed are kept.
 */
class purge_evidence extends \core\task\scheduled_task {
    public function get_name() {
        return get_string('taskpurgeevidence', 'mod_presence');
    }

    public function execute() {
        global $DB;
        $days = (int)(get_config('mod_presence', 'retentiondays') ?: 180);
        $DB->delete_records_select('presence_evidence', 'receivedat < ?', [time() - $days * DAYSECS]);
    }
}
```

In `mod/presence/db/tasks.php`, add a second entry to `$tasks`:

```php
    [
        'classname' => 'mod_presence\task\purge_evidence',
        'blocking' => 0,
        'minute' => 'R',
        'hour' => '3',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
```

In `mod/presence/version.php`, set `$plugin->version = 2026102304;`.

Add these strings:

```php
$string['privacy:devices'] = 'Devices';
$string['privacy:metadata:presence_check'] = 'Check points during a lecture: the first mark and each random re-check.';
$string['privacy:metadata:presence_check:dueat'] = 'When the check point was due.';
$string['privacy:metadata:presence_check:passed'] = 'Whether the check point passed.';
$string['privacy:metadata:presence_check:userid'] = 'The student the check point belongs to.';
$string['privacy:metadata:presence_device'] = 'Phones bound to user accounts.';
$string['privacy:metadata:presence_device:model'] = 'The phone model.';
$string['privacy:metadata:presence_device:platform'] = 'Android or iOS.';
$string['privacy:metadata:presence_device:pubkeybio'] = 'The phone\'s public signing key.';
$string['privacy:metadata:presence_device:timecreated'] = 'When the phone was registered.';
$string['privacy:metadata:presence_device:userid'] = 'The user the phone belongs to.';
$string['privacy:metadata:presence_evidence'] = 'Signed evidence bundles sent by the phone.';
$string['privacy:metadata:presence_evidence:payload'] = 'The bundle, which can include location, Wi-Fi access points, Bluetooth sightings and sensor readings.';
$string['privacy:metadata:presence_evidence:receivedat'] = 'When the bundle arrived.';
$string['privacy:metadata:presence_flag'] = 'Flags raised about a student\'s marks.';
$string['privacy:metadata:presence_flag:detail'] = 'Why the flag was raised.';
$string['privacy:metadata:presence_flag:kind'] = 'The kind of flag.';
$string['privacy:metadata:presence_flag:userid'] = 'The student the flag is about.';
$string['privacy:metadata:presence_mark'] = 'Attendance marks.';
$string['privacy:metadata:presence_mark:present'] = 'Whether the student counted as present.';
$string['privacy:metadata:presence_mark:provisionalat'] = 'When the student marked.';
$string['privacy:metadata:presence_mark:score'] = 'The share of check points the student passed.';
$string['privacy:metadata:presence_mark:userid'] = 'The student.';
$string['privacy:metadata:presence_session'] = 'Lecture sessions.';
$string['privacy:metadata:presence_session:teacherid'] = 'The teacher the session is scheduled for.';
$string['privacy:sessions'] = 'Sessions';
$string['taskpurgeevidence'] = 'Delete old Presence evidence';
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/privacy_test.php`
Expected: PASS (4 tests).

Run: `dev/test`
Expected: PASS (all, including core's privacy compliance checks for the plugin's strings).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): privacy provider and evidence retention"
```

---

### Task 13: Backup and restore

**Files:**
- Create: `mod/presence/backup/moodle2/backup_presence_activity_task.class.php`,
  `backup_presence_stepslib.php`, `restore_presence_activity_task.class.php`,
  `restore_presence_stepslib.php`
- Modify: `mod/presence/lib.php` (`presence_supports`)
- Test: `mod/presence/tests/backup_test.php`

**Interfaces:**
- Consumes: `rooms::get_or_create()`, `timetable::sync_events_for_instance()`.
- Produces: backup of the activity settings plus its **scheduled** sessions, with rooms
  stored by name. Started sessions, devices, marks, check points, evidence and flags are
  personal data and are never backed up. On restore:
  - dates shift with the course,
  - groups and teachers are mapped when they were included, or set to 0 otherwise,
  - calendar events are recreated,
  - any session that would collide with one already in the course is skipped.

- [ ] **Step 1: Write the failing test**

`mod/presence/tests/backup_test.php`:

```php
namespace mod_presence;

/**
 * @covers \backup_presence_activity_structure_step
 * @covers \restore_presence_activity_structure_step
 */
final class backup_test extends \advanced_testcase {
    public function test_duplicate_copies_settings_and_scheduled_sessions_only(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $dg = $this->getDataGenerator();
        $gen = $dg->get_plugin_generator('mod_presence');
        $course = $dg->create_course();
        $presence = $dg->create_module('presence', ['course' => $course->id, 'name' => 'Lectures', 'grade' => 50]);
        $room = $gen->create_room(['name' => 'LT-9', 'capacity' => 120]);
        $scheduled = $gen->create_session(['presenceid' => $presence->id, 'roomid' => $room->id,
            'slotstart' => time() + WEEKSECS]);
        $closed = $gen->create_session(['presenceid' => $presence->id, 'roomid' => $room->id,
            'slotstart' => time() - WEEKSECS, 'status' => 'closed']);
        $gen->create_mark(['sessionid' => $closed->id, 'userid' => $dg->create_user()->id]);

        $newcm = duplicate_module($course, get_fast_modinfo($course)->get_cm($presence->cmid));

        $copy = $DB->get_record('presence', ['id' => $newcm->instance], '*', MUST_EXIST);
        $this->assertEquals(50, $copy->grade);
        $sessions = $DB->get_records('presence_session', ['presenceid' => $copy->id]);
        $this->assertCount(1, $sessions);
        $session = reset($sessions);
        $this->assertSame('scheduled', $session->status);
        $this->assertEquals($scheduled->slotstart, $session->slotstart);
        $this->assertEquals($room->id, $session->roomid);
        $this->assertNull($session->secret);
        $this->assertTrue($DB->record_exists('event', ['id' => $session->eventid, 'instance' => $copy->id]));
        $this->assertSame(0, $DB->count_records('presence_mark', ['sessionid' => $session->id]));
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `dev/test mod/presence/tests/backup_test.php`
Expected: FAIL. `duplicate_module()` refuses because the module doesn't support
`FEATURE_BACKUP_MOODLE2`.

- [ ] **Step 3: Write the implementation**

In `mod/presence/lib.php`, add `FEATURE_BACKUP_MOODLE2` to the `true` arm of
`presence_supports()`:

```php
        FEATURE_MOD_INTRO, FEATURE_SHOW_DESCRIPTION, FEATURE_GRADE_HAS_GRADE, FEATURE_COMPLETION_HAS_RULES,
        FEATURE_BACKUP_MOODLE2 => true,
```

`mod/presence/backup/moodle2/backup_presence_stepslib.php`:

```php
defined('MOODLE_INTERNAL') || die();

/**
 * Activity settings plus scheduled sessions. Lecture records are personal data and stay out.
 */
class backup_presence_activity_structure_step extends backup_activity_structure_step {
    protected function define_structure() {
        $presence = new backup_nested_element('presence', ['id'],
            ['name', 'intro', 'introformat', 'grade', 'completionattended', 'timemodified']);
        $sessions = new backup_nested_element('sessions');
        $session = new backup_nested_element('session', ['id'],
            ['groupid', 'roomname', 'roomcapacity', 'slotstart', 'slotend', 'teacherid']);
        $presence->add_child($sessions);
        $sessions->add_child($session);

        $presence->set_source_table('presence', ['id' => backup::VAR_ACTIVITYID]);
        $session->set_source_sql(
            "SELECT s.id, s.groupid, r.name AS roomname, r.capacity AS roomcapacity, s.slotstart, s.slotend, s.teacherid
               FROM {presence_session} s
               JOIN {presence_room} r ON r.id = s.roomid
              WHERE s.presenceid = ? AND s.status = 'scheduled'", [backup::VAR_PARENTID]);
        $session->annotate_ids('group', 'groupid');
        $session->annotate_ids('user', 'teacherid');
        $presence->annotate_files('mod_presence', 'intro', null);
        return $this->prepare_activity_structure($presence);
    }
}
```

`mod/presence/backup/moodle2/backup_presence_activity_task.class.php`:

```php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/presence/backup/moodle2/backup_presence_stepslib.php');

/**
 * Backup task for mod_presence.
 */
class backup_presence_activity_task extends backup_activity_task {
    protected function define_my_settings() {
    }

    protected function define_my_steps() {
        $this->add_step(new backup_presence_activity_structure_step('presence_structure', 'presence.xml'));
    }

    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace("/({$base}\/mod\/presence\/index.php\?id\=)([0-9]+)/", '$@PRESENCEINDEX*$2@$', $content);
        return preg_replace("/({$base}\/mod\/presence\/view.php\?id\=)([0-9]+)/", '$@PRESENCEVIEWBYID*$2@$', $content);
    }
}
```

`mod/presence/backup/moodle2/restore_presence_stepslib.php`:

```php
defined('MOODLE_INTERNAL') || die();

/**
 * Restores activity settings and scheduled sessions.
 */
class restore_presence_activity_structure_step extends restore_activity_structure_step {
    protected function define_structure() {
        $paths = [
            new restore_path_element('presence', '/activity/presence'),
            new restore_path_element('presence_session', '/activity/presence/sessions/session'),
        ];
        return $this->prepare_activity_structure($paths);
    }

    protected function process_presence($data) {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        $data->timemodified = time();
        $this->apply_activity_instance($DB->insert_record('presence', $data));
    }

    protected function process_presence_session($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $session = (object)[
            'presenceid' => $this->get_new_parentid('presence'),
            'groupid' => $data->groupid ? (int)$this->get_mappingid('group', $data->groupid, 0) : 0,
            'roomid' => \mod_presence\local\rooms::get_or_create($data->roomname,
                $data->roomcapacity === null ? null : (int)$data->roomcapacity),
            'slotstart' => $this->apply_date_offset($data->slotstart),
            'slotend' => $this->apply_date_offset($data->slotend),
            'teacherid' => (int)$this->get_mappingid('user', $data->teacherid, 0),
            'status' => 'scheduled', 'secret' => null, 'rechecks' => null,
            'startedat' => 0, 'endedat' => 0, 'eventid' => 0,
        ];
        // An unmapped group falls back to 0, which can collide with a session that is already there.
        if ($DB->record_exists('presence_session', ['presenceid' => $session->presenceid,
                'groupid' => $session->groupid, 'slotstart' => $session->slotstart])) {
            return;
        }
        $this->set_mapping('presence_session', $oldid, $DB->insert_record('presence_session', $session));
    }

    protected function after_execute() {
        $this->add_related_files('mod_presence', 'intro', null);
        \mod_presence\local\timetable::sync_events_for_instance($this->task->get_activityid());
    }
}
```

`mod/presence/backup/moodle2/restore_presence_activity_task.class.php`:

```php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/presence/backup/moodle2/restore_presence_stepslib.php');

/**
 * Restore task for mod_presence.
 */
class restore_presence_activity_task extends restore_activity_task {
    protected function define_my_settings() {
    }

    protected function define_my_steps() {
        $this->add_step(new restore_presence_activity_structure_step('presence_structure', 'presence.xml'));
    }

    public static function define_decode_contents() {
        return [new restore_decode_content('presence', ['intro'], 'presence')];
    }

    public static function define_decode_rules() {
        return [
            new restore_decode_rule('PRESENCEVIEWBYID', '/mod/presence/view.php?id=$1', 'course_module'),
            new restore_decode_rule('PRESENCEINDEX', '/mod/presence/index.php?id=$1', 'course'),
        ];
    }

    public static function define_restore_log_rules() {
        return [];
    }

    public static function define_restore_log_rules_for_course() {
        return [];
    }
}
```

- [ ] **Step 4: Run the tests to verify they pass**

Run: `dev/test mod/presence/tests/backup_test.php`
Expected: PASS (1 test).

- [ ] **Step 5: Commit**

```bash
git add mod/presence
git commit -m "feat(presence): backup and restore of settings and scheduled sessions"
```

---

### Task 14: Full verification and design sync

**Files:**
- Modify: `DESIGN.md` (the "Sub-project 1" section), `HANDOVER.md` (section 8)

- [ ] **Step 1: Run everything from a clean test site**

```bash
dev/mdc exec -T webserver php admin/tool/phpunit/cli/util.php --drop
dev/test
dev/behat
```

Expected: every PHPUnit test passes (about 50, including core's generic plugin checks such
as the privacy string and event tests), and all 3 Behat scenarios pass.

- [ ] **Step 2: Install on the dev site and smoke-test by hand**

```bash
dev/mdc exec webserver php admin/cli/upgrade.php --non-interactive
```

Then, at http://localhost:8000 (admin / test):
1. Enable web services and the REST protocol (Site administration → Server → Web services
   → Overview). Confirm "Presence mobile" is listed under External services.
2. Create a course with shortname `EEE F342`, add a Presence activity, and add a user
   called `prof`.
3. Import `mod/presence/tests/fixtures/timetable.csv`. Check that the course calendar shows
   three Monday lectures.

Expected: each step works with no PHP notices on screen.

- [ ] **Step 3: Copy the deviations into DESIGN.md**

In `DESIGN.md`, under "## Sub-project 1: plugin core", add a subsection
`### Settled during planning` containing the nine items from this plan's "Deviations from
DESIGN.md" section, word for word. Then make the earlier parts agree with it:
- In the data model table, rename the fields to their no-underscore forms and add
  `rechecks`, `eventid` and `untiltime`.
- In "Keys and signatures", replace "canonical JSON of its payload" with "exact payload
  bytes the app sends".
- In the evidence bundle example, add `"kind": "mark"`.
- In the web services table, change "student, teacher" to "student" for
  `get_pending_checks` and `submit_evidence`.

- [ ] **Step 4: Point HANDOVER.md at the plan**

In `HANDOVER.md` section 8, replace the "**Next step:**" paragraph with:

```markdown
**Next step:** sub-project 1 is planned in [PLAN-1-plugin-core.md](PLAN-1-plugin-core.md)
(14 tasks, code under `mod/presence/`). After it ships, write DESIGN and PLAN files for
sub-project 2 (app shell) the same way.
```

- [ ] **Step 5: Commit**

```bash
git add DESIGN.md HANDOVER.md
git commit -m "docs(presence): sync design with the sub-project 1 plan"
```
