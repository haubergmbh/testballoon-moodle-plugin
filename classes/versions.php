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
 * Reports the version of this Moodle and of its additional plugins to the dashboard, once a day.
 *
 * Off until an administrator switches it on; switching it off sends one empty report, which deletes the data there.
 * The dashboard compares the versions with moodle.org, this Moodle asks nobody.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class versions {
    /** @var string Dashboard path that receives the report. */
    private const PATH = '/api/public/companion/versions';

    /** @var string Label separating the signing subkey from the pairing secret. */
    private const SIGNING_LABEL = 'tb-versions-v1';

    /** @var int Most plugins per report (receiver limit). */
    private const MAX_PLUGINS = 500;

    /** @var int Report size to stay below (receiver limit: 65536 bytes). */
    private const MAX_BYTES = 60000;

    /**
     * Whether an administrator switched the report on.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return (bool) get_config('local_testballoon', 'versions_enabled');
    }

    /**
     * This Moodle as installed: version number, release name and branch.
     *
     * @return array{version: string, release: string, branch: string}
     */
    public static function core(): array {
        global $CFG;
        return [
            'version' => (string) $CFG->version,
            'release' => (string) $CFG->release,
            'branch' => (string) moodle_major_version(true),
        ];
    }

    /**
     * The installed plugins that are not part of the Moodle package.
     *
     * @return array<int, array{component: string, name: string, version: string, release: string}>
     */
    public static function additional_plugins(): array {
        $found = [];
        foreach (\core_plugin_manager::instance()->get_plugins() as $plugins) {
            foreach ($plugins as $plugin) {
                if ($plugin->is_standard() || empty($plugin->versiondb)) {
                    continue;
                }
                $found[] = [
                    'component' => (string) $plugin->component,
                    'name' => (string) $plugin->displayname,
                    'version' => (string) $plugin->versiondb,
                    'release' => (string) $plugin->release,
                ];
            }
        }
        return array_slice($found, 0, self::MAX_PLUGINS);
    }

    /**
     * Send the report when it is due: right after switching it on or updating something, then once a day, and an empty one
     * after switching it off.
     *
     * @param \core\http_client|null $client Injected for testing.
     * @return bool False when a report was due but not accepted (the scheduled task tries again).
     */
    public static function sync(?\core\http_client $client = null): bool {
        $enabled = self::is_enabled();
        $sent = (int) get_config('local_testballoon', 'versions_sent');
        if (!$enabled && !$sent) {
            return true;
        }
        if (!api::is_configured() || !api::is_domain_confirmed()) {
            return false;
        }
        $core = $enabled ? self::core() : null;
        $plugins = $enabled ? self::additional_plugins() : [];
        // Pairing and versions of the last report: a change of either is reported at once.
        $versions = array_column($plugins, 'version', 'component');
        $state = sha1(json_encode([api::pairing_id(), api::controlplane_url(), $core, $versions]));
        if ($enabled && get_config('local_testballoon', 'versions_state') === $state && time() - $sent < DAYSECS) {
            return true;
        }
        $body = self::body($core, $plugins);
        $subkey = hash_hmac('sha256', self::SIGNING_LABEL, api::uuid());
        $client = $client ?? new \core\http_client();
        try {
            $response = $client->post(api::controlplane_url() . self::PATH, [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-TB-Signature' => 'sha256=' . hash_hmac('sha256', $body, $subkey),
                ],
                'body' => $body,
                'timeout' => 10,
                'http_errors' => false,
            ]);
            $code = $response->getStatusCode();
            $answer = json_decode((string) $response->getBody(), true);
        } catch (\Throwable $e) {
            return false;
        }
        $accepted = $code === 200 && is_array($answer) && !empty($answer['accepted']);
        // A dashboard that does not know this pairing (any more) holds nothing that could be deleted.
        if (!$accepted && ($enabled || !in_array($code, [403, 404]))) {
            return false;
        }
        if ($accepted) {
            api::remember_features($answer);
        }
        set_config('versions_sent', $enabled ? time() : 0, 'local_testballoon');
        set_config('versions_state', $state, 'local_testballoon');
        return true;
    }

    /**
     * The report as the dashboard expects it. When it would be too long, the names go: the component is enough.
     *
     * @param array|null $core From core(), null takes the last report back.
     * @param array $plugins From additional_plugins().
     * @return string
     */
    private static function body(?array $core, array $plugins): string {
        $report = ['v' => 1, 'pid' => api::pairing_id(), 'ts' => time(), 'core' => $core, 'plugins' => $plugins];
        $flags = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
        $body = json_encode($report, $flags);
        if (strlen($body) > self::MAX_BYTES) {
            $report['plugins'] = array_map(
                static fn(array $p): array => ['component' => $p['component'], 'version' => $p['version']],
                $plugins
            );
            $body = json_encode($report, $flags);
        }
        return $body;
    }
}
