# DDC ICORE

Integrated Control Resource & Equipment System

Two modules: consumables (stock, requests, usage, logs) and users.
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
