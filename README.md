# FileHost Video for WordPress

![A post in the WordPress editor with the FileHost player in it and the settings of the FileHost Video block](.github/screenshots/preview.webp)

Upload, choose and embed your [FileHost.net](https://filehost.net) videos without leaving WordPress. Files go straight from your browser to FileHost.net, so your server never carries them and PHP upload limits do not apply. Every view in the player counts for your earnings.

Works in the block editor, the classic editor, and with the DooPlay and Psyplay movie themes.

**Your whole library in the editor.** Browse folders, search, and click a video to insert it.

![The FileHost library over the editor: eight videos with thumbnail, length and title](.github/screenshots/library.webp)

**Upload while you write.** Drop several videos at once and insert each one when it is there.

![The upload tab: one video ready to insert, two uploading with progress bars](.github/screenshots/upload.webp)

## Requirements

| | |
|---|---|
| WordPress | 6.0 or newer (tested up to 7.0) |
| PHP | 7.4 to 8.4 |
| Account | A free [FileHost.net](https://filehost.net) account and an API key |
| Themes | Any theme. DooPlay and Psyplay get the players module. |

## Features

- **Uploads from wp-admin** straight to FileHost.net with short-lived upload tokens. Your API key stays on your server.
- **FileHost Video block**, a `[filehost code="..."]` shortcode, and a FileHost video button in the classic editor.
- **Media picker**: browse folders, search, upload or import a link, then insert.
- **Link embeds (oEmbed)**: paste a FileHost.net link on its own line and it becomes the player.
- **Media Library offload**: send existing videos to FileHost.net, then replace them in your posts. Local files are only deleted when you ask.
- **DooPlay and Psyplay players**: a FileHost players box on movies and episodes, a title matcher that adds players to posts in bulk, and a check that finds players whose video is gone.
- **Dashboard widget** with views, earnings and balance.

## Installation

1. Download `filehost-video-<version>.zip` from [Releases](../../releases).
2. In WordPress: Plugins > Add New > Upload Plugin, choose the zip, install and activate.
3. On FileHost.net, create an API key in [Settings > API Access](https://filehost.net/dashboard/settings/api).
4. In WordPress: Settings > FileHost, paste the key and save. Pick a default upload folder if you like.

![Settings > FileHost: API key, upload folder, who can use the account and player size](.github/screenshots/settings.webp)

## Usage

| Where | What to do |
|---|---|
| Block editor | Add the **FileHost Video** block, then choose, upload or paste a link. |
| Classic editor | Click **FileHost video** next to Add Media. |
| Any post | Paste `https://filehost.net/v/CODE` on its own line, or use `[filehost code="CODE" width="640" height="360"]`. |
| Media > FileHost | Upload or import and copy the shortcode. |
| Settings > FileHost | API key, upload folder, player size, and the lowest role that may use the account. |
| Tools > FileHost offload | Send Media Library videos to FileHost.net and replace them in posts. |
| Movies and episodes (DooPlay, Psyplay) | Use the **FileHost players** box. Tools > FileHost players matches uploads to posts and lists gone videos. |

## DooPlay data

DooPlay keeps a post's players in the `repeatable_fields` post meta. The plugin adds entries like this and never changes the others:

```php
array(
    'name'   => 'FileHost',
    'select' => 'iframe',
    'idioma' => '',
    'url'    => 'https://filehost.net/e/CODE',
)
```

The meta key and the post types can be changed with the `filehost_player_meta_key` and `filehost_player_post_types` filters, and the module can be switched on for other themes with `filehost_dooplay_active`.

## Privacy and external service

The plugin talks to the FileHost.net API with your key. Your server sends your site address (user agent), titles, file addresses and links you import or offload, and video codes; your browser sends the videos you upload with their file names. Visitors load the player from `https://filehost.net/e/`. The full list is in [readme.txt](readme.txt). [Terms](https://filehost.net/tos) and [privacy](https://filehost.net/privacy).

## Development

```bash
composer install
composer lint      # WordPress coding standards
composer analyse   # PHPStan with WordPress stubs
composer test      # smoke test, no WordPress needed
```

Releases are built by GitHub Actions from a `v*` tag: the version in `filehost-video.php` and `readme.txt` must match the tag.

## Support

- Guides: https://filehost.net/integrations
- Email: support@filehost.net
- Security issues: see [SECURITY.md](SECURITY.md)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
