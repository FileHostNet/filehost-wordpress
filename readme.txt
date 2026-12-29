=== FileHost Video ===
Contributors: filehost
Tags: video, video hosting, embed, video player, dooplay
Requires at least: 6.0
Tested up to: 7.0
Requires PHP: 7.4
Stable tag: 1.0.6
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

* What is sent from your server: your API key with each request; your site address and the plugin version (in the user agent); titles of videos and of posts you send or offload; the address of a file when you offload it from the Media Library, and links you import; video codes and watch links when statuses are checked; search words and the folders you choose.
* What is sent from your browser: the videos you upload, with their file names and titles, and a short-lived upload token.
* When: when you use the plugin's screens or save its settings, when a FileHost.net link pasted into a post is turned into the player (the link is sent), and every 5 minutes for imports still running and the player check (DooPlay / Psyplay only).
* Visitors' browsers load the FileHost.net player from https://filehost.net/e/ wherever a video is embedded, which gives FileHost.net their IP address, browser and the address of the page.

Terms: https://filehost.net/tos
Privacy: https://filehost.net/privacy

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

= 1.0.6 =
* New look of the media picker: FileHost.net logo, clear tabs with icons, larger pictures, a new upload area and a layout for phones.
* Square and vertical thumbnails keep their card in shape.
* The More button only shows when there are more videos.
* The FileHost Video block shows the FileHost.net icon in the block list, the toolbar and the sidebar.
* Faster uploads: more parts are sent at once from the start.

= 1.0.5 =
* Files that are not videos: an import of one ends as failed and says why, and only videos can be dropped on the uploader.
* Imports are followed with one API call for all of them, less often the longer they take. After the hourly API limit the plugin waits as long as FileHost.net asks.
* Uploads wait while the encoding queue is full, keep asking while a file is being saved, and use a second address when the first does not answer.
* DooPlay: posts without a FileHost player no longer hold up the gone player check. The title matcher keeps titles in every script and titles such as Cam, Dual or 1917, matches S01E02 and 1x2 episodes, adds any number of matches at once and says when not all videos were compared.
* A read-only API key is named in the settings. The saved upload folder stays when the folders cannot be loaded, and subfolders can be chosen.
* Media picker: failed videos say Failed, private ones are marked, the library refreshes after an upload, and it works with the keyboard and screen readers.
* Blocks follow the player size settings unless set on the block.
* New setting: who can use the account.
* The classic editor button works on every screen that shows it.
* Uninstall removes the settings and scheduled task of every site of a network.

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
