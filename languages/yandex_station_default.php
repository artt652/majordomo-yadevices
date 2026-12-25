<?php

return array(
    'YANDEX_STATION_AUTO' => 'by the address or title of the terminal',
    'YANDEX_STATION_DESC' => 'Alice\'s voice on a Yandex speaker from the YaDevices module: the speaker talks by itself, no speech synthesis module is needed. Messages sound one after another. Locally if the station has an IP and a token in YaDevices (message volume works only this way); otherwise through the cloud, up to 99 characters. Voice messages and sounds work only locally; webm, ogg and m4a are converted to mp3 (ffmpeg is needed). The speaker gets no images or videos.',
    'YANDEX_STATION_NOT_FOUND' => 'The station is not found: choose it in the “Station” field.',
    'YANDEX_STATION_NO_MODULE' => 'The YaDevices module is not installed.',
    'YANDEX_STATION_PLAY_DESC' => 'Music on a Yandex speaker from the YaDevices module: tracks, albums and playlists of Yandex Music (the account of the speaker needs a subscription), files of the site and radio by a link. Pause, tracks, seek, volume and state. Only with a local connection: the station needs an IP and a token in YaDevices.',
    'YANDEX_STATION_PLAY_TITLE' => 'Yandex speaker',
    'YANDEX_STATION_STATION' => 'Station',
    'YANDEX_STATION_TWICE' => 'This station has its own TTS turned on in YaDevices: turn it off, otherwise say() phrases will sound twice.',
    'YANDEX_STATION_VOLUME' => 'Message volume',
    'YANDEX_STATION_VOLUME_HINT' => 'empty — do not change; 1–100 — during messages, then the previous one',
);
