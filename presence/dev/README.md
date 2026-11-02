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

`dev/local.yml` is shared (Mac/Linux/Windows): it only mounts this plugin and Apache config
onto Moodle from `~/moodle-dev`. Do not commit machine-specific compose overrides.

**Windows:** optional local-only speed helpers (`mdc.ps1`, `local.windows.yml`, Docker volume)
are gitignored — they stay on the Windows machine and are not part of the shared repo.

The dev site is at http://localhost:8000. Logins: admin / test, and after seeding
teacher / Teacher1! and student / Student1! (or Google, see dev/google-login.php).

**Ultrasonic desk demo (laptop → phone):** see [demo-ultrasonic.md](demo-ultrasonic.md).
Phones need HTTPS for the mic — typically
`cloudflared tunnel --url http://localhost:8000`, then open the Listen page on that
`https://` URL.
