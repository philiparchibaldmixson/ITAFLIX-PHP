<?php
define('ITAFLIX_NO_CRON', true);
require __DIR__ . '/../boot.php';
if (is_post() && csrf_valid()) {
    activity_log('admin.logout');
    logout_user(false);
}
redirect(url('admin/login'));
