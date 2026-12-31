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

namespace local_testballoon;

/**
 * Outbound run trigger: asks the dashboard to start a test run when this Moodle
 * is updated. Push-only, signed with a subkey of the pairing code; the dashboard
 * verifies the signature, deduplicates on the event id, and dispatches the run.
 *
 * The code never travels — the non-secret pairing id identifies the record and an HMAC over the raw
 * body proves possession. Additive: absent pairing/config ⇒ no-op.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class trigger {
    /** @var string Dashboard path that receives run-trigger webhooks. */
    private const PATH = '/api/public/companion/trigger';

    /** @var string HKDF-style label separating the trigger-signing subkey from the pairing secret. */
    private const SIGNING_LABEL = 'tb-trigger-v1';

    /** @var int Attempts for one automatic trigger, one per cron run of the trigger task (every 15 minutes). */
    public const MAX_ATTEMPTS = 4;

    /**
     * Fire an automatic trigger and keep it for the next task run when the service did not take it, for example
     * during its own update. Every attempt carries the same event id, so the service starts at most one run.
     *
     * @param string $reason Trigger provenance.
     * @param \core\http_client|null $client Injected for testing.
     * @return bool True when the trigger is settled (accepted, or given up after MAX_ATTEMPTS).
     */
    public static function fire_with_retry(string $reason, ?\core\http_client $client = null): bool {
        $name = 'pending_' . $reason;
        $pending = json_decode((string) get_config('local_testballoon', $name), true);
        $eventid = (string) ($pending['id'] ?? bin2hex(random_bytes(16)));
        $attempts = (int) ($pending['attempts'] ?? 0) + 1;
        if (self::fire($reason, $client, $eventid) || $attempts >= self::MAX_ATTEMPTS) {
            unset_config($name, 'local_testballoon');
            return true;
        }
        set_config($name, json_encode(['id' => $eventid, 'attempts' => $attempts]), 'local_testballoon');
        return false;
    }

    /**
     * Fire a run-trigger webhook to the dashboard. Returns true on a 2xx acknowledgement; false when
     * unconfigured or on any transport error.
     *
     * @param string $reason Trigger provenance.
     * @param \core\http_client|null $client Injected for testing.
     * @param string $eventid Event id of a repeated trigger, empty for a new one.
     * @return bool
     */
    public static function fire(string $reason, ?\core\http_client $client = null, string $eventid = ''): bool {
        global $CFG;
        $uuid = trim((string) get_config('local_testballoon', 'uuid'));
        $base = rtrim(trim((string) get_config('local_testballoon', 'controlplane_url')), '/');
        if ($uuid === '' || $base === '') {
            return false;
        }
        $payload = [
            'v' => 1,
            'event_id' => $eventid !== '' ? $eventid : bin2hex(random_bytes(16)),
            'reason' => $reason,
            'pid' => hash('sha256', $uuid),
            'wwwroot' => (string) $CFG->wwwroot,
            'ts' => time(),
        ];
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = 'sha256=' . hash_hmac('sha256', $body, self::signing_key($uuid));
        $client = $client ?? new \core\http_client();
        try {
            $response = $client->post($base . self::PATH, [
                'headers' => ['Content-Type' => 'application/json', 'X-TB-Signature' => $signature],
                'body' => $body,
                'timeout' => 20,
            ]);
            $code = $response->getStatusCode();
            // A dashboard that could not start anything says so; the same event may be sent again.
            $answer = json_decode((string) $response->getBody(), true);
            return $code >= 200 && $code < 300 && ($answer['accepted'] ?? true) !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The trigger-signing subkey derived from the pairing code (never the raw secret on the wire).
     *
     * @param string $uuid Pairing UUID.
     * @return string
     */
    private static function signing_key(string $uuid): string {
        return hash_hmac('sha256', self::SIGNING_LABEL, $uuid);
    }
}
