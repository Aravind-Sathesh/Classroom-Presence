<?php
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
