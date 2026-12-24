# Import Workflow — TradeZilla-style Journal

One drop zone on the **Import page**, four file formats, auto-detected by their
header. Re-dropping any file is always safe — every importer deduplicates.

## The four formats

| # | File | Detected by | Produces | How you generate it |
|---|------|-------------|----------|---------------------|
| 1 | **Executions grid** | semicolon header `Instrument;Action;Quantity;…` | Journal trades (Dashboard, Trades, Calendar) | NinjaTrader **desktop** → executions grid → export (your existing `NinjaTrader Grid … .csv` files) |
| 2 | **Web Orders report** | comma header with `Fill Time` + `Status` + `Filled Qty` | Journal trades | NinjaTrader **web dashboard** → Orders → download (`Orders.csv`) |
| 3 | **Trade packages** | comma header with `TradeId` + `BarTimeUtc` | Rich chart packages: entry/exit/add/partial events, order names | Your NinjaTrader export script (`Trade_MNQ_….csv`) |
| 4 | **Market history** | headerless `YYYYMMDD HHMMSS;O;H;L;C;V` (NT `Last.txt`) **or** the CSV bar spec below | Shared chart bars behind **every** trade chart | NinjaTrader data export per contract (`MNQ 12-26.Last.txt`) |

### CSV bar spec (for script-generated bar files)

```csv
Instrument,BarTimeLocal,BarTimeUtc,Open,High,Low,Close,Volume
MNQ DEC26,2026-12-10 09:30:00,2026-12-10 14:30:00,26650.25,26675.5,26640,26660.75,13291
```

`BarTimeUtc` = the minute the bar **opens**. Native `Last.txt` files
(end-stamped UTC) work as-is — no conversion needed.

## What happens automatically on every drop

- **Accounts** are found or created by broker account number.
- **Position pairing**: stacking, partial exits, reversals — from raw fills
  to round-turn trades.
- **Commissions**: grid files carry them; Orders/packages auto-compute
  $0.39 NT + the account's additional fee ($0.55 for the live account =
  $0.94 per side per contract).
- **Dedup** — the layers stack:
  - grid and orders: by broker ID (NT execution ID / Order ID) **plus shared
    fill fingerprints** vs existing executions from other formats and manually
    entered trades (same instrument/side/qty/price at the same UTC second;
    manual entries match within 2 minutes and one tick)
  - packages: by TradeId + timestamp
  - bars: by instrument + timestamp (upsert)
- **Clock self-alignment**: packages are fingerprint-matched against the
  market layer; a wrong exporter offset (e.g. the old +3h/ET mixup) is
  corrected automatically and noted in the import summary.
- **Market-layer enrichment**: every package import also upserts its bars
  into the shared chart history (only after clock verification).

## Daily rhythm

1. Trade — desktop or web, it does not matter.
2. Drop the day's **grid export** (covers everything on the account,
   including web-placed trades) **or** the web **Orders.csv** — either one
   completes the journal; overlaps between them are deduplicated.
3. Drop the day's **packages** — they add event detail to the charts.
4. Done. Manual trade entry (`Trades → New`) is only needed for gaps that
   no export covers — and such trades are charted from the market layer too.

## Periodically

- New contract files (`MNQ 03-27.Last.txt`, `MNQ 06-27.Last.txt`, …) — drop
  them as they become available; the chart history grows, older data is
  never touched. Later contracts win overlapping minutes (front-month
  continuous pricing).
- New instruments (MES, NQ, …) work the same as long as the instrument
  exists in the app's instrument list (all common CME futures are
  preconfigured).

## Traveling / changing your system clock

NinjaTrader Desktop is pinned to **US Eastern**, which makes almost every
path location-independent:

| Source | Clock it carries | Travel-safe? |
|--------|------------------|--------------|
| Executions grid (desktop) | NT platform clock — **always ET** | Yes, nothing to do |
| Market history (`Last.txt`) | UTC | Yes, nothing to do |
| Trade packages | Chart clock (ET) + script's UTC guess | Yes — self-aligned against the market layer |
| **Web Orders report** | **Browser/system clock** — changes with location | Yes — **self-aligning**: fill pairs are matched against the market bars and the whole file is corrected automatically (30-minute shift granularity, verified with a simulated +4h machine clock) |

What to look out for:

1. **Keep NinjaTrader set to EST/US Eastern** — that single setting makes the
   desktop exports travel-proof.
2. When trading somewhere new, the Orders aligner wants that day's market
   bars. Re-export and drop the current contract's `Last.txt` together with
   (or before) the day's Orders file — a fresh export covers recent days.
3. If the clock **cannot** be verified (no market data for the file's days),
   the import falls back to the home-timezone assumption and says so in the
   summary: *"Clock not verifiable … double-check these times."* Re-dropping
   the file after the matching `Last.txt` import will verify it — but note
   that already-imported rows keep their first import's times, so verify
   before relying on them.

## Known recommendation

The package exporter script writes `BarTimeUtc` with the machine's São
Paulo offset while its `BarTimeLocal` column is the chart's ET clock — the
importer self-corrects this against the market layer, but fixing the
script (BarTimeUtc = chart time **+5 h** in winter, or true UTC) removes
the need.
