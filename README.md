# Exemplo com `chrome-php/chrome`

Projeto de demonstração usando a biblioteca [chrome-php/chrome](https://github.com/chrome-php/chrome) para controlar o Google Chrome/Chromium via PHP (Chrome DevTools Protocol).

## Requisitos

- PHP 8.1+ com a extensão `sockets` habilitada (`extension=sockets` no `php.ini`)
- Composer
- Google Chrome ou Chromium instalado

> **Dica no Windows:** se `extension=sockets` não estiver habilitada no seu `php.ini`, você pode habilitá-la removendo o `;` de `;extension=sockets` no `php.ini` ou executar os scripts passando `-d extension=sockets` na linha de comando.

## Exemplos incluídos

### 1. Navegação, extração de dados, screenshot e PDF (`example.php`)

Acessa uma URL, extrai título/headings/links via JavaScript (`evaluate`) e via DOM API (`dom()->querySelector`), gera um screenshot (`output/screenshot.png`) e um PDF (`output/page.pdf`).

```powershell
# Usando a URL padrão (https://example.com)
php -d extension=sockets example.php

# Passando outra URL
php -d extension=sockets example.php https://www.php.net

# Abrindo o Chrome em modo visível (não-headless)
php -d extension=sockets example.php https://example.com --visible
```

### 2. HTML customizado para PDF e imagem (`examples/html-to-pdf.php`)

Renderiza um HTML/CSS local com `setHtml()` e gera `output/relatorio.pdf` e `output/relatorio.png`.

```powershell
php -d extension=sockets examples/html-to-pdf.php
```

### 3. Demonstração interativa em modo visível (`examples/interactive-visible.php`)

Abre o Chrome visível (`headless => false`), digita texto letra por letra em um formulário, clica em botões, rola a página, alterna o tema e salva `output/interactive-result.png`.

```powershell
php -d extension=sockets examples/interactive-visible.php
```

## Variável de ambiente opcional

Caso o executável do Chrome não seja encontrado automaticamente, defina `CHROME_PATH`:

```powershell
$env:CHROME_PATH = "C:\Program Files\Google\Chrome\Application\chrome.exe"
```
