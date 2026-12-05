<?php
declare(strict_types=1);

/**
 * Página de verificação (só com o token de verificação): pergunta à Meta o estado do número
 * e se a conta do WhatsApp está assinada neste app; pode assinar ou registrar o número.
 * Nunca mostra o token de acesso.
 */
final class Verificador
{
    public static function permitido(array $get, array $cfg): bool
    {
        $esperado = (string) ($cfg['token_verificacao'] ?? '');
        return $esperado !== '' && isset($get['verificar']) && hash_equals($esperado, (string) $get['verificar']);
    }

    /** @param callable(string,string,array):array $http (metodo, caminho, dados) => [codigo, json] */
    public static function executar(array $get, array $cfg, callable $http): string
    {
        $num = (string) ($cfg['id_numero'] ?? '');
        $waba = preg_replace('/\D/', '', (string) ($get['conta'] ?? $cfg['id_conta'] ?? '')) ?? '';
        $acao = (string) ($get['acao'] ?? '');
        $saida = [];

        if ($acao === 'registrar') {
            $pin = preg_replace('/\D/', '', (string) ($get['pin'] ?? '')) ?? '';
            $saida['registrar_numero'] = strlen($pin) === 6
                ? $http('POST', "/{$num}/register", ['messaging_product' => 'whatsapp', 'pin' => $pin])
                : 'informe &pin= com 6 digitos';
        }
        if ($acao === 'assinar' && $waba !== '') {
            $saida['assinar_app_na_conta'] = $http('POST', "/{$waba}/subscribed_apps", []);
        }
        $saida['numero'] = $http('GET', "/{$num}?fields=display_phone_number,verified_name,name_status,status,platform_type,code_verification_status,quality_rating,account_mode,messaging_limit_tier", []);
        if ($waba !== '') $saida['apps_assinados_na_conta'] = $http('GET', "/{$waba}/subscribed_apps", []);
        else $saida['apps_assinados_na_conta'] = 'informe &conta= (Identificacao da conta de mensagens)';
        return (string) json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function httpReal(array $cfg): callable
    {
        return function (string $metodo, string $caminho, array $dados) use ($cfg): array {
            $url = 'https://graph.facebook.com/' . rawurlencode((string) ($cfg['graph_versao'] ?? 'v23.0')) . $caminho;
            $ch = curl_init($url);
            $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . (string) ($cfg['token_acesso'] ?? ''), 'Content-Type: application/json']];
            if ($metodo === 'POST') { $op[CURLOPT_POST] = true; $op[CURLOPT_POSTFIELDS] = json_encode($dados ?: new stdClass()); }
            curl_setopt_array($ch, $op);
            $r = curl_exec($ch);
            $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ['http' => $codigo, 'resposta' => is_string($r) ? json_decode($r, true) : 'falha de rede'];
        };
    }
}
