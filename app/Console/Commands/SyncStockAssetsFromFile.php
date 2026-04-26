<?php

namespace App\Console\Commands;

use App\Models\Asset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class SyncStockAssetsFromFile extends Command
{
    protected $signature = 'stocks:sync-from-file
        {--path= : JSON ファイル（既定: database/data/sample_equities.json）}
        {--dry-run : 件数のみ表示し DB は更新しない}';

    protected $description = '銘柄マスタ JSON を読み込み、quote_id をキーに assets を upsert する';

    public function handle(): int
    {
        $path = (string) ($this->option('path') ?: database_path('data/sample_equities.json'));

        if (! File::isFile($path)) {
            $this->error('ファイルが見つかりません: '.$path);

            return self::FAILURE;
        }

        $decoded = json_decode(File::get($path), true);
        if (! is_array($decoded)) {
            $this->error('JSON の形式が不正です（配列である必要があります）。');

            return self::FAILURE;
        }

        $rows = [];
        foreach ($decoded as $i => $row) {
            if (! is_array($row)) {
                $this->warn('行 '.($i + 1).': オブジェクトではないためスキップ');

                continue;
            }
            $quoteId = isset($row['quote_id']) ? strtolower(trim((string) $row['quote_id'])) : '';
            $symbol = isset($row['symbol']) ? trim((string) $row['symbol']) : '';
            $name = isset($row['name']) ? trim((string) $row['name']) : '';

            if ($quoteId === '' || $symbol === '' || $name === '') {
                $this->warn('行 '.($i + 1).': quote_id / symbol / name が不足のためスキップ');

                continue;
            }

            $rows[] = [
                'quote_id' => $quoteId,
                'symbol' => strtoupper($symbol),
                'name' => $name,
                'icon_url' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $count = count($rows);
        $this->info(sprintf('読み込み銘柄: %d 件（ファイル: %s）', $count, $path));

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Asset::upsert($chunk, ['quote_id'], ['symbol', 'name', 'icon_url', 'updated_at']);
        }

        $this->info('assets テーブルを更新しました。');

        return self::SUCCESS;
    }
}
