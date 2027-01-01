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

$night = [11, 26, 58];
$day = [224, 247, 250];
$r = (int)round($night[0] + ($day[0] - $night[0]) * $dayFactor);
$g = (int)round($night[1] + ($day[1] - $night[1]) * $dayFactor);
$b = (int)round($night[2] + ($day[2] - $night[2]) * $dayFactor);
$bodyBg = "rgb($r, $g, $b)";

$isDay = ($now >= $sunriseTimestamp && $now <= $sunsetTimestamp);
$iconClass = $isDay ? 'bi bi-brightness-high-fill' : 'bi bi-moon-stars-fill';
$containerClass = $isDay ? 'sun-icon' : 'sun-icon night';

$t = 1.5;
$sr = max($t, $sunrisePercent);
$ss = min(100 - $t, $sunsetPercent);
$gradientCss = "linear-gradient(90deg, #0d1b4a 0%, #0d1b4a " . ($sr - $t) . "%, #ffd54f " . ($sr + $t) . "%, #ffd54f " . ($ss - $t) . "%, #0d1b4a " . ($ss + $t) . "%, #0d1b4a 100%)";

$sunLeft = max(5, min(95, $currentPercent));

// === PŘEDPOVĚĎ POČASÍ (Open-Meteo) - jen aktuální den ===
$weather = null;
$weatherError = null;
$apiUrl = "https://api.open-meteo.com/v1/forecast?" . http_build_query([
    'latitude'  => $lat,
    'longitude' => $lng,
    'hourly'    => 'temperature_2m,precipitation,cloud_cover,pressure_msl',
    'timezone'  => $tz,
    'forecast_days' => 2 // necháme 2 pro jistotu, filtrujeme v JS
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
        body {
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            transition: background-color 5s ease;
        }
        .sun-card {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 150, 136, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.5);
        }
        .progress-container {
            position: relative;
            height: 30px;
            background: #e0e0e0;
            border-radius: 15px;
            overflow: hidden;
            margin: 1.5rem 0 1rem 0;
            box-shadow: inset 0 2px 5px rgba(0,0,0,0.1);
        }
        .progress-bar-gradient {
            height: 100%;
            width: 100%;
            border-radius: 15px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }
        .sun-icon {
            position: absolute;
            top: 50%;
            transform: translate(-50%, -50%);
            width: 40px;
            height: 40px;
            background: radial-gradient(circle, #fff9c4, #ffb300);
            border-radius: 50%;
            box-shadow: 0 0 20px #ffd54f, 0 0 40px #ffb300, 0 2px 8px rgba(0,0,0,0.3);
            border: 2px solid rgba(255, 255, 255, 0.6);
            transition: left 0.5s ease, background 1s ease, box-shadow 1s ease;
            z-index: 10;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            color: #fff;
        }
        .sun-icon.night {
            background: radial-gradient(circle, #ffffff, #90a4ae);
            box-shadow: 0 0 15px #cfd8dc, 0 0 30px #90a4ae, 0 2px 8px rgba(0,0,0,0.3);
        }
        .time-label { font-size: 0.9rem; color: #00695c; font-weight: 600; }
        .time-value { font-size: 1.2rem; font-weight: 700; color: #004d40; }

        /* Nadpis - tmavší žlutá */
        .title {
            color: #b8860b;
            font-weight: 700;
            letter-spacing: 1px;
        }
        .title i { color: #b8860b; }

        /* Podnadpis na jednom řádku */
        .location-line {
            font-size: 1.05rem;
            color: #00695c;
            font-weight: 600;
            margin-bottom: 0;
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
        }
        .location-line .sep { color: #b2dfdb; font-weight: 400; }
        .location-line #currentTime { font-family: 'Courier New', monospace; color: #004d40; }
        .location-line #timezoneInfo { font-size: 0.9rem; color: #00796b; font-weight: 500; }

        /* Nadpis předpovědi */
        .weather-title {
            color: #00695c;
            font-weight: 600;
            font-size: 1rem;
            text-align: center;
            margin-bottom: 0.75rem;
        }

        .weather-slot { text-align: center; }
        .weather-slot .slot-time {
            font-size: 0.75rem;
            color: #00796b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .weather-slot .slot-temp {
            font-size: 1.25rem;
            font-weight: 700;
            color: #004d40;
            line-height: 1.1;
        }
        .weather-slot .slot-cloud {
            font-size: 0.75rem;
            color: #546e7a;
        }
        .weather-slot .slot-precip {
            font-size: 0.8rem;
            color: #0277bd;
            font-weight: 600;
        }
        .chart-container {
            position: relative;
            height: 260px;
            margin-top: 1rem;
        }
        .chart-help {
            font-size: 0.78rem;
            color: #6c757d;
            text-align: center;
            margin-top: 0.75rem;
            line-height: 1.5;
        }
        .chart-help i { color: #00796b; }
        .weather-error {
            font-size: 0.85rem;
            color: #00695c;
            text-align: center;
            padding: 0.75rem;
        }
        .weather-separator {
            border: 0;
            border-top: 1px solid rgba(0, 105, 92, 0.15);
            margin: 1.25rem 0;
        }
    </style>
</head>
<body style="background-color: <?= $bodyBg ?>;">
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

            <!-- PŘEDPOVĚĎ POČASÍ -->
            <div id="weatherSection">
                <h6 class="weather-title"><i class="bi bi-cloud-sun me-1"></i>Předpověď:</h6>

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

                <div class="chart-help">
                    <i class="bi bi-info-circle"></i>
                    <strong>Šedá plocha</strong> = oblačnost ·
                    <strong>Modré sloupce</strong> = srážky ·
                    <strong>Oranžová</strong> = teplota ·
                    <strong>Zelená čárkovaná</strong> = tlak ·
                    <strong>Oranžová svislá čára</strong> = aktuální čas
                </div>
            </div>

            <div class="text-center mt-3">
                <button id="btnLocation" class="btn btn-outline-success">
                    <i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha
                </button>
            </div>

            <p class="text-center text-muted small mt-2 mb-0">
                Data o počasí: <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo.com</a> (CC BY 4.0)
            </p>
        </div>
    </div>

    <script>
        window.__WEATHER__ = <?php echo $weather ? json_encode($weather, JSON_UNESCAPED_UNICODE) : 'null'; ?>;
        window.__WEATHER_ERROR__ = <?php echo $weatherError ? json_encode($weatherError) : 'null'; ?>;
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

        function computeDayFactor(now, data) {
            const sunrise = data.sunriseTimestamp;
            const sunset  = data.sunsetTimestamp;
            if (now < sunrise - transitionWindow) return 0;
            if (now > sunset + transitionWindow)  return 0;
            if (now >= sunrise - transitionWindow && now <= sunrise + transitionWindow) {
                return (now - (sunrise - transitionWindow)) / (2 * transitionWindow);
            }
            if (now > sunrise + transitionWindow && now < sunset - transitionWindow) {
                return 1;
            }
            if (now >= sunset - transitionWindow && now <= sunset + transitionWindow) {
                return 1 - ((now - (sunset - transitionWindow)) / (2 * transitionWindow));
            }
            return 0;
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
            if (now >= currentData.dayStartTimestamp + 86400) {
                location.reload();
                return;
            }
            const percent = Math.max(0, Math.min(100, ((now - currentData.dayStartTimestamp) / 86400) * 100));
            const sunLeft = Math.max(5, Math.min(95, percent));
            $('#sunIcon').css('left', sunLeft + '%');

            const isDay = now >= currentData.sunriseTimestamp && now <= currentData.sunsetTimestamp;
            $('#sunIconInner').attr('class', isDay ? 'bi bi-brightness-high-fill' : 'bi bi-moon-stars-fill');
            $('#sunIcon').toggleClass('night', !isDay);

            const df = computeDayFactor(now, currentData);
            const night = [11, 26, 58];
            const day   = [224, 247, 250];
            const r = Math.round(night[0] + (day[0] - night[0]) * df);
            const g = Math.round(night[1] + (day[1] - night[1]) * df);
            const b = Math.round(night[2] + (day[2] - night[2]) * df);
            $('body').css('background-color', `rgb(${r}, ${g}, ${b})`);

            const nowDate = new Date();
            try {
                $('#currentTime').text(nowDate.toLocaleTimeString('cs-CZ', { timeZone: currentData.tz }));
            } catch (e) {
                $('#currentTime').text(nowDate.toLocaleTimeString('cs-CZ'));
            }
        }

        // === VLASTNÍ PLUGIN: overlay minulosti + svislá čára aktuálního času ===
        const pastOverlayPlugin = {
            id: 'pastOverlay',
            afterDatasetsDraw(chart) {
                const x = chart.$currentTimeX;
                if (x === undefined || x === null) return;

                const { ctx, chartArea } = chart;
                const clampedX = Math.max(chartArea.left, Math.min(chartArea.right, x));

                // 1. Overlay pro minulost (bílá 25% → efektivní opacita dat ~75%)
                ctx.save();
                ctx.fillStyle = 'rgba(255, 255, 255, 0.28)';
                ctx.fillRect(chartArea.left, chartArea.top, clampedX - chartArea.left, chartArea.bottom - chartArea.top);
                ctx.restore();

                // 2. Svislá přerušovaná čára aktuálního času
                ctx.save();
                ctx.strokeStyle = 'rgba(255, 87, 34, 0.95)';
                ctx.lineWidth = 2;
                ctx.setLineDash([5, 3]);
                ctx.beginPath();
                ctx.moveTo(clampedX, chartArea.top);
                ctx.lineTo(clampedX, chartArea.bottom);
                ctx.stroke();
                ctx.restore();

                // 3. Malý popisek "teď" nad čárou
                ctx.save();
                ctx.fillStyle = 'rgba(255, 87, 34, 0.95)';
                ctx.font = 'bold 10px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText('teď', clampedX, chartArea.top + 12);
                ctx.restore();
            }
        };

        // === VYKRESLENÍ PŘEDPOVĚDI ===
        function renderWeather() {
            const weather = window.__WEATHER__;
            if (!weather || !weather.hourly) {
                if (window.__WEATHER_ERROR__) {
                    console.warn('Počasí:', window.__WEATHER_ERROR__);
                }
                return;
            }

            const hourly = weather.hourly;
            const times  = hourly.time;
            const temps  = hourly.temperature_2m || [];
            const precs  = hourly.precipitation || [];
            const clouds = hourly.cloud_cover || [];
            const press  = hourly.pressure_msl || [];

            // === FILTROVÁNÍ JEN NA AKTUÁLNÍ DEN (00:00 - 24:00) ===
            const dayStart = currentData.dayStartTimestamp;
            const dayEnd = dayStart + 86400;

            const fTimes = [], fTemps = [], fPrecs = [], fClouds = [], fPress = [], fTimestamps = [];
            for (let i = 0; i < times.length; i++) {
                const ts = new Date(times[i]).getTime() / 1000;
                if (ts >= dayStart && ts < dayEnd) {
                    fTimes.push(times[i]);
                    fTemps.push(temps[i]);
                    fPrecs.push(precs[i]);
                    fClouds.push(clouds[i]);
                    fPress.push(press[i]);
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

            const sunriseIdx  = findNearestIndex(currentData.sunriseTimestamp);
            const noonIdx     = findNearestIndex(dayStart + 12 * 3600);
            const sunsetIdx   = findNearestIndex(currentData.sunsetTimestamp);
            // Půlnoc = konec dne, najdi poslední dostupný bod
            const midnightIdx = fTimestamps.length ? fTimestamps.length - 1 : -1;

            function setSlot(prefix, idx) {
                if (idx < 0 || idx >= fTemps.length) return;
                $(`#wTemp${prefix}`).text(fTemps[idx].toFixed(1) + ' °C');

                const c = fClouds[idx];
                if (c !== undefined && c !== null) {
                    $(`#wCloud${prefix}`).html(`<i class="bi bi-cloud"></i> ${Math.round(c)} %`);
                }

                const p = fPrecs[idx];
                if (p !== undefined && p !== null) {
                    $(`#wPrecip${prefix}`).html(
                        p > 0
                            ? `<i class="bi bi-droplet-fill"></i> ${p.toFixed(1)} mm`
                            : `<i class="bi bi-droplet"></i> 0 mm`
                    );
                }
            }
            setSlot('Sunrise',  sunriseIdx);
            setSlot('Noon',     noonIdx);
            setSlot('Sunset',   sunsetIdx);
            setSlot('Midnight', midnightIdx);

            // Vykreslení grafu
            const ctx = document.getElementById('weatherChart');
            if (!ctx) return;

            if (weatherChart) weatherChart.destroy();

            const labels = fTimes.map(t => {
                const d = new Date(t);
                return d.toLocaleTimeString('cs-CZ', { hour: '2-digit', minute: '2-digit', timeZone: currentData.tz });
            });

            const maxPrecip = Math.max(...fPrecs.filter(v => v !== null && v !== undefined), 1);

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
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            display: true,
                            position: 'top',
                            labels: {
                                boxWidth: 12,
                                font: { size: 11 },
                                usePointStyle: true,
                                pointStyle: 'circle',
                                padding: 12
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
                                    if (label.includes('mm')) return label + ': ' + val.toFixed(1);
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

            // Uložit data pro výpočet pozice aktuálního času
            weatherChart.$filteredTimestamps = fTimestamps;

            // Vypočítat a nastavit pozici aktuálního času
            weatherChart.$currentTimeX = computeCurrentTimeX(weatherChart);
            weatherChart.update('none');
        }

        // Výpočet X pozice aktuálního času v grafu (s interpolací)
        function computeCurrentTimeX(chart) {
            const timestamps = chart.$filteredTimestamps;
            if (!timestamps || !timestamps.length) return null;

            const meta = chart.getDatasetMeta(0);
            const data = meta.data;
            if (!data.length) return null;

            const currentTs = Math.floor(Date.now() / 1000);

            // Před prvním bodem
            if (currentTs < timestamps[0]) return data[0].x;

            // Za posledním bodem
            if (currentTs >= timestamps[timestamps.length - 1]) {
                return data[data.length - 1].x;
            }

            // Najdi dva body kolem aktuálního času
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
            tick();
            setInterval(tick, 1000);
            renderWeather();

            // Každou minutu aktualizovat pozici čáry aktuálního času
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
                        btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha');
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
                    btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha');
                    location.reload();
                })
                .fail(() => btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha'));
        }
    </script>
</body>
</html>