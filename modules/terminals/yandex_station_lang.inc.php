<?php

if (!function_exists('yandexStationLang')) {
    function yandexStationLang($key)
    {
        static $dictionary = null;
        if ($dictionary === null) {
            $dictionary = array();
            $files = array('default');
            if (defined('SETTINGS_SITE_LANGUAGE') && SETTINGS_SITE_LANGUAGE != '') {
                $files[] = SETTINGS_SITE_LANGUAGE;
            }
            foreach ($files as $name) {
                $file = ROOT . 'languages/yandex_station_' . $name . '.php';
                if (file_exists($file)) {
                    $dictionary = array_merge($dictionary, (array)include($file));
                }
            }
        }
        return isset($dictionary[$key]) ? $dictionary[$key] : $key;
    }
}
