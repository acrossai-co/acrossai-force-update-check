=== AcrossAI Force Update Check ===
Contributors: raftaar1191
Tags: developer, updates, staging, dev-tool, testing
Requires at least: 6.0
Requires PHP: 7.4
Tested up to: 7.0
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Developer tool for staging environments. Surfaces newly-published WordPress.org plugin versions in the Updates screen. Not for production.

== Description ==

**This is a developer tool intended for staging and local environments. It is not intended for production sites.**

WordPress.org gradually rolls out newly-published plugin versions to existing installs. During the rollout window, the update-check endpoint (`api.wordpress.org/plugins/update-check/1.1/`) that WordPress core polls does not report the new version to sites that already have the plugin installed. First-time installs and the WordPress.org plugin listing page continue to receive the latest version immediately via a different endpoint (`api.wordpress.org/plugins/info/1.2/`, which powers the `plugins_api('plugin_information', ...)` function).

For plugin developers who need to test each new release on an existing install without waiting for the rollout window to expire, this creates a slow feedback loop — you either wait, or you manually download and re-upload each zip.

This plugin closes that gap on developer machines by querying the un-gated `plugin_information` endpoint for each installed WordPress.org plugin and injecting a properly-shaped update entry into WordPress's `update_plugins` site transient when the WordPress.org version is newer than what is installed. Once injected, the standard **Dashboard → Updates** screen offers the update and the built-in `Plugin_Upgrader` flow installs it from `downloads.wordpress.org`.

= What it does =

* Hooks `site_transient_update_plugins` at priority 20
* For each active WordPress.org plugin present in the transient's `checked` list, queries `plugins_api('plugin_information', ...)` and caches the result for 30 minutes
* When the WordPress.org version is greater than the installed version and the entry is not already present in `->response`, injects a stdClass with `id`, `slug`, `plugin`, `new_version`, `url`, `package`, `icons`, `banners`, `banners_rtl`, `tested`, `requires_php`, and `requires`
* Removes the corresponding entry from `->no_update` when injecting
* Adds a **Tools → Force Update Check** admin page listing every installed plugin, its installed version, the WordPress.org latest version, and the current status, plus a **Refresh now** button that flushes the per-plugin cache and forces a fresh check

= What it does not do =

* It does not run auto-updates
* It does not modify plugin code
* It does not run on the frontend or during WP-Cron requests — the filter only executes in admin contexts and under WP-CLI
* It does not affect themes, translations, or WordPress core updates
* It does not query any endpoint other than the public WordPress.org `plugin_information` API
* It does not phone home to any third-party service
* It does not bypass any WordPress core capability, nonce, filesystem, or signature check — the actual update still runs through WordPress's standard `Plugin_Upgrader` flow

= Not for production =

This plugin is explicitly a development-time tool. WordPress.org's rollout window is a security measure that protects existing installs from malicious updates in the event of a compromised release. Do not install this on a production site.

== Installation ==

1. Upload the `acrossai-force-update-check` folder to `/wp-content/plugins/`, or install through the plugin browser.
2. Activate the plugin through the **Plugins** menu.
3. Visit **Tools → Force Update Check** to see the current status of each installed plugin.

== Frequently Asked Questions ==

= Who is this plugin for? =

Plugin authors who publish to WordPress.org and need to test each new release on an existing install without waiting for the rollout window.

= Is this safe for production? =

No. The WordPress.org rollout window is a security control. Do not install this on production sites.

= Does this bypass any signature or capability check? =

No. The plugin only surfaces version information from the public `plugin_information` API. The actual update download and installation runs through WordPress's built-in `Plugin_Upgrader`, which enforces the same `update_plugins` capability, nonce, filesystem, and download checks that a normal core-initiated update does.

= Does this affect themes or WordPress core updates? =

No. Only plugin update checks.

= Does this run on the frontend? =

No. The filter early-returns unless the request is an admin request or a WP-CLI invocation.

= How is data cached? =

Each plugin's `plugin_information` response is stored in a WordPress transient for 30 minutes to avoid hammering the WordPress.org API. Use the **Refresh now** button on the admin page to flush the cache immediately.

= What happens on uninstall? =

`uninstall.php` deletes every transient created by the plugin.

== Changelog ==

= 1.0.0 =
* Initial release.
