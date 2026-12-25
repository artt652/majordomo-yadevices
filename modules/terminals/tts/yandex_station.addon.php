<?php
/*
 * Yandex speakers with Alice (the yadevices module): she says the phrase herself, no voice files are needed.
 * Works with the stock Terminals module; the queue, the settings and the volume need artt652/majordomo-terminals.
 * Local connection when the station has an address and a token, otherwise the Yandex cloud.
 */

include_once(DIR_MODULES . 'terminals/yandex_station_lang.inc.php');

class yandex_station extends tts_addon
{
    const PORT = 1961;
    // yadevices passes local commands through operations_queue, char(255)
    const LOCAL_LENGTH = 240;
    const CLOUD_LENGTH = 99;
    // IDs of our sounds in the state of the station
    const SOUND_ID = 'majordomo-';

    public $title = 'Yandex Station';
    public $description = '';
    private $station = null;
    private static $volumes = array();

    function __construct($terminal)
    {
        parent::__construct($terminal);
        $this->description = yandexStationLang('YANDEX_STATION_DESC');
        if (!$this->ready()) {
            $this->description .= ' <b>' . yandexStationLang('YANDEX_STATION_NO_MODULE') . '</b>';
        } elseif ($this->selected()) {
            $station = $this->station();
            if (empty($station['ID'])) {
                $this->description .= ' <b>' . yandexStationLang('YANDEX_STATION_NOT_FOUND') . '</b>';
            } elseif ((int)$station['TTS'] > 0) {
                $this->description .= ' <b>' . yandexStationLang('YANDEX_STATION_TWICE') . '</b>';
            }
        }
    }

    function settingsFields()
    {
        $options = array('' => yandexStationLang('YANDEX_STATION_AUTO'));
        if ($this->ready()) {
            foreach (SQLSelect("SELECT IOT_ID, TITLE FROM yastations WHERE IOT_ID!='' ORDER BY TITLE") as $row) {
                $options[$row['IOT_ID']] = $row['TITLE'];
            }
        }
        return array(
            array('NAME' => 'STATION', 'TITLE' => yandexStationLang('YANDEX_STATION_STATION'), 'TYPE' => 'select', 'OPTIONS' => $options),
            array('NAME' => 'MESSAGE_VOLUME', 'TITLE' => yandexStationLang('YANDEX_STATION_VOLUME'), 'TYPE' => 'number',
                'HINT' => yandexStationLang('YANDEX_STATION_VOLUME_HINT')),
        );
    }

    public function say($phrase, $level = 0)
    {
        $station = $this->station();
        $phrase = $this->cleanPhrase($phrase);
        if (empty($station['ID']) || $phrase == '') {
            return false;
        }
        try {
            $module = $this->module();
            if (!$this->isLocal()) {
                if (empty($module->config['AUTHORIZED']) || $station['TTS_SCENARIO'] == '') {
                    DebMes('Yandex station ' . $station['TITLE'] . ': no local connection and the cloud is not set up in yadevices', 'terminals');
                    return false;
                }
                if (mb_strlen($phrase, 'UTF-8') > self::CLOUD_LENGTH) {
                    DebMes('Yandex station ' . $station['TITLE'] . ': the phrase is cut to ' . self::CLOUD_LENGTH . ' characters (cloud)', 'terminals');
                }
                return (bool)$module->sendCloudTTS($station['IOT_ID'], $phrase);
            }
            $this->applyVolume();
            if (mb_strlen($phrase, 'UTF-8') > self::LOCAL_LENGTH) {
                return is_array($module->sendGlagol('text', $phrase, $station['DEVICE_TOKEN'], $station['IP']));
            }
            return (bool)$module->sendCommandToStation($station, 'text', $phrase);
        } catch (Throwable $e) {
            DebMes('Yandex station ' . $station['TITLE'] . ': ' . $e->getMessage(), 'terminals');
            return false;
        }
    }

    public function ask($phrase, $level = 0)
    {
        $station = $this->station();
        // yadevices asks by itself when the name in the question matches the station
        if (!empty($station['ALLOW_ASK'])) {
            foreach (array('NAME', 'TITLE') as $key) {
                if (!empty($this->terminal[$key]) && mb_stripos($station['TITLE'], $this->terminal[$key], 0, 'UTF-8') !== false) {
                    return true;
                }
            }
        }
        return $this->say($phrase, $level);
    }

    // Voice messages and other sounds: a file of the site or a link, local connection only
    public function playFile($file, $level = 0, $title = '', $duration = 0)
    {
        $station = $this->station();
        if (empty($station['ID']) || !$this->isLocal()) {
            return false;
        }
        $url = $this->fileUrl($file);
        if ($url === '') {
            return false;
        }
        try {
            $this->applyVolume();
            // the music does not come back by itself after a sound
            if (!empty($this->terminal['ID']) && function_exists('terminalsQueueStateMark')) {
                terminalsQueueStateMark((int)$this->terminal['ID'], 'sound', 1);
            }
            return $this->playUrl($url, (string)$title, self::SOUND_ID . md5($url));
        } catch (Throwable $e) {
            DebMes('Yandex station ' . $station['TITLE'] . ': ' . $e->getMessage(), 'terminals');
            return false;
        }
    }

    // Music for the player yastation: tracks, albums and playlists of Yandex Music by their ID, the rest by the link
    public function playMusic($input)
    {
        $station = $this->station();
        $input = trim((string)$input);
        if (empty($station['ID']) || !$this->isLocal() || $input === '') {
            return false;
        }
        try {
            $music = $this->yandexMusic($input);
            if (!empty($music)) {
                return $this->module()->sendPayload($station, array('command' => 'playMusic') + $music);
            }
            $url = $this->fileUrl($input);
            $title = preg_match('#^https?://#i', $input) ? (string)parse_url($input, PHP_URL_HOST) : basename($input);
            return $url !== '' && $this->playUrl($url, $title, $input);
        } catch (Throwable $e) {
            DebMes('Yandex station ' . $station['TITLE'] . ': ' . $e->getMessage(), 'terminals');
            return false;
        }
    }

    // play, stop, next, prev, rewind (seconds), setVolume (0-10)
    public function control($command, $value = '')
    {
        if (!$this->isLocal()) {
            return false;
        }
        try {
            return $command == 'setVolume' ? $this->setVolume((int)$value)
                : (bool)$this->module()->sendCommandToStation($this->station(), $command, (string)$value);
        } catch (Throwable $e) {
            DebMes('Yandex station: ' . $e->getMessage(), 'terminals');
            return false;
        }
    }

    // State from the station: playing, volume (0-1), playerState; array() - no connection
    public function playerState()
    {
        if (!$this->isLocal() || !$this->reachable()) {
            return array();
        }
        $status = $this->status();
        return isset($status['state']) && is_array($status['state']) ? $status['state'] : array();
    }

    // The device speaks by itself: voice files and text without voice are not for it
    public function ownVoice()
    {
        return true;
    }

    public function useQueue()
    {
        return true;
    }

    public function queueLanes()
    {
        return array('voice');
    }

    // Alice resumes the music herself after a phrase, but not after a sound. The keys are as in mediaplayer:
    // terminalsPlayerCommand() changes them when the player gets commands during messages
    public function saveState()
    {
        $state = $this->playerState();
        $saved = array();
        if (!empty($state['playing']) && !empty($state['playerState']['id'])) {
            $file = $this->trackLink($state['playerState']);
            if ($file != '') {
                $saved['file'] = $saved['was'] = $file;
            }
        }
        if ($this->messageVolume() && isset($state['volume'])) {
            $station = $this->station();
            self::$volumes[$station['ID']] = (int)round($state['volume'] * 10);
            $saved['volume'] = self::$volumes[$station['ID']] * 10;
        }
        return $saved;
    }

    public function restoreState($state)
    {
        if (!$this->isLocal()) {
            return false;
        }
        if (isset($state['volume'])) {
            $this->control('setVolume', (int)round($state['volume'] / 10));
        }
        $was = isset($state['was']) ? $state['was'] : '';
        $file = isset($state['file']) ? $state['file'] : '';
        if ($file != '' && ($file != $was || !empty($state['sound']))) {
            return $this->playMusic($file);
        }
        if ($file == '' && $was != '' && empty($state['sound'])) {
            return $this->control('stop'); // stop or pause was pressed during the messages
        }
        return true;
    }

    // Is Alice still speaking
    public function isPlaying()
    {
        if (!$this->isLocal()) {
            return false;
        }
        $status = $this->status();
        $state = isset($status['state']) ? $status['state'] : array();
        return (isset($state['aliceState']) && in_array($state['aliceState'], array('SPEAKING', 'BUSY'), true))
            || (!empty($state['playing']) && isset($state['playerState']['id']) && strpos($state['playerState']['id'], self::SOUND_ID) === 0);
    }

    function deviceAddress()
    {
        $station = $this->station();
        return $this->isLocal() ? array($station['IP'], self::PORT) : array('', 0);
    }

    private function ready()
    {
        static $ready = null;
        if ($ready === null) {
            $ready = is_file(DIR_MODULES . 'yadevices/yadevices.class.php') && count(SQLSelect("SHOW TABLES LIKE 'yastations'")) > 0;
        }
        return $ready;
    }

    private function module()
    {
        static $module = null;
        if ($module === null) {
            include_once(DIR_MODULES . 'terminals/yandex_station_glagol.inc.php');
            $module = new yandex_station_glagol();
        }
        $module->getConfig();
        return $module;
    }

    private function selected()
    {
        return isset($this->terminal['TTS_TYPE']) && $this->terminal['TTS_TYPE'] == 'yandex_station';
    }

    private function settings()
    {
        return function_exists('terminalsAddonSettings') ? terminalsAddonSettings($this->terminal, 'tts', 'yandex_station') : array();
    }

    // The chosen station, otherwise the one with the address or the title of the terminal
    private function station()
    {
        if ($this->station !== null) {
            return $this->station;
        }
        $this->station = array();
        if (!$this->ready()) {
            return $this->station;
        }
        $settings = $this->settings();
        if (!empty($settings['STATION'])) {
            $where = array('IOT_ID' => $settings['STATION']);
        } else {
            $where = array('IP' => isset($this->terminal['HOST']) ? preg_replace('/:\d*$/', '', trim((string)$this->terminal['HOST'])) : '',
                'TITLE' => isset($this->terminal['TITLE']) ? trim((string)$this->terminal['TITLE']) : '');
        }
        foreach ($where as $column => $value) {
            $rec = ($value != '') ? SQLSelectOne("SELECT * FROM yastations WHERE $column='" . DBSafe($value) . "' LIMIT 1") : array();
            if (!empty($rec['ID'])) {
                $this->station = $rec;
                break;
            }
        }
        return $this->station;
    }

    private function isLocal()
    {
        $station = $this->station();
        return !empty($station['IP']) && !empty($station['DEVICE_TOKEN']);
    }

    private function status()
    {
        $station = $this->station();
        try {
            $status = $this->module()->getStatus($station['DEVICE_TOKEN'], $station['IP']);
        } catch (Throwable $e) {
            DebMes('Yandex station ' . $station['TITLE'] . ': no state, ' . $e->getMessage(), 'terminals');
            return array();
        }
        return is_array($status) ? $status : array();
    }

    // 1-10, 0 - not set
    private function messageVolume()
    {
        $settings = $this->settings();
        $volume = isset($settings['MESSAGE_VOLUME']) ? (int)$settings['MESSAGE_VOLUME'] : 0;
        return ($volume > 0 && $volume <= 100 && $this->isLocal()) ? max(1, (int)round($volume / 10)) : 0;
    }

    // 0-10 from the station itself (the table of yadevices lags behind), null - unknown: nothing to restore later
    private function currentVolume()
    {
        $station = $this->station();
        if (!array_key_exists($station['ID'], self::$volumes)) {
            $status = $this->status();
            self::$volumes[$station['ID']] = isset($status['state']['volume']) ? (int)round($status['state']['volume'] * 10) : null;
        }
        return self::$volumes[$station['ID']];
    }

    private function applyVolume()
    {
        $volume = $this->messageVolume();
        if ($volume && $this->currentVolume() !== null && $volume != $this->currentVolume()) {
            $this->setVolume($volume);
        }
    }

    private function reachable()
    {
        if (function_exists('terminalsReachable')) {
            return terminalsReachable($this->terminal, $this);
        }
        $station = $this->station();
        $fp = @fsockopen($station['IP'], self::PORT, $errno, $error, 1);
        if ($fp) {
            fclose($fp);
        }
        return (bool)$fp;
    }

    // Firmware since ~July 2026 ignores the address in radio_play
    private function playUrl($url, $title, $id)
    {
        $hls = (bool)preg_match('/\.m3u8(\?|$)/i', $url);
        $module = $this->module();
        return $module->sendPayload($this->station(), $module->external_command('audio_play', array(
            'stream' => array('id' => $id, 'url' => $url, 'format' => $hls ? 'HLS' : 'MP3', 'type' => $hls ? 'FmRadio' : 'Track'),
            'metadata' => array('title' => $title != '' ? $title : 'MajorDoMo'),
        )));
    }

    // What to start again later: a link to the track of Yandex Music or the address given to playMusic()
    public function trackLink($player)
    {
        $id = isset($player['id']) ? (string)$player['id'] : '';
        if (preg_match('/^\d+$/', $id)) {
            return 'https://music.yandex.ru/track/' . $id;
        }
        return ($id != '' && strpos($id, self::SOUND_ID) !== 0 && $this->fileUrl($id, false) !== '') ? $id : '';
    }

    // Links to music.yandex.* and addresses of the yamusic module -> type and id for playMusic, array() - something else
    private function yandexMusic($input)
    {
        if (preg_match('#^https?://music\.yandex\.[a-z]+/#i', $input)) {
            if (preg_match('#/users/([^/?]+)/playlists/(\d+)#', $input, $m)) {
                if (!ctype_digit($m[1])) {
                    $data = json_decode((string)getURL('https://api.music.yandex.net/users/' . rawurlencode(rawurldecode($m[1])) . '/playlists/' . $m[2]), true);
                    $m[1] = isset($data['result']['owner']['uid']) ? $data['result']['owner']['uid'] : '';
                }
                return $m[1] != '' ? array('type' => 'playlist', 'id' => $m[1] . ':' . $m[2]) : array();
            }
            return preg_match('#.*/(artist|track|album)/(\d+)#', $input, $m) ? array('type' => $m[1], 'id' => $m[2]) : array();
        }
        if (!preg_match('#/yamusic/(pl|m3u)\.php\?#', $input)) {
            return array();
        }
        parse_str((string)parse_url($input, PHP_URL_QUERY), $query);
        $value = function ($name) use ($query) {
            return isset($query[$name]) && is_string($query[$name]) ? $query[$name] : '';
        };
        if ($value('songID') != '') {
            // tracks uploaded by the user have letters and dashes in the ID: they are played by the link
            return preg_match('/^(\d+)(:\d+)?$/', $value('songID'), $m) ? array('type' => 'track', 'id' => $m[1]) : array();
        }
        $owner = $value('owner');
        $playlist = $value('playlist') != '' ? $value('playlist') : $value('playlistID');
        if (preg_match('/^alb(\d+)$/', $playlist, $m)) {
            return array('type' => 'album', 'id' => $m[1]);
        }
        if (preg_match('/^pl(\d+)_(\d+)$/', $playlist, $m)) {
            return array('type' => 'playlist', 'id' => $m[1] . ':' . $m[2]);
        }
        if (ctype_digit($owner) && $playlist === '-1' . $owner) {
            return array('type' => 'playlist', 'id' => $owner . ':3'); // liked tracks
        }
        if (ctype_digit($owner) && ctype_digit($playlist)) {
            return array('type' => 'playlist', 'id' => $owner . ':' . $playlist);
        }
        // charts and collections have no ID for the station: the first track
        $song = SQLSelectOne("SELECT SONGID FROM yamusic_music WHERE OWNER='" . DBSafe($owner) . "' AND PLAYLISTID='" . DBSafe($playlist) . "' ORDER BY ID DESC LIMIT 1");
        return (!empty($song['SONGID']) && preg_match('/^\d+/', $song['SONGID'], $m)) ? array('type' => 'track', 'id' => $m[0]) : array();
    }

    // Address of a file for the station, '' - the file is outside the site or cannot be converted
    private function fileUrl($file, $convert = true)
    {
        $file = trim((string)$file);
        if (preg_match('#^https?://#i', $file)) {
            return $file;
        }
        $root = realpath(ROOT);
        $path = realpath(is_file($file) ? $file : ROOT . ltrim($file, '/'));
        if ($path === false || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
            return '';
        }
        if ($convert && !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), array('mp3', 'aac', 'flac', 'wav'), true)) {
            $path = $this->toMp3($path);
        }
        $ip = getLocalIp();
        if ($path === '' || !$ip) {
            return '';
        }
        $port = parse_url(BASE_URL, PHP_URL_PORT);
        $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1));
        return 'http://' . $ip . ($port ? ':' . $port : '') . rtrim(ROOTHTML, '/') . '/' . implode('/', array_map('rawurlencode', explode('/', $rel)));
    }

    // The station does not play webm, ogg and m4a from the browser
    private function toMp3($path)
    {
        $dir = realpath(ROOT) . DIRECTORY_SEPARATOR . 'cms' . DIRECTORY_SEPARATOR . 'cached' . DIRECTORY_SEPARATOR . 'voice';
        $mp3 = $dir . DIRECTORY_SEPARATOR . 'station_' . md5($path . filemtime($path)) . '.mp3';
        if (is_file($mp3) && filesize($mp3) > 0) {
            return $mp3;
        }
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $ffmpeg = defined('PATH_TO_FFMPEG') ? PATH_TO_FFMPEG : (IsWindowsOS() ? SERVER_ROOT . '/apps/ffmpeg/ffmpeg.exe' : 'ffmpeg');
        shell_exec($ffmpeg . ' -y -i ' . escapeshellarg($path) . ' -vn -acodec libmp3lame -ar 44100 ' . escapeshellarg($mp3) . ' 2>&1');
        clearstatcache();
        if (is_file($mp3) && filesize($mp3) > 0) {
            return $mp3;
        }
        DebMes('Yandex station: could not convert to mp3 (ffmpeg): ' . basename($path), 'terminals');
        return '';
    }

    private function setVolume($volume)
    {
        // a string: 0 == '' in PHP 7
        $value = str_replace(',', '.', (string)(max(0, min(10, $volume)) / 10));
        $station = $this->station();
        self::$volumes[$station['ID']] = $volume;
        return (bool)$this->module()->sendCommandToStation($station, 'setVolume', $value);
    }

    private function cleanPhrase($phrase)
    {
        // ^ separates parameters in the queue of yadevices, its table keeps no 4-byte characters
        $phrase = preg_replace('/[\x{10000}-\x{10FFFF}\x{FE0F}\x{200D}]/u', '', str_replace('^', ' ', strip_tags((string)$phrase)));
        $phrase = trim(preg_replace('/\s+/u', ' ', $phrase));
        // yadevices encodes with JSON_NUMERIC_CHECK: a bare number would not be a string
        return is_numeric($phrase) ? $phrase . ' .' : $phrase;
    }
}
