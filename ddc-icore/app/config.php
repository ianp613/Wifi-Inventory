<?php
// Database credentials stay in db_v3.php.
const APP_NAME     = 'Leyte ICORE';
const APP_SUBTITLE = 'Integrated Control Resource & Equipment System';
const APP_VERSION  = '2.0';
const APP_COPYRIGHT  = 'Copyright © 2025 Wifi Team | Paul Ian Dumdum';
const IDLE_MINUTES = 30;   // sign out after this long idle
const APP_TIMEZONE = 'Asia/Manila';
const MIN_PASSWORD = 8;
// Only if the site sits behind a reverse proxy, tunnel or load balancer on ANOTHER machine: its address(es), so the real
// visitor IP can be read from the headers it adds. You can also do this with one click on Settings > IP Access Filter.
// Leave empty otherwise (a visitor could fake those headers).
const TRUSTED_PROXIES = [];
// Where the server asks "what is my public IP?" when a visitor connects from inside the network (localhost or a
// 192.168.x.x / 10.x.x.x address). The answer is the public IP everyone in that network shares, the same one
// whatismyipaddress.com shows. The first service that answers is used.
// Cloudflare's published edge addresses (https://www.cloudflare.com/ips/). A request arriving from one of these carries
// the real visitor in the CF-Connecting-IP header, and only then is that header believed.
const CLOUDFLARE_RANGES = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14',
    '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];
const PUBLIC_IP_SERVICES = ['https://api.ipify.org', 'https://checkip.amazonaws.com', 'https://icanhazip.com'];

const ROLES = [
    'administrator' => 'Administrator',
    'supervisor'    => 'Supervisor',
    'user'          => 'User',
];

// Measurement => units, copied from the original consumables script.
const MEASUREMENTS = [
    'Length' => [
        'Meter (m)',
        'Centimeter (cm)',
        'Millimeter (mm)',
        'Foot (ft)',
        'Inch (in)',
        'Yard (yd)',
        'Kilometer (km)',
        'Decimeter (dm)',
        'Light Year (ly)',
        'Micrometer (µm)',
        'Parsec (pc)',
        'Astronomical Unit (AU)',
        'Lunar Distance (LD)',
        'Picometer (pm)',
        'Nanometer (nm)',
        'Furlong (fur)',
        'Fathom (fm)',
        'Nautical mile (nmi)',
        'Mile (mi)',
    ],
    'Weight' => [
        'Kilogram (kg)',
        'Milligram (mg)',
        'Gram (g)',
        'Microgram (µg)',
        'Quintal (q)',
        'Carat (ct)',
        'Ton (t)',
        'Short Ton (st)',
        'Long Ton (lt)',
        'Ounce (oz)',
        'Grain (gr)',
        'Dram (dr)',
        'Short Hundredweight (sh cwt)',
        'Long Hundredweight (lg cwt)',
        'Pound (lb)',
        'Stone (st)',
    ],
    'Volume' => [
        'Liter (l)',
        'Milliliter (ml)',
        'Cubic Millimeter (mm³)',
        'Cubic Decimeter (dm³)',
        'Centiliter (cl)',
        'Deciliter (dl)',
        'Cubic Centimeter (cm³)',
        'Cubic Meter (m³)',
        'Hectoliter (hl)',
        'Cubic Foot (ft³)',
        'US Fluid Ounce (US fl oz)',
        'Cubic Yard (yd³)',
        'Cubic Inch (in³)',
        'Acre-foot (af³)',
        'UK Gallon (UK gal)',
        'US Gallon (US gal)',
        'UK Fluid Ounce (UK fl oz)',
    ],
    'Others' => [
        'Piece (pc)',
        'Box (bx)',
        'Sachet (sac)',
        'Sack (fibc)',
        'Tray (tray)',
        'Ream (rm)',
        'Can (cn)',
    ],
];

// Who can do what. Change a line here to change a role's access.
const PERMISSIONS = [
    'request.create' => ['administrator', 'supervisor', 'user'],
    'request.decide' => ['administrator', 'supervisor'],   // approve, decline, mark claimed
    'item.restock'   => ['administrator', 'supervisor'],
    'item.edit'      => ['administrator', 'supervisor'],
    'item.create'    => ['administrator'],
    'item.adjust'    => ['administrator'],                 // correct a wrong stock count
    'item.archive'   => ['administrator'],
    'reports.view'   => ['administrator', 'supervisor'],
    'logs.view'      => ['administrator', 'supervisor'],
    'logs.clear'     => ['administrator'],                 // delete log entries (password required)
    'users.manage'   => ['administrator'],                 // add, edit, reset password
    'settings.manage' => ['administrator'],                // Settings > IP Access Filter
    'equipment.edit'        => ['administrator', 'supervisor'],   // add and edit equipment
    'equipment.credentials' => ['administrator'],                 // see, set and reveal device usernames and passwords
    'equipment.delete'      => ['administrator'],
];

const PLACE_OTHER = '__other__';   // the "Others" choice in the building / room / project dropdowns

// Equipment: the two categories, and suggestions for the Type box (free text is allowed too).
const EQUIPMENT_CATEGORIES = [
    'manageable'   => 'Manageable',
    'unmanageable' => 'Unmanageable',
];
const EQUIPMENT_TYPES = [
    'manageable'   => ['Router', 'Switch', 'Mesh / Access point', 'Firewall', 'Controller', 'Server', 'NVR / DVR', 'UPS', 'Other'],
    'unmanageable' => ['Switch', 'Table', 'Chair', 'Cabinet / Rack', 'Cable / Tools', 'Monitor', 'Computer', 'Printer', 'Other'],
];
const EQUIPMENT_STATUSES = ['Active', 'Spare', 'Defective', 'Retired'];
const MANAGEMENT_PROTOCOLS = ['HTTPS', 'HTTP', 'SSH', 'Telnet', 'Winbox', 'Other'];
