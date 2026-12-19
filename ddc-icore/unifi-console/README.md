# DDC ICORE: UniFi MAC & Voucher Console

Lets staff register device MAC addresses on allow-listed Wi-Fi networks and hand out guest-portal vouchers, using your
UniFi controllers. Sign-in uses the same accounts as the DDC ICORE inventory system (table `inv_users`); everything the
console records itself (networks, MAC registrations, vouchers, logs) is kept in a local SQLite file.

## Requirements
PHP 8.1+ with the extensions `curl`, `pdo_sqlite`, `pdo_mysql`, `openssl` and `mbstring` (all are in XAMPP; enable them in
`php.ini` if the page says one is missing).

## Install
1. Copy this folder to the web root (for example `htdocs/unifi-console/`).
2. Replace `app/db_v3.php` with the one from your inventory system, so it points at the same database
   (`inventory_system`). Nothing is created or changed in that database: the console only reads `inv_users`.
3. Make sure the `storage/` folder is writable by the web server. On first use it creates `unifi.sqlite` and
   `secret.key` there. **Back up both**: without `secret.key` the saved controller passwords cannot be read.
4. Open `http://localhost/unifi-console/` and sign in with an inventory account.

## Who can do what
| | Administrator | Supervisor | User |
|---|---|---|---|
| Add MAC address / request voucher | yes | yes | yes |
| Remove MAC address | yes | yes | yes |
| See everyone's MAC addresses and logs | yes | yes | yes |
| Clear logs (password required); see administrators' log entries | yes | no | no |
| Generate vouchers, sync | yes | yes | no |
| See everyone's vouchers | yes | yes | only their own |
| Add / edit / disable networks | yes | no | no |

Change the table in `app/config.php` (`PERMISSIONS`) to adjust.

## Adding a network (Networks page, administrator)
* **Controller type**: Auto-detect works for both. Classic (software controller, Cloud Key Gen1) normally uses port
  **8443**; UniFi OS (UDM, UDM-Pro, Cloud Key Gen2) uses **443**.
* **Site ID**: `default` for the default site. For another site it is the short code in the controller address
  (`/manage/site/<code>/`), not the display name.
* **Username / password**: a local UniFi administrator account (not an SSO or two-factor account). The password is
  encrypted before it is stored and is never shown again.
* **Verify the HTTPS certificate**: leave off for the controller's own self-signed certificate.
* The connection is tested before anything is saved, with a clear message when the address, port, site or password
  is wrong.

## How it works
* **MAC addresses**: only SSIDs with MAC filtering turned on and set to *allow* are offered. Adding writes the MAC to the
  SSID's allow list on the controller; removing takes it off. Devices that were already on the controller list are
  not touched, and the dashboard shows them as "not recorded".
* **Vouchers**: the console keeps the pool of unused vouchers and hands out one per request, refreshing the list from the
  controller first so a code already used elsewhere is never given out, and never the same code twice. Staff
  can generate more (1 to 200, with a validity). A network's warning level (Networks > Edit) turns the counter red.
* **Logs**: every add, removal, voucher request and network change is recorded with who, when and where.
* Sessions end after 30 idle minutes. There is no "remember me".

## Security notes
* Controller passwords: encrypted (AES-256-GCM) with the key in `storage/secret.key`; `storage/` and `app/` are blocked from
  the web by `.htaccess`. If your web server ignores `.htaccess`, move them outside the web root.
* All forms use CSRF tokens and role checks on the server. Users cannot reach pages or actions their role lacks.
* This console does not apply the inventory system's IP Access Filter. Put it behind the same protection (for
  example the same Cloudflare rules) if you need that.
* The controller is reached from the web server, so that machine must be able to reach each controller's address.
