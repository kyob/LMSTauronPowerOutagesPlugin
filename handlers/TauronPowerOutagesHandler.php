<?php

class TauronPowerOutagesHandler
{
    /** @return array<string, string> */
    private static function vline(string $text, string $level = 'ok'): array
    {
        return ['text' => $text, 'level' => $level];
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
        $SMARTY = LMSSmarty::getInstance();
        $filename = ConfigHelper::getConfig('tauron.filename', 'tauron.json');
        $time_in_cache = ConfigHelper::getConfig('tauron.time_in_cache', 60);

        $last_updated_cache = 0;
        if (file_exists($filename)) {
            $last_updated_cache = filemtime($filename);
        }

        $commune = explode(",", ConfigHelper::getConfig('tauron.commune'));
        $district = explode(",", ConfigHelper::getConfig('tauron.district', '6'));
        $province = explode(",", ConfigHelper::getConfig('tauron.province', '24'));

        $forwardDays = intval(ConfigHelper::getConfig('tauron.forward_days', 7));
        $forwardTimeSeconds = $forwardDays * 24 * 60 * 60;
        $api_url = rtrim(ConfigHelper::getConfig('tauron.api_url', 'https://www.tauron-dystrybucja.pl/waapi'), '/');
        $outages = [];

        $verification = [
            'state' => 'ok',
            'from_cache' => false,
            'lines' => [],
        ];

        $needFetch = !file_exists($filename) || ((time() - $last_updated_cache) > $time_in_cache);

        if ($needFetch) {
            $queryDateTimeStart = date("Y-m-d") . "T" . date("H:i:s") . ".000Z";
            $queryDateTimeStop = date("Y-m-d", time() + $forwardTimeSeconds) . "T" . date("H:i:s") . ".000Z";

            $CURLConnection = curl_init();
            $fetchOk = true;
            $fetchError = '';

            foreach ($province as $provinceGAID) {
                foreach ($district as $districtGAID) {
                    foreach ($commune as $communeGAID) {
                        $url = $api_url . "/outages/area?provinceGAID=" . $provinceGAID . "&districtGAID=" . $districtGAID . "&fromDate=" . $queryDateTimeStart . "&toDate=" . $queryDateTimeStop;
                        if ($communeGAID !== null && $communeGAID !== '') {
                            $url .= "&communeGAID=" . $communeGAID;
                        }
                        curl_setopt_array($CURLConnection, [
                            CURLOPT_URL => $url,
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_CONNECTTIMEOUT => 10,
                            CURLOPT_TIMEOUT => 30,
                        ]);
                        $json = curl_exec($CURLConnection);
                        if ($json === false) {
                            $fetchOk = false;
                            $fetchError = curl_error($CURLConnection);
                            break 3;
                        }
                        $httpCode = (int) curl_getinfo($CURLConnection, CURLINFO_HTTP_CODE);
                        if ($httpCode < 200 || $httpCode >= 300) {
                            $fetchOk = false;
                            $fetchError = 'HTTP ' . $httpCode;
                            break 3;
                        }
                        $decoded = json_decode($json, true);
                        if (!is_array($decoded)) {
                            $fetchOk = false;
                            $fetchError = trans('Invalid response from Tauron API');
                            break 3;
                        }
                        $outages = array_merge_recursive($outages, $decoded);
                    }
                }
            }

            curl_close($CURLConnection);

            if ($fetchOk) {
                $verification['lines'][] = self::vline(trans('Tauron connection OK'), 'ok');
                $json = json_encode($outages);
                if (file_put_contents($filename, $json) !== false) {
                    $verification['lines'][] = self::vline(trans('Tauron data file saved'), 'ok');
                } else {
                    $verification['state'] = 'error';
                    $verification['lines'][] = self::vline(trans('Could not write Tauron cache file'), 'error');
                }
            } else {
                $verification['state'] = 'error';
                $verification['lines'][] = self::vline(
                    trans('Tauron connection failed') . ($fetchError !== '' ? ': ' . $fetchError : ''),
                    'error'
                );
            }
        } else {
            $verification['from_cache'] = true;
            $verification['lines'][] = self::vline(trans('Tauron data from cache (no new request)'), 'ok');
        }

        if (!file_exists($filename)) {
            $verification['state'] = 'error';
            $outageItems = [];
            $outagesCount = 0;
            $lastUpdatedDisplay = date('Y-m-d H:i:s');
            if (empty($verification['lines'])) {
                $verification['lines'][] = self::vline(trans('No Tauron data file yet'), 'error');
            }
        } else {
            $raw = @file_get_contents($filename);
            $outages = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($outages)) {
                $verification['state'] = 'error';
                $verification['lines'][] = self::vline(trans('Tauron cache file is unreadable or invalid'), 'error');
                $outageItems = [];
            } else {
                $outageItems = $outages['OutageItems'] ?? [];
            }
            $outagesCount = is_array($outageItems) ? count($outageItems) : 0;
            $lastUpdatedDisplay = date('Y-m-d H:i:s', filemtime($filename));
        }

        if ($verification['state'] !== 'error' && $outagesCount === 0) {
            $verification['lines'][] = self::vline(trans('No power outages in selected area'), 'ok');
        } elseif ($verification['state'] !== 'error' && $outagesCount > 0) {
            $verification['lines'][] = self::vline(trans('Planned outages: $a', $outagesCount), 'ok');
        }

        $SMARTY->assign(
            'tauron_power_outages',
            [
                'outages' => $outageItems ?? [],
                'outages_count' => $outagesCount ?? 0,
                'last_updated_cache' => $lastUpdatedDisplay,
                'verification' => $verification,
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