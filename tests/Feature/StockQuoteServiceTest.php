<?php

use App\Services\StooqQuoteService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * StooqQuoteService のリトライ／キャッシュ挙動を固定化する。
 */
beforeEach(function () {
    Sleep::fake();
    Cache::flush();
});

function stooqEquityCsv(string $close): string
{
    return "Symbol,Date,Time,Open,High,Low,Close,Volume\n7203.JP,2026-01-01,00:00:00,1,1,1,{$close},\n";
}

function stooqUsdJpyCsv(string $close): string
{
    return "Symbol,Date,Time,Open,High,Low,Close,Volume\nUSDJPY,2026-01-01,00:00:00,1,1,1,{$close},\n";
}

function stooqUsEquityCsv(string $close): string
{
    return "Symbol,Date,Time,Open,High,Low,Close,Volume\nAAPL.US,2026-01-01,00:00:00,1,1,1,{$close},\n";
}

test('7203.jp の JPY/USD を取得できる', function () {
    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        $url = $request->url();
        if (str_contains($url, 's=usdjpy')) {
            return Http::response(stooqUsdJpyCsv('150'), 200);
        }
        if (str_contains($url, 's=7203.jp')) {
            return Http::response(stooqEquityCsv('30000'), 200);
        }

        return Http::response('not found', 404);
    });

    $service = app(StooqQuoteService::class);
    $prices = $service->fetchLastPrices(['7203.jp']);

    expect($prices)->toHaveKey('7203.jp');
    expect($prices['7203.jp']['jpy'])->toBe(30_000.0);
    expect($prices['7203.jp']['usd'])->toBe(200.0);
});

test('aapl.us の米ドル終値から JPY を換算する', function () {
    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        $url = $request->url();
        if (str_contains($url, 's=usdjpy')) {
            return Http::response(stooqUsdJpyCsv('150'), 200);
        }
        if (str_contains($url, 's=aapl.us')) {
            return Http::response(stooqUsEquityCsv('2'), 200);
        }

        return Http::response('not found', 404);
    });

    $prices = app(StooqQuoteService::class)->fetchLastPrices(['aapl.us']);

    expect($prices['aapl.us']['usd'])->toBe(2.0);
    expect($prices['aapl.us']['jpy'])->toBe(300.0);
});

test('429 はリトライして成功する', function () {
    $hits = 0;
    Http::fake(function (\Illuminate\Http\Client\Request $request) use (&$hits) {
        $url = $request->url();
        if (str_contains($url, 's=usdjpy')) {
            return Http::response(stooqUsdJpyCsv('150'), 200);
        }
        if (str_contains($url, 's=7203.jp')) {
            $hits++;
            if ($hits <= 2) {
                return Http::response('slow', 429);
            }

            return Http::response(stooqEquityCsv('3000'), 200);
        }

        return Http::response('not found', 404);
    });

    $prices = app(StooqQuoteService::class)->fetchLastPrices(['7203.jp']);

    expect($prices)->toHaveKey('7203.jp');
    expect($hits)->toBe(3);
});

test('404 などの非リトライ 4xx は即座に throw', function () {
    Http::fake([
        '*' => Http::response('gone', 404),
    ]);

    expect(fn () => app(StooqQuoteService::class)->fetchLastPrices(['7203.jp']))
        ->toThrow(RequestException::class);

    Http::assertSentCount(1);
});

test('接続エラーはリトライ後に throw する', function () {
    Http::fake(function () {
        throw new ConnectionException('fake timeout');
    });

    expect(fn () => app(StooqQuoteService::class)->fetchLastPrices(['7203.jp']))
        ->toThrow(ConnectionException::class);
});

test('同じ銘柄を短時間に再度取得するとキャッシュにより HTTP は増えない', function () {
    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        $url = $request->url();
        if (str_contains($url, 's=usdjpy')) {
            return Http::response(stooqUsdJpyCsv('150'), 200);
        }
        if (str_contains($url, 's=7203.jp')) {
            return Http::response(stooqEquityCsv('3000'), 200);
        }

        return Http::response('not found', 404);
    });

    $service = app(StooqQuoteService::class);
    $service->fetchLastPrices(['7203.jp']);
    $service->fetchLastPrices(['7203.jp']);

    Http::assertSentCount(2);
});
