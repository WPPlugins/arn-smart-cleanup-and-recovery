=== ARN Smart Cleanup and Recovery ===
Contributors: arnsmart
Tags: cleanup, database, backup, revisions, optimization
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Guarded WordPress database cleanup and recovery: scan, review, verify, clean and audit, with backups, snapshots and rollback.

== Description ==

ARN Smart Cleanup and Recovery cleans WordPress database clutter without guessing. Instead of deleting "unused" data on a hunch, every cleanup moves through a guarded pipeline:

1. **Scan** the database for revisions, autosaves, trashed posts, expired transients, orphaned post/comment/user meta, stale cron hooks, inactive widgets and heavy autoloaded options.
2. **Review** every finding, classified as safe, needs review, dangerous or protected, with the reason shown.
3. **Verify** dependencies and protected data. Cleanup stays locked until the verification gate opens.
4. **Clean** only what passed, after an automatic Safety Snapshot, re-checking each item at the moment of deletion.
5. **Audit** the result and update the site health score.

Around that pipeline it provides:

* Setup Wizard that detects your environment and plugin ecosystem (page builders, SEO, custom fields, multilingual, WooCommerce) and protects their data.
* Live backups (full, database, uploads, plugins and themes) with database-backed manifest and archive integrity checks, downloads and a guarded restore. Scheduled backups run in short, resumable steps; an optional mirror copy can be kept in another folder on the same server (outside the web root).
* Backup folder check: the plugin checks whether the backup folder can be opened from the web and warns you if it can; backups can also be kept in a folder outside the web root.
* Safety Snapshots with one-click rollback of every cleanup.
* Auto Mode for scheduled, guarded maintenance (disabled by default).
* Reports, activity logs, notifications (email, webhook, Slack, Discord, Telegram; the webhook addresses and the bot token are stored encrypted) and runtime diagnostics.
* Multisite support with a read-only Network Overview. Network-wide backups are limited to Super Admins; site administrators can back up and restore their own site's database and uploads.

Everything runs on your own server. Optional notifications go to services you configure. The backup folder check requests a test file from your own site only.

== External services ==

Optional notifications go to the destination you configure. The backup folder check contacts your own site.

**Notifications.** If an administrator turns on one of the optional notification channels under Settings > Notification, the plugin sends a short notification to the address the administrator entered:

* **Custom webhook, Slack incoming webhook, Discord webhook** - your own URL, stored encrypted on your site. Data sent: the notification title and message, the event type and severity, the event details (for example the backup type; never the backup ID) and the site address. Service terms and privacy policy are those of the service you chose (for Slack: https://slack.com/terms-of-service and https://slack.com/trust/privacy/privacy-policy; for Discord: https://discord.com/terms and https://discord.com/privacy).
* **Telegram** - https://api.telegram.org (Telegram Bot API), using the bot token (stored encrypted) and chat ID you enter. Data sent: the notification text. Terms: https://telegram.org/tos - Privacy policy: https://telegram.org/privacy
* **Email** - sent through WordPress' own wp_mail() to the recipient you enter.

**Your own site.** Once a day, when an administrator opens Backup & Restore or starts a backup, the plugin requests a small test file from the backup folder of the same site, to see whether that folder can be opened from the web. The request goes to your own site only, and the test file is deleted right after.

No other data leaves your server. Backups, snapshots, reports and logs are stored on your own server only.

== Installation ==

1. Upload the `arn-smart-cleanup-and-recovery` folder to `/wp-content/plugins/`, or install the ZIP from **Plugins > Add New > Upload Plugin**.
2. Activate the plugin.
3. Open **Cleanup and Recovery** in the admin menu and run the Setup Wizard to confirm your site profile.

== Frequently Asked Questions ==

= Does it delete data automatically? =

Only if you enable Auto Mode, and then only items that passed the verification gate, always after a Safety Snapshot. Auto Mode is disabled by default.

= Can I undo a cleanup? =

Yes. Each cleanup is preceded by a Safety Snapshot that can be restored and, while "Backup before cleanup" is on in Backup & Restore > Storage & Retention (the default), by a database backup. You can also restore from any verified backup.

= Where are backups stored? =

On your own server only, in a folder with a random, unguessable name under `wp-content/uploads/arnsmtclarc/`, protected by `.htaccess`. Servers that ignore `.htaccess` (Nginx, IIS) serve that folder to anyone who knows its name, so the plugin checks once a day whether the folder can be opened from the web and shows a warning on Backup & Restore if it can. You can then set a backup folder outside the web root in Settings > Backup (new backups go there; earlier ones stay until you delete them), or deny access to `uploads/arnsmtclarc/` in the server configuration. An optional mirror copy can be written to another folder on the same server, which must also be outside the web root. There is no remote (cloud, S3 or SFTP) backup destination.

= What does a site administrator on Multisite see? =

Full, plugin and theme backups and the backups of the main site affect the whole network, so only Super Admins can create, download, verify, restore or delete them. The administrator of any other site can manage only that site's own database and uploads backups; uploads are archived and restored under that site's own `uploads/sites/<n>` folder. Only Super Admins can set the backup folder and the mirror folder, or schedule backup types a site administrator may not run. The Network Overview is read-only. When a site is deleted from the network, the plugin's database tables and activity log folders of that site are deleted with it; its backups in a backup folder or mirror folder set in Settings > Backup stay there, so they can still be recovered by hand.

= What is removed when I delete the plugin? =

Its scheduled tasks are always removed (they are also removed when you deactivate the plugin and set up again when you reactivate it). Settings, records, backups and reports are kept unless "Delete all Cleanup and Recovery data when the plugin is deleted" is on (Settings > Advanced, off by default). With that option on, the plugin's database tables, options and temporary data, the `uploads/arnsmtclarc/` folder (backups and reports), its activity log folders and, if you set a backup folder in Settings > Backup, the plugin's own folder inside it are removed, on each site of a network following that site's setting. Folder links are never followed, and the backup folder you chose stays. This option is never exported or imported with the settings.

= Does it work with WooCommerce and page builders? =

Yes, in the sense that it protects their data. Orders, products and data owned by WooCommerce, Elementor, Divi, WPBakery, Yoast, Rank Math, ACF and similar plugins are treated as protected and are never deleted.

== Screenshots ==

1. Dashboard: site score with its health breakdown, shortcuts, cleanup status and recent activity.
2. Setup Wizard results: the confirmed site profile, active protection layers and protected data.
3. Cleanup Launcher after a scan: the guarded five-step flow and the findings grouped into "needs review" and "safe".
4. Guarded cleanup completed: previewed, verified, cleaned and audited.
5. Backup Center: storage outside the web root, backup health and the backup list.
6. Snapshots & Rollback: the safety snapshot taken before cleanup and the restore action.
7. Restore Wizard: choose a backup and a restore mode, then preview the restore plan.
8. Automation settings: Auto Mode stays off until you turn it on.
9. Diagnostics: versions, schema and guard checks, and runtime cleanup of the plugin's own data.

== Changelog ==

= 1.0.0 =
* Initial release.
