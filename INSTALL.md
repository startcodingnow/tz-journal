# INSTALL — TZ Journal setup guide

Two ways to run the app: the **Docker sandbox** (local, zero web-host setup)
or **any PHP web host** (shared hosting friendly — no SSH, no Composer).
Both end at the same one-time installer.

---

## Path A — Docker sandbox (local)

Requirements: Docker + Docker Compose v2.

```bash
git clone <this repository's URL>
cd tz-journal
docker compose up -d
```

Open `http://localhost:8080` — the installer starts (see below). Data lives in
the `tz-journal_dbdata` volume; `docker compose down` keeps it, `down -v`
deletes it — back up first (RUNBOOK has the one-liner).

The bundled `tz.sh` wraps the full lifecycle (start with existing data, fresh
install with typed confirmation, full stop including the Docker engine).

---

## Path B — Any PHP web host (shared hosting)

Requirements: PHP 8.1+ with `pdo_mysql`, a MySQL/MariaDB database, Apache with
`mod_rewrite`. No SSH, no Composer, no build step — this app deploys by
file upload.

1. **Create a database** in your hosting panel. Note the four values:
   host (usually `localhost`), database name, username, password.
2. **Upload the code.** Zip the `src/` folder, upload the zip via your panel's
   file manager into the domain folder, extract. Then create a `storage/`
   folder **next to** `src/`. The layout must be:

   ```
   your-domain-folder/
   ├── src/
   │   ├── app/
   │   └── public/     ← the web root
   └── storage/
   ```

3. **Point the document root** of your domain/subdomain at
   `src/public`. This is the key security setting: code and storage sit above
   the web root, unreachable by browser.
4. **Edit `src/app/config.php`** — put your four database values into the `db`
   section. (While there: `fees.nt_commission_per_side` is where your broker's
   base commission lives if you use the auto-computing importers.)
5. **Open the site.** The installer runs once: it creates the schema from
   `app/schema.sql` and asks you to create the first admin account. After
   that it refuses to run again.

### After the first login

- **HTTPS:** install your host's SSL certificate, then uncomment the two
  `RewriteCond`/`RewriteRule` lines under "Force HTTPS" in
  `src/public/.htaccess`.
- **Import your trades:** drop your broker exports on the Import page —
  see [IMPORTS.md](IMPORTS.md) for all supported formats and their
  self-healing clocks.
- **Add members:** Admin → Add member → they receive a temporary password and
  must set their own at first login. Each member's data is fully isolated.
- **PHP version:** if pages come up blank, your host may be on an old PHP —
  set PHP 8.x in the panel.

### Upgrades

Replace the `src/` folder (your `config.php` edit is inside it — keep a copy
and restore it after) and reload. `storage/` and the database are untouched.
Schema changes ship in `app/schema.sql` and are called out in release notes.

---

## Fresh-install data notes

A fresh instance starts empty: no accounts, no trades, no bars. The importers
create accounts automatically from your exports; accounts needing extra setup
(starting balance, funded date, per-account fees) are configured per account
on the Accounts page. The instrument list (MNQ, MES, ES, NQ, MYM, M2K, RTY, YM,
MCL, CL, MGC, GC) is preconfigured with point values and tick sizes.
