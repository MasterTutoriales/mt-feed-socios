=== MT Feed Socios ===
Tags: rss, feed, full text, aggregator, token
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Private RSS feed for authorised aggregators, general or per category, full text or preview. One token per partner; without it the feed returns 404.

== Description ==

The public feed of the site only shows excerpts. MT Feed Socios adds a private feed for news aggregators that have permission to republish the content (for example Squid).

* Address: /feed/mt-socios/?token=… Each partner has its own URL, created in Settings > MT Feed Socios.
* Feeds per category: add &cat=category-slug to the partner URL (the settings page lists them ready to copy). Subcategories are included. An unknown category returns 404.
* Full text or preview, per category: each post follows its primary category (Rank Math's, or the first one). Code articles go in full by default; the rest as a preview.
* The preview keeps about half of the text (30–70 %, configurable), cut only between top-level blocks and at the end of a section when possible, so a list, a table or a step is never cut in half. It ends with a link to the full guide and the list of the sections that are missing. Short posts always go in full.
* Tokens are random (192 bits) and checked with a constant-time comparison.
* Without a valid token the feed returns 404, is never cached and is marked noindex.
* The feed contains the 30 latest published posts without a password. Drafts, private posts and password-protected posts are never included.
* Scripts, ads and sharing buttons are removed from the content. Each item ends with a link to the original article and the licence (texts CC BY-NC-ND 4.0, images all rights reserved).
* Links carry utm_source with the partner name, so visits from each aggregator can be measured.
* Access is revoked instantly by deleting the partner in the settings (all its URLs stop working).
* Statistics: how many times each partner downloads its feed (today, 7 days, 30 days, total and last access). Only numbers and dates for the last 30 days are stored: never the IP address, the user agent or cookies. Only requests with a valid token are counted, so nobody without the private URL can write to the database. It can be turned off.
* Optional Google FeedBurner: save the FeedBurner address of a partner whose feed is burned there. Note that FeedBurner feeds are public (no token) and revoking the partner here does not disable them.

Keep the partner URLs private: anyone with the URL can read the feed.

== External services ==

This plugin does not connect to any external service. Aggregators read the feed from the site.

== Installation ==

1. Plugins > Add New > Upload Plugin > choose mt-feed-socios.zip > Activate (or "Replace current with uploaded" to update).
2. Settings > MT Feed Socios: copy the URLs of a partner or create a new one, and choose full text or preview for each category.

== Uninstall ==

By default, deleting the plugin keeps the partner tokens, so the same URLs work again after a reinstall. To delete every trace, tick "Al eliminar el plugin, borrar todos sus datos" at the end of the settings page and save before deleting the plugin. This removes all tokens and settings, and lets WordPress rebuild its URL rules without the private feed. Deactivating or updating the plugin never deletes data.

== Changelog ==

= 1.4.0 =
* Partner tokens are no longer stored in plain text. To check a request the plugin keeps only the SHA-256 fingerprint of each token (tokens are 24 random bytes, so the fingerprint cannot be reversed, and it does not depend on any key: feed URLs keep working even if the WordPress security keys change).
* An encrypted copy of each token (libsodium secretbox, key derived with HKDF from the WordPress security keys, context unique to this plugin) is kept only to show the partner URL again on the settings screen. If it cannot be decrypted, the screen says so and the partner's existing URL still works.
* Existing tokens are migrated automatically: same tokens, same URLs, nothing to send to partners again.
* Revoking a partner now sends the fingerprint, not the token.

= 1.3.1 =
* Restored from the signed 1.2.2 release: full GPL-3.0-or-later notice, SPDX tags, Update URI: false and author.
* Accessibility: the partner name field and the FeedBurner address field have associated labels again (SonarQube Cloud: Web:InputWithoutLabelCheck).
* Short description within 150 characters (Plugin Check).
* GitHub links point to the shared repository: https://github.com/MasterTutoriales/mt-plugins
* LICENSE file included in the zip.

= 1.3.0 =
* Export and import settings as a JSON file (Ajustes › MT Feed Socios › Exportar e importar ajustes). Imported values go through the same validation as the settings form. Partner tokens are never exported; categories are matched by slug.
* Feeds per category (&cat=slug), listed for each partner on the settings page.
* Full text or preview per category; preview size setting (30–70 %).
* Preview cut at block and section boundaries, with a link to the full guide and the list of missing sections.
* "Ajustes" link in the plugin list.
* Download counter per partner (today, 7 days, 30 days, total, last access), on by default and can be turned off. Only numbers and dates for the last 30 days: no IP address, user agent or cookies. Only requests with a valid token are counted.
* Optional Google FeedBurner address per partner, with a warning that FeedBurner feeds are public. Requests from FeedBurner are counted separately.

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
