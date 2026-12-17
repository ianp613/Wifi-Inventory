<?php
require __DIR__ . '/../app/bootstrap.php';
handle_post(function () {
    $_SESSION = [];
    session_regenerate_id(true);
}, 'login.php');
redirect('index.php');
