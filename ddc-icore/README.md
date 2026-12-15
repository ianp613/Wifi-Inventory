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

Sidebar: Equipments > Manageable / Unmanageable. Every item has a name, type, location,
assigned to and remarks. Manageable devices (routers, managed switches, APs) also have
IP address, MAC, VLAN, management port and protocol, firmware, username and password.
Unmanageable items (tables, chairs, unmanaged switches) have a quantity instead.

Existing install: import `upgrade_equipment.sql` once (adds the `inv_equipment` table only).
New install: `schema.sql` already includes it.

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

* The filter uses the visitor's PUBLIC IP, the one whatismyipaddress.com shows. Someone on the same network as
  the server (localhost, 192.168.x.x, 10.x.x.x) shares that network's public IP, so the server looks it up from
  the internet (services listed in `PUBLIC_IP_SERVICES` in `app/config.php`). The server therefore needs internet
  access. The result is cached for 10 minutes and refreshed at every sign-in.
* Add a single public address (203.177.127.150) or a range (203.0.113.0/24). IPv6 works too.
  Local addresses (127.0.0.1, 192.168.x.x, 10.x.x.x) are refused as rules.
* The filter is checked on every page, not only at sign-in: removing an address or a whitelist signs the
  affected people out on their next click.
* The system refuses a change that would lock the administrator who is making it out.
* Locked out anyway? `php tools/ip_filter_off.php` switches the filter off.
* If the server is behind a reverse proxy or load balancer, list its address in `TRUSTED_PROXIES` in `app/config.php`,
  otherwise every visitor looks like the proxy. Leave it empty on a normal server.
* Tables are created automatically on first use; `upgrade_ip_filter.sql` does the same by hand.

## Settings > Theme (everyone)

Each person picks their own look: System (follows the device), Light, Dark, Cloud, Ocean, and seasonal
themes Christmas, New Year, Valentines, Sakura, Summer, Autumn (also the "fall" look) and Halloween.
The choice is saved on the account (and in a cookie so the sign-in page matches). Seasonal themes can show
falling snow, hearts, leaves and so on; there is a switch to turn that off, and it is off automatically for
devices set to reduced motion. The `inv_user_prefs` table is created automatically on first use.

To add or change a theme, edit the palettes in `tools/gen_themes.py`, run `python3 tools/gen_themes.py`
(it rewrites `public/assets/themes.css` and warns about low text contrast), then add the theme to `THEMES`
in `app/theme.php`, and its decorations in `public/assets/app.js` if wanted.
