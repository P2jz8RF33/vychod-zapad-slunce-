<?php
// Výchozí hodnoty pro Prahu
$lat = $_GET['lat'] ?? 50.0755;
$lng = $_GET['lng'] ?? 14.4378;
$tz  = $_GET['tz']  ?? 'Europe/Prague';
$city = $_GET['city'] ?? 'Praha';

// Ošetření vstupů
$lat = is_numeric($lat) ? (float)$lat : 50.0755;
$lng = is_numeric($lng) ? (float)$lng : 14.4378;
if (!in_array($tz, timezone_identifiers_list())) {
    $tz = 'Europe/Prague';
}

date_default_timezone_set($tz);

// Výpočet východu a západu slunce pomocí date_sun_info (doporučená funkce)
$sunInfo = date_sun_info(time(), $lat, $lng);
$sunriseTimestamp = $sunInfo['sunrise'];
$sunsetTimestamp  = $sunInfo['sunset'];

$sunriseTime = date('H:i', $sunriseTimestamp);
$sunsetTime  = date('H:i', $sunsetTimestamp);

// Pro AJAXový požadavek vrátíme JSON
if (isset($_GET['ajax']) && $_GET['ajax'] == 1) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'sunrise' => $sunriseTime,
        'sunset'  => $sunsetTime,
        'sunriseTimestamp' => $sunriseTimestamp,
        'sunsetTimestamp'  => $sunsetTimestamp,
        'city'    => $city,
        'tz'      => $tz
    ]);
    exit;
}

// Výpočet procenta progresu pro výchozí načtení stránky
$now = time();
$totalDaySeconds = $sunsetTimestamp - $sunriseTimestamp;
$elapsedSeconds = $now - $sunriseTimestamp;

if ($now < $sunriseTimestamp) {
    $progressPercent = 0;
} elseif ($now > $sunsetTimestamp) {
    $progressPercent = 100;
} else {
    $progressPercent = ($elapsedSeconds / $totalDaySeconds) * 100;
}
$progressPercent = round($progressPercent, 2);
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Slunce – aktuální poloha</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --night-bg: #0b1a3a;
            --day-bg: #e0f7fa;
        }
        body {
            background-color: var(--night-bg);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            transition: background-color 5s ease;
        }
        body.day {
            background-color: var(--day-bg);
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
            background: linear-gradient(90deg, #1a237e 0%, #ffd54f 50%, #1a237e 100%);
            border-radius: 15px;
            transition: width 0.5s ease;
        }
        .sun-icon {
            position: absolute;
            top: 50%;
            transform: translate(-50%, -50%);
            width: 40px;
            height: 40px;
            background: radial-gradient(circle, #fff9c4, #ffb300);
            border-radius: 50%;
            box-shadow: 0 0 20px #ffd54f, 0 0 40px #ffb300;
            transition: left 0.5s ease;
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
<body class="<?php echo ($now < $sunriseTimestamp || $now > $sunsetTimestamp) ? '' : 'day'; ?>">
    <div class="container d-flex justify-content-center align-items-center min-vh-100">
        <div class="card sun-card p-4" style="width: 100%; max-width: 700px;">
            <div class="text-center mb-4">
                <h1 class="title"><i class="bi bi-sun-fill me-2"></i>Slunce</h1>
                <p class="location-name" id="locationName"><?php echo htmlspecialchars($city); ?></p>
                <p class="text-muted small" id="timezoneInfo">Časové pásmo: <?php echo htmlspecialchars($tz); ?></p>
            </div>

            <!-- Progress bar -->
            <div class="progress-container">
                <div class="progress-bar-gradient" id="progressBar" style="width: <?php echo $progressPercent; ?>%;"></div>
                <div class="sun-icon" id="sunIcon" style="left: <?php echo $progressPercent; ?>%;">
                    <i class="bi bi-brightness-high-fill"></i>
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

            <!-- Aktuální čas -->
            <div class="text-center mt-4">
                <small class="text-muted">
                    <i class="bi bi-clock me-1"></i>Aktuální čas: <span id="currentTime"><?php echo date('H:i:s'); ?></span>
                </small>
            </div>

            <!-- Tlačítko pro aktuální polohu -->
            <div class="text-center mt-3">
                <button id="btnLocation" class="btn btn-outline-success">
                    <i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha
                </button>
            </div>
        </div>
    </div>

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Výchozí data z PHP (Praha)
        let currentData = {
            sunrise: '<?php echo $sunriseTime; ?>',
            sunset:  '<?php echo $sunsetTime; ?>',
            sunriseTimestamp: <?php echo $sunriseTimestamp; ?>,
            sunsetTimestamp:  <?php echo $sunsetTimestamp; ?>,
            city: '<?php echo addslashes($city); ?>',
            tz: '<?php echo addslashes($tz); ?>'
        };

        // Aktualizace času každou sekundu
        setInterval(() => {
            const now = new Date();
            $('#currentTime').text(now.toLocaleTimeString('cs-CZ'));
        }, 1000);

        // Funkce pro aktualizaci UI z dat
        function updateUI(data) {
            currentData = data;
            $('#sunriseTime').text(data.sunrise);
            $('#sunsetTime').text(data.sunset);
            $('#locationName').text(data.city);
            $('#timezoneInfo').text('Časové pásmo: ' + data.tz);

            // Výpočet progresu
            const now = Math.floor(Date.now() / 1000);
            let percent = 0;
            if (now >= data.sunriseTimestamp && now <= data.sunsetTimestamp) {
                const total = data.sunsetTimestamp - data.sunriseTimestamp;
                const elapsed = now - data.sunriseTimestamp;
                percent = (elapsed / total) * 100;
            } else if (now > data.sunsetTimestamp) {
                percent = 100;
            }
            percent = Math.min(100, Math.max(0, percent));
            $('#progressBar').css('width', percent + '%');
            $('#sunIcon').css('left', percent + '%');

            // Aktualizace pozadí podle dne/noci
            updateBackground(now, data);
        }

        // Funkce pro plynulý přechod pozadí (±5 minut od východu/západu)
        function updateBackground(now, data) {
            const transitionWindow = 300; // 5 minut v sekundách
            const sunrise = data.sunriseTimestamp;
            const sunset  = data.sunsetTimestamp;

            let dayFactor = 0; // 0 = noc, 1 = den

            if (now < sunrise - transitionWindow) {
                dayFactor = 0;
            } else if (now > sunset + transitionWindow) {
                dayFactor = 0;
            } else if (now >= sunrise - transitionWindow && now <= sunrise + transitionWindow) {
                // Přechod kolem východu
                dayFactor = (now - (sunrise - transitionWindow)) / (2 * transitionWindow);
            } else if (now >= sunrise + transitionWindow && now <= sunset - transitionWindow) {
                dayFactor = 1;
            } else if (now >= sunset - transitionWindow && now <= sunset + transitionWindow) {
                // Přechod kolem západu
                dayFactor = 1 - ((now - (sunset - transitionWindow)) / (2 * transitionWindow));
            }

            dayFactor = Math.min(1, Math.max(0, dayFactor));

            // Interpolace mezi tmavě modrou (#0b1a3a) a světle modrozelenou (#e0f7fa)
            const night = [11, 26, 58];   // #0b1a3a
            const day   = [224, 247, 250]; // #e0f7fa
            const r = Math.round(night[0] + (day[0] - night[0]) * dayFactor);
            const g = Math.round(night[1] + (day[1] - night[1]) * dayFactor);
            const b = Math.round(night[2] + (day[2] - night[2]) * dayFactor);

            document.body.style.backgroundColor = `rgb(${r}, ${g}, ${b})`;
            document.body.classList.toggle('day', dayFactor > 0.5);
        }

        // Periodická aktualizace pozadí každých 30 sekund
        setInterval(() => {
            updateBackground(Math.floor(Date.now() / 1000), currentData);
        }, 30000);

        // Tlačítko "Aktuální poloha"
        $('#btnLocation').on('click', function() {
            if (!navigator.geolocation) {
                alert('Geolokace není ve vašem prohlížeči podporována.');
                return;
            }
            $(this).prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Zjišťuji polohu...');

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const lat = position.coords.latitude;
                    const lng = position.coords.longitude;
                    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;

                    // Reverse geocoding přes BigDataCloud (bez API klíče)
                    $.getJSON(`https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=${lat}&longitude=${lng}&localityLanguage=cs`)
                        .done((geo) => {
                            const city = geo.city || geo.locality || geo.principalSubdivision || 'Neznámé místo';
                            fetchSunTimes(lat, lng, tz, city);
                        })
                        .fail(() => {
                            // Pokud reverse geocoding selže, zobrazíme jen souřadnice
                            fetchSunTimes(lat, lng, tz, 'Neznámé místo');
                        });
                },
                (error) => {
                    console.warn('Geolokace selhala:', error.message);
                    $('#btnLocation').prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha');
                    // Při selhání zůstane Praha, bez chybové hlášky
                }
            );
        });

        // Funkce pro načtení časů z PHP
        function fetchSunTimes(lat, lng, tz, city) {
            $.getJSON(`?ajax=1&lat=${lat}&lng=${lng}&tz=${encodeURIComponent(tz)}&city=${encodeURIComponent(city)}`)
                .done((data) => {
                    updateUI(data);
                    $('#btnLocation').prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha');
                })
                .fail(() => {
                    alert('Nepodařilo se načíst časy východu a západu slunce.');
                    $('#btnLocation').prop('disabled', false).html('<i class="bi bi-geo-alt-fill me-1"></i>Aktuální poloha');
                });
        }

        // Inicializace při načtení stránky
        $(document).ready(() => {
            updateUI(currentData);
        });
    </script>
</body>
</html>