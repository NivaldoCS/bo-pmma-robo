<?php
declare(strict_types=1);

// Robô do BO PMMA – webhook da WhatsApp Cloud API.
// Não mostra página nenhuma: só responde à Meta, e só conversa com os números autorizados.

ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

// config fora da pasta pública, se existir; senão, ao lado (protegida pelo .htaccess)
$arqConfig = is_file(__DIR__ . '/../bo-pmma-robo-config.php') ? __DIR__ . '/../bo-pmma-robo-config.php' : __DIR__ . '/config.php';
if (!is_file($arqConfig)) { http_response_code(503); exit; }
$cfg = require $arqConfig;
if (!is_array($cfg)) { http_response_code(503); exit; }
date_default_timezone_set((string) ($cfg['fuso'] ?? 'America/Fortaleza'));

// atualização: descompacta atualizacao.zip enviado para esta pasta (só com o token de verificação)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['atualizar']) && ($cfg['token_verificacao'] ?? '') !== ''
    && hash_equals((string) $cfg['token_verificacao'], (string) $_GET['atualizar'])) {
    header('Content-Type: text/plain; charset=utf-8');
    $zip = __DIR__ . '/atualizacao.zip';
    if (!is_file($zip)) {
        // sem ZIP: baixa os modelos em PDF que faltarem (grandes demais para o Web FTP), conferindo o SHA-256
        $modelos = ['bo.pdf' => 'b96479a426cd17b77a6bb96f5094b20d9fce8737ea3306c21d299cc7113db84d', 'envolvidos-veiculos.pdf' => 'a2dcaae90231aa11ee03e871f0c621e082f3065bb153582325e8f228ca6bd7c7'];
        if (!is_dir(__DIR__ . '/modelos')) mkdir(__DIR__ . '/modelos', 0755, true);
        foreach ($modelos as $arq => $hash) {
            $destino = __DIR__ . '/modelos/' . $arq;
            if (is_file($destino) && hash_file('sha256', $destino) === $hash) { echo "{$arq}: já instalado\n"; continue; }
            $ch = curl_init('https://raw.githubusercontent.com/NivaldoCS/bo-pmma-robo/main/modelos/' . $arq);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true]);
            $dados = curl_exec($ch);
            curl_close($ch);
            if (!is_string($dados) || hash('sha256', $dados) !== $hash) { echo "{$arq}: falhou o download (tente de novo)\n"; continue; }
            file_put_contents($destino, $dados);
            echo "{$arq}: baixado\n";
        }
        exit;
    }
    if (!class_exists('ZipArchive')) { echo "O PHP deste servidor não tem a extensão zip. Me avise.\n"; exit; }
    $z = new ZipArchive();
    if ($z->open($zip) !== true) { echo "Não consegui abrir o atualizacao.zip (arquivo incompleto?). Envie de novo.\n"; exit; }
    $ok = 0; $pulados = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $nome = (string) $z->getNameIndex($i);
        $limpo = ltrim(str_replace('\\', '/', $nome), '/');
        // nunca sobrescreve as chaves nem os dados; nada fora desta pasta
        if ($limpo === '' || str_contains($limpo, '..') || preg_match('#^(config\.php|dados/)#', $limpo) || !preg_match('#^[A-Za-z0-9_./-]+$#', $limpo)) { $pulados[] = $limpo; continue; }
        $destino = __DIR__ . '/' . $limpo;
        if (str_ends_with($limpo, '/')) { if (!is_dir($destino)) mkdir($destino, 0755, true); continue; }
        if (!is_dir(dirname($destino))) mkdir(dirname($destino), 0755, true);
        $conteudo = $z->getFromIndex($i);
        if ($conteudo === false || file_put_contents($destino . '.novo', $conteudo) === false || !rename($destino . '.novo', $destino)) { $pulados[] = $limpo; continue; }
        $ok++;
    }
    $z->close();
    unlink($zip);
    echo "Atualização concluída: {$ok} arquivos.\nAbra este mesmo endereço mais uma vez para completar.\n";
    if ($pulados) echo 'Ignorados: ' . implode(', ', $pulados) . "\n";
    exit;
}

require __DIR__ . '/src/Rotulos.php';
require __DIR__ . '/src/Relatorio.php';
require __DIR__ . '/src/Armazem.php';
require __DIR__ . '/src/Conversa.php';
require __DIR__ . '/src/WhatsApp.php';
require __DIR__ . '/src/Webhook.php';
require __DIR__ . '/src/Limite.php';
require __DIR__ . '/src/Verificador.php';
require __DIR__ . '/src/Bo/Estado.php';
require __DIR__ . '/src/Bo/Complemento.php';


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
    // gerador do PDF (bibliotecas carregadas só quando precisa)
    $gerarPdf = function (array $estadoBo): array {
        require_once __DIR__ . '/lib/fpdf/fpdf.php';
        require_once __DIR__ . '/lib/fpdi/src/autoload.php';
        require_once __DIR__ . '/src/Bo/Mapa.php';
        require_once __DIR__ . '/src/Bo/Gerador.php';
        return (new BoGerador(__DIR__ . '/modelos'))->gerar($estadoBo);
    };
    Webhook::enviar(
        Webhook::responder($r['mensagens'], $armazem, $cfg, $gerarPdf),
        $limite,
        fn ($para, $texto) => $zap->enviarTexto($para, $texto),
        fn ($para, $doc) => $zap->enviarDocumento($para, $doc['bytes'], $doc['nome'], $doc['legenda'] ?? '')
    );
} catch (Throwable $e) {
    // sem conteúdo da conversa no registro
    error_log('bo-pmma-robo: erro ' . get_class($e) . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
}
