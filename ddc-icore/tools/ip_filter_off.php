<?php
// Emergency: switch the IP Access Filter off from the command line (for when everyone is locked out).
//   php tools/ip_filter_off.php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/db_v3.php';
require __DIR__ . '/../app/repo.php';
require __DIR__ . '/../app/ipfilter.php';
setting_set('ip_filter', '0');
echo "IP Access Filter is now off.\n";
