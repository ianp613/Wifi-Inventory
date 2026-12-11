<?php
// Database credentials stay in db_v3.php.
const APP_NAME     = 'DDC ICORE';
const APP_SUBTITLE = 'Integrated Control Resource & Equipment System';
const APP_VERSION  = '1.0';
const IDLE_MINUTES = 30;   // sign out after this long idle, unless "Remember me" is ticked
const APP_TIMEZONE = 'Asia/Manila';
const MIN_PASSWORD = 8;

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
    'users.manage'   => ['administrator'],                 // add, edit, reset password
];
