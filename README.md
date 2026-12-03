<div align="center">

# 🩺 WP Cron Doctor

### See what your scheduled tasks are doing.

Monitor **WP-Cron** and **Action Scheduler**, understand failures, and take action from one WordPress dashboard.

[![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/)
[![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![License GPLv2+](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)
[![Version 2.0.0](https://img.shields.io/badge/Version-2.0.0-6C5CE7)](readme.txt)

<br>

| **Diagnose** | **Investigate** | **Monitor** |
|:---:|:---:|:---:|
| Find stalled cron, overdue jobs, and loopback failures | Browse events, inspect hook failures, and clean up carefully | Get alerts and check a token-protected health endpoint |

</div>

---

## At a glance

WP Cron Doctor helps answer three questions:

1. **Is cron running?** A dedicated hourly event provides proof of execution.
2. **What needs attention?** Clear findings cover overdue, duplicate, orphaned, or invalid events, loopback problems, and failed hooks.
3. **What can I do next?** Inspect scheduled work, run or remove events, configure a server cron, or share a privacy-conscious support report.

## Features

<table>
<tr>
<td width="50%" valign="top">

### 🔍 Cron diagnostics

- Health score with OK, Warning, or Critical status
- Detection for stale cron and missing server-side runners
- Loopback troubleshooting for authentication, DNS, SSL, firewalls, timeouts, and more
- Action Scheduler overdue, failed, and stuck task counts

</td>
<td width="50%" valign="top">

### 🧰 Event management

- Searchable, filterable scheduled event browser
- Event ownership and next-run details
- Run an event now or delete selected events
- Review orphaned events before cleanup

</td>
</tr>
<tr>
<td width="50%" valign="top">

### 📈 Activity and history

- Hook duration, memory use, and execution result
- Fatal error attribution when a hook crashes
- Health history with change-based and periodic snapshots
- WordPress Site Health test and dashboard indicators

</td>
<td width="50%" valign="top">

### 🔔 Alerts and integrations

- State-based email alerts, reminders, and recovery notices
- Slack-, Discord-, and JSON-webhook-compatible alerts
- Heartbeat pings for external uptime monitors
- Token-protected health endpoint with HTTP 200 / 503 status

</td>
</tr>
</table>

## Quick start

1. Install the plugin in `wp-content/plugins/wp-cron-doctor/`.
2. Activate **WP Cron Doctor** in WordPress.
3. Open **Tools → Cron Doctor**.

## WP-CLI

```sh
wp cron-doctor status
wp cron-doctor check
wp cron-doctor events
wp cron-doctor clean
wp cron-doctor report
```

## Privacy notes

- Event arguments are not written to the execution log and are hidden in the admin by default.
- The support report masks configured tokens, webhook URLs, ping URLs, and email addresses.
- Review events before deleting them: some callbacks are registered only in specific request contexts.

## Requirements

- WordPress 6.2 or later
- PHP 7.4 or later

See [readme.txt](readme.txt) for the WordPress plugin directory details, installation notes, FAQ, and changelog.
