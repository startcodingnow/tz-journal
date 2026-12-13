# Samples — synthetic import files

All files here are **fully synthetic** (fake account numbers, fake prices,
no real market data). Use them to try the importers on a fresh instance:

| File | Format it demonstrates |
|---|---|
| `grid-sample.csv` | NinjaTrader desktop executions grid (semicolon) — journal trades |
| `orders-sample.csv` | NinjaTrader web app Orders report (comma) — journal trades |
| `package-sample.csv` | NinjaTrader trade package (TradeId + BarTimeUtc) — chart package |
| `bars-sample.csv` | 1-minute bar history — shared chart context |

Drop them on the Import page in any order — the header routes each one.
Re-dropping anything is always safe: every importer deduplicates.

Two things you will see on purpose:

- **orders-sample reports all four fills as duplicates** of grid-sample — the
  same fills in two formats, deduplicated by fingerprint (not by ID).
- The Orders import may note *"Clock not verifiable"* — the self-check saying
  the sample has too few fills to verify a machine clock. Real order history
  files are big enough.
