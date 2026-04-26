<?php

use App\Models\Asset;

test('stocks:sync-from-file が JSON を upsert する', function () {
    $this->artisan('stocks:sync-from-file')->assertSuccessful();

    $toyota = Asset::query()->where('quote_id', '7203.jp')->first();
    expect($toyota)->not->toBeNull();
    expect($toyota->symbol)->toBe('7203');
    expect($toyota->name)->toBe('トヨタ自動車');

    expect(Asset::query()->whereNotNull('quote_id')->count())->toBeGreaterThan(10);
});

test('stocks:sync-from-file --dry-run は DB を変更しない', function () {
    Asset::query()->delete();

    $this->artisan('stocks:sync-from-file', ['--dry-run' => true])->assertSuccessful();

    expect(Asset::query()->count())->toBe(0);
});
