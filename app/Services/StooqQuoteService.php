<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Stooq（無料遅延データ）の CSV エンドポイントから株価を取得する。
 *
 * - `*.jp` … 終値は円建て。USD は USD/JPY で換算。
 * - `*.us` … 終値は米ドル建て。JPY は USD/JPY で換算。
 *
 * テストでは Http::fake() で URL ごとにスタブを返す。
 */
class StooqQuoteService
{
    private const BASE_URL = 'https://stooq.com/q/l/';

    private const USDJPY_SYMBOL = 'usdjpy';

    private const TIMEOUT_SECONDS = 15;

    private const MAX_RETRIES = 3;

    private const BASE_BACKOFF_MS = 1000;

    private const JITTER_MAX_MS = 500;

    private const RETRY_AFTER_CAP_MS = 30_000;

    private const PRICE_CACHE_TTL_SECONDS = 60;

    /**
     * @param  array<string>  $quoteIds  例: 7203.jp, aapl.us（小文字推奨）
     * @return array<string, array{jpy: float, usd: float}> キーは入力を小文字化したもの
     *
     * @throws ConnectionException|RequestException
     */
    public function fetchLastPrices(array $quoteIds): array
    {
        $normalized = [];
        foreach ($quoteIds as $id) {
            $k = strtolower(trim((string) $id));
            if ($k !== '') {
                $normalized[$k] = true;
            }
        }
        $keys = array_keys($normalized);
        if ($keys === []) {
            return [];
        }

        $rate = $this->fetchUsdJpyRate();

        $out = [];
        foreach ($keys as $quoteId) {
            $close = $this->fetchSymbolClose($quoteId);
            if ($close === null) {
                continue;
            }

            if (str_ends_with($quoteId, '.us')) {
                $usd = $close;
                $jpy = $rate > 0 ? $usd * $rate : 0.0;
            } else {
                // .jp およびその他は終値を円とみなす（海外株で拡張する場合は quote_id 規約を増やす）
                $jpy = $close;
                $usd = $rate > 0 ? $jpy / $rate : 0.0;
            }

            $out[$quoteId] = [
                'jpy' => $jpy,
                'usd' => $usd,
            ];
        }

        return $out;
    }

    /**
     * 1 USD あたりの JPY（USDJPY の終値）。
     */
    public function fetchUsdJpyRate(): float
    {
        $close = $this->fetchSymbolClose(self::USDJPY_SYMBOL);

        return $close !== null && $close > 0 ? $close : 0.0;
    }

    /**
     * @throws ConnectionException|RequestException
     */
    protected function fetchSymbolClose(string $symbol): ?float
    {
        $symbol = strtolower(trim($symbol));
        $cacheKey = 'stooq:last:'.$symbol;

        return Cache::remember($cacheKey, self::PRICE_CACHE_TTL_SECONDS, function () use ($symbol) {
            $url = $this->buildCsvUrl($symbol);
            $response = $this->requestWithRetry($url);
            $body = (string) $response->body();

            return $this->parseLastClose($body);
        });
    }

    protected function buildCsvUrl(string $symbol): string
    {
        return self::BASE_URL.'?s='.rawurlencode($symbol).'&f=sd2t2ohlcv&h&e=csv';
    }

    protected function parseLastClose(string $body): ?float
    {
        $lines = preg_split("/\r\n|\n|\r/", trim($body)) ?: [];
        $lines = array_values(array_filter($lines, fn ($l) => $l !== ''));
        if (count($lines) < 2) {
            return null;
        }

        $row = str_getcsv($lines[1]);
        if (! isset($row[6])) {
            return null;
        }

        $close = trim((string) $row[6]);
        if ($close === '' || strtoupper($close) === 'N/D') {
            return null;
        }

        if (! is_numeric($close)) {
            return null;
        }

        return (float) $close;
    }

    /**
     * @throws ConnectionException|RequestException
     */
    protected function requestWithRetry(string $url): Response
    {
        $attempt = 0;
        $lastException = null;

        while ($attempt <= self::MAX_RETRIES) {
            try {
                $response = Http::timeout(self::TIMEOUT_SECONDS)->get($url);

                if ($response->successful()) {
                    return $response;
                }

                if ($response->clientError() && $response->status() !== 429) {
                    return $response->throw();
                }

                if ($attempt >= self::MAX_RETRIES) {
                    Log::error('Stooq: exhausted retries', [
                        'url' => $url,
                        'status' => $response->status(),
                    ]);

                    return $response->throw();
                }

                $sleepMs = $this->computeSleepMs($response, $attempt);
                Log::warning('Stooq: transient error, will retry', [
                    'url' => $url,
                    'status' => $response->status(),
                    'attempt' => $attempt + 1,
                    'sleep_ms' => $sleepMs,
                ]);
                Sleep::usleep($sleepMs * 1000);
            } catch (ConnectionException $e) {
                $lastException = $e;
                if ($attempt >= self::MAX_RETRIES) {
                    Log::error('Stooq: connection failed after retries', [
                        'url' => $url,
                        'message' => $e->getMessage(),
                    ]);
                    throw $e;
                }
                $sleepMs = $this->computeBackoffMs($attempt);
                Log::warning('Stooq: connection error, will retry', [
                    'url' => $url,
                    'attempt' => $attempt + 1,
                    'sleep_ms' => $sleepMs,
                ]);
                Sleep::usleep($sleepMs * 1000);
            }

            $attempt++;
        }

        if ($lastException !== null) {
            throw $lastException;
        }

        throw new \RuntimeException('Stooq request failed without a response.');
    }

    protected function computeSleepMs(Response $response, int $attempt): int
    {
        $retryAfter = $response->header('Retry-After');
        if ($retryAfter !== null && $retryAfter !== '') {
            if (is_numeric($retryAfter)) {
                $ms = ((int) $retryAfter) * 1000;

                return min($ms, self::RETRY_AFTER_CAP_MS);
            }

            $timestamp = strtotime((string) $retryAfter);
            if ($timestamp !== false) {
                $ms = max(0, ($timestamp - time()) * 1000);

                return min($ms, self::RETRY_AFTER_CAP_MS);
            }
        }

        return $this->computeBackoffMs($attempt);
    }

    protected function computeBackoffMs(int $attempt): int
    {
        $base = self::BASE_BACKOFF_MS * (2 ** $attempt);

        return $base + random_int(0, self::JITTER_MAX_MS);
    }
}
