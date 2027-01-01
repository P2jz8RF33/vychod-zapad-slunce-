<?php
// Výchozí hodnoty pro Prahu
$lat = $_GET['lat'] ?? 50.0755;
$lng = $_GET['lng'] ?? 14.4378;
$tz  = $_GET['tz']  ?? 'Europe/Prague';
$city = $_GET['city'] ?? 'Praha';

$lat = is_numeric($lat) ? (float)$lat : 50.0755;
$lng = is_numeric($lng) ? (float)$lng : 14.4378;
if (!in_array($tz, timezone_identifiers_list())) {
    $tz = 'Europe/Prague';
}

date_default_timezone_set($tz);

$now = time();
$sunInfo = date_sun_info($now, $lat, $lng);
$sunriseTimestamp = $sunInfo['sunrise'];
$sunsetTimestamp  = $sunInfo['sunset'];

$sunriseTime = date('H:i', $sunriseTimestamp);
$sunsetTime  = date('H:i', $sunsetTimestamp);

$dayStartTimestamp = strtotime(date('Y-m-d 00:00:00', $now));

$sunrisePercent = max(0, min(100, ($sunriseTimestamp - $dayStartTimestamp) / 86400 * 100));
$sunsetPercent  = max(0, min(100, ($sunsetTimestamp  - $dayStartTimestamp) / 86400 * 100));
$currentPercent = max(0, min(100, ($now - $dayStartTimestamp) / 86400 * 100));

if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'sunrise' => $sunriseTime,
        'sunset'  => $sunsetTime,
        'sunriseTimestamp' => $sunriseTimestamp,
        'sunsetTimestamp'  => $sunsetTimestamp,
        'dayStartTimestamp' => $dayStartTimestamp,
        'sunrisePercent' => $sunrisePercent,
        'sunsetPercent' => $sunsetPercent,
        'city' => $city,
        'tz'   => $tz
    ]);
    exit;
}

// === PŘEDPOVĚĎ POČASÍ (Open-Meteo) ===
$weather = null;
$weatherError = null;
$apiUrl = "https://api.open-meteo.com/v1/forecast?" . http_build_query([
    'latitude'  => $lat,
    'longitude' => $lng,
    'hourly'    => 'temperature_2m,precipitation,cloud_cover,pressure_msl,weather_code',
    'current'   => 'temperature_2m,weather_code,is_day,cloud_cover,precipitation',
    'timezone'  => $tz,
    'forecast_days' => 2
]);

$ctx = stream_context_create(['http' => ['timeout' => 5]]);
$raw = @file_get_contents($apiUrl, false, $ctx);
if ($raw !== false) {
    $decoded = json_decode($raw, true);
    if (isset($decoded['hourly']['time'])) {
        $weather = $decoded;
    } else {
        $weatherError = 'Neplatná odpověď API.';
    }
} else {
    $weatherError = 'Nepodařilo se načíst data o počasí.';
}

// === TESTOVACÍ OVERRIDE: ?pocasi=jasno|polojasno|zatazeno|mlha|dest|snih|bourka ===
$testMap = [
    'jasno'     => ['code' => 0,  'cloud' => 0,   'precip' => 0],
    'polojasno' => ['code' => 1,  'cloud' => 45,  'precip' => 0],
    'zatazeno'  => ['code' => 3,  'cloud' => 100, 'precip' => 0],
    'mlha'      => ['code' => 45, 'cloud' => 85,  'precip' => 0],
    'dest'      => ['code' => 63, 'cloud' => 95,  'precip' => 3.2],
    'snih'      => ['code' => 73, 'cloud' => 92,  'precip' => 1.8],
    'bourka'    => ['code' => 95, 'cloud' => 98,  'precip' => 7.5],
];

$testInput = $_GET['pocasi'] ?? null;
$testOverrideApplied = null;
$testOverrideData = null;
$testInvalid = false;

if ($testInput !== null && $testInput !== '' && $weather) {
    $key = mb_strtolower(trim($testInput));
    if (isset($testMap[$key])) {
        $t = $testMap[$key];
        $testOverrideApplied = $key;
        $testOverrideData = $t;

        // 1) Aktuální počasí
        $weather['current']['weather_code']  = $t['code'];
        $weather['current']['cloud_cover']   = $t['cloud'];
        $weather['current']['precipitation'] = $t['precip'];

        // 2) Hodinová data (z těch se kreslí graf a sloty)
        if (isset($weather['hourly']['cloud_cover']) && is_array($weather['hourly']['cloud_cover'])) {
            $weather['hourly']['cloud_cover'] = array_fill(0, count($weather['hourly']['cloud_cover']), $t['cloud']);
        }
        if (isset($weather['hourly']['precipitation']) && is_array($weather['hourly']['precipitation'])) {
            $weather['hourly']['precipitation'] = array_fill(0, count($weather['hourly']['precipitation']), $t['precip']);
        }
        if (isset($weather['hourly']['weather_code']) && is_array($weather['hourly']['weather_code'])) {
            $weather['hourly']['weather_code'] = array_fill(0, count($weather['hourly']['weather_code']), $t['code']);
        }
    } else {
        $testInvalid = true;
    }
}

// Cloud factor
$cloudFactor = 0;
if ($weather && isset($weather['current']['cloud_cover'])) {
    $cloudFactor = $weather['current']['cloud_cover'] / 100;
}

// Day factor
$transitionWindow = 300;
$dayFactor = 0;
if ($now < $sunriseTimestamp - $transitionWindow) {
    $dayFactor = 0;
} elseif ($now > $sunsetTimestamp + $transitionWindow) {
    $dayFactor = 0;
} elseif ($now >= $sunriseTimestamp - $transitionWindow && $now <= $sunriseTimestamp + $transitionWindow) {
    $dayFactor = ($now - ($sunriseTimestamp - $transitionWindow)) / (2 * $transitionWindow);
} elseif ($now > $sunriseTimestamp + $transitionWindow && $now < $sunsetTimestamp - $transitionWindow) {
    $dayFactor = 1;
} elseif ($now >= $sunsetTimestamp - $transitionWindow && $now <= $sunsetTimestamp + $transitionWindow) {
    $dayFactor = 1 - (($now - ($sunsetTimestamp - $transitionWindow)) / (2 * $transitionWindow));
}
$dayFactor = max(0, min(1, $dayFactor));

$nightClear  = [11, 26, 58];
$nightCloudy = [28, 34, 48];
$dayClear    = [224, 247, 250];
$dayCloudy   = [185, 195, 205];

$nightR = $nightClear[0] + ($nightCloudy[0] - $nightClear[0]) * $cloudFactor;
$nightG = $nightClear[1] + ($nightCloudy[1] - $nightClear[1]) * $cloudFactor;
$nightB = $nightClear[2] + ($nightCloudy[2] - $nightClear[2]) * $cloudFactor;

$dayR = $dayClear[0] + ($dayCloudy[0] - $dayClear[0]) * $cloudFactor;
$dayG = $dayClear[1] + ($dayCloudy[1] - $dayClear[1]) * $cloudFactor;
$dayB = $dayClear[2] + ($dayCloudy[2] - $dayClear[2]) * $cloudFactor;

$r = (int)round($nightR + ($dayR - $nightR) * $dayFactor);
$g = (int)round($nightG + ($dayG - $nightG) * $dayFactor);
$b = (int)round($nightB + ($dayB - $nightB) * $dayFactor);
$bodyBg = "rgb($r, $g, $b)";

$isDay = ($now >= $sunriseTimestamp && $now <= $sunsetTimestamp);
$iconClass = $isDay ? 'bi bi-brightness-high-fill' : 'bi bi-moon-stars-fill';
$containerClass = $isDay ? 'sun-icon' : 'sun-icon night';

$t = 1.5;
$sr = max($t, $sunrisePercent);
$ss = min(100 - $t, $sunsetPercent);
$gradientCss = "linear-gradient(90deg, #0d1b4a 0%, #0d1b4a " . ($sr - $t) . "%, #ffd54f " . ($sr + $t) . "%, #ffd54f " . ($ss - $t) . "%, #0d1b4a " . ($ss + $t) . "%, #0d1b4a 100%)";

$sunLeft = max(5, min(95, $currentPercent));
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slunce & počasí – aktuální poloha</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        html, body { min-height: 100%; }
        body {
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow-x: hidden;
        }
        body.bg-ready { transition: background-color 5s ease; }

        #weatherCanvas { position: fixed; inset: 0; z-index: 0; pointer-events: none; }
        #lightningFlash {
            position: fixed; inset: 0; z-index: 0; pointer-events: none;
            background: white; opacity: 0;
        }
        #lightningFlash.flash { animation: lightningFlash 0.7s ease-out; }
        @keyframes lightningFlash {
            0%   { opacity: 0; }
            5%   { opacity: 0.7; }
            15%  { opacity: 0.1; }
            25%  { opacity: 0.55; }
            100% { opacity: 0; }
        }

        #animToggle {
            position: fixed; bottom: 16px; right: 16px; z-index: 100;
            width: 40px; height: 40px; border-radius: 50%;
            border: 1px solid rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.15);
            color: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            font-size: 18px; transition: opacity 0.25s ease, background 0.25s ease, transform 0.25s ease;
            opacity: 0.75; padding: 0; line-height: 1;
        }
        #animToggle:hover { opacity: 1; background: rgba(255, 255, 255, 0.28); transform: scale(1.08); }
        #animToggle.off { opacity: 0.35; color: rgba(255, 255, 255, 0.5); }

        .container { position: relative; z-index: 1; }
        .sun-card {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.5);
            box-shadow: 0 12px 32px rgba(0, 105, 92, 0.25), 0 4px 12px rgba(0, 0, 0, 0.12);
        }
        .progress-container {
            position: relative; height: 30px; background: #e0e0e0; border-radius: 15px;
            margin: 1.75rem 0 1rem 0; box-shadow: inset 0 2px 5px rgba(0,0,0,0.1);
        }
        .progress-bar-gradient {
            height: 100%; width: 100%; border-radius: 15px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }
        .sun-icon {
            position: absolute; top: 50%; transform: translate(-50%, -50%);
            width: 50px; height: 50px; border-radius: 50%;
            border: 2px solid rgba(255, 255, 255, 0.6);
            background: radial-gradient(circle, #fff9c4, #ffb300);
            box-shadow: 0 0 20px #ffd54f, 0 0 40px #ffb300, 0 2px 8px rgba(0,0,0,0.3);
            transition: left 0.5s ease, background 1s ease, box-shadow 1s ease;
            z-index: 10; display: flex; align-items: center; justify-content: center;
            font-size: 26px; color: #fff;
        }
        .sun-icon.night {
            background: radial-gradient(circle, #ffffff, #90a4ae);
            box-shadow: 0 0 15px #cfd8dc, 0 0 30px #90a4ae, 0 2px 8px rgba(0,0,0,0.3);
        }
        .time-label { font-size: 0.9rem; color: #00695c; font-weight: 600; }
        .time-value { font-size: 1.2rem; font-weight: 700; color: #004d40; }
        .title { color: #b8860b; font-weight: 700; letter-spacing: 1px; }
        .title i { color: #b8860b; }
        .location-line {
            font-size: 1.05rem; color: #00695c; font-weight: 600; margin-bottom: 0;
            display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 0.5rem;
        }
        .location-line .sep { color: #b2dfdb; font-weight: 400; }
        .location-line #currentTime { font-family: 'Courier New', monospace; color: #004d40; }
        .location-line #timezoneInfo { font-size: 0.9rem; color: #00796b; font-weight: 500; }
        .weather-slot { text-align: center; }
        .weather-slot .slot-time {
            font-size: 0.75rem; color: #00796b; text-transform: uppercase;
            letter-spacing: 0.5px; margin-bottom: 2px;
        }
        .weather-slot .slot-temp { font-size: 1.25rem; font-weight: 700; color: #004d40; line-height: 1.1; }
        .weather-slot .slot-cloud { font-size: 0.75rem; color: #546e7a; }
        .weather-slot .slot-precip { font-size: 0.8rem; color: #0277bd; font-weight: 600; }
        .chart-container { position: relative; height: 280px; margin-top: 1rem; }
        .weather-error { font-size: 0.85rem; color: #00695c; text-align: center; padding: 0.75rem; }
        .weather-separator { border: 0; border-top: 1px solid rgba(0, 105, 92, 0.15); margin: 1.25rem 0; }
    </style>
</head>
<body style="background-color: <?= $bodyBg ?>;">
    <canvas id="weatherCanvas"></canvas>
    <div id="lightningFlash"></div>

    <div class="container d-flex justify-content-center align-items-center min-vh-100">
        <div class="card sun-card p-4" style="width: 100%; max-width: 750px;">
            <div class="text-center mb-3">
                <h1 class="title"><i class="bi bi-sun-fill me-2"></i>Slunce & počasí</h1>
                <p class="location-line">
                    <span id="locationName"><?php echo htmlspecialchars($city); ?></span>
                    <span class="sep">–</span>
                    <span id="currentTime"><?php echo date('H:i:s'); ?></span>
                    <span class="sep">–</span>
                    <span id="timezoneInfo"><?php echo htmlspecialchars($tz); ?></span>
                </p>
            </div>

            <div class="progress-container">
                <div class="progress-bar-gradient" id="progressBar" style="background: <?= $gradientCss ?>;"></div>
                <div class="<?= $containerClass ?>" id="sunIcon" style="left: <?= $sunLeft ?>%;">
                    <i class="<?= $iconClass ?>" id="sunIconInner"></i>
                </div>
            </div>

            <div class="d-flex justify-content-between mt-2">
                <div class="text-start">
                    <div class="time-label"><i class="bi bi-sunrise me-1"></i>Východ</div>
                    <div class="time-value" id="sunriseTime"><?php echo $sunriseTime; ?></div>
                </div>
                <div class="text-end">
                    <div class="time-label"><i class="bi bi-sunset me-1"></i>Západ</div>
                    <div class="time-value" id="sunsetTime"><?php echo $sunsetTime; ?></div>
                </div>
            </div>

            <hr class="weather-separator">

            <div id="weatherSection">
                <?php if ($weatherError): ?>
                    <div class="weather-error"><?php echo htmlspecialchars($weatherError); ?></div>
                <?php endif; ?>

                <div class="row g-2" id="weatherSlots">
                    <div class="col-3 weather-slot" data-slot="sunrise">
                        <div class="slot-time">Východ</div>
                        <div class="slot-temp" id="wTempSunrise">–</div>
                        <div class="slot-cloud" id="wCloudSunrise">–</div>
                        <div class="slot-precip" id="wPrecipSunrise">–</div>
                    </div>
                    <div class="col-3 weather-slot" data-slot="noon">
                        <div class="slot-time">Poledne</div>
                        <div class="slot-temp" id="wTempNoon">–</div>
                        <div class="slot-cloud" id="wCloudNoon">–</div>
                        <div class="slot-precip" id="wPrecipNoon">–</div>
                    </div>
                    <div class="col-3 weather-slot" data-slot="sunset">
                        <div class="slot-time">Západ</div>
                        <div class="slot-temp" id="wTempSunset">–</div>
                        <div class="slot-cloud" id="wCloudSunset">–</div>
                        <div class="slot-precip" id="wPrecipSunset">–</div>
                    </div>
                    <div class="col-3 weather-slot" data-slot="midnight">
                        <div class="slot-time">Půlnoc</div>
                        <div class="slot-temp" id="wTempMidnight">–</div>
                        <div class="slot-cloud" id="wCloudMidnight">–</div>
                        <div class="slot-precip" id="wPrecipMidnight">–</div>
                    </div>
                </div>

                <div class="chart-container">
                    <canvas id="weatherChart"></canvas>
                </div>
            </div>

            <div class="text-center mt-3">
                <button id="btnLocation" class="btn btn-outline-success">
                    <i class="bi bi-geo-alt-fill me-1"></i>Získat aktuální polohu
                </button>
            </div>

            <p class="text-center text-muted small mt-2 mb-0">
                Data o počasí: <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo.com</a> (CC BY 4.0)
            </p>
        </div>
    </div>

    <button id="animToggle" title="Přepnout animaci pozadí" type="button" aria-label="Přepnout animaci pozadí">
        <i class="bi bi-stars"></i>
    </button>

    <script>
        window.__WEATHER__ = <?php echo $weather ? json_encode($weather, JSON_UNESCAPED_UNICODE) : 'null'; ?>;
        window.__WEATHER_ERROR__ = <?php echo $weatherError ? json_encode($weatherError) : 'null'; ?>;
        window.__TEST_MAP__ = <?php echo json_encode($testMap, JSON_UNESCAPED_UNICODE); ?>;
        window.__TEST_OVERRIDE__ = <?php echo $testOverrideApplied ? json_encode(['key' => $testOverrideApplied, 'data' => $testOverrideData], JSON_UNESCAPED_UNICODE) : 'null'; ?>;
        window.__TEST_INPUT__ = <?php echo json_encode($testInput, JSON_UNESCAPED_UNICODE); ?>;
        window.__TEST_INVALID__ = <?php echo $testInvalid ? 'true' : 'false'; ?>;
    </script>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentData = {
            sunrise: '<?php echo $sunriseTime; ?>',
            sunset:  '<?php echo $sunsetTime; ?>',
            sunriseTimestamp: <?php echo $sunriseTimestamp; ?>,
            sunsetTimestamp:  <?php echo $sunsetTimestamp; ?>,
            dayStartTimestamp: <?php echo $dayStartTimestamp; ?>,
            sunrisePercent: <?php echo $sunrisePercent; ?>,
            sunsetPercent:  <?php echo $sunsetPercent; ?>,
            city: '<?php echo addslashes($city); ?>',
            tz: '<?php echo addslashes($tz); ?>'
        };

        const transitionWindow = 300;
        let weatherChart = null;
        let weatherEffects = null;

        const currentWeather = (window.__WEATHER__ && window.__WEATHER__.current) || {
            weather_code: 0,
            is_day: 1,
            cloud_cover: 0,
            precipitation: 0
        };

        // Pomocná funkce: je kód mokrý (déšť, mrholení, sníh, bouřka)?
        function isWetCode(code) {
            if (!code && code !== 0) return false;
            return (code >= 51 && code <= 67) ||
                   (code >= 71 && code <= 77) ||
                   (code >= 80 && code <= 86) ||
                   (code >= 95 && code <= 99);
        }

        // === DEBUG LOGY ===
        const urlPocasi = new URLSearchParams(location.search).get('pocasi');
        console.log('[weather] URL ?pocasi =', JSON.stringify(urlPocasi),
            '| validní?', window.__TEST_OVERRIDE__ ? 'ANO' : (window.__TEST_INVALID__ ? 'NE – neznámý klíč' : 'NE – není zadáno'));
        console.log('[weather] Test map (?pocasi=):', window.__TEST_MAP__);
        if (window.__TEST_OVERRIDE__) {
            console.log('[weather] Test override applied:', window.__TEST_OVERRIDE__);
        } else {
            console.log('[weather] Žádný test override (použita reálná data z API).');
        }
        console.log('[weather] Current weather (po override):', currentWeather);

        // === STAV ANIMACE ===
        const urlAnimParam = new URLSearchParams(location.search).get('anim');
        const savedAnim = localStorage.getItem('weatherAnim');
        const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        let animEnabled;
        if (urlAnimParam === '1') animEnabled = true;
        else if (urlAnimParam === '0') animEnabled = false;
        else if (savedAnim !== null) animEnabled = savedAnim === '1';
        else animEnabled = true;

        console.info('[weather] Animace pozadí:', animEnabled ? 'ZAPNUTÁ' : 'VYPNUTÁ',
            '| prefers-reduced-motion:', prefersReduced,
            '| URL ?anim:', urlAnimParam,
            '| localStorage:', savedAnim);

        // === ANIMOVANÉ POZADÍ PODLE POČASÍ ===
        class WeatherEffects {
            constructor(canvas, type, isDay) {
                this.canvas = canvas;
                this.ctx = canvas.getContext('2d');
                this.type = type;
                this.isDay = isDay;
                this.particles = [];
                this.running = false;
                this.lastTime = 0;
                this.flashTimeout = null;
                this.width = 0;
                this.height = 0;
                this.animating = animEnabled;

                this.resize();
                window.addEventListener('resize', () => {
                    this.resize();
                    if (!this.animating) this.drawStatic();
                });
                document.addEventListener('visibilitychange', () => {
                    if (!this.animating) return;
                    if (document.hidden) this.stop();
                    else this.start();
                });

                if (!this.animating) {
                    this.drawStatic();
                } else {
                    this.start();
                    if (this.type === 'thunderstorm') this.scheduleFlash();
                }
            }

            resize() {
                const dpr = Math.min(window.devicePixelRatio || 1, 2);
                const w = window.innerWidth;
                const h = window.innerHeight;
                this.width = w;
                this.height = h;
                this.canvas.width = Math.round(w * dpr);
                this.canvas.height = Math.round(h * dpr);
                this.canvas.style.width = w + 'px';
                this.canvas.style.height = h + 'px';
                this.ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                this.initParticles();
            }

            initParticles() {
                this.particles = [];
                const w = this.width, h = this.height;
                const isMobile = w < 768;

                switch (this.type) {
                    case 'drizzle': {
                        const count = isMobile ? 20 : 40;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h,
                                len: 5 + Math.random() * 6,
                                speed: 5 + Math.random() * 4,
                                opacity: 0.22 + Math.random() * 0.25,
                                wind: (Math.random() - 0.5) * 1.2
                            });
                        }
                        break;
                    }
                    case 'rain-light': {
                        const count = isMobile ? 40 : 80;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h,
                                len: 9 + Math.random() * 10,
                                speed: 7 + Math.random() * 6,
                                opacity: 0.3 + Math.random() * 0.35,
                                wind: (Math.random() - 0.5) * 1.5
                            });
                        }
                        break;
                    }
                    case 'rain': {
                        const count = isMobile ? 75 : 150;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h,
                                len: 13 + Math.random() * 15,
                                speed: 10 + Math.random() * 7,
                                opacity: 0.4 + Math.random() * 0.4,
                                wind: (Math.random() - 0.5) * 1.8
                            });
                        }
                        break;
                    }
                    case 'rain-heavy': {
                        const count = isMobile ? 130 : 260;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h,
                                len: 16 + Math.random() * 18,
                                speed: 13 + Math.random() * 9,
                                opacity: 0.5 + Math.random() * 0.4,
                                wind: (Math.random() - 0.5) * 2.2
                            });
                        }
                        break;
                    }
                    case 'thunderstorm': {
                        const count = isMobile ? 130 : 270;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h,
                                len: 16 + Math.random() * 20,
                                speed: 13 + Math.random() * 10,
                                opacity: 0.5 + Math.random() * 0.45,
                                wind: (Math.random() - 0.5) * 2.5
                            });
                        }
                        break;
                    }
                    case 'snow': {
                        const count = isMobile ? 45 : 100;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h,
                                r: 1.5 + Math.random() * 3.5,
                                speed: 0.5 + Math.random() * 1.2,
                                swayAmp: 0.5 + Math.random() * 1.5,
                                swayPhase: Math.random() * Math.PI * 2,
                                swaySpeed: 0.01 + Math.random() * 0.02,
                                opacity: 0.55 + Math.random() * 0.4
                            });
                        }
                        break;
                    }
                    case 'clear-night': {
                        const count = isMobile ? 70 : 140;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h * 0.95,
                                r: 0.5 + Math.random() * 1.3,
                                twinkleSpeed: 0.02 + Math.random() * 0.04,
                                twinklePhase: Math.random() * Math.PI * 2,
                                baseOpacity: 0.5 + Math.random() * 0.5
                            });
                        }
                        break;
                    }
                    case 'cloudy': {
                        const count = isMobile ? 6 : 12;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h * 0.65 + h * 0.08,
                                r: 80 + Math.random() * 100,
                                speed: 0.25 + Math.random() * 0.4,
                                opacity: 0.4 + Math.random() * 0.25,
                                puffOffsets: [
                                    { dx: -0.55, dy: 0.08, rx: 0.45, ry: 0.38 },
                                    { dx:  0.55, dy: 0.12, rx: 0.50, ry: 0.40 },
                                    { dx:  0.10, dy: -0.35, rx: 0.55, ry: 0.42 }
                                ]
                            });
                        }
                        break;
                    }
                    case 'fog': {
                        const count = isMobile ? 5 : 8;
                        for (let i = 0; i < count; i++) {
                            this.particles.push({
                                x: Math.random() * w,
                                y: Math.random() * h,
                                r: 180 + Math.random() * 120,
                                speed: 0.1 + Math.random() * 0.2,
                                opacity: 0.2 + Math.random() * 0.15
                            });
                        }
                        break;
                    }
                }
            }

            drawStatic() {
                if (!this.ctx) return;
                this.ctx.clearRect(0, 0, this.width, this.height);
                switch (this.type) {
                    case 'drizzle':
                    case 'rain-light':
                    case 'rain':
                    case 'rain-heavy':
                    case 'thunderstorm':
                        this.ctx.lineCap = 'round';
                        this.ctx.lineWidth = this.type === 'drizzle' ? 1 : 1.4;
                        for (const p of this.particles) {
                            this.ctx.strokeStyle = `rgba(180, 205, 235, ${p.opacity})`;
                            this.ctx.beginPath();
                            this.ctx.moveTo(p.x, p.y);
                            this.ctx.lineTo(p.x + p.wind, p.y + p.len);
                            this.ctx.stroke();
                        }
                        break;
                    case 'snow':
                        for (const p of this.particles) {
                            this.ctx.fillStyle = this.isDay
                                ? `rgba(200, 210, 220, ${p.opacity})`
                                : `rgba(255, 255, 255, ${p.opacity})`;
                            this.ctx.beginPath();
                            this.ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                            this.ctx.fill();
                        }
                        break;
                    case 'clear-night':
                        for (const p of this.particles) {
                            this.ctx.fillStyle = `rgba(255, 255, 255, ${p.baseOpacity * 0.85})`;
                            this.ctx.beginPath();
                            this.ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                            this.ctx.fill();
                        }
                        break;
                    case 'cloudy': this.drawClouds(0); break;
                    case 'fog': this.drawBlobs(0, '230, 235, 240'); break;
                }
            }

            start() {
                if (this.running) return;
                this.running = true;
                this.lastTime = performance.now();
                this.animate();
            }

            stop() {
                this.running = false;
                if (this.flashTimeout) { clearTimeout(this.flashTimeout); this.flashTimeout = null; }
            }

            scheduleFlash() {
                if (!this.running) return;
                const delay = 4000 + Math.random() * 12000;
                this.flashTimeout = setTimeout(() => {
                    this.triggerFlash();
                    this.scheduleFlash();
                }, delay);
            }

            triggerFlash() {
                const el = document.getElementById('lightningFlash');
                if (!el) return;
                el.classList.remove('flash');
                void el.offsetWidth;
                el.classList.add('flash');
            }

            animate() {
                if (!this.running) return;
                const now = performance.now();
                const dt = Math.min(now - this.lastTime, 50);
                this.lastTime = now;
                const speedFactor = dt / 16.67;
                this.ctx.clearRect(0, 0, this.width, this.height);
                switch (this.type) {
                    case 'drizzle':
                    case 'rain-light':
                    case 'rain':
                    case 'rain-heavy':
                    case 'thunderstorm':
                        this.drawRain(speedFactor); break;
                    case 'snow': this.drawSnow(speedFactor); break;
                    case 'clear-night': this.drawStars(speedFactor); break;
                    case 'cloudy': this.drawClouds(speedFactor); break;
                    case 'fog': this.drawBlobs(speedFactor, '230, 235, 240'); break;
                }
                requestAnimationFrame(() => this.animate());
            }

            drawRain(speedFactor) {
                const w = this.width, h = this.height;
                this.ctx.lineCap = 'round';
                this.ctx.lineWidth = this.type === 'drizzle' ? 1 : 1.4;
                for (const p of this.particles) {
                    this.ctx.strokeStyle = `rgba(180, 205, 235, ${p.opacity})`;
                    this.ctx.beginPath();
                    this.ctx.moveTo(p.x, p.y);
                    this.ctx.lineTo(p.x + p.wind, p.y + p.len);
                    this.ctx.stroke();

                    p.y += p.speed * speedFactor;
                    p.x += p.wind * speedFactor * 0.5;
                    if (p.y > h) { p.y = -p.len; p.x = Math.random() * w; }
                    if (p.x < -20) p.x = w + 20;
                    if (p.x > w + 20) p.x = -20;
                }
            }

            drawSnow(speedFactor) {
                const w = this.width, h = this.height;
                for (const p of this.particles) {
                    p.swayPhase += p.swaySpeed * speedFactor;
                    const x = p.x + Math.sin(p.swayPhase) * p.swayAmp * 8;
                    this.ctx.fillStyle = this.isDay
                        ? `rgba(200, 210, 220, ${p.opacity})`
                        : `rgba(255, 255, 255, ${p.opacity})`;
                    this.ctx.beginPath();
                    this.ctx.arc(x, p.y, p.r, 0, Math.PI * 2);
                    this.ctx.fill();
                    p.y += p.speed * speedFactor;
                    if (p.y > h + 5) { p.y = -5; p.x = Math.random() * w; }
                }
            }

            drawStars(speedFactor) {
                for (const p of this.particles) {
                    p.twinklePhase += p.twinkleSpeed * speedFactor;
                    const opacity = p.baseOpacity * (0.6 + 0.4 * Math.sin(p.twinklePhase));
                    this.ctx.fillStyle = `rgba(255, 255, 255, ${opacity})`;
                    this.ctx.beginPath();
                    this.ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                    this.ctx.fill();
                }
            }

            drawClouds(speedFactor) {
                const w = this.width, h = this.height;
                const color = this.isDay ? '90, 105, 130' : '165, 180, 210';
                for (const p of this.particles) {
                    this.ctx.save();
                    this.ctx.shadowColor = `rgba(${color}, ${p.opacity})`;
                    this.ctx.shadowBlur = 35;
                    this.ctx.fillStyle = `rgba(${color}, ${p.opacity})`;
                    this.ctx.beginPath();
                    this.ctx.ellipse(p.x, p.y, p.r, p.r * 0.52, 0, 0, Math.PI * 2);
                    this.ctx.fill();
                    for (const off of p.puffOffsets) {
                        this.ctx.beginPath();
                        this.ctx.ellipse(
                            p.x + p.r * off.dx,
                            p.y + p.r * off.dy,
                            p.r * off.rx,
                            p.r * off.ry,
                            0, 0, Math.PI * 2
                        );
                        this.ctx.fill();
                    }
                    this.ctx.restore();
                    if (speedFactor > 0) {
                        p.x += p.speed * speedFactor;
                        if (p.x - p.r * 1.8 > w) {
                            p.x = -p.r * 1.8;
                            p.y = Math.random() * h * 0.65 + h * 0.08;
                        }
                    }
                }
            }

            drawBlobs(speedFactor, rgb) {
                const w = this.width, h = this.height;
                for (const p of this.particles) {
                    const gradient = this.ctx.createRadialGradient(p.x, p.y, 0, p.x, p.y, p.r);
                    gradient.addColorStop(0, `rgba(${rgb}, ${p.opacity})`);
                    gradient.addColorStop(1, `rgba(${rgb}, 0)`);
                    this.ctx.fillStyle = gradient;
                    this.ctx.beginPath();
                    this.ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                    this.ctx.fill();
                    if (speedFactor > 0) {
                        p.x += p.speed * speedFactor;
                        if (p.x - p.r > w) { p.x = -p.r; p.y = Math.random() * h * 0.7; }
                    }
                }
            }
        }

        function weatherCodeToEffect(weatherCode, isDay) {
            if (weatherCode >= 95) return 'thunderstorm';
            if ((weatherCode >= 71 && weatherCode <= 77) || weatherCode === 85 || weatherCode === 86) return 'snow';
            if (weatherCode >= 51 && weatherCode <= 57) return 'drizzle';
            if (weatherCode === 61) return 'rain-light';
            if (weatherCode === 63 || weatherCode === 80 || weatherCode === 81) return 'rain';
            if ((weatherCode >= 65 && weatherCode <= 67) || weatherCode === 82) return 'rain-heavy';
            if (weatherCode === 45 || weatherCode === 48) return 'fog';
            if (weatherCode >= 2) return 'cloudy';
            if (!isDay) return 'clear-night';
            return 'clear-day';
        }

        function initWeatherEffects(weatherCode, isDay) {
            const effect = weatherCodeToEffect(weatherCode, isDay);

            console.log('[weather] Efekt pozadí:', effect, '| weather_code:', weatherCode, '| is_day:', isDay);

            const canvas = document.getElementById('weatherCanvas');
            if (!canvas) return;

            if (weatherEffects) { weatherEffects.stop(); weatherEffects = null; }

            if (effect === 'clear-day') {
                const ctx = canvas.getContext('2d');
                ctx.setTransform(1, 0, 0, 1, 0, 0);
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                return;
            }

            weatherEffects = new WeatherEffects(canvas, effect, isDay);
        }

        function computeDayFactor(now, data) {
            const sunrise = data.sunriseTimestamp, sunset = data.sunsetTimestamp;
            if (now < sunrise - transitionWindow) return 0;
            if (now > sunset + transitionWindow)  return 0;
            if (now >= sunrise - transitionWindow && now <= sunrise + transitionWindow) {
                return (now - (sunrise - transitionWindow)) / (2 * transitionWindow);
            }
            if (now > sunrise + transitionWindow && now < sunset - transitionWindow) return 1;
            if (now >= sunset - transitionWindow && now <= sunset + transitionWindow) {
                return 1 - ((now - (sunset - transitionWindow)) / (2 * transitionWindow));
            }
            return 0;
        }

        function computeBodyBg(now, data) {
            const df = computeDayFactor(now, data);
            let cf = 0;
            if (window.__WEATHER__ && window.__WEATHER__.current &&
                typeof window.__WEATHER__.current.cloud_cover === 'number') {
                cf = window.__WEATHER__.current.cloud_cover / 100;
            }
            const nightClear  = [11, 26, 58];
            const nightCloudy = [28, 34, 48];
            const dayClear    = [224, 247, 250];
            const dayCloudy   = [185, 195, 205];
            const nightR = nightClear[0] + (nightCloudy[0] - nightClear[0]) * cf;
            const nightG = nightClear[1] + (nightCloudy[1] - nightClear[1]) * cf;
            const nightB = nightClear[2] + (nightCloudy[2] - nightClear[2]) * cf;
            const dayR = dayClear[0] + (dayCloudy[0] - dayClear[0]) * cf;
            const dayG = dayClear[1] + (dayCloudy[1] - dayClear[1]) * cf;
            const dayB = dayClear[2] + (dayCloudy[2] - dayClear[2]) * cf;
            const r = Math.round(nightR + (dayR - nightR) * df);
            const g = Math.round(nightG + (dayG - nightG) * df);
            const b = Math.round(nightB + (dayB - nightB) * df);
            return `rgb(${r}, ${g}, ${b})`;
        }

        function updateGradient(sunrisePercent, sunsetPercent) {
            const t = 1.5;
            const sr = Math.max(t, sunrisePercent);
            const ss = Math.min(100 - t, sunsetPercent);
            const gradient = `linear-gradient(90deg, #0d1b4a 0%, #0d1b4a ${sr - t}%, #ffd54f ${sr + t}%, #ffd54f ${ss - t}%, #0d1b4a ${ss + t}%, #0d1b4a 100%)`;
            $('#progressBar').css('background', gradient);
        }

        function tick() {
            const now = Math.floor(Date.now() / 1000);
            if (now >= currentData.dayStartTimestamp + 86400) { location.reload(); return; }
            const percent = Math.max(0, Math.min(100, ((now - currentData.dayStartTimestamp) / 86400) * 100));
            const sunLeft = Math.max(5, Math.min(95, percent));
            $('#sunIcon').css('left', sunLeft + '%');

            const isDay = now >= currentData.sunriseTimestamp && now <= currentData.sunsetTimestamp;
            $('#sunIconInner').attr('class', isDay ? 'bi bi-brightness-high-fill' : 'bi bi-moon-stars-fill');
            $('#sunIcon').toggleClass('night', !isDay);

            $('body').css('background-color', computeBodyBg(now, currentData));

            const nowDate = new Date();
            try { $('#currentTime').text(nowDate.toLocaleTimeString('cs-CZ', { timeZone: currentData.tz })); }
            catch (e) { $('#currentTime').text(nowDate.toLocaleTimeString('cs-CZ')); }
        }

        const pastOverlayPlugin = {
            id: 'pastOverlay',
            afterDatasetsDraw(chart) {
                const x = chart.$currentTimeX;
                if (x === undefined || x === null) return;
                const { ctx, chartArea } = chart;
                const clampedX = Math.max(chartArea.left, Math.min(chartArea.right, x));

                ctx.save();
                ctx.fillStyle = 'rgba(255, 255, 255, 0.28)';
                ctx.fillRect(chartArea.left, chartArea.top, clampedX - chartArea.left, chartArea.bottom - chartArea.top);
                ctx.restore();

                ctx.save();
                ctx.strokeStyle = 'rgba(255, 87, 34, 0.95)';
                ctx.lineWidth = 2;
                ctx.setLineDash([5, 3]);
                ctx.beginPath();
                ctx.moveTo(clampedX, chartArea.top);
                ctx.lineTo(clampedX, chartArea.bottom);
                ctx.stroke();
                ctx.restore();

                ctx.save();
                ctx.fillStyle = 'rgba(255, 87, 34, 0.95)';
                ctx.font = 'bold 10px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText('teď', clampedX, chartArea.top + 12);
                ctx.restore();
            }
        };

        function renderWeather() {
            const weather = window.__WEATHER__;
            if (!weather || !weather.hourly) {
                if (window.__WEATHER_ERROR__) console.warn('Počasí:', window.__WEATHER_ERROR__);
                return;
            }

            const hourly = weather.hourly;
            const times  = hourly.time;
            const temps  = hourly.temperature_2m || [];
            const precs  = hourly.precipitation || [];
            const clouds = hourly.cloud_cover || [];
            const press  = hourly.pressure_msl || [];
            const codes  = hourly.weather_code || [];

            const dayStart = currentData.dayStartTimestamp;
            const dayEnd = dayStart + 86400;

            const fTimes = [], fTemps = [], fPrecs = [], fClouds = [], fPress = [], fCodes = [], fTimestamps = [];
            for (let i = 0; i < times.length; i++) {
                const ts = new Date(times[i]).getTime() / 1000;
                if (ts >= dayStart && ts < dayEnd) {
                    fTimes.push(times[i]);
                    fTemps.push(temps[i]);
                    fPrecs.push(precs[i]);
                    fClouds.push(clouds[i]);
                    fPress.push(press[i]);
                    fCodes.push(codes[i] !== undefined ? codes[i] : null);
                    fTimestamps.push(ts);
                }
            }

            function findNearestIndex(timestamp) {
                let best = -1, bestDiff = Infinity;
                for (let i = 0; i < fTimestamps.length; i++) {
                    const diff = Math.abs(fTimestamps[i] - timestamp);
                    if (diff < bestDiff) { bestDiff = diff; best = i; }
                }
                return best;
            }

            // Synchronizace aktuálního počasí do aktuální hodiny v grafu
            const nowIdx = findNearestIndex(Math.floor(Date.now() / 1000));
            if (nowIdx >= 0) {
                const curPrecip = Number(currentWeather.precipitation) || 0;
                const curCode = Number(currentWeather.weather_code) || 0;

                if (curPrecip > (fPrecs[nowIdx] || 0)) {
                    fPrecs[nowIdx] = curPrecip;
                }
                if (isWetCode(curCode) && (fCodes[nowIdx] === null || fCodes[nowIdx] === 0)) {
                    fCodes[nowIdx] = curCode;
                }
                console.log('[weather] Synchronizace aktuální hodiny (idx ' + nowIdx + '):',
                    'curCode =', curCode, '| curPrecip =', curPrecip,
                    '-> fCodes[nowIdx] =', fCodes[nowIdx], '| fPrecs[nowIdx] =', fPrecs[nowIdx]);
            }

            // Stopové srážky: pokud kód říká déšť/sníh, ale úhrn je 0, nastavíme 0.1 mm (stopa)
            for (let i = 0; i < fPrecs.length; i++) {
                const p = fPrecs[i];
                const c = fCodes[i];
                if ((p === 0 || p === null || p === undefined) && isWetCode(c)) {
                    fPrecs[i] = 0.1; // < 0.1 mm (stopové srážky)
                }
            }

            console.log('[weather] Graf – oblačnost (prvních 8):', fClouds.slice(0, 8));
            console.log('[weather] Graf – srážky (prvních 8):', fPrecs.slice(0, 8));
            console.log('[weather] Graf – weather_code (prvních 8):', fCodes.slice(0, 8));

            const sunriseIdx  = findNearestIndex(currentData.sunriseTimestamp);
            const noonIdx     = findNearestIndex(dayStart + 12 * 3600);
            const sunsetIdx   = findNearestIndex(currentData.sunsetTimestamp);
            const midnightIdx = fTimestamps.length ? fTimestamps.length - 1 : -1;

            function formatPrecip(p, code) {
                if (p === null || p === undefined) return '–';
                if (p > 0 && p <= 0.1 && isWetCode(code)) return '<i class="bi bi-droplet-fill"></i> &lt; 0.1 mm';
                if (p > 0) return `<i class="bi bi-droplet-fill"></i> ${p.toFixed(1)} mm`;
                if (isWetCode(code)) return `<i class="bi bi-droplet-fill"></i> &lt; 0.1 mm`;
                return `<i class="bi bi-droplet"></i> 0 mm`;
            }

            function setSlot(prefix, idx) {
                if (idx < 0 || idx >= fTemps.length) return;
                $(`#wTemp${prefix}`).text(fTemps[idx].toFixed(1) + ' °C');
                const c = fClouds[idx];
                if (c !== undefined && c !== null) {
                    $(`#wCloud${prefix}`).html(`<i class="bi bi-cloud"></i> ${Math.round(c)} %`);
                }
                const p = fPrecs[idx];
                const code = fCodes[idx];
                $(`#wPrecip${prefix}`).html(formatPrecip(p, code));
            }
            setSlot('Sunrise',  sunriseIdx);
            setSlot('Noon',     noonIdx);
            setSlot('Sunset',   sunsetIdx);
            setSlot('Midnight', midnightIdx);

            console.log('[weather] Sloty – v poledne cloud:', fClouds[noonIdx], '% | precip:', fPrecs[noonIdx], 'mm | code:', fCodes[noonIdx]);

            const ctx = document.getElementById('weatherChart');
            if (!ctx) return;
            if (weatherChart) weatherChart.destroy();

            const labels = fTimes.map(t => {
                const d = new Date(t);
                return d.toLocaleTimeString('cs-CZ', { hour: '2-digit', minute: '2-digit', timeZone: currentData.tz });
            });

            const maxPrecip = Math.max(...fPrecs.filter(v => v !== null && v !== undefined), 0.5);

            weatherChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Oblačnost (%)',
                            data: fClouds,
                            type: 'line',
                            borderColor: 'rgba(150, 150, 150, 0.4)',
                            backgroundColor: 'rgba(150, 150, 150, 0.25)',
                            yAxisID: 'yCloud',
                            fill: true,
                            tension: 0.3,
                            pointRadius: 0,
                            borderWidth: 1,
                            order: 0
                        },
                        {
                            label: 'Srážky (mm)',
                            data: fPrecs,
                            type: 'bar',
                            backgroundColor: 'rgba(33, 150, 243, 0.55)',
                            borderColor: 'rgba(33, 150, 243, 0.9)',
                            borderWidth: 1,
                            borderRadius: 2,
                            yAxisID: 'yPrecip',
                            order: 1
                        },
                        {
                            label: 'Teplota (°C)',
                            data: fTemps,
                            type: 'line',
                            borderColor: '#ff9800',
                            backgroundColor: 'rgba(255, 152, 0, 0.1)',
                            yAxisID: 'y',
                            tension: 0.3,
                            pointRadius: 0,
                            borderWidth: 2.5,
                            fill: false,
                            order: 2
                        },
                        {
                            label: 'Tlak (hPa)',
                            data: fPress,
                            type: 'line',
                            borderColor: '#00796b',
                            backgroundColor: 'rgba(0, 121, 107, 0.05)',
                            yAxisID: 'y1',
                            tension: 0.3,
                            pointRadius: 0,
                            borderWidth: 2,
                            borderDash: [5, 3],
                            fill: false,
                            order: 3
                        }
                    ]
                },
                plugins: [pastOverlayPlugin],
                options: {
                    // === VYPNUTÉ ANIMACE GRAFU ===
                    animation: false,
                    animations: false,
                    transitions: {
                        active: { animation: { duration: 0 } },
                        resize: { animation: { duration: 0 } }
                    },
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'bottom',
                            labels: {
                                boxWidth: 12,
                                font: { size: 11 },
                                usePointStyle: true,
                                pointStyle: 'circle',
                                padding: 14
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    const label = context.dataset.label || '';
                                    const val = context.parsed.y;
                                    if (val === null || val === undefined) return label + ': –';
                                    if (label.includes('°C')) return label + ': ' + val.toFixed(1);
                                    if (label.includes('hPa')) return label + ': ' + val.toFixed(0);
                                    if (label.includes('mm')) {
                                        const idx = context.dataIndex;
                                        const code = fCodes[idx];
                                        if (val > 0 && val <= 0.1 && isWetCode(code)) return label + ': < 0.1';
                                        if (val === 0 && isWetCode(code)) return label + ': < 0.1';
                                        return label + ': ' + val.toFixed(1);
                                    }
                                    if (label.includes('%')) return label + ': ' + Math.round(val);
                                    return label + ': ' + val;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            ticks: { maxTicksLimit: 8, font: { size: 10 } },
                            grid: { display: false }
                        },
                        y: {
                            position: 'left',
                            title: { display: true, text: '°C', font: { size: 11 } },
                            ticks: { font: { size: 10 } },
                            grid: { color: 'rgba(0,0,0,0.05)' }
                        },
                        y1: {
                            position: 'right',
                            title: { display: true, text: 'hPa', font: { size: 11 } },
                            grid: { drawOnChartArea: false },
                            ticks: { font: { size: 10 } }
                        },
                        yCloud: { display: false, position: 'right', min: 0, max: 100 },
                        yPrecip: { display: false, position: 'right', min: 0, max: maxPrecip * 1.6, grace: '5%' }
                    }
                }
            });

            weatherChart.$filteredTimestamps = fTimestamps;
            weatherChart.$filteredCodes = fCodes;
            weatherChart.$currentTimeX = computeCurrentTimeX(weatherChart);
            weatherChart.update('none');
        }

        function computeCurrentTimeX(chart) {
            const timestamps = chart.$filteredTimestamps;
            if (!timestamps || !timestamps.length) return null;
            const meta = chart.getDatasetMeta(0);
            const data = meta.data;
            if (!data.length) return null;
            const currentTs = Math.floor(Date.now() / 1000);
            if (currentTs < timestamps[0]) return data[0].x;
            if (currentTs >= timestamps[timestamps.length - 1]) return data[data.length - 1].x;
            for (let i = 0; i < timestamps.length - 1; i++) {
                if (timestamps[i] <= currentTs && currentTs <= timestamps[i + 1]) {
                    const t1 = timestamps[i], t2 = timestamps[i + 1];
                    const ratio = (currentTs - t1) / (t2 - t1);
                    return data[i].x + (data[i + 1].x - data[i].x) * ratio;
                }
            }
            return null;
        }

        $(function() {
            requestAnimationFrame(() => {
                requestAnimationFrame(() => document.body.classList.add('bg-ready'));
            });

            tick();
            setInterval(tick, 1000);
            renderWeather();

            const weatherCode = currentWeather.weather_code || 0;
            const isDayNow = currentWeather.is_day === 1 || currentWeather.is_day === true;
            initWeatherEffects(weatherCode, isDayNow);

            $('#animToggle').toggleClass('off', !animEnabled);
            $('#animToggle').on('click', function() {
                animEnabled = !animEnabled;
                localStorage.setItem('weatherAnim', animEnabled ? '1' : '0');
                $(this).toggleClass('off', !animEnabled);
                console.info('[weather] Animace pozadí:', animEnabled ? 'ZAPNUTÁ' : 'VYPNUTÁ');
                initWeatherEffects(currentWeather.weather_code || 0, currentWeather.is_day === 1);
            });

            setInterval(() => {
                if (weatherChart && weatherChart.$filteredTimestamps) {
                    weatherChart.$currentTimeX = computeCurrentTimeX(weatherChart);
                    weatherChart.update('none');
                }
            }, 60000);

            $('#btnLocation').on('click', function() {
                const btn = $(this);
                if (!navigator.geolocation) return;
                btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Zjišťuji polohu...');

                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        const tz  = Intl.DateTimeFormat().resolvedOptions().timeZone;
                        $.getJSON(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${lat}&longitude=${lng}&localityLanguage=cs`)
                            .done((geo) => {
                                const city = geo.city || geo.locality || geo.principalSubdivision || 'Neznámé místo';
                                fetchSunTimes(lat, lng, tz, city, btn);
                            })
                            .fail(() => fetchSunTimes(lat, lng, tz, 'Neznámé místo', btn));
                    },
                    (error) => {
                        console.warn('Geolokace selhala:', error.message);
                        btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Získat aktuální polohu');
                    }
                );
            });
        });

        function fetchSunTimes(lat, lng, tz, city, btn) {
            $.getJSON('?', { ajax: 1, lat: lat, lng: lng, tz: tz, city: city })
                .done((data) => {
                    currentData = data;
                    $('#sunriseTime').text(data.sunrise);
                    $('#sunsetTime').text(data.sunset);
                    $('#locationName').text(data.city);
                    $('#timezoneInfo').text(data.tz);
                    updateGradient(data.sunrisePercent, data.sunsetPercent);
                    tick();
                    btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Získat aktuální polohu');
                    location.reload();
                })
                .fail(() => btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Získat aktuální polohu'));
        }
    </script>
</body>
</html>