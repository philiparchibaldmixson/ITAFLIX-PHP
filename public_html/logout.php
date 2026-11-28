<?php
require __DIR__ . '/boot.php';
if (is_post() && csrf_valid()) logout_user(false);
redirect(url('home'));
