# TestBalloon (local_testballoon)

Connects a Moodle site with a TestBalloon dashboard. The dashboard tests websites for function, accessibility, speed, security and
search engines. With this plugin it knows which versions run on your site, and it can test the site after every update of Moodle.

- **Test run after an update:** the plugin tells the dashboard when Moodle has been updated, and the dashboard starts the tests you chose.
- **Version check:** the dashboard shows whether Moodle and your additional plugins are up to date.
- **Proof of the domain:** the dashboard only tests sites that belong to you. A paired site needs no extra file for that.

The plugin runs no tests itself. They run in the dashboard, outside your Moodle server.

## What you need

- Moodle 4.5 to 5.3, reachable over HTTPS under its own domain
- A TestBalloon dashboard that your Moodle server can reach over HTTPS

**The plugin does nothing without a dashboard.** The [TestBalloon dashboard](https://github.com/haubergmbh/testballoon) is free, open source
software. You run it on your own server with Docker and need no account and no key from us. How to install it: <https://docs.testballoon.com>

## Installation

1. Download `local_testballoon-0.11.1.zip` from the [releases](https://github.com/haubergmbh/testballoon-moodle-plugin/releases). Do not use the
   "Source code" archives, their folder has the wrong name. Install the ZIP under *Site administration > Plugins > Install plugins*, or copy the content to `local/testballoon`
   (Moodle 5.1 and later: `public/local/testballoon`) and open *Site administration > Notifications*.
2. Create a pairing code in your dashboard under *General settings*.
3. Enter the dashboard address and the code under *Site administration > Plugins > Local plugins > TestBalloon > Settings* and save.

Saving pairs the site. *TestBalloon > Status* shows whether it worked. Everything else is set in the dashboard. The plugin needs a
running cron.

## What is sent, and where

The plugin talks only to the dashboard address you enter, and it always starts the connection itself. It sends no data about users:

- the address of the site and the version of this plugin
- that Moodle was updated, if you switch on test runs after an update
- the versions of Moodle and of additional plugins, if you switch on the version check

The pairing code is never sent, requests are signed with it. The dashboard cannot send commands: the plugin takes over only two switches
from it, the version check and the runs after an update. Changes appear in the report of configuration changes.

A pairing holds for one site address. A copy of the site, for example for staging, sends nothing until it gets a pairing code of its own.

While the site is paired, `/local/testballoon/proof.php` shows a public text that proves the domain. It is no secret.

## Tests

`vendor/bin/phpunit --testsuite local_testballoon_testsuite`

## Help

- Documentation: <https://docs.testballoon.com>
- Report a problem: <https://github.com/haubergmbh/testballoon-moodle-plugin/issues>
- Questions: <contact@testballoon.com>
- Security problems, please not as a public issue: <contact@testballoon.com>

## License

Copyright 2026 Hauber GmbH. GNU GPL v3 or later, see [LICENSE](LICENSE).

TestBalloon is not affiliated with or endorsed by Moodle Pty Ltd. Moodle is a registered trademark of Moodle Pty Ltd.
