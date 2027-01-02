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
 * Fetches the settings made in the dashboard. This Moodle always asks; the dashboard never calls it.
 *
 * An answer is used only when it is signed with the pairing code and belongs to this very request. Only the settings
 * named here are taken over, each within its own limits, so an answer can neither change the pairing nor run anything.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync {
    /** @var string Dashboard path that hands out the settings. */
    private const PATH = '/api/public/companion/sync';

    /** @var string Label of the subkey that signs the request. */
    private const SIGNING_LABEL = 'tb-sync-v1';

    /** @var string Label of the subkey that signs the answer. */
    private const ANSWER_LABEL = 'tb-sync-answer-v1';

    /** @var int Longest accepted answer in bytes. */
    private const MAX_BYTES = 65536;

    /** @var string[] Switches: name in the dashboard => name of the setting here. */
    private const SWITCHES = [
        'versions' => 'versions_enabled',
        'run_on_update' => 'trigger_on_update',
    ];

    /**
     * Whether the paired dashboard makes the settings. False with an older dashboard: the settings of this Moodle apply then.
     *
     * @return bool
     */
    public static function is_controlled(): bool {
        return self::revision() > 0;
    }

    /**
     * Fetch and take over the settings.
     *
     * @param \core\http_client|null $client Injected for testing.
     * @return bool False when there was no valid answer; everything stays as it was then.
     */
    public static function run(?\core\http_client $client = null): bool {
        if (!api::is_configured() || !api::is_domain_confirmed()) {
            return false;
        }
        $revision = self::revision();
        $request = [
            'v' => 1,
            'pid' => api::pairing_id(),
            'ts' => time(),
            'plugin' => (string) \core_plugin_manager::instance()->get_plugin_info('local_testballoon')->release,
            'rev' => $revision,
        ];
        if ($revision === 0) {
            $request['current'] = self::current();
        }
        $body = json_encode($request, JSON_UNESCAPED_SLASHES);
        $signature = self::sign(self::SIGNING_LABEL, $body);
        $client = $client ?? new \core\http_client();
        try {
            $response = $client->post(api::controlplane_url() . self::PATH, [
                'headers' => ['Content-Type' => 'application/json', 'X-TB-Signature' => $signature],
                'body' => $body,
                'timeout' => 10,
                'http_errors' => false,
            ]);
            $code = $response->getStatusCode();
            $raw = (string) $response->getBody();
        } catch (\Throwable $e) {
            return false;
        }
        if ($code === 404) {
            // An older dashboard: the settings on this Moodle apply.
            set_config('sync_rev', 0, 'local_testballoon');
            return false;
        }
        if ($code === 403 && (json_decode($raw, true)['error'] ?? '') === 'rejected') {
            // Unpaired there or replaced by a newer code. Only shown: the settings and the domain proof stay.
            set_config('sync_refused', 1, 'local_testballoon');
            return false;
        }
        if (
            $code !== 200 || strlen($raw) > self::MAX_BYTES
            || !hash_equals(self::sign(self::ANSWER_LABEL, $raw), $response->getHeaderLine('X-TB-Signature'))
        ) {
            return false;
        }
        $answer = json_decode($raw, true);
        if (
            !is_array($answer) || ($answer['v'] ?? null) !== 1 || ($answer['re'] ?? null) !== hash('sha256', $signature)
            || !is_int($answer['rev'] ?? null) || $answer['rev'] < 1 || !is_array($answer['settings'] ?? null)
        ) {
            return false;
        }
        unset_config('sync_refused', 'local_testballoon');
        api::remember_features($answer);
        self::apply($answer['settings']);
        set_config('sync_rev', $answer['rev'], 'local_testballoon');
        set_config('sync_target', api::pairing_fingerprint(), 'local_testballoon');
        set_config('sync_time', time(), 'local_testballoon');
        return true;
    }

    /**
     * The revision of the settings in use, 0 when none came from the paired dashboard.
     *
     * @return int
     */
    private static function revision(): int {
        return get_config('local_testballoon', 'sync_target') === api::pairing_fingerprint()
            ? (int) get_config('local_testballoon', 'sync_rev') : 0;
    }

    /**
     * The settings made on this Moodle so far, for the first request.
     *
     * @return array<string, bool>
     */
    private static function current(): array {
        $current = [];
        foreach (self::SWITCHES as $name => $setting) {
            $current[$name] = (bool) get_config('local_testballoon', $setting);
        }
        return $current;
    }

    /**
     * Take over the known settings; everything else in the answer is ignored.
     *
     * @param array $settings Settings from a verified answer.
     * @return void
     */
    private static function apply(array $settings): void {
        foreach (self::SWITCHES as $name => $setting) {
            if (is_bool($settings[$name] ?? null)) {
                self::store($setting, (int) $settings[$name]);
            }
        }
    }

    /**
     * Store a changed setting and note it in the report of configuration changes.
     *
     * @param string $setting Name of the setting.
     * @param int $value New value.
     * @return void
     */
    private static function store(string $setting, int $value): void {
        $old = (string) get_config('local_testballoon', $setting);
        if ($old !== (string) $value) {
            set_config($setting, $value, 'local_testballoon');
            add_to_config_log($setting, $old, (string) $value, 'local_testballoon');
        }
    }

    /**
     * Signature over a text with a subkey of the pairing code.
     *
     * @param string $label One label per purpose.
     * @param string $text Signed text.
     * @return string
     */
    private static function sign(string $label, string $text): string {
        return 'sha256=' . hash_hmac('sha256', $text, hash_hmac('sha256', $label, api::uuid()));
    }
}
