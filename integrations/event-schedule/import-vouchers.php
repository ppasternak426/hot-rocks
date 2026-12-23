<?php
declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('HOT_ROCKS_FINAL_SCHEDULE', true);
require_once __DIR__.'/application.php';
require_once __DIR__.'/booking-source.php';
require_once __DIR__.'/dated-inventory.php';
require_once __DIR__.'/final-promo.php';

function voucherImportCheck(bool $valid): void
{
    if (!$valid) {
        throw new RuntimeException('Voucher import precondition failed.');
    }
}

$path = dirname(__DIR__).'/hot-rocks-vouchers.json';
$records = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
$rows = [];
foreach ($records as $row) {
    $code = strtoupper($row['code']);
    $scope = $row['service'];
    voucherImportCheck(preg_match('/^[A-Z0-9_-]{1,50}$/D', $code) === 1 && !isset($rows[$code]));
    voucherImportCheck($scope === null || (strlen($scope) <= 160
        && !array_filter(explode(',', $scope), static fn ($slug) => !isBookingSlug($slug))));
    voucherImportCheck(is_numeric($row['amount']) && $row['amount'] > 0 && $row['amount'] <= 10000
        && is_int($row['previous_uses']) && $row['previous_uses'] >= 0);
    $fixed = $row['kind'] === 'fixed';
    voucherImportCheck($fixed
        ? is_int($row['max_uses']) && $row['max_uses'] > $row['previous_uses']
        : in_array($row['kind'], ['internal', 'percentage', 'single_percent'], true) && $row['max_uses'] === null && $row['amount'] <= 100);
    $date = $row['expires'];
    voucherImportCheck($date === null || DateTimeImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') === $date);
    $row['code'] = $code;
    $rows[$code] = $row;
}
$counts = array_count_values(array_column($rows, 'kind'));
voucherImportCheck(count($rows) === 26 && $counts['fixed'] === 18 && $counts['percentage'] === 5 && $counts['single_percent'] === 2 && $counts['internal'] === 1);
if (($argv[1] ?? '') === '--check') {
    echo "Validated 18 fixed vouchers, 7 percentages and 1 internal reservation.\n";
    exit;
}
voucherImportCheck(($argv[1] ?? '') === '--apply' && (liveSettings()['sales_open'] ?? null) === false);
eventScheduleApp();
voucherImportCheck(str_ends_with(DB::connection()->getDatabaseName(), '_hrprod') && datedInventoryEnabled());
if (!Schema::hasColumn('hot_rocks_codes', 'previous_uses')) {
    Schema::table('hot_rocks_codes', static function (Blueprint $table): void {
        $table->unsignedInteger('previous_uses')->default(0);
    });
}
DB::transaction(static function () use ($rows): void {
    // No upserts. Existing rules or redemptions must never be reset.
    voucherImportCheck(!DB::table('hot_rocks_redemptions')->whereIn('code', array_keys($rows))->exists());
    DB::table('hot_rocks_codes')->insert(array_values($rows));
    foreach (DB::table('hot_rocks_codes')->whereIn('code', array_keys($rows))->get() as $stored) {
        foreach ($rows[$stored->code] as $key => $expected) {
            voucherImportCheck($key === 'amount' ? (float) $stored->$key === (float) $expected : $stored->$key === $expected);
        }
        unset($rows[$stored->code]);
    }
    voucherImportCheck(!$rows);
});
echo "Imported 26 records with sales closed.\n";
