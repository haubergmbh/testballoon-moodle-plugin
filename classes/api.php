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
 * Public API of the TestBalloon companion plugin (customer-side).
 *
 * The plugin is a facilitator, never a test executor: it pairs this Moodle with a TestBalloon dashboard using a pairing
 * code (config `uuid`), reports versions and updates, and shows its state on a status page. Tests always run outside.
 *
 * It proves possession of the code by fetching a nonce and posting back HMAC(nonce); the code never travels
 * (only the non-secret pairing id `SHA256(code)` does). The answer carries the text that proves the domain,
 * which proof.php then serves.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api {
    /** @var string Config store component. */
    private const COMPONENT = 'local_testballoon';

    /** @var string Dashboard path that issues a pairing nonce (GET ?pid=). */
    private const PATH_NONCE = '/api/public/companion/nonce';

    /** @var string Dashboard path that confirms the pairing (POST). */
    private const PATH_CONFIRM = '/api/public/companion/confirm';

    /**
     * The pairing code (shared secret + domain proof), trimmed; '' when unset.
     *
     * @return string
     */
    public static function uuid(): string {
        return trim((string) get_config(self::COMPONENT, 'uuid'));
    }

    /**
     * The non-secret pairing identity `SHA256(uuid)`, used to look up the record on the dashboard
     * without transmitting the UUID; '' when unpaired.
     *
     * @return string
     */
    public static function pairing_id(): string {
        $uuid = self::uuid();
        return $uuid === '' ? '' : hash('sha256', $uuid);
    }

    /**
     * The dashboard address as scheme, host and port; '' when unset. People paste the page they are on, or leave out https://.
     *
     * @return string
     */
    public static function controlplane_url(): string {
        $url = trim((string) get_config(self::COMPONENT, 'controlplane_url'));
        if ($url === '') {
            return '';
        }
        $parts = parse_url(preg_match('~^https?://~i', $url) ? $url : 'https://' . $url);
        if (empty($parts['host'])) {
            return rtrim($url, '/');
        }
        return strtolower($parts['scheme'] . '://' . $parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * Whether the plugin is configured enough to attempt a handshake (UUID + dashboard URL).
     *
     * @return bool
     */
    public static function is_configured(): bool {
        return self::uuid() !== '' && self::controlplane_url() !== '';
    }

    /**
     * Identifies the entered address and code, without revealing the code.
     *
     * @return string
     */
    public static function pairing_fingerprint(): string {
        return sha1(self::pairing_id() . self::controlplane_url());
    }

    /**
     * A plain link to the dashboard; the user signs in there as usual.
     *
     * @return string
     */
    public static function dashboard_link(): string {
        $url = clean_param(self::controlplane_url(), PARAM_URL);
        return $url === '' ? '' : \html_writer::link($url, get_string('to_dashboard', self::COMPONENT), [
            'class' => 'btn btn-outline-primary btn-sm',
            'target' => '_blank',
            'rel' => 'noopener noreferrer',
        ]);
    }

    /**
     * Pair after the settings were saved: with a changed address or code, or when the last attempt failed.
     *
     * @param \core\http_client|null $client Injected for testing.
     * @return array{status: string, message: string}|null Null when nothing was due.
     */
    public static function pair_if_due(?\core\http_client $client = null): ?array {
        if (!self::is_configured()) {
            set_config('domainconfirmed', 0, self::COMPONENT);
            return null;
        }
        if (self::is_domain_confirmed() && get_config(self::COMPONENT, 'paired_for') === self::pairing_fingerprint()) {
            return null;
        }
        return self::pair($client);
    }

    /**
     * Whether the dashboard confirmed the pairing for this very address. A copy of the site at another address is not paired:
     * it would report its versions and start runs in the name of the original.
     *
     * @return bool
     */
    public static function is_domain_confirmed(): bool {
        return get_config(self::COMPONENT, 'domainconfirmed') && !self::is_moved();
    }

    /**
     * Whether this site was paired at another address, so it is a copy or has moved.
     *
     * @return bool
     */
    public static function is_moved(): bool {
        global $CFG;
        $site = (string) get_config(self::COMPONENT, 'paired_site');
        return $site !== '' && $site !== $CFG->wwwroot;
    }

    /**
     * Whether the paired dashboard offers a function, for example versions or updates (runs after an update of Moodle).
     *
     * @param string $feature Name as used by the dashboard.
     * @return bool
     */
    public static function supports(string $feature): bool {
        return in_array($feature, explode(',', (string) get_config(self::COMPONENT, 'features')), true);
    }

    /**
     * Keep the functions the dashboard named in an answer.
     *
     * @param array $answer Decoded answer of the dashboard.
     * @return void
     */
    public static function remember_features(array $answer): void {
        $features = array_filter(
            is_array($answer['features'] ?? null) ? $answer['features'] : [],
            static fn($feature): bool => is_string($feature) && preg_match('/^[a-z_]{1,32}$/D', $feature) === 1
        );
        set_config('features', implode(',', $features), self::COMPONENT);
    }

    /**
     * The origin proof for a given nonce: HMAC-SHA256(nonce) keyed with the pairing code. Returns ''
     * when unpaired. Never exposes the UUID — only a keyed digest of the server-issued nonce.
     *
     * @param string $nonce Server-issued challenge nonce.
     * @return string Lowercase hex digest, or '' when unpaired/nonce-less.
     */
    public static function challenge_response(string $nonce): string {
        $uuid = self::uuid();
        if ($uuid === '' || $nonce === '') {
            return '';
        }
        return hash_hmac('sha256', $nonce, $uuid);
    }

    /**
     * The text this site serves to prove its domain (proof.php); '' until the pairing is confirmed.
     *
     * @return string
     */
    public static function domain_proof(): string {
        return self::is_domain_confirmed() ? (string) get_config(self::COMPONENT, 'domainproof') : '';
    }

    /**
     * Perform the push-only pairing handshake:
     *  1. GET a fresh nonce from the dashboard (identified by the pairing id).
     *  2. POST {pid, nonce, proof=HMAC(nonce), wwwroot} back; the dashboard recomputes the proof
     *     and, on a match with the FQDN it minted the UUID for, confirms the binding.
     * On success the domain is marked confirmed. Only a refusal ends an existing pairing, not a dashboard that is down.
     *
     * @param \core\http_client|null $client Injected for testing (MockHandler); defaults to a real client.
     * @return array{status: string, message: string} Machine status ('ok'|'error') plus a display message.
     */
    public static function pair(?\core\http_client $client = null): array {
        global $CFG;
        if (!self::is_configured()) {
            return ['status' => 'error', 'message' => get_string('status_notconfigured', self::COMPONENT)];
        }
        $uuid = self::uuid();
        $pid = hash('sha256', $uuid);
        $base = self::controlplane_url();
        $client = $client ?? new \core\http_client();
        $fail = static function (string $reason, bool $keep = false, string $a = ''): array {
            $message = get_string('status_' . $reason, self::COMPONENT, $a);
            $keep = $keep && self::is_domain_confirmed()
                && get_config(self::COMPONENT, 'paired_for') === self::pairing_fingerprint();
            self::record_handshake($keep, $message);
            return ['status' => 'error', 'message' => $message];
        };
        try {
            $nonceresponse = $client->get($base . self::PATH_NONCE, [
                'query' => ['pid' => $pid],
                'timeout' => 10,
                'http_errors' => false,
            ]);
            if ($nonceresponse->getStatusCode() >= 500) {
                return $fail('unreachable', true);
            }
            $noncedata = json_decode((string) $nonceresponse->getBody(), true);
            $nonce = is_array($noncedata) ? trim((string) ($noncedata['nonce'] ?? '')) : '';
            if ($nonce === '') {
                // A dashboard answers in JSON, whatever else is at the address does not.
                return is_array($noncedata) ? $fail('unknowncode') : $fail('nodashboard', true);
            }

            $confirmresponse = $client->post($base . self::PATH_CONFIRM, [
                'json' => [
                    'pid' => $pid,
                    'nonce' => $nonce,
                    'proof' => hash_hmac('sha256', $nonce, $uuid),
                    'wwwroot' => (string) $CFG->wwwroot,
                ],
                'timeout' => 10,
                'http_errors' => false,
            ]);
            if ($confirmresponse->getStatusCode() >= 500) {
                return $fail('unreachable', true);
            }
            $confirmdata = json_decode((string) $confirmresponse->getBody(), true);
            if (!is_array($confirmdata)) {
                return $fail('nodashboard', true);
            }
            if (empty($confirmdata['confirmed'])) {
                set_config('domainproof', '', self::COMPONENT);
                return ($confirmdata['error'] ?? '') === 'wrong domain'
                    ? $fail('wrongdomain', false, (string) $CFG->wwwroot) : $fail('rejected');
            }
            $text = is_string($confirmdata['proof'] ?? null) ? $confirmdata['proof'] : '';
            set_config('domainproof', preg_match('/^[A-Za-z0-9]{1,64}$/D', $text) ? $text : '', self::COMPONENT);
            self::remember_features($confirmdata);
            set_config('paired_for', self::pairing_fingerprint(), self::COMPONENT);
            set_config('paired_site', (string) $CFG->wwwroot, self::COMPONENT);
            unset_config('sync_refused', self::COMPONENT);
            self::record_handshake(true, '');
            sync::run($client);
            return ['status' => 'ok', 'message' => get_string('status_confirmed', self::COMPONENT)];
        } catch (\Throwable $e) {
            // Never persist the exception verbatim (it may echo URLs/params) — a generic marker only.
            return $fail(self::is_blocked_here($base) ? 'blocked' : 'unreachable', true);
        }
    }

    /**
     * Whether the security settings of this Moodle forbid requests to the address, as they do by default for private networks and
     * other ports than 80 and 443.
     *
     * @param string $url
     * @return bool
     */
    private static function is_blocked_here(string $url): bool {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        // Moodle also calls a name blocked that does not exist.
        $exists = filter_var($host, FILTER_VALIDATE_IP) || gethostbynamel($host);
        return $exists && (new \core\files\curl_security_helper())->url_is_blocked($url);
    }

    /**
     * Whether this site is paired and, if not, why.
     *
     * @return string
     */
    public static function pairing_state(): string {
        if (self::is_configured() && self::is_domain_confirmed()) {
            return get_string('check_domain_confirmed', self::COMPONENT);
        }
        if (self::is_configured() && self::is_moved()) {
            return get_string('check_domain_moved', self::COMPONENT, (string) get_config(self::COMPONENT, 'paired_site'));
        }
        $error = self::is_configured() ? (string) get_config(self::COMPONENT, 'lasterror') : '';
        return $error !== '' ? $error : get_string('check_domain_pending', self::COMPONENT);
    }

    /**
     * Persist the outcome of a handshake attempt (confirmation flag, timestamp, last message).
     *
     * @param bool $confirmed Whether the dashboard confirmed the binding.
     * @param string $message A non-sensitive status message ('' clears it).
     * @return void
     */
    private static function record_handshake(bool $confirmed, string $message): void {
        set_config('domainconfirmed', $confirmed ? 1 : 0, self::COMPONENT);
        set_config('lasthandshake', time(), self::COMPONENT);
        set_config('lasterror', $message, self::COMPONENT);
    }

    /**
     * Preflight checks for the status page. Each check carries a machine key, a traffic-light level
     * ('ok'|'warn'|'error') and a display label/detail.
     *
     * @return array<int, array{key: string, level: string, label: string, detail: string}>
     */
    public static function preflight(): array {
        $checks = [];

        $configured = self::is_configured();
        $checks[] = [
            'key' => 'configured',
            'level' => $configured ? 'ok' : 'error',
            'label' => get_string('check_configured', self::COMPONENT),
            'detail' => $configured
                ? get_string('check_configured_ok', self::COMPONENT)
                : get_string('check_configured_missing', self::COMPONENT),
        ];

        $refused = self::is_domain_confirmed() && get_config(self::COMPONENT, 'sync_refused');
        $checks[] = [
            'key' => 'domain',
            'level' => $refused ? 'error' : (!$configured || !self::is_domain_confirmed() ? 'warn' : 'ok'),
            'label' => get_string('check_domain', self::COMPONENT),
            'detail' => $refused ? get_string('check_domain_refused', self::COMPONENT) : self::pairing_state(),
        ];

        $checks[] = [
            'key' => 'identity',
            'level' => $configured ? 'ok' : 'warn',
            'label' => get_string('check_identity', self::COMPONENT),
            'detail' => $configured
                ? self::pairing_id()
                : get_string('check_identity_none', self::COMPONENT),
        ];

        if (self::is_domain_confirmed()) {
            $controlled = sync::is_controlled();
            $time = (int) get_config(self::COMPONENT, 'sync_time');
            $checks[] = [
                'key' => 'settings',
                'level' => !$controlled || time() - $time < DAYSECS ? 'ok' : 'warn',
                'label' => get_string('settings', self::COMPONENT),
                'detail' => $controlled
                    ? get_string('check_settings_dashboard', self::COMPONENT, userdate($time))
                    : get_string('check_settings_local', self::COMPONENT),
            ];
        }

        if (versions::is_enabled()) {
            $sent = (int) get_config(self::COMPONENT, 'versions_sent');
            $checks[] = [
                'key' => 'versions',
                'level' => time() - $sent < 2 * DAYSECS ? 'ok' : 'warn',
                'label' => get_string('versions', self::COMPONENT),
                'detail' => $sent
                    ? get_string('check_versions_sent', self::COMPONENT, userdate($sent))
                    : get_string('check_versions_pending', self::COMPONENT),
            ];
        }

        return $checks;
    }
}
