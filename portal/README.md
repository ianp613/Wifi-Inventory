# UniFi Voucher Captive Portal

PHP + JavaScript + SQLite captive portal for several UniFi controllers/sites, with a voucher manager,
user list, dashboard and a theme editor for the guest page.

## Requirements
PHP 8.1+ with `pdo_sqlite`, `curl`, `mbstring`, `json`; Apache (mod_rewrite) or nginx + php-fpm.
The web server must be able to reach every controller on its API port (8443), and the controllers'
guests must be able to reach this server (port 80/443) **before** they are authorized.

## Quick start without Apache/nginx (PHP built-in server)
If the 404 page says "The requested resource ... was not found on this server", the site is running on `php -S`, which ignores `.htaccess`.
Start it with the router instead: `start-server.bat` (Windows) or `./start-server.sh` (Linux), or by hand:
`php -S 0.0.0.0:8080 -t public dev/router.php`
The router maps `/guest/s/<site>/` to the portal. Put a reverse proxy / tunnel for `https://<your-domain>` in front of that port. For heavy use prefer Apache or nginx.

## Install
1. Copy the folder to the server (e.g. `/var/www/unifi-portal`) and point the web root at **`public/`**.
   `app/`, `data/` and `bin/` must stay outside the web root (they hold the SQLite file and the controller passwords).
2. Make `data/` and `public/uploads/` writable by the web user: `chown -R www-data data public/uploads`.
3. Apache: `public/.htaccess` already contains the rewrite. nginx: see `nginx.conf.example`.
4. Open `http://<server>/admin/` and sign in with **Administrator / CmoS23826867** (change it on the Account page).
   Your four controllers from `app/config/controllers.json` are imported on first run; after that they are managed on the **Networks** page.
5. Cron (every minute) - expires sessions and makes sure controllers drop guests whose time is over:
   `* * * * * php /var/www/unifi-portal/bin/maintenance.php`

## UniFi controller setup (do this on each controller / site)
Settings -> Guest Hotspot (or Hotspot -> Hotspot Portal):
- Authentication: **External Portal Server** -> the IP or hostname of this server.
- Pre-Authorization Access: add this server's IP/domain so guests can open the portal **before** they have internet (required when the portal is hosted outside your LAN).
- Enable the guest portal on the guest SSID (e.g. "DDC Free Wifi").
**The External Portal Server field only accepts a plain IPv4 address** (no `https://`, no domain, no port, no path).
UniFi then sends guests to `http://<that-IP>/guest/s/<site-id>/?id=...` - always on port 80 at the web root of that IP.
So the server must answer **plain HTTP on that IP** at `/guest/s/<site-id>/`. If the app lives in a sub-folder (e.g. `/portal/public/`), add a rewrite at the web root of the site that answers on the IP:

Apache (`.htaccess` in the document root, or in the vhost for the IP):
```
RewriteEngine On
RewriteRule ^guest/s/([^/]+)/?$ portal/public/guest/index.php?site=$1 [QSA,L]
```
nginx:
```
location ~ ^/guest/s/([^/]+)/? {
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /var/www/html/portal/public/guest/index.php;
    fastcgi_param SCRIPT_NAME /portal/public/guest/index.php;
    fastcgi_param QUERY_STRING site=$1&$args;
}
```
Test from a phone/PC: `http://<IP>/guest/s/default/?id=aa:bb:cc:dd:ee:ff` must show the portal. If the domain is behind a proxy/CDN (e.g. Cloudflare), use the origin server's real IPv4, and make sure port 80 answers for that IP.
(If the page's logo/API calls ever 404, set the env var `PORTAL_BASE=/portal/public`.)

Guests are redirected to `/guest/s/<site-id>/?id=<mac>&ap=<ap-mac>&ssid=...&url=...`.
**Site IDs must be unique across controllers** (yours are: default, z1qqymab, 5n1pz4m9, dqevxwsa) - the portal uses the site ID to find the network.

## How it works
- **Voucher types**: *Single-use* = one device, once. *Multiple-use* = up to N devices, each device once. *Unlimited* = any number of devices (each is still held back by the cooldown). Each device gets its own timer.
- **Time runs on the wall clock** from redemption (`expires_at`) whether or not the device is connected. On return the portal re-authorizes the device for the time that is left; once it is over the device is in cooldown.
- **Cooldown** (User Settings): after time is used up (or an admin unauthorizes the device) the device cannot enter a voucher until the cooldown ends. *Reset cooldown* in the User List clears it. It is per device (MAC), across all networks.
- **Voucher codes** are always 6 digits. The guest portal shows six boxes (digits only, paste works). There is no verification code.
- **User List**: pick a network and SSID. *Unauthorize* disconnects and ends the session (cooldown starts), *Reconnect* (every device) re-authorizes for the remaining voucher time (also restores an unauthorized session that still has time) and forces the device to reconnect; *Unauthorize* is shown only for devices connected through a guest SSID, *Reset cooldown* lets the user enter a new voucher.
- Wrong-code lockout (User Settings) is applied per device and per IP.

## Notes
- If a phone uses a **private/random MAC**, each SSID/network may look like a new device and bypass the cooldown. Turn private MAC off for the guest SSID on the phones, or accept it.
- Controller passwords are stored in plain text in `data/portal.sqlite` (the API needs them). Keep `data/` outside the web root and use a dedicated, least-privilege controller account.
- Serve `/admin/` over HTTPS if it is reachable from outside.
- Works with classic controllers (port 8443) and UniFi OS consoles (auto-detected).

## Development / testing
`dev/mock_unifi.php` is a fake controller; `dev/router.php` is a router for `php -S`:
```
php -S 127.0.0.1:9443 dev/mock_unifi.php
php -S 127.0.0.1:8080 -t public dev/router.php
```
Environment: `PORTAL_DATA_DIR` (data folder), `PORTAL_TZ` (default Asia/Manila).

## Traffic history and security log

* **Traffic** page: data usage, devices online, per-network totals and top devices. A sample is saved every 5 minutes (kept 90 days; per-device daily totals 1 year).
* **Security** page: wrong codes, lockouts, devices hitting the cooldown, same-name/several-MAC devices, admin sign-in log (kept 180 days), and an Unlock button.
* Admin sign-in is blocked for 15 minutes after 10 failed attempts from one IP.
* If download/upload look reversed, tick *Swap download / upload* in User Settings.

### Scheduler (required for traffic history)
`bin/maintenance.php` collects traffic and expires sessions. Run it every minute.

Windows (Task Scheduler), adjust the paths:

    schtasks /create /sc minute /mo 1 /tn "WifiPortal" /tr "C:\xampp\php\php.exe D:\Systems\Wifi-Inventory\portal\bin\maintenance.php"

Linux cron: `* * * * * php /path/to/portal/bin/maintenance.php`

### Behind a proxy / tunnel
If the portal is reached through a reverse proxy or tunnel, set the environment variable `PORTAL_TRUST_PROXY=1` so the real client IP is used for lockouts and logs. Without it all guests share the proxy's IP.

### Sites & APs
The **Sites & APs** page shows every controller and access point live (online/offline, clients, SSIDs in use, uptime, firmware) and keeps an up/down history. Outages are only recorded while someone has the page open or `bin/maintenance.php` is scheduled (every minute), so keep the scheduled task running.
