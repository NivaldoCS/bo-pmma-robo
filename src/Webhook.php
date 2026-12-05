<?php
declare(strict_types=1);

/** Decide a resposta HTTP do webhook. Separado do index.php para poder testar. */
final class Webhook
{
    /** @return array{status:int, corpo:string, mensagens:array} */
    public static function tratar(string $metodo, array $get, string $corpo, string $assinatura, array $cfg): array
    {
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
    public static function responder(array $mensagens, Armazem $armazem, array $cfg): array
    {
        $saida = [];
        $conversa = new Conversa($armazem, $cfg);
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
     */
    public static function enviar(array $pares, Limite $limite, callable $enviar): int
    {
        $enviadas = 0;
        foreach ($pares as [$para, $texto]) {
            $partes = WhatsApp::dividir($texto);
            $r = $limite->reservar(count($partes));
            if ($r === 'aviso') { $enviar($para, Limite::AVISO); return $enviadas + 1; }
            if ($r === 'parado') return $enviadas;
            foreach ($partes as $parte) { $enviar($para, $parte); $enviadas++; }
        }
        return $enviadas;
    }
}
