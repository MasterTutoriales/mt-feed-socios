=== MT Feed Socios ===
Tags: rss, feed, full text, aggregator, token
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.2.2
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Private full-text RSS feed for authorised aggregators. Each partner has its own token; without a valid token the feed returns 404.

== Description ==

The public feed of the site only shows excerpts. MT Feed Socios adds a private feed with the full text, for news aggregators that have permission to republish it (for example Squid).

* Address: /feed/mt-socios/?token=… Each partner has its own URL, created in Settings > MT Feed Socios.
* Tokens are random (192 bits) and checked with a constant-time comparison.
* Without a valid token the feed returns 404, is never cached and is marked noindex.
* The feed contains the 30 latest published posts without a password. Drafts, private posts and password-protected posts are never included.
* Scripts, ads and sharing buttons are removed from the content. Each item ends with a link to the original article and the licence (texts CC BY-NC-ND 4.0, images all rights reserved).
* Links carry utm_source with the partner name, so visits from each aggregator can be measured.
* Access is revoked instantly by deleting the partner in the settings.

Keep the partner URLs private: anyone with the URL can read the feed.

== External services ==

This plugin does not connect to any external service. Aggregators read the feed from the site.

== Installation ==

1. Plugins > Add New > Upload Plugin > choose mt-feed-socios.zip > Activate.
2. Settings > MT Feed Socios: copy the URL of a partner or create a new one.

== Uninstall ==

By default, deleting the plugin keeps the partner tokens, so the same URLs work again after a reinstall. To delete every trace, tick "Al eliminar el plugin, borrar todos sus datos" at the end of the settings page and save before deleting the plugin. This removes all tokens and the setting, and lets WordPress rebuild its URL rules without the private feed. Deactivating or updating the plugin never deletes data.

== Changelog ==

= 1.2.2 =
* Code quality fixes from SonarQube Cloud (no security issues).
* Full GPL-3.0-or-later notice, SPDX tags, Update URI: false and GitHub links restored.

= 1.2.1 =
* Accessibility of the settings screen: the partner URL fields and the partner name field have associated labels (SonarQube Cloud: Web:InputWithoutLabelCheck).

= 1.2.0 =
* New "Desinstalación" setting: optionally delete all tokens and settings when the plugin is deleted.
* X-Content-Type-Options: nosniff on every feed response.
* Readme added (Plugin Check).

= 1.1.0 =
* MasterTutoriales header (logo, website and GitHub) on the settings screen and links in the plugin list.
* Licence GPL-3.0-or-later.

= 1.0.1 =
* First public version.
