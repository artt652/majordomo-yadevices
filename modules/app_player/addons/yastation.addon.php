<?php

/*
	Yandex speakers (yastation) for app_player, local connection only.
	Sending is done by modules/terminals/tts/yandex_station.addon.php.
*/

include_once(DIR_MODULES . 'terminals/yandex_station_lang.inc.php');

class yastation extends app_player_addon
{
    private $station = null;

    function __construct($terminal)
    {
        $this->title = yandexStationLang('YANDEX_STATION_PLAY_TITLE');
        $this->description = yandexStationLang('YANDEX_STATION_PLAY_DESC');
        parent::__construct($terminal);
    }

    // No port, user name and password in the form
    function settingsFields()
    {
        return array();
    }

    function play($input)
    {
        $input = trim((string)$input);
        return $this->result($input === '' ? $this->station()->control('play') : $this->station()->playMusic($input));
    }

    function pause()
    {
        $state = $this->station()->playerState();
        $playing = !empty($state['playing']);
        $this->result(!empty($state) && $this->station()->control($playing ? 'stop' : 'play'));
        $this->data = $playing;
        return $this->success;
    }

    function stop()
    {
        return $this->result($this->station()->control('stop'));
    }

    function next()
    {
        return $this->result($this->station()->control('next'));
    }

    function previous()
    {
        return $this->result($this->station()->control('prev'));
    }

    function seek($position)
    {
        return $this->result($this->station()->control('rewind', max(0, (int)$position)));
    }

    function set_volume($level)
    {
        return $this->result($this->station()->control('setVolume', (int)round(max(0, min(100, (int)$level)) / 10)));
    }

    function status()
    {
        $state = $this->station()->playerState();
        $this->result(!empty($state));
        if ($this->success) {
            $player = isset($state['playerState']) && is_array($state['playerState']) ? $state['playerState'] : array();
            $this->data = array(
                'track_id' => $this->trackId($player),
                'length' => isset($player['duration']) ? (int)$player['duration'] : 0,
                'time' => isset($player['progress']) ? (int)$player['progress'] : 0,
                'state' => !empty($state['playing']) ? 'playing' : (!empty($player['id']) && strpos($player['id'], yandex_station::SOUND_ID) !== 0 ? 'paused' : 'stopped'),
                'volume' => isset($state['volume']) ? (int)round($state['volume'] * 100) : 0,
                'random' => false, 'loop' => false, 'repeat' => false,
            );
        }
        return $this->success;
    }

    // The station tells only the current track
    function pl_get()
    {
        $state = $this->station()->playerState();
        $this->result(!empty($state));
        $this->data = array();
        if (!empty($state['playerState']['id'])) {
            $player = $state['playerState'];
            $names = array(isset($player['subtitle']) ? $player['subtitle'] : '', isset($player['title']) ? $player['title'] : '');
            $link = $this->station()->trackLink($player);
            $this->data[] = array('id' => $this->trackId($player), 'name' => implode(' - ', array_filter($names, 'strlen')),
                'file' => $link != '' ? $link : 'station:' . $player['id']);
        }
        return $this->success;
    }

    // app_player needs a number
    private function trackId($player)
    {
        return !empty($player['id']) ? crc32((string)$player['id']) & 0x7FFFFFFF : -1;
    }

    private function result($ok)
    {
        $this->reset_properties();
        $this->success = (bool)$ok;
        $this->message = $ok ? 'OK' : 'No local connection to the station or it refused the command';
        return $this->success;
    }

    private function station()
    {
        if ($this->station === null) {
            include_once(DIR_MODULES . 'terminals/tts_addon.class.php');
            include_once(DIR_MODULES . 'terminals/tts/yandex_station.addon.php');
            $this->station = new yandex_station($this->terminal);
        }
        return $this->station;
    }
}
