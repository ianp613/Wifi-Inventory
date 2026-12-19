<?php
const APP_NAME     = 'DDC ICORE';
const APP_SUBTITLE = 'UniFi MAC & Voucher Console';
const APP_VERSION  = '1.0';
const APP_COPYRIGHT  = 'Copyright © 2025 Wifi Team | Paul Ian Dumdum';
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
    'mac.remove'       => ['administrator', 'supervisor', 'user'],
    'voucher.request'  => ['administrator', 'supervisor', 'user'],
    'voucher.generate' => ['administrator', 'supervisor'],
    'sync'             => ['administrator', 'supervisor'],
    'view.all'         => ['administrator', 'supervisor'],   // see everyone's vouchers (others see their own); MACs and logs are visible to all
    'network.manage'   => ['administrator'],
    'logs.clear'       => ['administrator'],
];

// "Valid for" choices when generating vouchers: minutes => label.
const VOUCHER_DURATIONS = [
    60 => '1 hour', 240 => '4 hours', 480 => '8 hours', 1440 => '1 day',
    4320 => '3 days', 10080 => '7 days', 43200 => '30 days',
];

// Ranges offered when an administrator clears the logs: key => [label, days back (0 = today, null = everything)].
const LOG_CLEAR_RANGES = ['today' => ['Today', 0], '7' => ['Last 7 days', 7], '30' => ['Last 30 days', 30], 'all' => ['Everything', null]];

const VOUCHER_TYPES = ['single' => 'Single-use', 'multi' => 'Multi-use', 'unlimited' => 'Unlimited'];
// Expiration units: key => [label, minutes per unit].
const VOUCHER_UNITS = ['minutes' => ['Minutes', 1], 'hours' => ['Hours', 60], 'days' => ['Days', 1440]];
