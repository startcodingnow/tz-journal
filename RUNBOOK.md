# RUNBOOK — running TZ Journal locally

Everything you need day-to-day. All commands run in a terminal, **from the project folder**:

```bash
cd ~/projects/tz
```

> If `docker` ever says *"permission denied"*: log out and back in once — your user is
> in the `docker` group, but sessions started before that change don't know it yet.

---

## Cheat sheet

The toggle script `./tz.sh` covers the two most common rows — use it for day-to-day
start/stop. The manual commands remain for everything else.

| Action | Command | Your data |
|---|---|---|
| **Toggle the app** (start or full stop) | `./tz.sh` | kept* |
| Show the current state | `./tz.sh status` | — |
| Start with existing data (manual) | `docker compose up -d` | kept |
| Start with clean tables (manual, fresh install) | `docker compose down -v` then `docker compose up -d`, then run the installer | **wiped** |
| Stop the containers only (engine stays on) | `docker compose stop` | kept |
| Resume the containers | `docker compose start` | kept |
| **Full stop manually** | `docker compose stop` then `sudo systemctl stop docker.socket docker.service containerd` | kept |
| Start again after a full stop | `sudo systemctl start docker` then `docker compose up -d` | kept |
| Database backup | see *Backups* below | — |

\* `./tz.sh` only wipes when you answer "2) fresh" and type `fresh` to confirm.

---

## Starting the app — two scenarios

The steps are genuinely different, so pick deliberately:

| Your situation | Follow |
|---|---|
| The tables already hold your data (normal day-to-day) | **Scenario A** |
| The tables should be empty and the installer should run | **Scenario B** |

### Scenario A — start with existing data

```bash
cd ~/projects/tz
docker compose up -d
```

1. Wait a few seconds until `tz-db` reports **(healthy)**.
2. Open **http://localhost:8080** and log in — your users, trades, accounts and
   imports are all there, exactly as you left them.

(If you previously only stopped the containers — Level 1 below — `docker compose start`
works too and is a touch faster.)

### Scenario B — start with clean tables (fresh install)

⚠ **This deletes every user, trade, import and account.** Back up first if in doubt
(see *Backups* below).

```bash
cd ~/projects/tz
docker compose down -v      # deletes the database volume — the tables cease to exist
docker compose up -d
```

1. The first boot takes ~30 seconds while MariaDB initializes, then `tz-db` is **(healthy)**.
2. Open **http://localhost:8080** — because no tables exist, the **installer** appears.
3. Fill in your name, email and password — it creates the tables, seeds the CME
   contract specs, and the first account becomes the group admin.
4. Import your NinjaTrader exports on the Import page. Deduplication starts empty,
   so every fill imports fresh.

It is the same application in both scenarios — the only difference is whether the
database volume exists. `down -v` is what removes it.

**A gentler third option:** you rarely need a full wipe —
- *Admin → member → Danger zone* wipes one user's trading data (login kept),
- *Accounts → provider → account → Clear trades* empties a single account.

Both leave everything else untouched.

---

## Stopping — three levels

### Level 1 — stop the containers (daily off switch)

```bash
docker compose stop
```

- All three containers halt and consume **no CPU and no RAM**; your data is safe.
- Resume with `docker compose start` (seconds, no re-initialization).
- **But:** the Docker engine itself (`dockerd`, `containerd`) keeps running in the
  background as system services — idle, but present in your process list.
  If you want those gone too, use Level 2.

### Level 2 — full stop: nothing Docker-related in the process list

```bash
docker compose stop                                            # 1) halt the containers
sudo systemctl stop docker.socket docker.service containerd   # 2) halt the engine
```

After this, **no Docker-related process remains** on the host. Verify it:

```bash
pgrep -af 'dockerd|containerd'     # → no output = clean
```

Notes:

- The `sudo` password is required — these are system services.
- This stops Docker for the **whole machine**, not just this project. Fine as long as
  TZ Journal is the only thing using Docker here.
- `docker.socket` is stopped deliberately: otherwise any `docker …` command would
  silently restart the engine. With the socket stopped, Docker stays down until you
  start it again on purpose (see below).

### Level 3 — keep it off across reboots

On this machine all three services are **enabled**: a manual stop (Level 2) does not
survive a reboot — the engine comes back at boot. To keep it off permanently:

```bash
sudo systemctl disable docker.service docker.socket containerd
```

To have it back permanently (auto-start at every boot, like now):

```bash
sudo systemctl enable --now docker.service
```

### Reboot behavior at a glance

| State when you shut down | After reboot |
|---|---|
| Containers explicitly stopped | stays stopped |
| Containers running | auto-starts with the machine |
| Engine stopped (Level 2), services still enabled | engine returns at boot |
| Engine stopped + disabled (Level 3) | nothing starts until you start it |

---

## Starting again after a full stop (Level 2 or 3)

```bash
sudo systemctl start docker      # brings up dockerd + containerd
cd ~/projects/tz
docker compose up -d
```

→ **Scenario A** resumes with all your data. (Only after a Level-3 disable do you also
run `sudo systemctl enable --now docker.service` once, if you want it back for good.)

---

## Backups — do this before any reset

One line, from the project folder (creates `tz-backup-YYYY-MM-DD.sql`):

```bash
docker compose exec -T db mariadb-dump -u tz -ptz_dev_password tzjournal > tz-backup-$(date +%F).sql
```

Restore into a running database:

```bash
docker compose exec -T db mariadb -u tz -ptz_dev_password tzjournal < tz-backup-YYYY-MM-DD.sql
```

Trade screenshots are files, not database rows — copy the **`storage/` folder** along
with your `.sql` backups for a complete snapshot.

---

## If something looks wrong

| Symptom | Try |
|---|---|
| `docker: Cannot connect to the Docker daemon` | The engine is stopped — `sudo systemctl start docker`, then `docker compose up -d` |
| App doesn't respond | `docker compose ps` — is `tz-web` Up and `tz-db` **(healthy)**? |
| Server error in the browser | `docker compose logs web` (add `-f` to follow live) |
| Database issues | `docker compose logs db` |
| "Just turn it off and on again" | `docker compose restart web` (restarts the app only; active logins are dropped — everyone just logs in again) |
| Port 8080/8081 already used by something else | in `docker-compose.yml`, change the **left** number: `"8080:80"` → `"8090:80"` |

---

## Testing with your group on the local network

While the app runs on this machine, others in the same Wi‑Fi/network can use it too:

1. Find this machine's address: `hostname -I`
2. They open **http://THAT-IP:8080** (e.g. `http://192.168.1.42:8080`)
3. Create their logins in **Admin → + Add member**

Everyone only ever sees their own trades. Same rules when you later deploy to Hostinger —
only the address changes.

---

## Reference — dev credentials (local only, never production)

| What | Value |
|---|---|
| App | http://localhost:8080 |
| phpMyAdmin | http://localhost:8081 — `root` / `root_dev_password` |
| Database | name `tzjournal`, user `tz`, password `tz_dev_password` |
| Direct SQL (SQLTools, DBeaver, CLI) | host `127.0.0.1`, **port `33306`** (mapped to MariaDB 3306), database `tzjournal`, user `tz`, password `tz_dev_password` |
| Data storage | Docker volume `tz-journal_dbdata` (DB) + folder `storage/` (screenshots) |

The app stores all timestamps in UTC and displays them in New York (ET) time.

## Static analysis (PHPStan)

One-time setup (host): download the PHAR —
`curl -sL https://github.com/phpstan/phpstan/releases/latest/download/phpstan.phar -o /tmp/opencode/phpstan.phar`
then `sg docker -c 'docker cp /tmp/opencode/phpstan.phar tz-web:/tmp/phpstan.phar'`.

Run (level 5, application code):

```
sg docker -c 'docker exec tz-web php -d memory_limit=-1 /tmp/phpstan.phar analyse \
    /var/www/html/app/Controllers /var/www/html/app/Models /var/www/html/app/Services \
    /var/www/html/app/Constants.php /var/www/html/app/Router.php \
    --level=5 --autoload-file=/var/www/html/tests/stan_bootstrap.php --no-progress'
```

Views are templates and are excluded by design. Keep the tree at zero errors
before deploys: every fix so far has either caught a real bug or tightened a
docblock.
