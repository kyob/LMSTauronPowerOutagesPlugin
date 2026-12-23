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


// REPLACE THIS WITH PATH TO YOUR CONFIG FILE
$CONFIG_FILE = DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms.ini';

// PLEASE DO NOT MODIFY ANYTHING BELOW THIS LINE UNLESS YOU KNOW
// *EXACTLY* WHAT ARE YOU DOING!!!
// *******************************************************************

define('CONFIG_FILE', $CONFIG_FILE);

$CONFIG = (array) parse_ini_file($CONFIG_FILE, true);

// Check for configuration vars and set default values
$CONFIG['directories']['sys_dir'] = (!isset($CONFIG['directories']['sys_dir']) ? getcwd() : $CONFIG['directories']['sys_dir']);
$CONFIG['directories']['lib_dir'] = (!isset($CONFIG['directories']['lib_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'lib' : $CONFIG['directories']['lib_dir']);

define('SYS_DIR', $CONFIG['directories']['sys_dir']);
define('LIB_DIR', $CONFIG['directories']['lib_dir']);

// Load autoloader
$composer_autoload_path = SYS_DIR . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (file_exists($composer_autoload_path)) {
    require_once $composer_autoload_path;
} else {
    die("Composer autoload not found. Run 'composer install' command from LMS directory and try again. More informations at https://getcomposer.org/" . PHP_EOL);
}

// Init database

$DB = null;

try {
    $DB = LMSDB::getInstance();
} catch (Exception $ex) {
    trigger_error($ex->getMessage(), E_USER_WARNING);
    // can't working without database
    die("Fatal error: cannot connect to database!" . PHP_EOL);
}

// Include required files (including sequence is important)

require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'common.php');
require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'language.php');
include_once(LIB_DIR . DIRECTORY_SEPARATOR . 'definitions.php');

$SYSLOG = SYSLOG::getInstance();

$PLUGIN_DIR = realpath(dirname(__DIR__));
$PLUGINS_BASE = dirname($PLUGIN_DIR);
if (!defined('PLUGINS_DIR')) {
    define('PLUGINS_DIR', $PLUGINS_BASE);
}

require_once $PLUGIN_DIR . DIRECTORY_SEPARATOR . 'LMSTauronPowerOutagesPlugin.php';
require_once $PLUGIN_DIR . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'TauronPowerOutagesFetcher.php';

// Własna funkcja wysyłki SMS (format żądania/odpowiedzi pod konkretną bramę).
// Działa wyłącznie z bramą AlfaSMS (wtyczka AlfaSMS); przy innej bramie trzeba ją dostosować.
function sendSms($data)
{
    $curl = curl_init();
    try {
        $args = array(
            'numer' => $data['number'],
            'wiadomosc' => $data['message'],
            'sender' => 'Alfa-System',
        );

        $encodedargs = http_build_query($args);

        $smsUrl = ConfigHelper::getConfig('tauron.sms_url', 'https://change.me.local');

        curl_setopt_array($curl, [
            CURLOPT_URL => $smsUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $encodedargs,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $result = curl_exec($curl);
        if (curl_error($curl)) {
            throw new Exception(curl_error($curl));
        }

        $info = curl_getinfo($curl);
        if ($info['http_code'] !== 200) {
            throw new Exception('HTTP Error: ' . $info['http_code']);
        }

        $result = json_decode($result, true);

        if (isset($result['error'])) {
            throw new Exception('AlfaSMS error: code=' . $result['error']['code'] . ', type="' . $result['error']['type'] . '" message="' . $result['error']['message'] . '"');
        }

        return true;
    } finally {
        if (isset($curl) && $curl !== false) {
            curl_close($curl);
        }
    }
}

$filename = ConfigHelper::getConfig('tauron.filename', 'tauron.json');
$cachePath = TauronPowerOutagesFetcher::resolveCachePath($filename);
$numbers = array_map('trim', explode(",", ConfigHelper::getConfig('tauron.sms_numbers', '111111111,222222222,333333333')));

$argv = $_SERVER['argv'] ?? [];
$isTest = in_array('--test', $argv, true) || in_array('test', $argv, true);
if ($isTest) {
    $smsUrl = ConfigHelper::getConfig('tauron.sms_url', 'https://change.me.local');
    $recipients = array_filter($numbers, function ($n) {
        return $n !== '';
    });
    if (empty($recipients)) {
        die("SMS test: brak numerów w konfiguracji. Ustaw tauron.sms_numbers" . PHP_EOL);
    }
    if ($smsUrl === '' || $smsUrl === 'https://change.me.local') {
        fwrite(STDERR, "SMS test: ustaw prawidłowy tauron.sms_url w konfiguracji." . PHP_EOL);
        exit(1);
    }

    $testIdx = array_search('--test', $argv, true);
    if ($testIdx === false) {
        $testIdx = array_search('test', $argv, true);
    }
    $customMessage = null;
    if ($testIdx !== false && isset($argv[$testIdx + 1]) && $argv[$testIdx + 1] !== '' && strpos($argv[$testIdx + 1], '-') !== 0) {
        $customMessage = $argv[$testIdx + 1];
    }

    $full_message = $customMessage ?: 'Tauron TEST: powiadomienie testowe z LMS — ' . date('Y-m-d H:i');

    $allOk = true;
    foreach ($recipients as $number) {
        $arr = [
            'number' => '+48' . $number,
            'message' => $full_message,
        ];
        try {
            sendSms($arr);
            echo "SMS test OK: {$number}" . PHP_EOL;
        } catch (Exception $e) {
            echo "SMS test FAILED ({$number}): " . $e->getMessage() . PHP_EOL;
            $allOk = false;
        }
    }

    exit($allOk ? 0 : 1);
}

$locationFilter = TauronPowerOutagesFetcher::parseLocationFilter(
    ConfigHelper::getConfig('tauron.location_filter', '')
);
$cache = TauronPowerOutagesFetcher::loadCache($cachePath, $locationFilter);
if (!$cache['decode_ok']) {
    fwrite(STDERR, "Invalid or empty Tauron JSON in cache: {$cachePath}" . PHP_EOL);
    exit(1);
}

$outageItems = $cache['items'];

foreach ($outageItems as $outage) {
    $args = array(
        'start_date' => $outage['StartDate'],
        'end_date' => $outage['EndDate'],
        'message' => $outage['Message'],
        'outageid' => $outage['OutageId'],
    );
    $DB->Execute(
        'INSERT INTO alfa_plugin_tauron (start_date, end_date, message, outageid) 
        VALUES(?,?,?,?)
        ON CONFLICT (outageid) DO NOTHING',
        array_values($args)
    );
}

$current_date_ymd = date('Y-m-d');
$current_outages_to_send = $DB->GetAll("SELECT id, start_date, end_date, message FROM alfa_plugin_tauron WHERE sms_notify=false AND DATE(start_date) = ? ORDER BY id ASC", [$current_date_ymd]);

if (!empty($current_outages_to_send)) {
    foreach ($current_outages_to_send as $item) {
        $start_date = date('Y-m-d H:i', strtotime($item['start_date']));
        $end_date = date('Y-m-d H:i', strtotime($item['end_date']));

        $full_message = "Tauron wyłączenie: od " . $start_date . " do " . $end_date . " dotyczy: " . $item['message'];

        $recipients = array_filter($numbers, function ($n) {
            return $n !== '';
        });
        if (empty($recipients)) {
            continue;
        }

        $allNumbersOk = true;
        foreach ($recipients as $number) {
            $arr = [
                'number' => '+48' . $number,
                'message' => $full_message,
            ];
            try {
                sendSms($arr);
            } catch (Exception $e) {
                echo 'SMS sending failed: ' . $e->getMessage();
                $allNumbersOk = false;
            }
        }

        if ($allNumbersOk) {
            $DB->Execute("UPDATE alfa_plugin_tauron SET sms_notify = true WHERE id = ?", [$item['id']]);
        }
    }
}

