<?php
/**
 * Loads the plugin with minimal WordPress stubs and checks its pure logic (no WordPress install needed):
 *   php tests/smoke-test.php
 * Not shipped (the download leaves tests/ out).
 */

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);

$GLOBALS['fh_options'] = array();
$GLOBALS['fh_meta'] = array();
$GLOBALS['fh_hooks'] = array();
$GLOBALS['fh_template'] = 'dooplay';

function add_action($hook, $cb) { $GLOBALS['fh_hooks'][] = $hook; if ($hook === 'filehost_sync') { $GLOBALS['fh_cron'] = $cb; } }
function add_filter($hook, $cb) { $GLOBALS['fh_hooks'][] = $hook; }
function add_shortcode($tag, $cb) { $GLOBALS['fh_shortcode'] = $cb; }
function register_activation_hook($f, $cb) {}
function register_deactivation_hook($f, $cb) {}
function plugin_dir_path($f) { return dirname($f) . '/'; }
function plugin_dir_url($f) { return 'http://example.test/wp-content/plugins/filehost-video/'; }
function plugin_basename($f) { return 'filehost-video/filehost-video.php'; }
function __($s) { return $s; }
function _n($a, $b, $n) { return $n === 1 ? $a : $b; }
function esc_url($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function untrailingslashit($s) { return rtrim((string) $s, '/\\'); }
function wp_parse_args($a, $d) { return array_merge($d, (array) $a); }
function get_option($k, $d = false) { return isset($GLOBALS['fh_options'][$k]) ? $GLOBALS['fh_options'][$k] : $d; }
function apply_filters($h, $v) { return $v; }
function get_template() { return $GLOBALS['fh_template']; }
function get_stylesheet() { return $GLOBALS['fh_template']; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function shortcode_atts($d, $a) { return array_merge($d, array_intersect_key((array) $a, $d)); }
function get_post_meta($id, $k, $single = false) { return isset($GLOBALS['fh_meta'][$id][$k]) ? $GLOBALS['fh_meta'][$id][$k] : ''; }
// As WordPress: meta and posts take slashed values and store them without the slashes.
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : (is_string($v) ? stripslashes($v) : $v); }
function wp_slash($v) { return is_array($v) ? array_map('wp_slash', $v) : (is_string($v) ? addslashes($v) : $v); }
function update_post_meta($id, $k, $v) { $GLOBALS['fh_meta'][$id][$k] = wp_unslash($v); }
function get_post_field($f, $id) { return $GLOBALS['fh_posts'][$id]; }
function wp_update_post($p) { $GLOBALS['fh_posts'][$p['ID']] = wp_unslash($p['post_content']); return $p['ID']; }
function is_wp_error($v) { return $v instanceof WP_Error; }
class WP_Error {
    private $message;
    private $data;
    public function __construct($code = '', $message = '', $data = null) { $this->message = $message; $this->data = $data; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
function current_user_can($cap, $id = 0) { return !in_array($id, $GLOBALS['fh_locked'], true) && !in_array($cap, $GLOBALS['fh_denied'], true); }
$GLOBALS['fh_denied'] = array();
$GLOBALS['fh_transients'] = array();
function get_transient($k) { return isset($GLOBALS['fh_transients'][$k]) ? $GLOBALS['fh_transients'][$k] : false; }
function set_transient($k, $v, $ttl = 0) { $GLOBALS['fh_transients'][$k] = $v; }
function delete_transient($k) { unset($GLOBALS['fh_transients'][$k]); }
function get_bloginfo() { return 'https://site.example'; }
function add_query_arg($a, $url) { return $url . '?' . http_build_query($a); }
// The API: every call is noted, $GLOBALS['fh_answer'] makes the answer as array(status, body, headers).
function wp_remote_get($url, $args = array()) {
    $path = (string) parse_url($url, PHP_URL_PATH);
    $GLOBALS['fh_calls'][] = $path;
    return $GLOBALS['fh_answer']($path, $url);
}
function wp_remote_retrieve_response_code($r) { return $r[0]; }
function wp_remote_retrieve_body($r) { return json_encode($r[1]); }
function wp_remote_retrieve_header($r, $h) { return isset($r[2][$h]) ? $r[2][$h] : ''; }
function wp_get_attachment_url($id) { return 'https://site.example/wp-content/uploads/2026/12/clip.mp4'; }
class FH_WPDB {
    public $posts = 'posts';
    public $postmeta = 'postmeta';
    public $asked = array();
    public function esc_like($s) { return addcslashes($s, '_%\\'); }
    public function prepare($sql, ...$args) { $this->asked = $args; return $sql; }
    public function get_col($sql) { return array_keys($GLOBALS['fh_posts']); }
    public function get_results($sql) { return array((object) array('ID' => 77, 'post_content' => '[playlist type="video" ids="7,42"]')); }
}
$GLOBALS['wpdb'] = new FH_WPDB();
$GLOBALS['fh_posts'] = array();
$GLOBALS['fh_locked'] = array();
function delete_post_meta($id, $k) { unset($GLOBALS['fh_meta'][$id][$k]); }
function remove_accents($s) { return $s; }
function sanitize_text_field($s) { return trim((string) $s); }
function get_posts($args) { return $GLOBALS['fh_pending']; }

$fails = 0;
function check($ok, $msg) { global $fails; echo ($ok ? 'ok   ' : 'FAIL ') . $msg . "\n"; $fails += $ok ? 0 : 1; }

require dirname(__DIR__) . '/filehost-video.php';

check(filehost_base_url() === 'https://filehost.net', 'default base address');
check(filehost_code_from_url('https://filehost.net/v/abc123XY') === 'abc123XY', 'code from /v/ link');
check(filehost_code_from_url('https://www.filehost.net/de/e/abc_12-3') === 'abc_12-3', 'code from /e/ link with language');
check(filehost_code_from_url('https://evil.example/v/abc123') === '', 'other hosts ignored');
check(filehost_code_from_url('https://filehost.net/f/abc123') === '', 'file pages ignored');

$html = filehost_player_html('abc123', 640, 360, true);
check(strpos($html, 'src="https://filehost.net/e/abc123"') !== false && strpos($html, 'padding-top:56.25%') !== false, 'responsive player');
check(strpos(filehost_player_html('ab"c<1', 0, 0, false), 'e/abc1"') !== false, 'code is sanitised');
check(filehost_player_html('', 1, 1) === '', 'no player without a code');
$sc = $GLOBALS['fh_shortcode'];
check(strpos($sc(array('url' => 'https://filehost.net/v/zzz999')), '/e/zzz999') !== false, 'shortcode with url');

check(filehost_dooplay_active(), 'DooPlay detected');
$GLOBALS['fh_meta'][5]['repeatable_fields'] = array(array('name' => 'Other', 'select' => 'iframe', 'idioma' => 'es', 'url' => 'https://other.example/e/x'));
check(filehost_players_add(5, 'abc123', 'FileHost HD'), 'player added');
check(!filehost_players_add(5, 'abc123'), 'same video not added twice');
$players = filehost_players_get(5);
check(count($players) === 2 && $players[0]['name'] === 'Other' && $players[1]['select'] === 'iframe' && $players[1]['url'] === 'https://filehost.net/e/abc123', 'existing players kept, iframe entry added');
check(filehost_players_remove(5, array('abc123')) === 1 && count(filehost_players_get(5)) === 1, 'player removed, others kept');

$GLOBALS['fh_meta'][6]['repeatable_fields'] = array(array('name' => 'A\\B', 'select' => 'ajax', 'idioma' => 'es', 'url' => '[x a="\\d"]'));
filehost_players_add(6, 'abc123', 'FileHost');
$players = filehost_players_get(6);
check($players[0]['name'] === 'A\\B' && $players[0]['url'] === '[x a="\\d"]', 'other players keep their backslashes');
filehost_players_remember(6, 'abc123', 'FileHost', true);
$opened = time() - 60;
$GLOBALS['fh_meta'][6]['repeatable_fields'] = array($players[0]); // The theme saves the table from before.
filehost_players_reapply(6, $opened);
check(count(filehost_players_get(6)) === 2 && get_post_meta(6, '_filehost_changes', true) === '', 'a player added while the edit screen was open survives Update');
filehost_players_remember(6, 'abc123', '', false);
filehost_players_reapply(6, $opened);
check(count(filehost_players_get(6)) === 1, 'a removed player stays removed');
filehost_players_remember(6, 'old999', 'FileHost', true);
filehost_players_reapply(6, time() + 60);
check(count(filehost_players_get(6)) === 1, 'changes from before the edit screen are not made again');

check(filehost_normalize_title('The.Matrix.1999.1080p.BluRay.x264.mkv') === 'the matrix', 'release name normalised');
check(filehost_normalize_title('The Matrix (1999)') === 'the matrix', 'post title normalised');
check(filehost_title_year('The.Matrix.1999.1080p') === 1999, 'year read');
check(filehost_normalize_title('Spider-Man: No Way Home') === 'spider man no way home', 'punctuation removed');

// Offload replacement patterns (same expressions as filehost_offload_replace_in_posts()).
$path = '/wp-content/uploads/2026/12/clip.mp4';
$quoted = preg_quote($path, '#');
$block = '<!-- wp:filehost/video {"code":"abc123"} /-->';
$content = "A\n<!-- wp:video {\"id\":42} -->\n<figure class=\"wp-block-video\"><video controls src=\"https://site.example{$path}\"></video></figure>\n<!-- /wp:video -->\nB [video width=\"640\" mp4=\"https://site.example{$path}\"][/video] C";
$new = preg_replace('#<!-- wp:video \{[^}]*"id":42\b[^}]*\} -->.*?<!-- /wp:video -->#s', $block, $content);
$new = preg_replace('#\[video\b[^\]]*' . $quoted . '[^\]]*\](?:\s*\[/video\])?#', '[filehost code="abc123"]', $new);
check(strpos($new, $block) !== false && strpos($new, '[filehost code="abc123"]') !== false && strpos($new, 'wp:video') === false && strpos($new, '[video') === false, 'video block and shortcode replaced');

$rest = '<!-- wp:code {"content":"\\u003cb\\u003e"} --><code>C:\\temp\\new</code><!-- /wp:code -->';
$GLOBALS['fh_posts'] = array(1 => $content . $rest, 2 => $content, 3 => 'Nothing here');
$GLOBALS['fh_locked'] = array(2);
$done = filehost_offload_replace_in_posts(42, 'abc123');
check($done === array(1, 1), 'one post changed, the post of somebody else left alone');
check(strpos($GLOBALS['fh_posts'][1], $rest) !== false && strpos($GLOBALS['fh_posts'][1], $block) !== false, 'backslashes of the post are kept');
check($GLOBALS['fh_posts'][2] === $content, 'a post the user may not edit is not touched');
$GLOBALS['fh_posts'] = array(1 => 'x');
check(filehost_offload_references(42) === 2, 'posts and a playlist still using the file are counted');
check(filehost_offload_references(4) === 1, 'the playlist holds other videos');
check(strpos($GLOBALS['wpdb']->asked[2], 'wp-content\\\\/uploads') !== false, 'the address is also looked for as JSON writes it');

// Title matcher: other scripts, titles that look like tags or years, episodes.
check(filehost_normalize_title('Амели 2001 BDRip') === 'амели' || filehost_normalize_title('Амели 2001 BDRip') === 'Амели', 'Cyrillic kept');
check(filehost_normalize_title('千と千尋の神隠し (2001)') === '千と千尋の神隠し', 'Japanese kept');
check(filehost_normalize_title('Cam') === 'cam' && filehost_normalize_title('Cam.2018.1080p.WEBRip') === 'cam', '"Cam" survives');
check(filehost_normalize_title('Dual (2022)') === 'dual', '"Dual" survives');
check(filehost_normalize_title('1917') === '1917' && filehost_normalize_title('1917.2019.720p.BluRay') === '1917' && filehost_title_year('1917') === 0 && filehost_title_year('1917_2019') === 2019, '"1917" keeps its name');
check(filehost_normalize_title('Blade.Runner.2049.2017.BluRay') === 'blade runner 2049', 'only the release year goes');
check(filehost_normalize_title('The.Show.S01E02.Pilot.720p') === 'the show 1x2' && filehost_normalize_title('The Show: 1x2') === 'the show 1x2', 'S01E02 and 1x2 match');
check(filehost_normalize_title('The Show 1x3') !== filehost_normalize_title('The Show S01E02'), 'other episodes do not');

// DooPlay check: posts without a FileHost player are marked too, so they make room for the next ones.
$GLOBALS['fh_options']['filehost_settings'] = array('api_key' => 'k1');
$GLOBALS['fh_posts'] = array(8 => '');
$GLOBALS['fh_meta'][8]['repeatable_fields'] = array(array('name' => 'Other', 'url' => 'https://other.example/e/x'));
$GLOBALS['fh_calls'] = array();
check(filehost_dooplay_check_batch(10) === 0 && get_post_meta(8, '_filehost_checked', true) > 0 && !$GLOBALS['fh_calls'], 'a post without a FileHost player is marked as checked');

// The cron follows all imports with one call, files that are not videos end as failed.
$GLOBALS['fh_template'] = 'twenty';
$GLOBALS['fh_pending'] = array(20, 21, 22, 23);
foreach ($GLOBALS['fh_pending'] as $id) { $GLOBALS['fh_meta'][$id]['_filehost_remote'] = 'ru' . $id; }
$GLOBALS['fh_answer'] = static function () {
    return array(200, array('status' => 200, 'result' => array(
        array('file_code' => 'ru20', 'status' => 'finished', 'final_file_code' => 'vid20', 'final_type' => 'video'),
        array('file_code' => 'ru21', 'status' => 'finished', 'final_file_code' => '', 'final_type' => 'file'),
        array('file_code' => 'ru22', 'status' => 'error', 'error' => 'The link is gone.'),
    )));
};
$GLOBALS['fh_calls'] = array();
$GLOBALS['fh_cron']();
check($GLOBALS['fh_calls'] === array('/api/urlupload/status'), 'one API call for four imports');
check($GLOBALS['fh_meta'][20]['_filehost_status'] === 'ready' && $GLOBALS['fh_meta'][20]['_filehost_code'] === 'vid20', 'imported video is ready');
check($GLOBALS['fh_meta'][21]['_filehost_status'] === 'error' && $GLOBALS['fh_meta'][21]['_filehost_error'] === 'This is a file, not a video.', 'a file that is not a video is failed with the reason');
check($GLOBALS['fh_meta'][22]['_filehost_error'] === 'The link is gone.', 'the reason of a failed import is kept');
check($GLOBALS['fh_meta'][23]['_filehost_status'] === 'error', 'a transfer removed from the list does not stay queued');

// After a 429 nothing is sent until the named time is over.
$GLOBALS['fh_answer'] = static function () { return array(429, array('status' => 429, 'msg' => 'Slow down.'), array('retry-after' => '120')); };
$GLOBALS['fh_calls'] = array();
$first = FileHost_API::instance()->remote_status(array('ru1'));
$second = FileHost_API::instance()->account_info();
check(count($GLOBALS['fh_calls']) === 1 && $second->get_error_data()['retry_after'] > 100, 'no call while the limit lasts');
$GLOBALS['fh_transients'] = array();

// Folders with subfolders, at most 10 calls, then from the cache.
$GLOBALS['fh_answer'] = static function ($path, $url) {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $folders = empty($q['fld_id']) ? array(array('fld_id' => 'a', 'name' => 'Movies')) : ($q['fld_id'] === 'a' ? array(array('fld_id' => 'b', 'name' => '2024')) : array());
    return array(200, array('status' => 200, 'result' => array('folders' => $folders)));
};
$GLOBALS['fh_calls'] = array();
$tree = filehost_folder_tree();
filehost_folder_tree();
check(array_column($tree, 'name') === array('Movies', 'Movies / 2024') && count($GLOBALS['fh_calls']) === 3, 'subfolders listed once');

// Who may use the account.
check(filehost_capability('upload_files') === 'upload_files', 'by default each screen keeps its capability');
$GLOBALS['fh_options']['filehost_settings']['min_role'] = 'edit_others_posts';
$GLOBALS['fh_denied'] = array('edit_others_posts');
check(!filehost_user_can('edit_posts') && filehost_capability('upload_files') === 'edit_others_posts', 'a lowest role closes the account to others');
$GLOBALS['fh_denied'] = array();

check(in_array('wp_ajax_filehost_remote_list', $GLOBALS['fh_hooks'], true), 'the list of imports is registered');
check(in_array('wp_ajax_filehost_token', $GLOBALS['fh_hooks'], true) && in_array('wp_ajax_filehost_dp_add', $GLOBALS['fh_hooks'], true), 'AJAX actions registered');

echo $fails ? "\n{$fails} failed\n" : "\nall passed\n";
exit($fails ? 1 : 0);
