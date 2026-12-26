=== FileHost Video ===
Contributors: filehost
Tags: video, video hosting, embed, video player, dooplay
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Host your videos on FileHost.net and embed them in posts, pages and movie themes. Uploads go straight from your browser to FileHost.net.

== Description ==

Keep large videos off your WordPress server. FileHost.net stores, encodes and streams them, and every view on your site counts for your FileHost.net earnings.

* Upload from wp-admin straight to FileHost.net: the files never pass through your server, so PHP upload limits do not apply.
* FileHost Video block and `[filehost code="..."]` shortcode.
* Media picker: browse folders, search and insert in the block editor and the classic editor.
* Pasted FileHost.net links turn into the player (oEmbed).
* Import videos from a link.
* Media Library offload: send existing videos to FileHost.net, then replace them in posts.
* DooPlay and Psyplay: add FileHost players to movies and episodes, match uploads to posts by title, and find players whose video is gone.
* Dashboard widget with views and earnings.

== External service ==

This plugin connects to FileHost.net (https://filehost.net), a video hosting service, using the API key you enter.

* What is sent: your API key with each request from your server; your videos when you upload them; the address of a file when you import it from a link or offload it from the Media Library; video codes when statuses are checked.
* When: only when you use the plugin's screens, and every 5 minutes for imports still running and the player check (DooPlay / Psyplay only).
* Visitors' browsers load the FileHost.net player from https://filehost.net/e/ wherever a video is embedded.

Terms: https://filehost.net/terms-and-conditions
Privacy: https://filehost.net/terms-and-conditions

== Installation ==

1. Upload the plugin and activate it.
2. Create an API key on FileHost.net in Settings > API Access.
3. Paste it in Settings > FileHost.

== Frequently Asked Questions ==

= Do uploads use my server's bandwidth? =

No. The plugin asks FileHost.net for a short-lived upload token and your browser sends the file to FileHost.net. Your API key stays on your server.

= Does offloading delete my files? =

No. Local files are only deleted when you click "Delete local file" for a video that is already on FileHost.net.

= My site runs on localhost. Can I offload? =

Offload asks FileHost.net to fetch the file from your site, so the site has to be reachable from the internet. Upload from Media > FileHost instead.

= Which DooPlay player type is used? =

An "iframe" player with the FileHost.net player address, added next to your existing players.

== Changelog ==

= 1.0.4 =
* Replace in posts keeps backslashes: block settings and code samples in a post are no longer damaged. The same for the other players of a movie or episode.
* Replace in posts only changes posts you may edit, and says how many it left alone.
* Delete local file waits until the video plays on FileHost.net and no post, playlist or page builder uses the file any more.
* DooPlay: a player added or removed in the FileHost box stays that way when you press Update.

= 1.0.3 =
* Visitor uploads use the API host, api.filehost.net, by default.

= 1.0.2 =
* Visitor uploads are faster: one CORS check per upload instead of one per chunk, and more chunks in flight on fast connections.

= 1.0.1 =
* Embedded players tell FileHost.net the page they are on (referrerpolicy="no-referrer-when-downgrade"), so your page shows up in your traffic stats and in player feedback.

= 1.0.0 =
* First release.
