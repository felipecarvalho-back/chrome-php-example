<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Page;

// URL padrão (ou passe uma URL como argumento: php -d extension=sockets example.php https://php.net)
$url = $argv[1] ?? 'https://example.com';
$headless = !in_array('--visible', $argv, true);

$outputDir = __DIR__ . '/output';
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

// AutoDiscover detecta o Chrome automaticamente; opcionalmente informe o caminho via CHROME_PATH
$browserFactory = new BrowserFactory();

echo "Iniciando Chrome (" . ($headless ? 'headless' : 'visível') . ")...\n";

$browser = $browserFactory->createBrowser([
    'headless' => $headless,
    'windowSize' => [1280, 800],
    'ignoreCertificateErrors' => false,
]);

try {
    $page = $browser->createPage();

    echo "Navegando para {$url}...\n";
    $page->navigate($url)->waitForNavigation(Page::NETWORK_IDLE);

    // 1. Executar JavaScript na página e extrair dados
    $info = $page->evaluate('(() => ({
        title: document.title,
        url: window.location.href,
        headings: Array.from(document.querySelectorAll("h1, h2")).map(el => el.textContent.trim()),
        links: Array.from(document.querySelectorAll("a")).slice(0, 5).map(a => ({
            text: a.textContent.trim(),
            href: a.href
        }))
    }))()')->getReturnValue();

    echo "\n=== Dados extraídos ===\n";
    echo "Título: {$info['title']}\n";
    echo "URL final: {$info['url']}\n";
    echo "Títulos (h1/h2): " . implode(' | ', $info['headings']) . "\n";
    echo "Primeiros links:\n";
    foreach ($info['links'] as $link) {
        echo "  - {$link['text']} ({$link['href']})\n";
    }

    // 2. Consultar elemento via API DOM do chrome-php
    $firstElement = $page->dom()->querySelector('h1, p');
    if ($firstElement !== null) {
        echo "\nTexto do primeiro <h1/p> via DOM API: " . trim($firstElement->getText()) . "\n";
    }

    // 3. Capturar screenshot (PNG)
    $screenshotPath = $outputDir . '/screenshot.png';
    $page->screenshot([
        'format' => 'png',
    ])->saveToFile($screenshotPath);
    echo "\nScreenshot salvo em: {$screenshotPath}\n";

    // 4. Exportar página como PDF
    $pdfPath = $outputDir . '/page.pdf';
    $page->pdf([
        'printBackground' => true,
        'preferCSSPageSize' => true,
    ])->saveToFile($pdfPath);
    echo "PDF salvo em: {$pdfPath}\n";
} finally {
    // Sempre feche o navegador para não deixar processos órfãos
    $browser->close();
    echo "\nNavegador encerrado com sucesso.\n";
}
