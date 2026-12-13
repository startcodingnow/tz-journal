<?php
declare(strict_types=1);

/**
 * CME contract specifications used to seed the instruments table.
 *
 * Columns: [symbol, name, exchange, point_value, tick_size, currency]
 * point_value = dollars gained/lost per contract per 1.0 point of price movement.
 */
return [
    // Micro e-minis (the usual retail set)
    ['MNQ', 'Micro E-mini Nasdaq-100', 'CME', 2.00, 0.25, 'USD'],
    ['MES', 'Micro E-mini S&P 500', 'CME', 5.00, 0.25, 'USD'],
    ['MYM', 'Micro E-mini Dow', 'CBOT', 0.50, 1.00, 'USD'],
    ['M2K', 'Micro E-mini Russell 2000', 'CME', 5.00, 0.10, 'USD'],

    // Full e-minis
    ['NQ', 'E-mini Nasdaq-100', 'CME', 20.00, 0.25, 'USD'],
    ['ES', 'E-mini S&P 500', 'CME', 50.00, 0.25, 'USD'],
    ['YM', 'E-mini Dow', 'CBOT', 5.00, 1.00, 'USD'],
    ['RTY', 'E-mini Russell 2000', 'CME', 50.00, 0.10, 'USD'],

    // Energies
    ['MCL', 'Micro WTI Crude Oil', 'NYMEX', 100.00, 0.01, 'USD'],
    ['CL', 'WTI Crude Oil', 'NYMEX', 1000.00, 0.01, 'USD'],

    // Metals
    ['MGC', 'Micro Gold', 'COMEX', 10.00, 0.10, 'USD'],
    ['GC', 'Gold', 'COMEX', 100.00, 0.10, 'USD'],
];
