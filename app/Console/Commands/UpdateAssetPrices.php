<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\AssetPrice;
use App\Services\StooqQuoteService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class UpdateAssetPrices extends Command
{
    protected $signature = 'prices:update';

    protected $description = 'Stooq から最新株価を取得し asset_prices に保存する';

    public function handle(StooqQuoteService $quotes): int
    {
        $assets = Asset::query()
            ->whereNotNull('quote_id')
            ->get(['id', 'symbol', 'quote_id']);

        if ($assets->isEmpty()) {
            $this->warn('quote_id が設定された銘柄がありません。');

            return self::SUCCESS;
        }

        $ids = $assets->pluck('quote_id')->unique()->values()->all();

        $this->info(sprintf('Fetching prices for %d symbols from Stooq...', count($ids)));

        try {
            $prices = $quotes->fetchLastPrices($ids);
        } catch (Throwable $e) {
            $this->error('Failed to fetch prices: '.$e->getMessage());

            return self::FAILURE;
        }

        $recordedAt = Carbon::now();
        $created = 0;
        $missing = [];

        foreach ($assets as $asset) {
            $key = strtolower((string) $asset->quote_id);
            if (! isset($prices[$key])) {
                $missing[] = $asset->symbol;

                continue;
            }

            AssetPrice::create([
                'asset_id' => $asset->id,
                'price_jpy' => $prices[$key]['jpy'],
                'price_usd' => $prices[$key]['usd'],
                'recorded_at' => $recordedAt,
            ]);

            $created++;
        }

        $this->info(sprintf('Stored %d price records at %s.', $created, $recordedAt->toDateTimeString()));

        if ($missing !== []) {
            $this->warn('Missing prices for: '.implode(', ', $missing));
        }

        return self::SUCCESS;
    }
}
