<?php
const APP_NAME     = 'DDC ICORE | Unifi Network Console';
const APP_SUBTITLE = 'UniFi Network Console';
const APP_VERSION  = '1.0';
const APP_TIMEZONE = 'Asia/Manila';
const IDLE_MINUTES = 30;   // sign out after this long without activity
const STORAGE_DIR  = __DIR__ . '/../storage';   // SQLite file and encryption key live here

// Sign-in uses the ddc_inv database (settings in db_v3.php). Roles come from the user's privilege.
const ROLES = [
    'administrator' => 'Administrator',
    'supervisor'    => 'Supervisor',
    'user'          => 'User',
];

// Who can do what. Change a line to change a role's access.
const PERMISSIONS = [
    'mac.add'          => ['administrator', 'supervisor', 'user'],
    'mac.remove'       => ['administrator', 'supervisor'],
    'voucher.request'  => ['administrator', 'supervisor', 'user'],
    'voucher.generate' => ['administrator', 'supervisor'],
    'sync'             => ['administrator', 'supervisor'],
    'view.all'         => ['administrator', 'supervisor'],   // see everyone's MACs, vouchers and logs (others see their own)
    'network.manage'   => ['administrator'],
];

// "Valid for" choices when generating vouchers: minutes => label.
const VOUCHER_DURATIONS = [
    60 => '1 hour', 240 => '4 hours', 480 => '8 hours', 1440 => '1 day',
    4320 => '3 days', 10080 => '7 days', 43200 => '30 days',
];
