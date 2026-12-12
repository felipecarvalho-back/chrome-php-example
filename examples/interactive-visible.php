<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use HeadlessChromium\BrowserFactory;

$outputDir = dirname(__DIR__) . '/output';
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0777, true);
}

$html = <<<'HTML'
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Demo Interativa - chrome-php/chrome</title>
    <style>
        :root {
            --bg: #f8fafc;
            --card: #ffffff;
            --text: #0f172a;
            --muted: #64748b;
            --border: #cbd5e1;
            --accent: #2563eb;
        }
        body.dark {
            --bg: #0f172a;
            --card: #1e293b;
            --text: #f8fafc;
            --muted: #94a3b8;
            --border: #334155;
            --accent: #38bdf8;
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            margin: 0;
            padding: 32px;
            transition: background 0.4s, color 0.4s;
        }
        .container { max-width: 720px; margin: 0 auto; }
        .badge {
            display: inline-block;
            background: var(--accent);
            color: #fff;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 12px;
        }
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
        }
        label { display: block; font-weight: 600; margin: 14px 0 6px; }
        input, textarea {
            width: 100%;
            box-sizing: border-box;
            padding: 12px;
            border-radius: 8px;
            border: 2px solid var(--border);
            background: var(--bg);
            color: var(--text);
            font-size: 15px;
            outline: none;
            transition: border-color 0.2s;
        }
        input:focus, textarea:focus { border-color: var(--accent); }
        button {
            margin-top: 16px;
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            background: var(--accent);
            color: #fff;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
        }
        .result-item {
            padding: 14px;
            border-radius: 10px;
            background: rgba(34, 197, 94, 0.14);
            border: 1px solid #22c55e;
            margin-top: 12px;
        }
        .spacer { height: 320px; display: flex; align-items: center; justify-content: center; color: var(--muted); }
    </style>
</head>
<body>
    <div class="container">
        <span class="badge">Controlado ao vivo por PHP + chrome-php/chrome</span>
        <h1>Demonstração Interativa</h1>

        <div class="card">
            <h2>1. Preenchimento automático de formulário</h2>
            <label for="nome">Nome</label>
            <input id="nome" type="text" placeholder="Digite seu nome...">

            <label for="email">E-mail</label>
            <input id="email" type="email" placeholder="Digite seu e-mail...">

            <label for="mensagem">Mensagem</label>
            <textarea id="mensagem" rows="3" placeholder="Escreva uma mensagem..."></textarea>

            <button id="btn-enviar" type="button">Adicionar Registro</button>
            <div id="resultados"></div>
        </div>

        <div class="spacer">Role para baixo para ver a próxima ação...</div>

        <div class="card">
            <h2>2. Ação após rolagem</h2>
            <p>Clique no botão abaixo para alternar o tema da página:</p>
            <button id="btn-tema" type="button">Alternar Tema Escuro</button>
            <p id="status-tema" style="margin-top: 12px; color: var(--muted);">Tema atual: Claro</p>
        </div>
    </div>

    <script>
        document.getElementById('btn-enviar').addEventListener('click', () => {
            const nome = document.getElementById('nome').value;
            const email = document.getElementById('email').value;
            const mensagem = document.getElementById('mensagem').value;
            const box = document.getElementById('resultados');
            box.innerHTML = `<div class="result-item">
                <strong>Registro adicionado com sucesso!</strong><br>
                Nome: ${nome}<br>
                E-mail: ${email}<br>
                Mensagem: ${mensagem}
            </div>`;
        });

        document.getElementById('btn-tema').addEventListener('click', () => {
            const isDark = document.body.classList.toggle('dark');
            document.getElementById('status-tema').textContent = 'Tema atual: ' + (isDark ? 'Escuro' : 'Claro');
        });
    </script>
</body>
</html>
HTML;

$browserFactory = new BrowserFactory();

echo "Abrindo Chrome em modo visível...\n";

$browser = $browserFactory->createBrowser([
    'headless' => false,
    'windowSize' => [1200, 820],
    'connectionDelay' => 0.15,
]);

try {
    $page = $browser->createPage();
    $page->setHtml($html);

    // Configura velocidade de digitação (ms por tecla) para ficar bem visível
    $page->keyboard()->setKeyInterval(55);

    sleep(1);

    echo "Preenchendo campo Nome...\n";
    $page->mouse()->find('#nome')->click();
    $page->keyboard()->typeText('Felipe');
    sleep(1);

    echo "Preenchendo campo E-mail...\n";
    $page->mouse()->find('#email')->click();
    $page->keyboard()->typeText('felipe@exemplo.com');
    sleep(1);

    echo "Preenchendo campo Mensagem...\n";
    $page->mouse()->find('#mensagem')->click();
    $page->keyboard()->typeText('Controlando o Chrome ao vivo com PHP!');
    sleep(1);

    echo "Clicando em Adicionar Registro...\n";
    $page->mouse()->find('#btn-enviar')->click();
    sleep(2);

    echo "Rolando a página para baixo...\n";
    $page->mouse()->scrollDown(450);
    sleep(1);

    echo "Clicando em Alternar Tema Escuro...\n";
    $page->mouse()->find('#btn-tema')->click();
    sleep(1);

    $screenshotPath = $outputDir . '/interactive-result.png';
    $page->screenshot(['format' => 'png'])->saveToFile($screenshotPath);
    echo "Screenshot salvo em: {$screenshotPath}\n";

    echo "Aguardando 4 segundos antes de fechar...\n";
    sleep(4);
} finally {
    $browser->close();
    echo "Navegador fechado.\n";
}
