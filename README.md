# TZ Journal

A self-hosted trading journal for CME futures — TradeZella-style dashboards in
plain PHP 8 + MySQL/MariaDB. No framework, no Composer, no build step:
upload it to any PHP host and it runs.

## Features

| Area | What you get |
|---|---|
| **Dashboard** | 18 performance, trade-quality, risk and cost tiles; **Today by account** table (closed/gross/commission/net per account); equity curve and drawdown charts; time-of-day and weekday analytics; quick date ranges (Today/7D/30D/MTD/YTD/All), remembered date + account filters, responsive mobile layout |
| **Trades** | Paginated (100/page), searchable (symbol/account/provider/notes/tags/#id), ET closed-date range, tag + side + instrument filters, sortable columns, bulk add/remove tags, filter-aware CSV export, day journal drill-through |
| **Return math** | Time-weighted return (TWR) with flow-linked segmentation — deposits/withdrawals never distort performance |
| **Calendar** | Monthly view with daily P&L, weekly column, mood dots and a per-day journal; compact mobile scroll layout |
| **Insights** | Auto-generated behavioral findings: win-rate by hour/weekday, streaks, R-multiple and duration breakdowns, tag analysis |
| **Review** | Best & worst closed trades by period (Today/7D/30D/MTD/YTD/All + custom ET dates, top/bottom 5/10/20/All), summary stats, trade details and links (closed date/time opens the trade chart in a new tab); every column click-sortable in place (no reload, scroll position preserved) with ▲/▼ indicators; drag-reorder + show/hide **Columns & visibility** saved per user (default order Closed, Account, Symbol, Side, QTY, Points, Entry, Exit, Duration, Net P&L, Comm., Gross, R, Tags, Notes, #); scoped to a dated **lead-account history** timeline (“Lead at the time” or a specific historical lead account) so copied follower accounts are excluded |
| **Projections** | Scenario forecast for the live account and active non-sim prop accounts: plan-aware evaluation/funding/payout projections (LucidFlex 50K Evaluation/Funded and LucidDaily 25K Intraday Evaluation/Funded), effective-dated contracts and instrument steps, live recalculation, hypothetical planned accounts, monthly balance projection, **locked floor / cushion / payout capacity** columns, **50K Flex $150 winning-day probability** card (1×–4× MNQ empirical hit rates + sample days), per-account **Win-day odds**, payout schedule, **contract size advisor** (bootstrap median days vs breach risk for 1×–4× MNQ / LDI 2×, selectable max risk default 10%, per-account balance ladder + Suggested size column), and **Historical sample** selector (full lead history default incl. breached lead periods, lead history since 1 Dec 2026, active accounts since 1 Dec 2026, or custom lead-history start; followers/Sim leads excluded; timeline stays anchored 1 Dec 2026); scenarios saved per user |
| **Charts** | Every trade on candles (TradingView Lightweight Charts, vendored): entry/exit markers, price lines, volume histogram and VWAP overlays, **ET Day** + **CME Session** (18:00→17:00 ET) + week/month/3-months/all-data context, empty-range notices, fullscreen |
| **Prop-firm tracking** | Payouts ledger with paid/pending/denied lifecycle, provider-level costs (evals, resets), per-firm net position, **CSV tax export** (semicolon + German amounts by default) |
| **Accounts** | Multi-broker, grouped by provider; all-accounts **P&L list view** (gross/net, commissions, W/L, win rate, packages; header tooltips; per-user customizable provider order with up/down controls and reset, default NinjaTrader → Lucid → Tradeify → others; accounts A–Z within provider; period filter Today/7D/30D/MTD/YTD/All + custom ET closed-date range; drag table column headers directly to reorder (auto-saved) or use **Columns & visibility** to show/hide + arrow-reorder, persisted per user via generic `user_table_preferences`; default order Account, Provider, Broker account, Gross P&L, Net P&L, Commissions, Packages P&L, Win rate, W/L, Closed, Min balance, DLL; DLL/MB columns; "Only active accounts" on by default, unchecked includes archived); **prop account metadata** — account type/plan, status (active/passed/breached/closed), Daily Loss Limit (DLL) and trailing Minimum Balance (MB) shown in the list, cards and Dashboard DLL card; passed evaluations archive separately while funded accounts reset to their initial balance; per-account evaluation profit target auto-marks an active evaluation Passed evaluation + archived when closed-trade net P&L reaches the target; per-account fallback commission per side fills missing/zero commissions in execution exports; starting balances, deposits/withdrawals, per-account fees and limits; **lead-account history timeline** for copy-trading lead changes (current lead badge, editable effective dates); one-click archive for dead accounts |
| **Imports** | Four NinjaTrader formats, one drop zone, auto-detected: executions grid, web-app Orders report, trade packages, and 1-minute bar history — all with **stacked dedup** across IDs, formats and manual entries (re-drops are always free) and **self-aligning clocks** |
| **Admin** | Members overview/reset/deactivate, database usage stats, and **Instruments** management (add/edit/deactivate contract specs with validation) |
| **Export** | Full per-user JSON journal backup (accounts, trades, fills, tags, notes, orders, packages) and all-trades CSV with formula-prefix protection |
| **Multi-user** | Admin + isolated members; brute-force lockout, password policy, forced first-login change; per-user data wipe |

## Quick start

**Docker (local sandbox):**

```bash
docker compose up -d
# open http://localhost:8080 — the installer runs once, create your admin
```

**Any PHP web host:** upload the app, point the domain's document root at
`public/`, put your database credentials into `app/config.php`, open the site.
The installer creates the schema and your first admin account — then drop your
broker exports on the Import page.

Full guides: **[INSTALL.md](INSTALL.md)** (setup, both paths),
**[IMPORTS.md](IMPORTS.md)** (the import workflow and its self-healing clocks),
**[RUNBOOK.md](RUNBOOK.md)** (Docker operations, backups, tests, PHPStan).

## Architecture

Vanilla MVC: `public/index.php` → `app/Router.php` → Controllers →
Models/Services → Views. PDO prepared statements throughout; timestamps stored
UTC, displayed America/New_York; market data shared across users in one
`market_bars` table with pre-built higher timeframes. The schema lives in
`app/schema.sql`; the installer applies it.

```
src/
├── app/        Controllers, Models, Services, Views, support helpers
├── public/     web root (only this is ever reachable by browser)
└── tests/      CLI test suite (php tests/run.php) — HTTP-blocked
storage/        screenshots, outside the web root (create next to src/)
```

## Requirements

- PHP 8.1+ (pdo_mysql), MySQL 5.7+/MariaDB 10.4+ (utf8mb4)
- Apache with `mod_rewrite` (or nginx with an equivalent front-controller rule)
- No shell access needed on the host; no Composer, no npm

## Testing & quality

```bash
docker exec tz-web php /var/www/html/tests/run.php   # 85 contract tests, no DB needed
```

TWR, account P&L summaries, market-bar aggregation, clock alignment and
fingerprint dedup are covered by pure contract tests; the tree is kept at
**PHPStan level 5: zero errors** (see RUNBOOK for the invocation).

## License

[MIT](LICENSE) — use it, modify it, deploy it. No warranty; it is your book,
verify it against your broker.
