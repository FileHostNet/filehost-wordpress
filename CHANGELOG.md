# Changelog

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
