=== WP Cron Doctor ===
Contributors: zaman1100
Tags: cron, wp-cron, action-scheduler, diagnostics, monitoring
Requires at least: 6.2
Tested up to: 7.1
Stable tag: 2.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Monitor WordPress cron, find out exactly why it fails, manage scheduled events, and get alerted before tasks silently stop running.

== Description ==

WP Cron Doctor watches WP-Cron and Action Scheduler, explains what is wrong in plain language, and gives you the tools to fix it.

= Diagnosis =

* Health score (0-100) and a status of OK, Warning or Critical
* Proof that cron really runs: the plugin's own hourly event, not a self-inflicted loopback request
* Loopback failures explained by cause (HTTP auth, firewall, DNS, SSL, timeout, maintenance mode) with a specific fix
* Detects a missing server cron when DISABLE_WP_CRON is set
* Overdue events grouped by hook, with the owning plugin
* Duplicate events, orphaned events, invalid schedules and a bloated cron option
* Other code that filters or short-circuits cron
* Action Scheduler: past-due, recent failures and stuck actions, with real counts

= Tools =

* Events browser: every scheduled event with owner, schedule, next run; search, filter, run now, delete, clean orphans
* Execution log: duration, memory and result of each hook, and which hook crashed PHP (with the fatal error)
* Server cron setup assistant with copy-paste crontab and wp-config lines
* Support report download (no secrets, no event arguments)
* WP-CLI: `wp cron-doctor status | check | events | clean | report`
* Multisite network overview

= Alerts and monitoring =

* State-based alerts: problem appears, new problem, reminder, recovery
* Email (several recipients) and Slack/Discord-compatible webhook
* Heartbeat ping for dead-man's-switch services (Healthchecks.io, Uptime Kuma)
* Token-protected health endpoint for uptime monitors (HTTP 200 / 503)
* The monitor notices when it has gone stale, because a dead cron also silences a cron-based monitor
* Weekly digest, Site Health test, dashboard widget and admin bar indicator

== Installation ==

1. Upload the plugin to `/wp-content/plugins/wp-cron-doctor/`.
2. Activate the plugin through the Plugins screen.
3. Open Tools > Cron Doctor.

== Frequently Asked Questions ==

= Does the plugin replace wp-cron? =

No. Cron Doctor diagnoses cron execution and can recommend a server-side runner.

= Will it slow down my site? =

No. Front-end requests only run a tiny shutdown check. The execution log is attached only inside real cron requests and only for hooks that are due. The full diagnosis is stored without autoload.

= What does the execution log store? =

Hook name, duration, memory delta and result, for the last 300 runs. Event arguments are never logged and are hidden in the admin by default.

= Why would an event show as "no callback"? =

Its hook has no code attached in the current request. Usually a plugin was removed, but hooks registered only in some contexts can look orphaned, so review before deleting.

== Changelog ==

= 2.0.0 =
* Fixed: the plugin's own loopback request refreshed the cron heartbeat, hiding a stopped cron. Proof of life is now the plugin's own hourly event.
* Fixed: DISABLE_WP_CRON was a permanent warning even with a working server cron; a missing server cron is now detected properly.
* Fixed: Action Scheduler counts were capped at 100 and counted old failures forever; now real counts over 7 days, plus stuck actions.
* Fixed: manual refreshes filled the history; history now records changes and one point per day.
* Fixed: the monitor depended on the thing it monitors; it now flags itself as stale and re-checks from the admin.
* Fixed: "Settings saved" was not shown; the stuck-lock advice was wrong (WordPress ignores stale locks).
* Improved: alerts are state based with recovery messages; loopback errors are classified; the diagnosis state is no longer autoloaded; plugin events are checked only on its own screens.
* New: Events browser, execution log with crash attribution, health score, Tools tab with server cron assistant, support report, WP-CLI commands, health endpoint, heartbeat ping, webhook alerts, extra recipients, admin bar indicator, multisite overview, developer hooks.

= 1.1.0 =
* New: "WP-Cron has not executed" finding, summary cards, redesigned History, read-only dashboard widget.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 2.0.0 =
Major update. The daily snapshot is replaced by an hourly check; settings are kept.
