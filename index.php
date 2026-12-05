<?php
declare(strict_types=1);

// Robô do BO PMMA – webhook da WhatsApp Cloud API.
// Não mostra página nenhuma: só responde à Meta, e só conversa com os números autorizados.

ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

require __DIR__ . '/src/Rotulos.php';
require __DIR__ . '/src/Relatorio.php';
require __DIR__ . '/src/Armazem.php';
require __DIR__ . '/src/Conversa.php';
require __DIR__ . '/src/WhatsApp.php';
require __DIR__ . '/src/Webhook.php';
require __DIR__ . '/src/Limite.php';
require __DIR__ . '/src/Verificador.php';

// config fora da pasta pública, se existir; senão, ao lado (protegida pelo .htaccess)
$arqConfig = is_file(__DIR__ . '/../bo-pmma-robo-config.php') ? __DIR__ . '/../bo-pmma-robo-config.php' : __DIR__ . '/config.php';
if (!is_file($arqConfig)) { http_response_code(503); exit; }
$cfg = require $arqConfig;
if (!is_array($cfg)) { http_response_code(503); exit; }
date_default_timezone_set((string) ($cfg['fuso'] ?? 'America/Fortaleza'));

// verificação junto à Meta (só com o token de verificação)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && Verificador::permitido($_GET, $cfg)) {
    header('Content-Type: text/plain; charset=utf-8');
    echo Verificador::executar($_GET, $cfg, Verificador::httpReal($cfg));
    exit;
}

try {
    $corpo = (string) file_get_contents('php://input');
    $assinatura = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
    $r = Webhook::tratar($_SERVER['REQUEST_METHOD'] ?? 'GET', $_GET, $corpo, $assinatura, $cfg);

    // diagnóstico (sem conteúdo das mensagens, últimas 50 linhas); desligue com 'diagnostico' => false
    if ($cfg['diagnostico'] ?? true) {
        $linha = Webhook::diagnostico($_SERVER['REQUEST_METHOD'] ?? 'GET', $corpo, $assinatura, $cfg, $r);
        if ($linha !== '') {
            $arqDiag = (string) ($cfg['pasta_dados'] ?? __DIR__ . '/dados') . '/diagnostico.txt';
            $linhas = is_file($arqDiag) ? array_slice(file($arqDiag) ?: [], -49) : [];
            @file_put_contents($arqDiag, implode('', $linhas) . $linha, LOCK_EX);
        }
    }

    // responde logo à Meta (ela reenvia se demorar) e processa depois
    http_response_code($r['status']);
    header('Content-Type: ' . ($r['tipo'] ?? 'text/plain; charset=utf-8'));
    echo $r['corpo'];
    if (!$r['mensagens']) exit;
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    else { header('Content-Length: ' . strlen($r['corpo'])); header('Connection: close'); @ob_end_flush(); flush(); }
    ignore_user_abort(true);

    $pasta = (string) ($cfg['pasta_dados'] ?? __DIR__ . '/dados');
    $armazem = new Armazem($pasta, (string) $cfg['app_secret'], (int) ($cfg['expira_horas'] ?? 6) * 3600);
    $armazem->limpar();
    $zap = new WhatsApp((string) $cfg['token_acesso'], (string) $cfg['id_numero'], (string) ($cfg['graph_versao'] ?? 'v23.0'));
    $limite = new Limite($pasta . '/limite.json', (int) ($cfg['limite_mensal'] ?? 900));
    Webhook::enviar(Webhook::responder($r['mensagens'], $armazem, $cfg), $limite, fn ($para, $texto) => $zap->enviarTexto($para, $texto));
} catch (Throwable $e) {
    // sem conteúdo da conversa no registro
    error_log('bo-pmma-robo: erro ' . get_class($e) . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
}
