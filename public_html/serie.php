<?php
require __DIR__ . '/boot.php';
require PRIVATE_PATH . '/includes/title_page.php';
$v = get_video_by_slug(get_str('slug', 180), current_user() ? current_profile() : null);
if (!$v) abort(404);
render_title_page($v, 'series');
