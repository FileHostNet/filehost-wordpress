# Changelog

## 1.0.6 (2026-12-29)

- New look of the media picker: FileHost.net logo, clear tabs with icons, larger pictures, a new upload area and a layout for phones.
- Square and vertical thumbnails keep their card in shape.
- The More button only shows when there are more videos.
- The FileHost Video block shows the FileHost.net icon in the block list, the toolbar and the sidebar.
- Faster uploads: more parts are sent at once from the start.

## 1.0.5 (2026-12-26)

- Files that are not videos: an import of one ends as failed and says why, and only videos can be dropped on the uploader.
- Imports are followed with one API call for all of them, less often the longer they take. After the hourly API limit the plugin waits as long as FileHost.net asks.
- Uploads wait while the encoding queue is full, keep asking while a file is being saved, and use a second address when the first does not answer.
- DooPlay: posts without a FileHost player no longer hold up the gone player check. The title matcher keeps titles in every script and titles such as Cam, Dual or 1917, matches `S01E02` and `1x2` episodes, adds any number of matches at once and says when not all videos were compared.
- A read-only API key is named in the settings. The saved upload folder stays when the folders cannot be loaded, and subfolders can be chosen.
- Media picker: failed videos say Failed, private ones are marked, the library refreshes after an upload, and it works with the keyboard and screen readers.
- Blocks follow the player size settings unless set on the block.
- New setting: who can use the account.
- The classic editor button works on every screen that shows it.
- Uninstall removes the settings and scheduled task of every site of a network.

## 1.0.4 (2026-12-26)

- Replace in posts keeps backslashes: block settings and code samples in a post are no longer damaged. The same for the other players of a movie or episode.
- Replace in posts only changes posts you may edit, and says how many it left alone.
- Delete local file waits until the video plays on FileHost.net and no post, playlist or page builder uses the file any more.
- DooPlay: a player added or removed in the FileHost box stays that way when you press Update.

## 1.0.3 (2026-12-25)

- Visitor uploads use the API host, api.filehost.net, by default.

## 1.0.2 (2026-12-13)

- Visitor uploads are faster: one CORS check per upload instead of one per chunk, and more chunks in flight on fast connections.

## 1.0.1 (2026-12-12)

- Embedded players tell FileHost.net the page they are on (`referrerpolicy="no-referrer-when-downgrade"` on the iframe), so the page shows up in traffic stats and in player feedback.

## 1.0.0 (2026-12-06)

- First release: uploads from wp-admin with browser upload tokens, FileHost Video block, shortcode, classic editor button, media picker, link import, oEmbed, Media Library offload, DooPlay and Psyplay players module (meta box, title matcher, gone player check), dashboard widget.
