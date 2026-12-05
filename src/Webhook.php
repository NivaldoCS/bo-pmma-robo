<?php
declare(strict_types=1);

/** Decide a resposta HTTP do webhook. Separado do index.php para poder testar. */
final class Webhook
{
    /** @return array{status:int, corpo:string, mensagens:array} */
    public static function tratar(string $metodo, array $get, string $corpo, string $assinatura, array $cfg): array
    {
        if ($metodo === 'GET' && array_key_exists('privacidade', $get)) {
            return ['status' => 200, 'corpo' => self::privacidade($cfg), 'mensagens' => [], 'tipo' => 'text/html; charset=utf-8'];
        }
        if ($metodo === 'GET') {
            // verificação da Meta ao cadastrar o webhook
            $modo = (string) ($get['hub_mode'] ?? $get['hub.mode'] ?? '');
            $token = (string) ($get['hub_verify_token'] ?? $get['hub.verify_token'] ?? '');
            $desafio = (string) ($get['hub_challenge'] ?? $get['hub.challenge'] ?? '');
            $esperado = (string) ($cfg['token_verificacao'] ?? '');
            if ($modo === 'subscribe' && $esperado !== '' && hash_equals($esperado, $token) && preg_match('/^[A-Za-z0-9_-]{1,100}$/', $desafio)) {
                return ['status' => 200, 'corpo' => $desafio, 'mensagens' => []];
            }
            return ['status' => 403, 'corpo' => '', 'mensagens' => []];
        }
        if ($metodo !== 'POST') return ['status' => 405, 'corpo' => '', 'mensagens' => []];
        if (strlen($corpo) > 200000 || !WhatsApp::assinaturaValida($corpo, $assinatura, (string) ($cfg['app_secret'] ?? ''))) {
            return ['status' => 403, 'corpo' => '', 'mensagens' => []];
        }
        $payload = json_decode($corpo, true);
        if (!is_array($payload)) return ['status' => 400, 'corpo' => '', 'mensagens' => []];
        $autorizados = (array) ($cfg['numeros_autorizados'] ?? []);
        $mensagens = array_values(array_filter(
            WhatsApp::mensagens($payload),
            fn ($m) => WhatsApp::autorizado($m['de'], $autorizados) // outros números: ignorados, sem resposta
        ));
        return ['status' => 200, 'corpo' => 'ok', 'mensagens' => $mensagens];
    }

    /** Processa as mensagens autorizadas e devolve [[para, texto], ...] a enviar. */
    public static function responder(array $mensagens, Armazem $armazem, array $cfg, ?callable $gerarPdf = null): array
    {
        $saida = [];
        $conversa = new Conversa($armazem, $cfg, null, $gerarPdf);
        foreach ($mensagens as $m) {
            if ($armazem->jaVisto($m['id'])) continue;
            foreach ($conversa->processar($m['de'], $m) as $texto) $saida[] = [$m['de'], $texto];
        }
        return $saida;
    }

    /**
     * Envia respeitando o limite mensal. Cada pedaço de texto conta como 1 mensagem.
     * Quando o limite acaba, manda um único aviso e para até o próximo mês.
     * @param callable(string,string):bool $enviar
     * @param callable(string,array):bool|null $enviarDoc
     */
    public static function enviar(array $pares, Limite $limite, callable $enviar, ?callable $enviarDoc = null): int
    {
        $enviadas = 0;
        foreach ($pares as [$para, $texto]) {
            if (is_array($texto)) {
                $r = $limite->reservar(1);
                if ($r === 'aviso') { $enviar($para, Limite::AVISO); return $enviadas + 1; }
                if ($r === 'parado') return $enviadas;
                if ($enviarDoc && !$enviarDoc($para, $texto)) $enviar($para, '⚠️ Não consegui enviar o PDF. Tente de novo mandando *ver* ou corrija um campo para gerar outra vez.');
                $enviadas++;
                continue;
            }
            $partes = WhatsApp::dividir($texto);
            $r = $limite->reservar(count($partes));
            if ($r === 'aviso') { $enviar($para, Limite::AVISO); return $enviadas + 1; }
            if ($r === 'parado') return $enviadas;
            foreach ($partes as $parte) { $enviar($para, $parte); $enviadas++; }
        }
        return $enviadas;
    }

    /** Página pública de política de privacidade (exigida pela Meta para publicar o app). */
    public static function privacidade(array $cfg): string
    {
        $h = (int) ($cfg['expira_horas'] ?? 6);
        $contato = trim((string) ($cfg['contato'] ?? ''));
        $linhaContato = $contato !== ''
            ? 'Dúvidas ou pedidos de exclusão: <strong>' . htmlspecialchars($contato, ENT_QUOTES, 'UTF-8') . '</strong>.'
            : 'Dúvidas ou pedidos de exclusão: fale com o responsável pelo número do robô.';
        return <<<HTML
<!DOCTYPE html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Política de privacidade – Robô do BO</title>
<style>body{font-family:system-ui,sans-serif;max-width:720px;margin:2rem auto;padding:0 1rem;line-height:1.55;color:#1d2733}h1{font-size:1.5rem}h2{font-size:1.1rem;margin-top:1.6rem}</style></head>
<body>
<h1>Política de privacidade – Robô do BO</h1>
<p>Este robô de WhatsApp é uma ferramenta de uso pessoal que ajuda a montar o texto de relatórios de ocorrência. Ele não é aberto ao público: só conversa com números previamente autorizados e ignora qualquer outro.</p>
<h2>Quais dados são tratados</h2>
<p>Somente o que o usuário autorizado envia na conversa (texto e, se ele quiser, a localização) para montar o relatório. Áudio, foto e documentos não são aceitos nem guardados.</p>
<h2>Por quanto tempo</h2>
<p>O relatório em andamento fica guardado de forma cifrada apenas enquanto está sendo preenchido. Ele é apagado quando o usuário encerra (<em>ok</em>) ou cancela (<em>cancelar</em>), ou automaticamente após {$h} horas sem mensagens. Os registros técnicos do servidor não contêm o conteúdo das mensagens.</p>
<h2>Com quem é compartilhado</h2>
<p>Com ninguém. As mensagens passam pela plataforma WhatsApp (Meta), que faz a entrega, e pelo servidor de hospedagem onde o robô funciona. Não há venda, publicidade nem uso para outros fins.</p>
<h2>Exclusão de dados</h2>
<p>Para apagar na hora tudo o que estiver guardado, envie <strong>cancelar</strong> ao robô. Sem isso, os dados somem sozinhos no prazo acima. {$linhaContato}</p>
</body></html>
HTML;
    }

    /**
     * Linha de diagnóstico de um POST, sem conteúdo de mensagem: hora, resultado,
     * quantas mensagens vieram, quantas autorizadas e o final (4 dígitos) dos números recusados.
     */
    public static function diagnostico(string $metodo, string $corpo, string $assinatura, array $cfg, array $r): string
    {
        if ($metodo !== 'POST') return '';
        $motivo = 'ok';
        if ($r['status'] === 403) $motivo = $assinatura === '' ? 'sem assinatura' : 'assinatura nao confere (app_secret?)';
        elseif ($r['status'] === 400) $motivo = 'json invalido';
        $todas = [];
        $p = json_decode($corpo, true);
        if (is_array($p)) $todas = WhatsApp::mensagens($p);
        $recusados = [];
        foreach ($todas as $m) {
            if (!WhatsApp::autorizado($m['de'], (array) ($cfg['numeros_autorizados'] ?? []))) $recusados[] = '...' . substr($m['de'], -4);
        }
        $eventos = is_array($p) ? count($p['entry'][0]['changes'] ?? []) : 0;
        return sprintf("%s | HTTP %d | %s | eventos %d | mensagens %d | autorizadas %d%s\n",
            gmdate('Y-m-d H:i:s') . 'Z', $r['status'], $motivo, $eventos, count($todas), count($r['mensagens']),
            $recusados ? ' | recusados ' . implode(',', $recusados) : '');
    }
}
