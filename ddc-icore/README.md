# DDC ICORE

Integrated Control Resource & Equipment System

Modules: consumables (stock, requests, usage), equipments (manageable and unmanageable), logs and users.
Needs PHP 8.1 or newer (with pdo_mysql and mbstring) and MySQL or MariaDB.

## Install (XAMPP or similar)

1. Copy the `inventory` folder into `htdocs`.
2. In phpMyAdmin, open the Import tab (no database selected) and import `schema.sql`.
   It creates the `ddc_inv` database and its tables.
3. Database settings are in `app/db_v3.php` (currently `root` with no password).
4. On the server itself, open http://localhost/inventory/ and create the first administrator.

## Moving in your old data

`ddc_inv_with_data.sql` (sent separately) creates the tables and fills them. Use it
instead of `schema.sql`, on an empty server or after backing up and dropping `ddc_inv`.
Delete the file afterwards and never keep it inside `htdocs`: it holds password hashes.

To keep your current `ddc_inv` instead, run this once so email can be blank or shared:

    ALTER TABLE inv_users DROP INDEX email, MODIFY email VARCHAR(120) NOT NULL DEFAULT '';

## Passwords

Stored with Argon2id. If no administrator can sign in:

    php tools/reset_password.php USERID NEWPASSWORD

## Items

Each item has a name, a measurement (Length, Weight, Volume, Others), a unit
from that measurement's list, and a restock point. It shows "Restock needed"
when the available quantity is at or below the restock point.
Edit the lists in `MEASUREMENTS` in `app/config.php`.

Before others can reach this server, give MySQL a password and use a dedicated
database user instead of `root`.

## Roles

| Task                                | Administrator | Supervisor | User |
|-------------------------------------|:---:|:---:|:---:|
| View remaining stock, request items | yes | yes | yes |
| Approve, decline, mark as claimed   | yes | yes |     |
| Restock, edit item details          | yes | yes |     |
| View usage and logs                 | yes | yes |     |
| Add items, correct stock count      | yes |     |     |
| Add and edit users, reset passwords | yes |     |     |

Account events in the logs are visible to administrators only.
To change who can do what, edit `PERMISSIONS` in `app/config.php`.

## How stock moves

Request (For approval) > Approved (reserved) > Claimed (deducted).
Declining a pending or approved request releases the quantity.

## Files

    app/config.php     name, timezone, permissions
    app/db_v3.php      your database class (only the settings changed)
    app/repo.php       small layer over db_v3.php
    app/services.php   stock, request and user rules
    public/            the pages, CSS and JavaScript
    public/assets/img/                  login background, logo, tab icon
    public/assets/vendor/sweetalert2/   popups, stored locally (no CDN)

`app/` is blocked from the web by `.htaccess` (Apache). On Nginx, point the web root at `public/`.
Use HTTPS if the system is reachable from outside your network.

## Equipments

Sidebar: Equipments > Manageable / Unmanageable / Locations. Every item has a name, type, location
(building, room and project), assigned to and remarks. Manageable devices (routers, managed switches, APs) also have
IP address, MAC, VLAN, management port and protocol, firmware, username and password.
Unmanageable items (tables, chairs, unmanaged switches) have a quantity instead.

Locations: pick the building, room and project from the lists, or choose Others… to type one that is not listed.
Equipments > Locations (administrator and supervisor) manages the lists: add a building with its rooms and
projects (one per line), add more rooms or projects to a building later, remove an entry, or (administrator)
delete a building. Equipment keeps the location it was saved with when a list entry is removed. The starting list
(1st/2nd Flr. Main and Annex buildings, Palo Office, Real Office, Roaming | Multi-site) is loaded once by the SQL import.

Existing install: import `upgrade_all.sql` once (adds only new tables; safe to run again).
New install: `schema.sql` already includes everything.

Device passwords are encrypted with the key in `app/secret.key`, created on first use.
Back that file up with the database: if it is lost, the saved passwords cannot be read
and must be typed in again. Never put it in a public folder (app/ is already blocked).
Only administrators can see or change logins; every look is logged. Supervisors can add and
edit equipment; administrators can also delete. Change this in `PERMISSIONS` in `app/config.php`.

## Settings > IP Access Filter (administrator only)

When switched on, an account can sign in only from an authorized IP address, unless the administrator
has whitelisted that account ("Whitelist"), in which case it can sign in from anywhere.
A non-whitelisted person who uses the right password from an unauthorized address is refused with a
warning popup and the attempt is logged. Sign-ins, blocked and failed attempts, and every change to the
filter appear in Logs (administrator only), with the IP address.

* The public IP is always checked first (the one whatismyipaddress.com shows; looked up through `PUBLIC_IP_SERVICES`,
  cached 10 minutes) and must match a public rule. Only then is the local address checked: if the list has local
  rules (192.168.x.x, 10.x.x.x, 127.0.0.1) and the visitor is on a local network, their local address must match one too.
  A list with only local rules allows nobody. A visitor who arrives with a public address (for example through
  Cloudflare) has no separate local address, so only the public check applies.
* Rules can be a single address (203.177.127.150, 127.0.0.1) or a range (203.0.113.0/24, 192.168.1.0/24, 10.0.0.0/8).
  IPv6 works too. Ranges wider than IPv4 /8 (IPv6 /16), `0.0.0.0` and multicast are refused.
* Behind a tunnel or proxy on the same machine, a visitor on your LAN shows up with their local address only if the
  proxy forwards it; otherwise the public-IP rule is the one that applies.
* The filter is checked on every page, not only at sign-in: removing an address or a whitelist signs the
  affected people out on their next click.
* The system refuses a change that would lock the administrator who is making it out.
* Locked out anyway? `php tools/ip_filter_off.php` switches the filter off.
* Behind Cloudflare, a Cloudflare Tunnel (cloudflared) or a reverse proxy: the real visitor address is read from the
  header the proxy adds (CF-Connecting-IP, X-Real-IP or X-Forwarded-For). Those headers are believed only when the
  request comes from Cloudflare's published addresses (`CLOUDFLARE_RANGES`), from this server itself (a tunnel or
  proxy on the same machine) or from an address in `TRUSTED_PROXIES`; from anyone else they are ignored, since they
  could be faked. The Settings page shows how your address was detected and the raw headers, for troubleshooting.
* Import `upgrade_all.sql` once (it creates every new table; the app's database account then needs only SELECT/INSERT/UPDATE/DELETE).

## Settings > Theme (everyone)

Each person picks their own look: System (follows the device), Light, Dark, Cloud, Ocean, and seasonal
themes Christmas, New Year, Valentines, Sakura, Summer, Autumn (also the "fall" look) and Halloween, plus Space (rockets, shooting stars and an asteroid belt).
The choice is saved on the account (and in a cookie so the sign-in page matches). Seasonal themes can show
falling snow, hearts, leaves and so on; there is a switch to turn that off, and it is off automatically for
devices set to reduced motion. The `inv_user_prefs` table comes from `upgrade_all.sql`.

To add or change a theme, edit the palettes in `tools/gen_themes.py`, run `python3 tools/gen_themes.py`
(it rewrites `public/assets/themes.css` and warns about low text contrast), then add the theme to `THEMES`
in `app/theme.php`, and its decorations in `public/assets/app.js` if wanted.

## Logs

Everything in the Equipments module is logged (equipment added, edited and deleted with what changed, device
logins viewed, buildings/rooms/projects added or removed). The Action filter has "Equipment (all activity)".

Logs has two tabs: **Consumables** (restock, claims, requests, count corrections, item changes: your stock history)
and **Equipment & system** (equipment, locations, accounts, sign-ins, IP filter, clearing). They are cleared
separately, so clearing one never touches the other.

Administrators have a clear button on each tab (Today, Last 7 days, Last 30 days or Clear all), confirmed with the
administrator's own password (5 wrong passwords in 10 minutes pauses it). "Last 7 days" removes the entries from
the past 7 days and keeps older ones. A "Logs cleared" entry saying who cleared which logs, how many entries and when
is written afterwards, kept in the Equipment & system tab, so it also survives clearing the consumable logs.
Wrong-password attempts are logged too.

## Sign-in assistant

The chat bubble at the bottom right of the sign-in page answers common questions (greetings, what the system is for,
forgotten password, wrong password or locked account, unauthorized connection, no account, automatic sign-out).
It is a fixed list of answers in `public/assets/assistant.js`: it never contacts the server or the database, so it
cannot see or share any data, and it refuses requests for passwords, user lists or database content. To add or change
an answer, edit the `topics` list at the top of that file.

### Tunnel or proxy on another machine

If a Cloudflare tunnel (cloudflared) or reverse proxy runs on a different machine or container than the site, the
server sees every visitor as that machine's inside address (for example 192.168.33.222) and only learns the real
visitor from the `CF-Connecting-IP` / `X-Forwarded-For` headers. Anyone can type those headers, so they are believed
only from a trusted address. Until the address is trusted, the filter fails closed: the real visitor is unknown and
accounts that are not whitelisted cannot sign in. A whitelisted administrator opens Settings > IP Access Filter and
clicks "Trust <address>" (or lists it in `TRUSTED_PROXIES` in `app/config.php`). From then on the logs and the
rules use the real visitor address.
