<?php

class TauronPowerOutagesFetcher
{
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
