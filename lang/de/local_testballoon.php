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

/**
 * German strings for local_testballoon.
 *
 * @package    local_testballoon
 * @copyright  2026 Hauber GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['check'] = 'Prüfung';
$string['check_configured'] = 'Konfiguration';
$string['check_configured_missing'] = 'Trage Kopplungscode und Dashboard-Adresse in den Einstellungen ein.';
$string['check_configured_ok'] = 'Kopplungscode und Dashboard-Adresse sind gesetzt.';
$string['check_domain'] = 'Domain bestätigt';
$string['check_domain_confirmed'] = 'Diese Domain ist mit deinem Dashboard gekoppelt.';
$string['check_domain_moved'] = 'Dieses Moodle wurde unter {$a} gekoppelt und hat jetzt eine andere Adresse, zum Beispiel weil es eine Kopie ist. Es sendet nichts an das Dashboard. Zum Koppeln erzeuge im Dashboard einen Code für die neue Domain und trage ihn in den Einstellungen ein.';
$string['check_domain_pending'] = 'Noch nicht gekoppelt. Trage Adresse und Code ein und speichere.';
$string['check_domain_refused'] = 'Das Dashboard kennt diese Kopplung nicht mehr. Erzeuge dort einen neuen Kopplungscode und trage ihn in den Einstellungen ein.';
$string['check_identity'] = 'Kennung der Kopplung';
$string['check_identity_none'] = 'Noch kein Kopplungscode eingetragen.';
$string['check_settings_dashboard'] = 'Werden im Dashboard gemacht, zuletzt abgeholt: {$a}';
$string['check_settings_local'] = 'Die Einstellungen konnten noch nicht vom Dashboard abgerufen werden.';
$string['check_versions_pending'] = 'Noch nicht übertragen. Das passiert beim nächsten Cron-Lauf nach der Kopplung.';
$string['check_versions_sent'] = 'Zuletzt übertragen: {$a}';
$string['connection'] = 'Verbindung';
$string['controlplaneurl'] = 'Dashboard-Adresse';
$string['controlplaneurl_desc'] = 'Die Adresse deines TestBalloon-Dashboards, so wie sie dort neben dem Kopplungscode steht.';
$string['detail'] = 'Detail';
$string['level_error'] = 'Problem';
$string['level_ok'] = 'OK';
$string['level_warn'] = 'Aktion nötig';
$string['pairing'] = 'Kopplung';
$string['pairing_desc'] = 'Verbinde dieses Moodle mit deinem TestBalloon-Dashboard. Erzeuge dort unter „Allgemeine Einstellungen“ einen Kopplungscode, trage ihn hier zusammen mit der Dashboard-Adresse ein und speichere. Alles Weitere, zum Beispiel Testläufe nach einem Update, stellst du danach im Dashboard ein.';
$string['pairnow'] = 'Jetzt koppeln';
$string['pluginname'] = 'TestBalloon';
$string['preflight'] = 'Vorabprüfungen';
$string['privacy:metadata:dashboard'] = 'Das Plugin TestBalloon sendet Angaben zu dieser Website an das TestBalloon-Dashboard, mit dem ein Administrator sie gekoppelt hat. Angaben zu Nutzern sind nicht dabei.';
$string['privacy:metadata:dashboard:versions'] = 'Die Version von Moodle sowie Namen und Versionen der zusätzlichen Plugins, wenn die Versionsprüfung eingeschaltet ist.';
$string['privacy:metadata:dashboard:wwwroot'] = 'Die Adresse dieser Website und die Version dieses Plugins.';
$string['settings'] = 'Einstellungen';
$string['state'] = 'Zustand';
$string['status'] = 'Status';
$string['status_blocked'] = 'Die Sicherheitseinstellungen dieses Moodle sperren die Dashboard-Adresse. Das ist bei Adressen im eigenen Netz oder mit eigenem Port üblich. Erlaube sie in der Website-Administration unter „HTTP-Sicherheit“ und versuche es erneut.';
$string['status_confirmed'] = 'Dieses Moodle ist mit deinem TestBalloon-Dashboard gekoppelt.';
$string['status_nodashboard'] = 'Unter dieser Adresse gibt es kein TestBalloon-Dashboard. Kopiere die Adresse, die im Dashboard neben dem Kopplungscode steht.';
$string['status_notconfigured'] = 'Trage zuerst Kopplungscode und Dashboard-Adresse ein.';
$string['status_rejected'] = 'Das Dashboard hat die Kopplung nicht bestätigt. Prüfe den Kopplungscode und ob er für diese Domain erzeugt wurde.';
$string['status_unknowncode'] = 'Das Dashboard kennt diesen Kopplungscode nicht. Prüfe, ob du ihn vollständig kopiert hast. Ein neuer Code oder „Trennen“ im Dashboard macht den alten ungültig: Erzeuge dort dann einen neuen.';
$string['status_unreachable'] = 'Das Dashboard war nicht erreichbar. Prüfe die Dashboard-Adresse und versuche es erneut.';
$string['status_wrongdomain'] = 'Der Kopplungscode gehört zu einer anderen Adresse. Dieses Moodle hat die Adresse {$a}. Sie muss mit https:// beginnen und zu der Domain gehören, die du im Dashboard für diesen Code gewählt hast.';
$string['task_check_and_trigger'] = 'Einstellungen, Versionen und Updates für das TestBalloon-Dashboard';
$string['to_dashboard'] = 'Zum Dashboard';
$string['uuid'] = 'Kopplungscode';
$string['uuid_desc'] = 'Der Code aus deinem TestBalloon-Dashboard. Er wird dort nur einmal angezeigt. Behandle ihn wie ein Passwort.';
$string['versions'] = 'Versionsprüfung';
