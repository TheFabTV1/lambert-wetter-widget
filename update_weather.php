<?php
declare(strict_types=1);

/**
 * Serverseitiger Open-Meteo-Cache für das LAMBERT Wetter-Widget (Trier).
 *
 * DSGVO-Vorteil:
 *   Besucher-Browser laden ausschließlich ./data/weather.json vom eigenen Server.
 *   Es findet keinerlei Kontakt zwischen Website-Besucher und Drittanbieter statt.
 *
 * Einrichtung per Cronjob (z. B. alle 20 Minuten):
 *   */20 * * * * /usr/bin/php /pfad/zur/website/update_weather.php >/dev/null 2>&1
 *
 * Sicherheit:
 *   Aufruf über Browser ist standardmäßig gesperrt (HTTP 403), solange kein
 *   eigenes CRON_TOKEN per Umgebungsvariable gesetzt und über ?token=... übergeben wird.
 */

$isCli = (PHP_SAPI === 'cli');
if (!$isCli) {
    $expectedToken = getenv('WEATHER_CRON_TOKEN') ?: '';
    $providedToken = isset($_GET['token']) ? (string)$_GET['token'] : '';
    if ($expectedToken === '' || !hash_equals($expectedToken, $providedToken)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Forbidden\n";
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
}

const LAT = 49.7641329;
const LON = 6.6572908;
const TZ  = 'Europe/Berlin';
const CACHE_DIR  = __DIR__ . '/data';
const CACHE_FILE = CACHE_DIR . '/weather.json';
const LOCK_FILE  = CACHE_DIR . '/.weather.lock';
const MIN_AGE_SECONDS = 600; // 10 Minuten Mindestabstand

if (!is_dir(CACHE_DIR) && !mkdir(CACHE_DIR, 0755, true) && !is_dir(CACHE_DIR)) {
    fwrite(STDERR, "Konnte Cache-Verzeichnis nicht anlegen.\n");
    exit(1);
}

$lockFp = fopen(LOCK_FILE, 'c');
if ($lockFp === false || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    if ($isCli) {
        echo "Bereits aktiv.\n";
    } else {
        echo json_encode(['status' => 'locked']);
    }
    exit(0);
}

try {
    if (file_exists(CACHE_FILE) && (time() - filemtime(CACHE_FILE)) < MIN_AGE_SECONDS && !($isCli && in_array('--force', $argv ?? [], true))) {
        $msg = ['status' => 'fresh', 'ageSeconds' => time() - filemtime(CACHE_FILE)];
        echo $isCli ? "Cache noch aktuell.\n" : json_encode($msg);
        exit(0);
    }

    $url = sprintf(
        'https://api.open-meteo.com/v1/forecast?latitude=%s&longitude=%s'
        . '&current=temperature_2m,relative_humidity_2m,apparent_temperature,is_day,precipitation,weather_code,cloud_cover,surface_pressure,wind_speed_10m,wind_direction_10m'
        . '&hourly=temperature_2m,weather_code,precipitation_probability,is_day'
        . '&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max,sunrise,sunset,uv_index_max'
        . '&timezone=Europe%%2FBerlin&forecast_days=7',
        LAT,
        LON
    );

    $body = false;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'lambert-wetter-widget-php-cache/1.0',
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($res) && $code === 200) {
            $body = $res;
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 12,
                'header'  => "User-Agent: lambert-wetter-widget-php-cache/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
    }

    if (!is_string($body) || $body === '') {
        throw new RuntimeException('Abruf von Open-Meteo fehlgeschlagen.');
    }

    $raw = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    if (!isset($raw['current'], $raw['hourly'], $raw['daily'])) {
        throw new RuntimeException('Unerwartetes Antwortformat.');
    }

    $cur = $raw['current'];
    $hr  = $raw['hourly'];
    $dy  = $raw['daily'];

    $curTime = (string)($cur['time'] ?? '');
    $curPrefix = substr($curTime, 0, 13);
    $startIdx = 0;
    foreach (($hr['time'] ?? []) as $idx => $t) {
        if (substr((string)$t, 0, 13) >= $curPrefix) {
            $startIdx = (int)$idx;
            break;
        }
    }

    $hourly = [];
    $hCount = count($hr['time'] ?? []);
    for ($i = $startIdx; $i < min($startIdx + 24, $hCount); $i++) {
        $hourly[] = [
            'time'                     => (string)$hr['time'][$i],
            'temperature'              => round((float)$hr['temperature_2m'][$i], 1),
            'weatherCode'              => (int)$hr['weather_code'][$i],
            'precipitationProbability' => (int)($hr['precipitation_probability'][$i] ?? 0),
            'isDay'                    => isset($hr['is_day'][$i]) ? (int)$hr['is_day'][$i] : 1,
        ];
    }

    $daily = [];
    $dCount = count($dy['time'] ?? []);
    for ($i = 0; $i < min(7, $dCount); $i++) {
        $daily[] = [
            'date'                        => (string)$dy['time'][$i],
            'weatherCode'                 => (int)$dy['weather_code'][$i],
            'tempMax'                     => round((float)$dy['temperature_2m_max'][$i], 1),
            'tempMin'                     => round((float)$dy['temperature_2m_min'][$i], 1),
            'precipitationProbabilityMax' => (int)($dy['precipitation_probability_max'][$i] ?? 0),
            'sunrise'                     => (string)($dy['sunrise'][$i] ?? ''),
            'sunset'                      => (string)($dy['sunset'][$i] ?? ''),
            'uvIndexMax'                  => round((float)($dy['uv_index_max'][$i] ?? 0), 1),
        ];
    }

    $out = [
        'schemaVersion' => 1,
        'location' => [
            'name'      => 'Trier',
            'detail'    => 'Franz-Georg-Str. 50',
            'latitude'  => LAT,
            'longitude' => LON,
            'timezone'  => TZ,
        ],
        'updatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        'source'    => 'open-meteo-php-cache',
        'current' => [
            'time'                => $curTime,
            'temperature'         => round((float)$cur['temperature_2m'], 1),
            'apparentTemperature' => round((float)$cur['apparent_temperature'], 1),
            'humidity'            => (int)$cur['relative_humidity_2m'],
            'precipitation'       => round((float)($cur['precipitation'] ?? 0), 2),
            'weatherCode'         => (int)$cur['weather_code'],
            'cloudCover'          => (int)$cur['cloud_cover'],
            'pressure'            => (int)round((float)$cur['surface_pressure']),
            'windSpeed'           => round((float)$cur['wind_speed_10m'], 1),
            'windDirection'       => (int)$cur['wind_direction_10m'],
            'isDay'               => (int)$cur['is_day'],
        ],
        'hourly' => $hourly,
        'daily'  => $daily,
    ];

    $encoded = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    $tmpFile = CACHE_FILE . '.tmp.' . getmypid();
    if (file_put_contents($tmpFile, $encoded, LOCK_EX) === false) {
        throw new RuntimeException('Konnte temporäre Cache-Datei nicht schreiben.');
    }
    @chmod($tmpFile, 0644);
    if (!rename($tmpFile, CACHE_FILE)) {
        @unlink($tmpFile);
        throw new RuntimeException('Atomares Umbenennen fehlgeschlagen.');
    }

    echo $isCli
        ? "OK: {$out['current']['temperature']}°C, Code {$out['current']['weatherCode']}\n"
        : json_encode(['status' => 'updated', 'updatedAt' => $out['updatedAt']]);
} catch (Throwable $e) {
    fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
    if (!$isCli) {
        http_response_code(502);
        echo json_encode(['status' => 'error']);
    }
    exit(1);
} finally {
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
}
