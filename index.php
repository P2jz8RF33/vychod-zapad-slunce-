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

// Začátek dne (půlnoc) v cílovém časovém pásmu jako Unix timestamp
$dayStartTimestamp = strtotime(date('Y-m-d 00:00:00', $now));

// Procenta pozice na 24h timeline
$sunrisePercent = max(0, min(100, ($sunriseTimestamp - $dayStartTimestamp) / 86400 * 100));
$sunsetPercent  = max(0, min(100, ($sunsetTimestamp  - $dayStartTimestamp) / 86400 * 100));
$currentPercent = max(0, min(100, ($now - $dayStartTimestamp) / 86400 * 100));

// AJAX odpověď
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

// Výpočet day factor pro plynulý přechod pozadí (±5 min)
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

// Ikona slunce/měsíce pro iniciální render
$isDay = ($now >= $sunriseTimestamp && $now <= $sunsetTimestamp);
$iconClass = $isDay ? 'bi bi-brightness-high-fill' : 'bi bi-moon-stars-fill';
$containerClass = $isDay ? 'sun-icon' : 'sun-icon night';

// Gradient pro 24h timeline (tmavě modrá - žlutá - tmavě modrá)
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
    <title>Slunce – aktuální poloha</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        body {
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            transition: background-color 5s ease;
        }
        .sun-card {
            background: rgba(255, 255, 255, 0.9);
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
            margin: 2rem 0;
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
        .sun-icon i {
            filter: drop-shadow(0 0 5px rgba(255, 255, 255, 0.8));
        }
        .sun-icon.night {
            background: radial-gradient(circle, #ffffff, #90a4ae);
            box-shadow: 0 0 15px #cfd8dc, 0 0 30px #90a4ae, 0 2px 8px rgba(0,0,0,0.3);
        }
        .sun-icon.night i {
            filter: drop-shadow(0 0 3px rgba(255, 255, 255, 0.5));
        }
        .time-label {
            font-size: 0.9rem;
            color: #00695c;
            font-weight: 600;
        }
        .time-value {
            font-size: 1.2rem;
            font-weight: 700;
            color: #004d40;
        }
        .title {
            color: #00695c;
            font-weight: 700;
            letter-spacing: 1px;
        }
        .location-name {
            font-size: 1.1rem;
            color: #00796b;
            font-weight: 600;
        }
    </style>
</head>
<body style="background-color: <?= $bodyBg ?>;">
    <div class="container d-flex justify-content-center align-items-center min-vh-100">
        <div class="card sun-card p-4" style="width: 100%; max-width: 700px;">
            <div class="text-center mb-4">
                <h1 class="title"><i class="bi bi-sun-fill me-2"></i>Slunce</h1>
                <p class="location-name" id="locationName"><?php echo htmlspecialchars($city); ?></p>
                <p class="text-muted small" id="timezoneInfo">Časové pásmo: <?php echo htmlspecialchars($tz); ?></p>
            </div>

            <!-- 24h timeline -->
            <div class="progress-container">
                <div class="progress-bar-gradient" id="progressBar" style="background: <?= $gradientCss ?>;"></div>
                <div class="<?= $containerClass ?>" id="sunIcon" style="left: <?= $sunLeft ?>%;">
                    <i class="<?= $iconClass ?>" id="sunIconInner"></i>
                </div>
            </div>

            <!-- Časy východu a západu -->
            <div class="d-flex justify-content-between mt-3">
                <div class="text-start">
                    <div class="time-label"><i class="bi bi-sunrise me-1"></i>Východ</div>
                    <div class="time-value" id="sunriseTime"><?php echo $sunriseTime; ?></div>
                </div>
                <div class="text-end">
                    <div class="time-label"><i class="bi bi-sunset me-1"></i>Západ</div>
                    <div class="time-value" id="sunsetTime"><?php echo $sunsetTime; ?></div>
                </div>
            </div>

            <div class="text-center mt-4">
                <small class="text-muted">
                    <i class="bi bi-clock me-1"></i>Aktuální čas: <span id="currentTime"><?php echo date('H:i:s'); ?></span>
                </small>
            </div>

            <div class="text-center mt-3">
                <button id="btnLocation" class="btn btn-outline-success">
                    <i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha
                </button>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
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

        const transitionWindow = 300; // 5 minut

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

            // Přechod přes půlnoc → reload pro nová data
            if (now >= currentData.dayStartTimestamp + 86400) {
                location.reload();
                return;
            }

            // Poloha slunce/měsíce na 24h timeline (0-100%)
            const percent = Math.max(0, Math.min(100, ((now - currentData.dayStartTimestamp) / 86400) * 100));
            const sunLeft = Math.max(5, Math.min(95, percent));
            $('#sunIcon').css('left', sunLeft + '%');

            // Ikona slunce/měsíce
            const isDay = now >= currentData.sunriseTimestamp && now <= currentData.sunsetTimestamp;
            $('#sunIconInner').attr('class', isDay ? 'bi bi-brightness-high-fill' : 'bi bi-moon-stars-fill');
            $('#sunIcon').toggleClass('night', !isDay);

            // Pozadí stránky (plynulý přechod ±5 min)
            const df = computeDayFactor(now, currentData);
            const night = [11, 26, 58];
            const day   = [224, 247, 250];
            const r = Math.round(night[0] + (day[0] - night[0]) * df);
            const g = Math.round(night[1] + (day[1] - night[1]) * df);
            const b = Math.round(night[2] + (day[2] - night[2]) * df);
            $('body').css('background-color', `rgb(${r}, ${g}, ${b})`);

            // Aktuální čas v cílovém časovém pásmu
            const nowDate = new Date();
            try {
                $('#currentTime').text(nowDate.toLocaleTimeString('cs-CZ', { timeZone: currentData.tz }));
            } catch (e) {
                $('#currentTime').text(nowDate.toLocaleTimeString('cs-CZ'));
            }
        }

        $(function() {
            tick();
            setInterval(tick, 1000);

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
                            .fail(() => {
                                fetchSunTimes(lat, lng, tz, 'Neznámé místo', btn);
                            });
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
                    $('#timezoneInfo').text('Časové pásmo: ' + data.tz);
                    updateGradient(data.sunrisePercent, data.sunsetPercent);
                    tick();
                    btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha');
                })
                .fail(() => {
                    btn.prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha');
                });
        }
    </script>
</body>
</html>