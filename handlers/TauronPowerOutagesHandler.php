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


class TauronPowerOutagesHandler
{
    /** @return array<string, string> */
    private static function vline(string $text, string $level = 'ok'): array
    {
        return ['text' => $text, 'level' => $level];
    }

    /** @return array<string, mixed> */
    private static function tauronFetchOptions(string $cachePath): array
    {
        return [
            'province' => explode(",", ConfigHelper::getConfig('tauron.province', '24')),
            'district' => explode(",", ConfigHelper::getConfig('tauron.district', '6')),
            'commune' => explode(",", ConfigHelper::getConfig('tauron.commune', '')),
            'location_filter' => TauronPowerOutagesFetcher::parseLocationFilter(
                ConfigHelper::getConfig('tauron.location_filter', '')
            ),
            'forward_days' => intval(ConfigHelper::getConfig('tauron.forward_days', 7)),
            'api_url' => ConfigHelper::getConfig('tauron.api_url', 'https://www.tauron-dystrybucja.pl/waapi'),
            'timeout' => intval(ConfigHelper::getConfig('tauron.timeout', 5)),
            'user_agent' => ConfigHelper::getConfig('tauron.user_agent', 'LMS-Tauron-Power-Outages'),
            'cache_path' => $cachePath,
        ];
    }

    public function smartyTauronPowerOutages(Smarty $hook_data)
    {
        $template_dirs = $hook_data->getTemplateDir();
        $plugin_templates = PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSTauronPowerOutagesPlugin::PLUGIN_DIRECTORY_NAME . DIRECTORY_SEPARATOR . 'templates';
        array_unshift($template_dirs, $plugin_templates);
        $hook_data->setTemplateDir($template_dirs);
        return $hook_data;
    }

    public function modulesDirTauronPowerOutages(array $hook_data = array())
    {
        $plugin_modules = PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSTauronPowerOutagesPlugin::PLUGIN_DIRECTORY_NAME . DIRECTORY_SEPARATOR . 'modules';
        array_unshift($hook_data, $plugin_modules);
        return $hook_data;
    }

    public function welcomeTauronPowerOutages(array $hook_data = [])
    {
        // Panel tylko dla uprawnionych (superuser zawsze). Bez zmiennej w Smarty szablon nic nie wyświetla.
        if (!ConfigHelper::checkPrivilege('tauronpoweroutages_full_access')) {
            return $hook_data;
        }

        require_once __DIR__ . '/../lib/TauronPowerOutagesFetcher.php';

        $SMARTY = LMSSmarty::getInstance();

        $inlineRefresh = filter_var(
            ConfigHelper::getConfig('tauron.inline_refresh', false),
            FILTER_VALIDATE_BOOLEAN
        );
        $timeInCache = intval(ConfigHelper::getConfig('tauron.time_in_cache', 300));
        $filename = ConfigHelper::getConfig('tauron.filename', 'tauron.json');
        $cachePath = TauronPowerOutagesFetcher::resolveCachePath($filename);
        $locationFilter = TauronPowerOutagesFetcher::parseLocationFilter(
            ConfigHelper::getConfig('tauron.location_filter', '')
        );

        $verification = [
            'state' => 'ok',
            'from_cache' => false,
            'lines' => [],
        ];

        $cacheExists = file_exists($cachePath);
        $lastUpdatedCache = $cacheExists ? filemtime($cachePath) : 0;
        $cacheIsStale = !$cacheExists || ((time() - $lastUpdatedCache) > $timeInCache);

        if ($inlineRefresh && $cacheIsStale) {
            try {
                $result = TauronPowerOutagesFetcher::fetchAndCache(self::tauronFetchOptions($cachePath));
                if ($result['fetch_ok']) {
                    $verification['lines'][] = self::vline(trans('Tauron connection OK'), 'ok');
                    if (!empty($result['cache_written'])) {
                        $verification['lines'][] = self::vline(trans('Tauron data file saved'), 'ok');
                    }
                } else {
                    $verification['state'] = 'error';
                    $verification['lines'][] = self::vline(
                        trans('Tauron connection failed') . ($result['fetch_error'] !== '' ? ': ' . $result['fetch_error'] : ''),
                        'error'
                    );
                }
                $lastUpdatedCache = file_exists($cachePath) ? filemtime($cachePath) : $lastUpdatedCache;
            } catch (Exception $e) {
                $verification['state'] = 'error';
                $verification['lines'][] = self::vline(
                    trans('Tauron connection failed') . ': ' . $e->getMessage(),
                    'error'
                );
            }
        } else {
            if (!$cacheExists) {
                $verification['state'] = 'error';
                $verification['lines'][] = self::vline(trans('No Tauron data file yet'), 'error');
            } else {
                $verification['from_cache'] = true;
                $verification['lines'][] = self::vline(trans('Tauron data from cache (no new request)'), 'ok');
            }
        }

        $healthMaxAge = intval(ConfigHelper::getConfig('tauron.health_max_age', TauronPowerOutagesFetcher::HEALTH_MAX_AGE));
        $health = TauronPowerOutagesFetcher::health($cachePath, $healthMaxAge);
        if ($health['state'] === 'ok') {
            $verification['lines'][] = self::vline(
                trans('Tauron source: OK, checked $a', date('Y-m-d H:i', $health['last_attempt'])),
                'ok'
            );
        } elseif ($health['state'] !== 'unknown') {
            $lastSuccess = $health['last_success'] ? date('Y-m-d H:i', $health['last_success']) : '-';
            $verification['lines'][] = self::vline(
                $health['state'] === 'error'
                    ? trans('Tauron source is down: $a. Last valid data: $b', $health['error'], $lastSuccess)
                    : trans('Tauron source not checked since $a. Last valid data: $b', date('Y-m-d H:i', $health['last_attempt']), $lastSuccess),
                'error'
            );
            $verification['state'] = 'error';
        }

        if ($locationFilter !== []) {
            $verification['lines'][] = self::vline(
                trans('Location filter active: $a', implode(', ', $locationFilter)),
                'ok'
            );
        }

        $cache = TauronPowerOutagesFetcher::loadCache($cachePath, $locationFilter);
        $outageItems = $cache['items'];
        if (!$cache['decode_ok']) {
            $verification['state'] = 'error';
            $verification['lines'][] = self::vline(trans('Tauron cache file is unreadable or invalid'), 'error');
            $outageItems = [];
        }

        $outagesCount = is_array($outageItems) ? count($outageItems) : 0;
        $lastUpdatedDisplay = $lastUpdatedCache ? date('Y-m-d H:i:s', $lastUpdatedCache) : '-';

        if ($verification['state'] !== 'error' && $outagesCount === 0) {
            $verification['lines'][] = self::vline(trans('No power outages in selected area'), 'ok');
        } elseif ($verification['state'] !== 'error' && $outagesCount > 0) {
            $verification['lines'][] = self::vline(trans('Planned outages: $a', $outagesCount), 'ok');
        }

        $SMARTY->assign(
            'tauron_power_outages',
            [
                'outages' => $outageItems ?? [],
                'outages_count' => $outagesCount,
                'last_updated_cache' => $lastUpdatedDisplay,
                'verification' => $verification,
                'health' => $health,
            ]
        );

        return $hook_data;
    }

    public function accessTableInit()
    {
        $access = AccessRights::getInstance();
        $access->insertPermission(
            new Permission(
                'tauronpoweroutages_full_access',
                trans('Tauron power outages'),
                '^tauronpoweroutages$'
            ), AccessRights::FIRST_FORBIDDEN_PERMISSION
        );
    }
}
