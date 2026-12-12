<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use HeadlessChromium\BrowserFactory;

// ============================================================================
// Configuração via argumentos CLI
// Exemplos:
//   php -d extension=sockets examples/weather-monitor.php
//   php -d extension=sockets examples/weather-monitor.php --city="Rio de Janeiro" --interval=120
//   php -d extension=sockets examples/weather-monitor.php --city="Curitiba" --once
//   php -d extension=sockets examples/weather-monitor.php --cycles=3 --interval=10
// ============================================================================
$options = getopt('', ['city::', 'interval::', 'cycles::', 'once', 'visible']);

$city = isset($options['city']) && $options['city'] !== '' ? (string) $options['city'] : 'São Paulo';
$intervalSeconds = isset($options['interval']) ? max(5, (int) $options['interval']) : 120;
$runOnce = array_key_exists('once', $options);
$maxCycles = $runOnce ? 1 : (isset($options['cycles']) ? max(1, (int) $options['cycles']) : 0); // 0 = infinito
$headless = !array_key_exists('visible', $options);

$outputDir = dirname(__DIR__) . '/output/weather';
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

$historyFile = $outputDir . '/history.json';
$dashboardHtmlFile = $outputDir . '/dashboard.html';
$dashboardPngFile = $outputDir . '/dashboard.png';
$reportPdfFile = $outputDir . '/relatorio-tempo.pdf';

/**
 * Faz requisição GET retornando JSON decodificado.
 *
 * @return array<string, mixed>
 */
function httpGetJson(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'chrome-php-weather-monitor/1.0',
    ]);

    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false || $status >= 400) {
        throw new RuntimeException("Erro ao consultar {$url} (HTTP {$status}): {$error}");
    }

    $data = json_decode((string) $body, true);
    if (!is_array($data)) {
        throw new RuntimeException("Resposta JSON inválida de {$url}");
    }

    return $data;
}

/**
 * Converte nome da cidade em coordenadas via Open-Meteo Geocoding API.
 *
 * @return array{name: string, admin1: string, country: string, latitude: float, longitude: float}
 */
function geocodeCity(string $city): array
{
    $url = 'https://geocoding-api.open-meteo.com/v1/search?name=' . rawurlencode($city) . '&count=1&language=pt&format=json';
    $data = httpGetJson($url);

    if (empty($data['results'][0])) {
        throw new RuntimeException("Cidade não encontrada: {$city}");
    }

    $result = $data['results'][0];

    return [
        'name' => (string) ($result['name'] ?? $city),
        'admin1' => (string) ($result['admin1'] ?? ''),
        'country' => (string) ($result['country'] ?? ''),
        'latitude' => (float) $result['latitude'],
        'longitude' => (float) $result['longitude'],
    ];
}

/**
 * Busca dados atuais, previsão horária e previsão diária na Open-Meteo.
 *
 * @return array<string, mixed>
 */
function fetchWeather(float $lat, float $lon): array
{
    $query = http_build_query([
        'latitude' => $lat,
        'longitude' => $lon,
        'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,precipitation,weather_code,wind_speed_10m',
        'hourly' => 'temperature_2m,precipitation_probability',
        'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
        'timezone' => 'auto',
        'forecast_days' => 5,
    ]);

    return httpGetJson('https://api.open-meteo.com/v1/forecast?' . $query);
}

/**
 * Traduz o código WMO da Open-Meteo para descrição em português e ícone.
 *
 * @return array{label: string, icon: string}
 */
function describeWeatherCode(int $code): array
{
    return match (true) {
        $code === 0 => ['label' => 'Céu limpo', 'icon' => '☀️'],
        in_array($code, [1, 2], true) => ['label' => 'Parcialmente nublado', 'icon' => '⛅'],
        $code === 3 => ['label' => 'Nublado', 'icon' => '☁️'],
        in_array($code, [45, 48], true) => ['label' => 'Neblina', 'icon' => '🌫️'],
        in_array($code, [51, 53, 55, 56, 57], true) => ['label' => 'Garoa', 'icon' => '🌦️'],
        in_array($code, [61, 63, 65, 66, 67, 80, 81, 82], true) => ['label' => 'Chuva', 'icon' => '🌧️'],
        in_array($code, [71, 73, 75, 77, 85, 86], true) => ['label' => 'Neve', 'icon' => '❄️'],
        in_array($code, [95, 96, 99], true) => ['label' => 'Tempestade', 'icon' => '⛈️'],
        default => ['label' => "Condição ({$code})", 'icon' => '🌡️'],
    };
}

/**
 * Carrega e atualiza o histórico de coletas (mantém as últimas 20).
 *
 * @param array<string, mixed> $entry
 * @return array<int, array<string, mixed>>
 */
function appendHistory(string $historyFile, array $entry): array
{
    $history = [];
    if (is_file($historyFile)) {
        $decoded = json_decode((string) file_get_contents($historyFile), true);
        if (is_array($decoded)) {
            $history = $decoded;
        }
    }

    $history[] = $entry;
    $history = array_slice($history, -20);

    file_put_contents($historyFile, json_encode($history, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    return $history;
}

/**
 * Gera gráfico SVG de linha/área para as próximas 12 horas.
 *
 * @param array<int, array{hour: string, temp: float, rain: int}> $hourlySlice
 */
function buildHourlySvgChart(array $hourlySlice): string
{
    if (count($hourlySlice) < 2) {
        return '<p>Sem dados horários suficientes.</p>';
    }

    $width = 760;
    $height = 220;
    $padLeft = 46;
    $padRight = 24;
    $padTop = 28;
    $padBottom = 42;

    $plotW = $width - $padLeft - $padRight;
    $plotH = $height - $padTop - $padBottom;

    $temps = array_column($hourlySlice, 'temp');
    $minT = floor(min($temps)) - 1;
    $maxT = ceil(max($temps)) + 1;
    $range = max(1.0, $maxT - $minT);

    $points = [];
    $circles = '';
    $labels = '';
    $count = count($hourlySlice);

    foreach ($hourlySlice as $i => $item) {
        $x = $padLeft + ($plotW * $i / ($count - 1));
        $y = $padTop + $plotH - (($item['temp'] - $minT) / $range) * $plotH;
        $points[] = sprintf('%.1f,%.1f', $x, $y);

        $tempLabel = number_format($item['temp'], 1, ',', '') . '°';
        $hourLabel = htmlspecialchars($item['hour'], ENT_QUOTES, 'UTF-8');
        $rainLabel = $item['rain'] . '%';

        $circles .= sprintf(
            '<circle cx="%.1f" cy="%.1f" r="4.5" fill="#38bdf8" stroke="#0f172a" stroke-width="2" />',
            $x,
            $y
        );
        $labels .= sprintf(
            '<text x="%.1f" y="%.1f" text-anchor="middle" fill="#e2e8f0" font-size="11" font-weight="600">%s</text>',
            $x,
            $y - 10,
            $tempLabel
        );
        $labels .= sprintf(
            '<text x="%.1f" y="%d" text-anchor="middle" fill="#94a3b8" font-size="11">%s</text>',
            $x,
            $height - 20,
            $hourLabel
        );
        $labels .= sprintf(
            '<text x="%.1f" y="%d" text-anchor="middle" fill="#60a5fa" font-size="10">💧%s</text>',
            $x,
            $height - 5,
            $rainLabel
        );
    }

    $polylinePoints = implode(' ', $points);
    $areaPoints = sprintf(
        '%.1f,%.1f %s %.1f,%.1f',
        $padLeft,
        $padTop + $plotH,
        $polylinePoints,
        $padLeft + $plotW,
        $padTop + $plotH
    );

    return <<<SVG
<svg viewBox="0 0 {$width} {$height}" width="100%" height="220" xmlns="http://www.w3.org/2000/svg">
    <defs>
        <linearGradient id="tempGrad" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.38" />
            <stop offset="100%" stop-color="#38bdf8" stop-opacity="0.02" />
        </linearGradient>
    </defs>
    <line x1="{$padLeft}" y1="{$padTop}" x2="{$width}" y2="{$padTop}" stroke="#334155" stroke-dasharray="4 4" />
    <line x1="{$padLeft}" y1="{$padTop}" x2="{$padLeft}" y2="{$padTop}" stroke="#334155" />
    <polygon points="{$areaPoints}" fill="url(#tempGrad)" />
    <polyline points="{$polylinePoints}" fill="none" stroke="#38bdf8" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
    {$circles}
    {$labels}
</svg>
SVG;
}

/**
 * Monta o HTML completo do Dashboard + Relatório.
 *
 * @param array{name: string, admin1: string, country: string, latitude: float, longitude: float} $location
 * @param array<string, mixed> $weather
 * @param array<int, array<string, mixed>> $history
 */
function buildDashboardHtml(array $location, array $weather, array $history, int $intervalSeconds): string
{
    $current = $weather['current'];
    $condition = describeWeatherCode((int) $current['weather_code']);
    $updatedAt = date('d/m/Y H:i:s');

    $locationTitle = htmlspecialchars(
        trim($location['name'] . ($location['admin1'] !== '' ? ', ' . $location['admin1'] : '') . ' - ' . $location['country']),
        ENT_QUOTES,
        'UTF-8'
    );

    // Próximas 12 horas a partir da hora atual
    $hourlyTimes = $weather['hourly']['time'] ?? [];
    $hourlyTemps = $weather['hourly']['temperature_2m'] ?? [];
    $hourlyRain = $weather['hourly']['precipitation_probability'] ?? [];

    $currentIsoHour = substr((string) ($current['time'] ?? date('Y-m-d\TH:00')), 0, 13);
    $startIndex = 0;
    foreach ($hourlyTimes as $idx => $t) {
        if (str_starts_with((string) $t, $currentIsoHour)) {
            $startIndex = $idx;
            break;
        }
    }

    $hourlySlice = [];
    for ($i = $startIndex; $i < min($startIndex + 12, count($hourlyTimes)); $i++) {
        $hourlySlice[] = [
            'hour' => substr((string) $hourlyTimes[$i], 11, 5),
            'temp' => (float) $hourlyTemps[$i],
            'rain' => (int) ($hourlyRain[$i] ?? 0),
        ];
    }

    $svgChart = buildHourlySvgChart($hourlySlice);

    // Tabela de próximos 5 dias
    $dailyRows = '';
    $dailyTimes = $weather['daily']['time'] ?? [];
    $dailyCodes = $weather['daily']['weather_code'] ?? [];
    $dailyMax = $weather['daily']['temperature_2m_max'] ?? [];
    $dailyMin = $weather['daily']['temperature_2m_min'] ?? [];
    $dailyRain = $weather['daily']['precipitation_probability_max'] ?? [];

    foreach ($dailyTimes as $idx => $dateStr) {
        $dInfo = describeWeatherCode((int) ($dailyCodes[$idx] ?? 0));
        $formattedDate = date('d/m/Y', strtotime((string) $dateStr));
        $minStr = number_format((float) ($dailyMin[$idx] ?? 0), 1, ',', '');
        $maxStr = number_format((float) ($dailyMax[$idx] ?? 0), 1, ',', '');
        $rainPct = (int) ($dailyRain[$idx] ?? 0);

        $dailyRows .= "<tr>
            <td>{$formattedDate}</td>
            <td>{$dInfo['icon']} {$dInfo['label']}</td>
            <td>{$minStr} °C</td>
            <td><strong>{$maxStr} °C</strong></td>
            <td>{$rainPct}%</td>
        </tr>";
    }

    // Histórico das coletas (mais recente primeiro)
    $historyRows = '';
    foreach (array_reverse(array_slice($history, -8)) as $row) {
        $t = htmlspecialchars((string) $row['collected_at'], ENT_QUOTES, 'UTF-8');
        $temp = number_format((float) $row['temperature'], 1, ',', '');
        $hum = (int) $row['humidity'];
        $wind = number_format((float) $row['wind_speed'], 1, ',', '');
        $cond = htmlspecialchars((string) $row['condition'], ENT_QUOTES, 'UTF-8');

        $historyRows .= "<tr>
            <td>{$t}</td>
            <td><strong>{$temp} °C</strong></td>
            <td>{$hum}%</td>
            <td>{$wind} km/h</td>
            <td>{$cond}</td>
        </tr>";
    }

    $tempNow = number_format((float) $current['temperature_2m'], 1, ',', '');
    $feelsLike = number_format((float) $current['apparent_temperature'], 1, ',', '');
    $humidity = (int) $current['relative_humidity_2m'];
    $windSpeed = number_format((float) $current['wind_speed_10m'], 1, ',', '');
    $precip = number_format((float) $current['precipitation'], 1, ',', '');

    return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="refresh" content="{$intervalSeconds}">
    <title>Dashboard do Tempo - {$locationTitle}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 28px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #0f172a;
            color: #f8fafc;
        }
        .wrapper { max-width: 1080px; margin: 0 auto; }
        header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #334155;
            padding-bottom: 16px;
            margin-bottom: 22px;
        }
        .title h1 { margin: 0; font-size: 26px; }
        .title p { margin: 4px 0 0; color: #94a3b8; font-size: 13px; }
        .badge {
            background: #1e293b;
            border: 1px solid #38bdf8;
            color: #38bdf8;
            padding: 8px 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
        }
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 14px;
            margin-bottom: 22px;
        }
        .kpi {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 14px;
            padding: 16px;
        }
        .kpi.highlight {
            background: linear-gradient(135deg, #1d4ed8, #0284c7);
            border-color: #38bdf8;
        }
        .kpi .label { font-size: 12px; color: #cbd5e1; margin-bottom: 6px; }
        .kpi .value { font-size: 26px; font-weight: 700; }
        .kpi .sub { font-size: 12px; color: #e2e8f0; margin-top: 4px; }
        .card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 14px;
            padding: 18px 20px;
            margin-bottom: 20px;
        }
        .card h2 { margin: 0 0 14px; font-size: 16px; color: #e2e8f0; }
        .two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 9px 10px; border-bottom: 1px solid #334155; text-align: left; }
        th { color: #94a3b8; font-weight: 600; font-size: 12px; text-transform: uppercase; }
        footer { text-align: center; color: #64748b; font-size: 12px; margin-top: 8px; }
    </style>
</head>
<body>
    <div class="wrapper">
        <header>
            <div class="title">
                <h1>{$condition['icon']} Dashboard de Previsão do Tempo</h1>
                <p>{$locationTitle} &bull; Atualizado em {$updatedAt}</p>
            </div>
            <div class="badge">Atualização automática: {$intervalSeconds}s</div>
        </header>

        <section class="kpi-grid">
            <div class="kpi highlight">
                <div class="label">Temperatura Atual</div>
                <div class="value">{$tempNow} °C</div>
                <div class="sub">{$condition['label']}</div>
            </div>
            <div class="kpi">
                <div class="label">Sensação Térmica</div>
                <div class="value">{$feelsLike} °C</div>
                <div class="sub">Conforto térmico</div>
            </div>
            <div class="kpi">
                <div class="label">Umidade</div>
                <div class="value">{$humidity}%</div>
                <div class="sub">Relativa do ar</div>
            </div>
            <div class="kpi">
                <div class="label">Vento</div>
                <div class="value">{$windSpeed}</div>
                <div class="sub">km/h</div>
            </div>
            <div class="kpi">
                <div class="label">Precipitação</div>
                <div class="value">{$precip}</div>
                <div class="sub">mm agora</div>
            </div>
        </section>

        <section class="card">
            <h2>Evolução de Temperatura e Chance de Chuva (Próximas 12h)</h2>
            {$svgChart}
        </section>

        <section class="two-col">
            <div class="card">
                <h2>Previsão dos Próximos 5 Dias</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Condição</th>
                            <th>Mín</th>
                            <th>Máx</th>
                            <th>Chuva</th>
                        </tr>
                    </thead>
                    <tbody>{$dailyRows}</tbody>
                </table>
            </div>

            <div class="card">
                <h2>Histórico de Coletas (Loop)</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Horário</th>
                            <th>Temp</th>
                            <th>Umid.</th>
                            <th>Vento</th>
                            <th>Condição</th>
                        </tr>
                    </thead>
                    <tbody>{$historyRows}</tbody>
                </table>
            </div>
        </section>

        <footer>
            Dados fornecidos por Open-Meteo &bull; Renderizado e exportado via chrome-php/chrome
        </footer>
    </div>
</body>
</html>
HTML;
}

/**
 * Usa chrome-php/chrome para gerar o screenshot do dashboard e o relatório em PDF.
 */
function renderWithChrome(string $html, string $pngPath, string $pdfPath, bool $headless): void
{
    $browserFactory = new BrowserFactory();
    $browser = $browserFactory->createBrowser([
        'headless' => $headless,
        'windowSize' => [1200, 1080],
    ]);

    try {
        $page = $browser->createPage();
        $page->setHtml($html);

        $page->screenshot([
            'format' => 'png',
        ])->saveToFile($pngPath);

        $page->pdf([
            'printBackground' => true,
            'preferCSSPageSize' => true,
            'scale' => 0.8,
        ])->saveToFile($pdfPath);
    } finally {
        $browser->close();
    }
}

// ============================================================================
// Execução principal (loop de 2 em 2 minutos por padrão)
// ============================================================================
echo "Resolvendo localização para \"{$city}\"...\n";
$location = geocodeCity($city);
echo "Localização encontrada: {$location['name']}, {$location['admin1']} ({$location['latitude']}, {$location['longitude']})\n";
echo "Intervalo configurado: {$intervalSeconds}s" . ($maxCycles > 0 ? " | Ciclos: {$maxCycles}" : " | Modo contínuo (Ctrl+C para parar)") . "\n\n";

$cycle = 0;

while (true) {
    $cycle++;
    $now = date('H:i:s');
    echo "[Ciclo #{$cycle} - {$now}] Coletando previsão do tempo...\n";

    try {
        $weather = fetchWeather($location['latitude'], $location['longitude']);
        $current = $weather['current'];
        $cond = describeWeatherCode((int) $current['weather_code']);

        $history = appendHistory($historyFile, [
            'collected_at' => date('d/m H:i:s'),
            'temperature' => (float) $current['temperature_2m'],
            'humidity' => (int) $current['relative_humidity_2m'],
            'wind_speed' => (float) $current['wind_speed_10m'],
            'condition' => $cond['icon'] . ' ' . $cond['label'],
        ]);

        $html = buildDashboardHtml($location, $weather, $history, $intervalSeconds);
        file_put_contents($dashboardHtmlFile, $html);

        renderWithChrome($html, $dashboardPngFile, $reportPdfFile, $headless);

        echo "  -> {$current['temperature_2m']}°C ({$cond['label']}) | Umidade: {$current['relative_humidity_2m']}% | Vento: {$current['wind_speed_10m']} km/h\n";
        echo "  -> Dashboard HTML: {$dashboardHtmlFile}\n";
        echo "  -> Dashboard PNG:  {$dashboardPngFile}\n";
        echo "  -> Relatório PDF:  {$reportPdfFile}\n";
    } catch (Throwable $e) {
        fwrite(STDERR, "  [ERRO no ciclo #{$cycle}] {$e->getMessage()}\n");
    }

    if ($maxCycles > 0 && $cycle >= $maxCycles) {
        echo "\nConcluído após {$cycle} ciclo(s).\n";
        break;
    }

    echo "Aguardando {$intervalSeconds} segundos para a próxima atualização...\n\n";
    sleep($intervalSeconds);
}
