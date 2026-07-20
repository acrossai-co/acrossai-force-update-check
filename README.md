# AcrossAI Force Update Check

**Dev-only WordPress plugin.** Surfaces newly-published WordPress.org plugin versions in the **Dashboard → Updates** screen immediately, without waiting for the WP.org rollout window.

> **Not for production.** WP.org's rollout window is a security control (the "Protect The Shire" cooldown, introduced 2026-06-05) that gives the Plugins Team time to catch malicious updates before they propagate to existing installs. This plugin defeats that protection on the site it's installed on. Only use it on staging and local dev environments.

## Why this exists

WordPress.org uses two different APIs when it talks about plugin versions:

| Endpoint | Purpose | Rollout-window gated? |
|---|---|---|
| `api.wordpress.org/plugins/info/1.2/` | Powers the wordpress.org listing page and `plugins_api()` (used for "Add New → search" and first-time installs) | **No** |
| `api.wordpress.org/plugins/update-check/1.1/` | Polled by `wp_update_plugins()` to build the "Update available" list on existing installs | **Yes** |

So when a plugin releases version `1.2.3`:

- Wordpress.org shows `1.2.3` immediately.
- First-time installs get `1.2.3` immediately.
- **Existing installs are not told about `1.2.3` for ~24 hours.**

This creates a slow feedback loop for plugin authors who need to smoke-test each release on an existing install. This plugin closes that gap by querying the un-gated `plugin_information` endpoint and injecting matching entries into WordPress's `update_plugins` site transient. Once injected, the standard Updates screen offers the update, and the built-in `Plugin_Upgrader` flow installs it from `downloads.wordpress.org`.

## Why it's not on WordPress.org

WordPress.org's Plugin Check rejects any plugin that hooks `site_transient_update_plugins` — that hook is *this plugin's whole reason for existing*, so there's no version of this feature that could pass automated review. That's fine: **this plugin belongs off-directory**, exactly like other dev tools that don't fit the directory model.

## Installation

### Option A — Download the release zip

1. Download the latest `acrossai-force-update-check.zip` from the [Releases](../../releases) page.
2. In WordPress admin: **Plugins → Add New → Upload Plugin → Choose File → Install Now → Activate**.
3. Visit **Tools → Force Update Check**.

### Option B — Clone into your WordPress plugins directory

```bash
cd /path/to/wp-content/plugins
git clone git@github.com:acrossai-co/acrossai-force-update-check.git
```

Then activate via **Plugins** or WP-CLI: `wp plugin activate acrossai-force-update-check`.

## How to use

1. Activate the plugin.
2. Visit **Tools → Force Update Check** to see all installed plugins with their installed version and the WordPress.org latest version side by side.
3. When WP.org has published a newer version, the row shows *"Newer on WP.org (pending inject)"* and, after the next transient refresh, *"Update injected"*.
4. The **Dashboard → Updates** screen will now show the update. Click **Update** to install through the standard WordPress flow.
5. The **Refresh now** button flushes the 30-minute per-plugin cache and forces a fresh check.

## How it works

- Hooks `site_transient_update_plugins` at priority `20`.
- For each plugin in `$transient->checked`, resolves its WordPress.org slug (respecting `Update URI` headers — plugins pointing at a non-WP.org host are skipped so custom updaters aren't clobbered).
- Calls `plugins_api('plugin_information', ...)` and caches the result for 30 minutes in a transient.
- When the WP.org version is greater than the installed version and no entry exists in `$transient->response`, injects a properly-shaped update `stdClass` (matching the [WP 5.5 Updates API dev note](https://make.wordpress.org/core/2020/07/30/recommended-usage-of-the-updates-api-to-support-the-auto-updates-ui-for-plugins-and-themes-in-wordpress-5-5/) shape) and clears `no_update`.
- The filter only runs in admin (`is_admin()`) or WP-CLI contexts — never on the frontend, never in cron.

## What it does *not* do

- Does not run auto-updates.
- Does not modify plugin code.
- Does not affect themes, translations, or WordPress core.
- Does not query anything other than the public WordPress.org `plugin_information` API.
- Does not bypass any WordPress capability, nonce, filesystem, or download check — the actual update still runs through WordPress's standard `Plugin_Upgrader`.

## Uninstall

Deleting the plugin runs `uninstall.php`, which removes all `_transient_afuc_info_*` rows from `wp_options`.

## Requirements

- WordPress 6.0 or later
- PHP 7.4 or later

## License

GPL-2.0-or-later. See [LICENSE.txt](LICENSE.txt).
