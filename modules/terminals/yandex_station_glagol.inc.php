<?php

include_once(DIR_MODULES . 'yadevices/yadevices.class.php');

// yadevices that can also send a ready payload to the station
class yandex_station_glagol extends yadevices
{
    private $payload = null;

    function message($command, $data, $token, $id = '')
    {
        if ($command != 'payload') {
            return parent::message($command, $data, $token, $id);
        }
        return json_encode(array('conversationToken' => $token, 'id' => uniqid(''), 'sentTime' => time() * 1000, 'payload' => $this->payload));
    }

    function sendPayload($station, $payload)
    {
        $this->payload = $payload;
        $result = $this->sendGlagol('payload', '', $station['DEVICE_TOKEN'], $station['IP']);
        return is_array($result) && (!isset($result['status']) || $result['status'] == 'SUCCESS');
    }
}
