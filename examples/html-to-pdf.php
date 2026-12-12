<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use HeadlessChromium\BrowserFactory;

$outputDir = dirname(__DIR__) . '/output';
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

$dataEmissao = date('d/m/Y H:i');
$html = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Relatório - Chrome PHP</title>
    <style>
        @page { size: A4; margin: 20mm; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            color: #1f2937;
            line-height: 1.5;
        }
        header {
            border-bottom: 3px solid #2563eb;
            padding-bottom: 12px;
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: baseline;
        }
        h1 { margin: 0; color: #1e3a8a; font-size: 24px; }
        .meta { color: #6b7280; font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #e5e7eb; padding: 10px 12px; text-align: left; }
        th { background: #f3f4f6; font-weight: 600; }
        .total { font-weight: 700; background: #eff6ff; }
    </style>
</head>
<body>
    <header>
        <h1>Relatório de Exemplo</h1>
        <span class="meta">Gerado em {$dataEmissao}</span>
    </header>

    <p>Este PDF foi renderizado diretamente a partir de HTML usando <strong>chrome-php/chrome</strong>.</p>

    <table>
        <thead>
            <tr>
                <th>Item</th>
                <th>Qtd</th>
                <th>Valor Unitário</th>
                <th>Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Automação Headless Chrome</td>
                <td>1</td>
                <td>R$ 150,00</td>
                <td>R$ 150,00</td>
            </tr>
            <tr>
                <td>Geração de PDF com CSS moderno</td>
                <td>2</td>
                <td>R$ 75,00</td>
                <td>R$ 150,00</td>
            </tr>
            <tr class="total">
                <td colspan="3">Total</td>
                <td>R$ 300,00</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
HTML;

$browserFactory = new BrowserFactory();
$browser = $browserFactory->createBrowser([
    'headless' => true,
    'windowSize' => [1024, 768],
]);

try {
    $page = $browser->createPage();
    $page->setHtml($html);

    $pdfPath = $outputDir . '/relatorio.pdf';
    $page->pdf([
        'printBackground' => true,
        'preferCSSPageSize' => true,
    ])->saveToFile($pdfPath);

    $pngPath = $outputDir . '/relatorio.png';
    $page->screenshot([
        'format' => 'png',
    ])->saveToFile($pngPath);

    echo "PDF gerado em: {$pdfPath}\n";
    echo "Screenshot gerado em: {$pngPath}\n";
} finally {
    $browser->close();
}
