<?php

namespace Database\Seeders;

use App\Models\Asset;
use Illuminate\Database\Seeder;

class AssetSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['symbol' => '7203', 'name' => 'トヨタ自動車', 'quote_id' => '7203.jp'],
            ['symbol' => '6758', 'name' => 'ソニーグループ', 'quote_id' => '6758.jp'],
            ['symbol' => '9984', 'name' => 'ソフトバンクグループ', 'quote_id' => '9984.jp'],
            ['symbol' => 'AAPL', 'name' => 'Apple Inc.', 'quote_id' => 'aapl.us'],
            ['symbol' => 'MSFT', 'name' => 'Microsoft Corporation', 'quote_id' => 'msft.us'],
        ];

        foreach ($rows as $data) {
            Asset::query()->updateOrCreate(
                ['quote_id' => $data['quote_id']],
                [
                    'symbol' => $data['symbol'],
                    'name' => $data['name'],
                    'icon_url' => null,
                ]
            );
        }
    }
}
