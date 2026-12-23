<?php

/*
 * Copyright (C) 2026 Łukasz Kopiszka
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License Version 2
 * as published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 */


class TauronPowerOutagesFetcher
{
    /** Sekundy bez próby pobrania, po których stan źródła uznajemy za nieaktualny. */
    const HEALTH_MAX_AGE = 900;

    public static function resolveCachePath(string $configuredFilename): string
    {
        if (strpos($configuredFilename, DIRECTORY_SEPARATOR) === 0) {
            return $configuredFilename;
        }

        $pluginBase = PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSTauronPowerOutagesPlugin::PLUGIN_DIRECTORY_NAME;
        $cacheDir = $pluginBase . DIRECTORY_SEPARATOR . 'var';

        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0770, true);
        }

        return $cacheDir . DIRECTORY_SEPARATOR . $configuredFilename;
    }

    /**
     * @return list<string>
     */
    public static function parseLocationFilter(string $config): array
    {
        return self::sanitizeIds(explode(',', $config));
    }

    /**
     * @param list<array<string, mixed>> $items
     * @param list<string> $filters
     * @return list<array<string, mixed>>
     */
    public static function filterItemsByLocation(array $items, array $filters): array
    {
        if ($filters === []) {
            return $items;
        }

        return array_values(array_filter($items, function ($item) use ($filters) {
            $message = $item['Message'] ?? '';
            foreach ($filters as $needle) {
                if ($needle !== '' && self::striposUtf8($message, $needle) !== false) {
                    return true;
                }
            }

            return false;
        }));
    }

    public static function loadCache(string $path, array $locationFilter = []): array
    {
        if (!file_exists($path) || !is_readable($path)) {
            return ['items' => [], 'raw' => [], 'decode_ok' => true];
        }

        $decoded = json_decode(file_get_contents($path), true);
        if (!is_array($decoded)) {
            return ['items' => [], 'raw' => [], 'decode_ok' => false];
        }

        $items = $decoded['OutageItems'] ?? [];
        if (!is_array($items)) {
            $items = [];
        }
        $items = self::filterItemsByLocation($items, $locationFilter);

        return [
            'items' => $items,
            'raw' => $decoded,
            'decode_ok' => true,
        ];
    }

    public static function fetchAndCache(array $options): array
    {
        $result = self::doFetchAndCache($options);
        self::writeStatus($options['cache_path'], $result);

        return $result;
    }

    /**
     * Stan źródła danych (API Tauron) na podstawie ostatniej próby pobrania. Nie wykonuje zapytań HTTP.
     *
     * state: ok | error (API nie działa) | stale (dawno nie było próby, np. nie działa timer) | unknown (brak prób)
     *
     * @return array{state: string, last_attempt: int, last_success: int, error: string, raw_count: ?int, count: ?int}
     */
    public static function health(string $cachePath, int $maxAge = self::HEALTH_MAX_AGE): array
    {
        clearstatcache();
        $status = self::readStatus($cachePath);
        $health = [
            'state' => 'ok',
            'last_attempt' => (int) ($status['last_attempt'] ?? 0),
            'last_success' => (int) ($status['last_success'] ?? 0),
            'error' => (string) ($status['error'] ?? ''),
            'raw_count' => $status['raw_count'] ?? null,
            'count' => $status['count'] ?? null,
        ];

        if ($health['last_attempt'] === 0) {
            $health['state'] = 'unknown';
        } elseif (time() - $health['last_attempt'] > $maxAge) {
            $health['state'] = 'stale';
        } elseif ($health['error'] !== '') {
            $health['state'] = 'error';
        }

        return $health;
    }

    private static function statusPath(string $cachePath): string
    {
        return $cachePath . '.status';
    }

    private static function readStatus(string $cachePath): array
    {
        $path = self::statusPath($cachePath);
        $status = is_readable($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($status) ? $status : [];
    }

    private static function writeStatus(string $cachePath, array $result): void
    {
        $status = self::readStatus($cachePath);
        $now = time();
        if ($result['fetch_ok']) {
            $status['last_success'] = $now;
            $status['raw_count'] = $result['raw_count'];
            $status['count'] = count($result['items']);
        } elseif (empty($status['last_success']) && $result['last_updated']) {
            // Pierwsze uruchomienie po aktualizacji: ostatni znany sukces to data pliku cache.
            $status['last_success'] = (int) $result['last_updated'];
        }
        $status['last_attempt'] = $now;
        $status['error'] = $result['fetch_ok'] ? '' : ($result['fetch_error'] !== '' ? $result['fetch_error'] : 'unknown error');

        $path = self::statusPath($cachePath);
        $tmp = $path . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($status, JSON_UNESCAPED_UNICODE)) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            error_log('[LMSTauronPowerOutagesPlugin] cannot write status file: ' . $path);
        }
    }

    private static function doFetchAndCache(array $options): array
    {
        $province = self::sanitizeIds($options['province'] ?? []);
        $district = self::sanitizeIds($options['district'] ?? []);
        $commune = self::sanitizeIds($options['commune'] ?? []);
        $communeGaids = $commune === [] ? [null] : $commune;

        $forwardDays = (int) ($options['forward_days'] ?? 7);
        $forwardSeconds = $forwardDays * 24 * 60 * 60;

        $apiUrl = rtrim($options['api_url'] ?? '', '/');
        $timeout = (int) ($options['timeout'] ?? 5);
        $userAgent = $options['user_agent'] ?? 'LMS-Tauron-Power-Outages/1.0';

        $queryDateTimeStart = date("Y-m-d") . "T" . date("H:i:s") . ".000Z";
        $queryDateTimeStop = date("Y-m-d", time() + $forwardSeconds) . "T" . date("H:i:s") . ".000Z";

        $outageItems = [];
        $cachePath = $options['cache_path'];

        $curl = curl_init();
        foreach ($province as $provinceGAID) {
            foreach ($district as $districtGAID) {
                foreach ($communeGaids as $communeGAID) {
                    $url = $apiUrl . "/outages/area?provinceGAID=" . $provinceGAID . "&districtGAID=" . $districtGAID . "&fromDate=" . $queryDateTimeStart . "&toDate=" . $queryDateTimeStop;
                    if ($communeGAID !== null && $communeGAID !== '') {
                        $url .= "&communeGAID=" . $communeGAID;
                    }

                    curl_setopt_array($curl, [
                        CURLOPT_URL => $url,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT => $timeout,
                        CURLOPT_CONNECTTIMEOUT => $timeout,
                        CURLOPT_USERAGENT => $userAgent,
                    ]);

                    $json = curl_exec($curl);
                    if ($json === false) {
                        $err = curl_error($curl);
                        curl_close($curl);
                        return self::fetchErrorResult($cachePath, $err !== '' ? $err : 'curl_exec failed');
                    }

                    $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
                    if ($httpCode < 200 || $httpCode >= 300) {
                        curl_close($curl);
                        return self::fetchErrorResult($cachePath, 'HTTP ' . $httpCode);
                    }

                    $decoded = json_decode($json, true);
                    if (!is_array($decoded)) {
                        curl_close($curl);
                        return self::fetchErrorResult($cachePath, trans('Invalid response from Tauron API'));
                    }

                    if (isset($decoded['OutageItems']) && is_array($decoded['OutageItems'])) {
                        foreach ($decoded['OutageItems'] as $item) {
                            $id = $item['OutageId'] ?? null;
                            if ($id === null) {
                                $outageItems[] = $item;
                                continue;
                            }
                            $outageItems[$id] = $item;
                        }
                    }
                }
            }
        }
        curl_close($curl);

        $outageItems = array_values($outageItems);
        usort($outageItems, function ($a, $b) {
            $aStart = isset($a['StartDate']) ? strtotime($a['StartDate']) : 0;
            $bStart = isset($b['StartDate']) ? strtotime($b['StartDate']) : 0;
            return $aStart <=> $bStart;
        });

        $locationFilter = $options['location_filter'] ?? [];
        if (is_string($locationFilter)) {
            $locationFilter = self::parseLocationFilter($locationFilter);
        }
        $rawCount = count($outageItems);
        $outageItems = self::filterItemsByLocation($outageItems, $locationFilter);

        $payload = ['OutageItems' => $outageItems];

        $cacheWritten = false;
        if ((!empty($outageItems)) || !file_exists($cachePath)) {
            if (file_put_contents($cachePath, json_encode($payload), LOCK_EX) === false) {
                return [
                    'items' => $outageItems,
                    'raw' => $payload,
                    'cache_path' => $cachePath,
                    'last_updated' => file_exists($cachePath) ? filemtime($cachePath) : null,
                    'fetch_ok' => false,
                    'fetch_error' => trans('Could not write Tauron cache file'),
                    'cache_written' => false,
                ];
            }
            $cacheWritten = true;
        } elseif ($locationFilter !== [] && file_exists($cachePath)) {
            if (file_put_contents($cachePath, json_encode($payload), LOCK_EX) !== false) {
                $cacheWritten = true;
            }
        }

        return [
            'items' => $outageItems,
            'raw' => $payload,
            'cache_path' => $cachePath,
            'last_updated' => file_exists($cachePath) ? filemtime($cachePath) : null,
            'fetch_ok' => true,
            'raw_count' => $rawCount,
            'fetch_error' => '',
            'cache_written' => $cacheWritten,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function fetchErrorResult(string $cachePath, string $message): array
    {
        return [
            'items' => [],
            'raw' => ['OutageItems' => []],
            'cache_path' => $cachePath,
            'last_updated' => file_exists($cachePath) ? filemtime($cachePath) : null,
            'fetch_ok' => false,
            'fetch_error' => $message,
            'cache_written' => false,
        ];
    }

    private static function sanitizeIds(array $ids): array
    {
        $filtered = array_filter(array_map('trim', $ids), function ($value) {
            return $value !== '' && $value !== null;
        });
        return array_values($filtered);
    }

    private static function striposUtf8(string $haystack, string $needle)
    {
        if ($needle === '') {
            return false;
        }
        if (function_exists('mb_stripos')) {
            return mb_stripos($haystack, $needle, 0, 'UTF-8');
        }

        return stripos($haystack, $needle);
    }
}
