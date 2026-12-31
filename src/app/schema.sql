-- TZ Journal schema (MySQL / MariaDB)
-- All timestamps are stored in UTC.

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'member') NOT NULL DEFAULT 'member',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  failed_logins INT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_table_preferences (
  user_id INT UNSIGNED NOT NULL,
  table_key VARCHAR(64) NOT NULL,
  pref_key VARCHAR(64) NOT NULL DEFAULT 'columns',
  pref_value TEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, table_key, pref_key),
  CONSTRAINT fk_user_table_preferences_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  provider VARCHAR(50) NOT NULL DEFAULT 'Other',
  broker_account_number VARCHAR(64) NOT NULL,
  account_type VARCHAR(80) NULL,
  commission_mode ENUM('per_execution', 'round_turn_once') NOT NULL DEFAULT 'per_execution',
  extra_fee_per_side DECIMAL(10, 2) NULL,
  fallback_commission_per_side DECIMAL(10, 2) NULL,
  daily_loss_limit DECIMAL(10, 2) NULL,
  minimum_balance DECIMAL(12, 2) NULL,
  evaluation_profit_target DECIMAL(12, 2) NULL,
  starting_balance DECIMAL(12, 2) NULL,
  funded_at DATE NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  account_status ENUM('active', 'passed', 'breached', 'closed') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_accounts_user_broker (user_id, broker_account_number),
  CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Lead account timeline for copy trading. Each row starts a new lead-account
-- period from its ET calendar date until the day before the next entry.
CREATE TABLE IF NOT EXISTS account_lead_history (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  effective_from DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lead_history_user_date (user_id, effective_from),
  KEY idx_lead_history_account (account_id),
  CONSTRAINT fk_lead_history_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_lead_history_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Per-user ordering of broker/prop providers on the Accounts P&L list.
CREATE TABLE IF NOT EXISTS account_provider_order (
  user_id INT UNSIGNED NOT NULL,
  provider VARCHAR(50) NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, provider),
  KEY idx_account_provider_order (user_id, sort_order),
  CONSTRAINT fk_provider_order_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS instruments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  symbol VARCHAR(20) NOT NULL,
  name VARCHAR(100) NOT NULL,
  exchange VARCHAR(20) NOT NULL DEFAULT 'CME',
  point_value DECIMAL(10, 2) NOT NULL,
  tick_size DECIMAL(10, 4) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_instruments_symbol (symbol)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS imports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  provider VARCHAR(50) NOT NULL DEFAULT 'NinjaTrader',
  source_file VARCHAR(255) NOT NULL,
  format_key VARCHAR(50) NOT NULL DEFAULT 'ninjatrader_executions',
  rows_read INT UNSIGNED NOT NULL DEFAULT 0,
  rows_imported INT UNSIGNED NOT NULL DEFAULT 0,
  rows_duplicate INT UNSIGNED NOT NULL DEFAULT 0,
  rows_skipped INT UNSIGNED NOT NULL DEFAULT 0,
  trades_created INT UNSIGNED NOT NULL DEFAULT 0,
  trades_updated INT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_imports_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trades (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  instrument_id INT UNSIGNED NOT NULL,
  import_id INT UNSIGNED NULL,
  raw_symbol VARCHAR(40) NOT NULL,
  side ENUM('long', 'short') NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  entry_price DECIMAL(12, 4) NOT NULL,
  exit_price DECIMAL(12, 4) NULL,
  entry_at DATETIME NOT NULL,
  exit_at DATETIME NULL,
  is_open TINYINT(1) NOT NULL DEFAULT 0,
  stop_price DECIMAL(12, 4) NULL,
  points DECIMAL(12, 4) NOT NULL DEFAULT 0,
  gross_pnl DECIMAL(12, 2) NOT NULL DEFAULT 0,
  commission DECIMAL(10, 2) NOT NULL DEFAULT 0,
  net_pnl DECIMAL(12, 2) NOT NULL DEFAULT 0,
  r_multiple DECIMAL(8, 2) NULL,
  created_from ENUM('manual', 'import') NOT NULL DEFAULT 'manual',
  notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_trades_user_exit (user_id, exit_at),
  KEY idx_trades_user_instrument (user_id, instrument_id),
  KEY idx_trades_account (account_id),
  CONSTRAINT fk_trades_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_trades_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE,
  CONSTRAINT fk_trades_instrument FOREIGN KEY (instrument_id) REFERENCES instruments (id),
  CONSTRAINT fk_trades_import FOREIGN KEY (import_id) REFERENCES imports (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS executions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  import_id INT UNSIGNED NULL,
  instrument_id INT UNSIGNED NOT NULL,
  raw_symbol VARCHAR(40) NOT NULL,
  side ENUM('buy', 'sell') NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  price DECIMAL(12, 4) NOT NULL,
  executed_at DATETIME NOT NULL,
  commission DECIMAL(10, 2) NOT NULL DEFAULT 0,
  broker_exec_id VARCHAR(64) NOT NULL,
  trade_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_executions_broker (account_id, broker_exec_id),
  KEY idx_executions_user_time (user_id, executed_at),
  KEY idx_executions_trade (trade_id),
  CONSTRAINT fk_executions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_executions_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE,
  CONSTRAINT fk_executions_instrument FOREIGN KEY (instrument_id) REFERENCES instruments (id),
  CONSTRAINT fk_executions_import FOREIGN KEY (import_id) REFERENCES imports (id) ON DELETE SET NULL,
  CONSTRAINT fk_executions_trade FOREIGN KEY (trade_id) REFERENCES trades (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tags (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(50) NOT NULL,
  kind ENUM('general', 'strategy', 'setup', 'mistake') NOT NULL DEFAULT 'general',
  color CHAR(7) NOT NULL DEFAULT '#6366f1',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tags_user_name (user_id, name),
  CONSTRAINT fk_tags_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trade_tags (
  trade_id INT UNSIGNED NOT NULL,
  tag_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (trade_id, tag_id),
  CONSTRAINT fk_trade_tags_trade FOREIGN KEY (trade_id) REFERENCES trades (id) ON DELETE CASCADE,
  CONSTRAINT fk_trade_tags_tag FOREIGN KEY (tag_id) REFERENCES tags (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trade_screenshots (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  trade_id INT UNSIGNED NOT NULL,
  filename VARCHAR(255) NOT NULL,
  caption VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_screenshots_trade (trade_id),
  CONSTRAINT fk_screenshots_trade FOREIGN KEY (trade_id) REFERENCES trades (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Deposits and withdrawals per account. Cash flow, deliberately kept out of
-- trading P&L: value = starting balance + realized net + deposits - withdrawals.
CREATE TABLE IF NOT EXISTS provider_orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  provider VARCHAR(50) NOT NULL,
  order_ref VARCHAR(64) NULL,
  order_date DATE NOT NULL,
  product VARCHAR(255) NOT NULL,
  amount DECIMAL(12, 2) NOT NULL,
  payment_method VARCHAR(50) NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'completed',
  note VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_user_provider_ref (user_id, provider, order_ref),
  KEY idx_orders_user (user_id),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS account_transfers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  account_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  transfer_date DATE NOT NULL,
  direction ENUM('deposit', 'withdrawal') NOT NULL,
  amount DECIMAL(12, 2) NOT NULL,
  note VARCHAR(255) NULL,
  kind ENUM('transfer', 'payout') NOT NULL DEFAULT 'transfer',
  payout_status ENUM('paid', 'pending', 'denied') NULL,
  request_date DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_transfers_account (account_id),
  CONSTRAINT fk_transfers_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE,
  CONSTRAINT fk_transfers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Daily journal: one note + mood per user per ET calendar day.
CREATE TABLE IF NOT EXISTS day_notes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  note_date DATE NOT NULL,
  mood TINYINT UNSIGNED NULL,
  note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_day_notes_user_date (user_id, note_date),
  CONSTRAINT fk_day_notes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- NinjaTrader trade packages: one package = one exported trade with its bars
-- (UTC), events (UTC, millisecond precision) and package-level totals.
-- Re-importing the same package extends it (bars/events dedup), never duplicates.
CREATE TABLE IF NOT EXISTS market_bars (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  instrument_id INT UNSIGNED NOT NULL,
  tf SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  bar_time_utc DATETIME NOT NULL,
  open DECIMAL(14, 4) NOT NULL,
  high DECIMAL(14, 4) NOT NULL,
  low DECIMAL(14, 4) NOT NULL,
  close DECIMAL(14, 4) NOT NULL,
  volume BIGINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bar (instrument_id, tf, bar_time_utc),
  CONSTRAINT fk_bar_instrument FOREIGN KEY (instrument_id) REFERENCES instruments (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trade_packages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  instrument_id INT UNSIGNED NOT NULL,
  import_id INT UNSIGNED NULL,
  raw_symbol VARCHAR(40) NOT NULL,
  trade_id_label VARCHAR(64) NOT NULL,
  net_pnl DECIMAL(12, 2) NOT NULL DEFAULT 0,
  commission DECIMAL(10, 2) NOT NULL DEFAULT 0,
  events_count INT UNSIGNED NOT NULL DEFAULT 0,
  bars_count INT UNSIGNED NOT NULL DEFAULT 0,
  first_event_utc DATETIME(3) NULL,
  last_event_utc DATETIME(3) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_trade_packages (account_id, trade_id_label),
  KEY idx_packages_user (user_id),
  CONSTRAINT fk_packages_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_packages_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE,
  CONSTRAINT fk_packages_instrument FOREIGN KEY (instrument_id) REFERENCES instruments (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS package_bars (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  package_id INT UNSIGNED NOT NULL,
  bar_ts_utc DATETIME NOT NULL,
  open DECIMAL(12, 2) NOT NULL,
  high DECIMAL(12, 2) NOT NULL,
  low DECIMAL(12, 2) NOT NULL,
  close DECIMAL(12, 2) NOT NULL,
  volume INT UNSIGNED NOT NULL DEFAULT 0,
  phase VARCHAR(10) NOT NULL DEFAULT 'PRE',
  PRIMARY KEY (id),
  UNIQUE KEY uq_package_bars (package_id, bar_ts_utc),
  KEY idx_bars_package (package_id),
  CONSTRAINT fk_bars_package FOREIGN KEY (package_id) REFERENCES trade_packages (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS package_events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  package_id INT UNSIGNED NOT NULL,
  seq INT UNSIGNED NOT NULL,
  event_type ENUM('ENTRY', 'ADD', 'PARTIAL_EXIT', 'EXIT') NOT NULL,
  side ENUM('long', 'short') NOT NULL,
  price DECIMAL(12, 2) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  event_utc DATETIME(3) NOT NULL,
  order_name VARCHAR(64) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_package_events (package_id, seq),
  KEY idx_events_package (package_id),
  CONSTRAINT fk_events_package FOREIGN KEY (package_id) REFERENCES trade_packages (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Note: no FX/rates table by design — the journal is USD-only.
