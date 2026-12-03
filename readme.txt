=== 🩺 WP Cron Doctor ===

![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759B?logo=wordpress&logoColor=white) ![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white) ![GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg) ![Version 2.0.0](https://img.shields.io/badge/Version-2.0.0-6C5CE7)

Contributors: zaman1100
Tags: cron, wp-cron, action-scheduler, diagnostics, monitoring
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 2.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

**Know when scheduled tasks stop.** WP Cron Doctor checks WP-Cron and Action Scheduler, explains common failures, and gives you practical ways to investigate and fix them.

== ✨ Keep WordPress cron in good health ==

Scheduled tasks handle important work behind the scenes: publishing posts, sending emails, processing orders, and running plugin jobs. When cron stalls, the cause can be hard to spot.

WP Cron Doctor gives you a **clear health overview**, a **searchable event browser**, **execution history**, and actionable diagnostics in **Tools > Cron Doctor**.

= 🔎 Find the cause =

* See a **health score** and an OK, Warning, or Critical status.
* Confirm cron is running with the **plugin's own hourly event**.
* Get explanations for common loopback failures, including authentication, firewall, DNS, SSL, timeout, and maintenance mode issues.
* Check whether a **server-side cron runner is missing** when DISABLE_WP_CRON is enabled.
* Find overdue, duplicate, orphaned, and invalid scheduled events.
* See which hooks are failing and which plugin or theme owns them.
* Review Action Scheduler tasks that are overdue, recently failed, or stuck.

= 🛠️ Investigate and take action =

* Browse, search, and filter scheduled events.
* Run an event now, delete an event, or review orphaned events before cleanup.
* Track hook duration, memory use, and failures in the execution log.
* Use the server cron assistant for copy-ready crontab and wp-config examples.
* Download a support report that excludes configured secrets and event arguments.
* Run checks from WP-CLI: **wp cron-doctor status**, **wp cron-doctor check**, **wp cron-doctor events**, **wp cron-doctor clean**, and **wp cron-doctor report**.
* Review multiple sites from the multisite network overview.

= 🔔 Get notified =

* Receive email alerts when problems appear, worsen, or recover.
* Send alerts to a Slack-, Discord-, or other JSON-webhook-compatible endpoint.
* Configure a heartbeat ping for services such as Healthchecks.io or Uptime Kuma.
* Check a token-protected health endpoint that returns HTTP 200 or 503.
* Get a weekly email digest, Site Health test, dashboard widget, and admin bar indicator.

== 🚀 Installation ==

1. Upload the plugin files to **/wp-content/plugins/wp-cron-doctor/**.
2. Activate WP Cron Doctor from the Plugins screen.
3. Open **Tools > Cron Doctor** to review your site's status.

== ❓ Frequently Asked Questions ==

= Does WP Cron Doctor replace WP-Cron? =

No. It monitors and diagnoses scheduled tasks. It can help you configure a server-side runner, but it does not replace WordPress cron.

= Does it run a loopback request on every page load? =

No. The loopback check is cached, and normal front-end requests perform only a lightweight shutdown check. The full diagnosis is stored without autoloading it on every request.

= What information does the execution log keep? =

It keeps the hook name, duration, memory change, result, and a short fatal-error message when available. It retains up to 300 runs. Event arguments are not logged, and are hidden in the admin by default because they can contain personal data.

= Why does an event show as having no callback? =

The hook has no callback registered in the current request. This can happen after a plugin is removed, but some callbacks are registered only in specific contexts. Review an event before deleting it.

= What happens when I clean orphaned events? =

Events for hooks without a currently registered callback are removed. Review the list first; a hook that is registered only in a specific context may look orphaned during another request.

== 📋 Changelog ==

= 2.0.0 =
* Improved cron health checks so the plugin's own loopback request cannot hide a stopped cron.
* Detects when DISABLE_WP_CRON is enabled but no server-side runner is processing events.
* Corrected Action Scheduler counts and added stuck-action reporting.
* Prevented manual refreshes from filling the history; history now records changes and periodic snapshots.
* Detects when the monitor itself has gone stale and can re-check from the admin.
* Added the events browser, execution log with crash attribution, health score, server cron assistant, support report, WP-CLI commands, health endpoint, heartbeat ping, webhook alerts, additional email recipients, admin bar indicator, multisite overview, and developer hooks.
* Improved alert recovery messages, loopback error classification, settings feedback, and storage of diagnostic state.

= 1.1.0 =
* Added a finding for WP-Cron that has not executed, summary cards, redesigned history, and a read-only dashboard widget.

= 1.0.0 =
* Initial release.

== ⬆️ Upgrade Notice ==

= 2.0.0 =
The daily snapshot is replaced by an hourly check. Your settings are preserved.
