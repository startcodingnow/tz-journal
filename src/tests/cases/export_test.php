<?php
declare(strict_types=1);

use App\Services\JournalExport;

test('journal export csvText neutralizes spreadsheet formula prefixes', function () {
    expect_eq(JournalExport::csvText('=SUM(A1)'), "'=SUM(A1)", 'equals prefix');
    expect_eq(JournalExport::csvText('+1'), "'+1", 'plus prefix');
    expect_eq(JournalExport::csvText('-cmd'), "'-cmd", 'minus prefix');
    expect_eq(JournalExport::csvText('@x'), "'@x", 'at prefix');
    expect_eq(JournalExport::csvText('normal text'), 'normal text', 'safe text untouched');
    expect_eq(JournalExport::csvText(null), '', 'null becomes empty');
});
