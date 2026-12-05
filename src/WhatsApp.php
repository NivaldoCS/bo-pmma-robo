<?php
declare(strict_types=1);

/** Comunicação com a WhatsApp Cloud API (Meta): assinatura, leitura das mensagens e envio de texto. */
final class WhatsApp
{
    public const LIMITE = 4000; // a Meta aceita até 4096 caracteres por mensagem

    public static function assinaturaValida(string $corpo, string $cabecalho, string $appSecret): bool
    {
        if ($appSecret === '' || $cabecalho === '') return false;
        return hash_equals('sha256=' . hash_hmac('sha256', $corpo, $appSecret), trim($cabecalho));
    }

    /** Só dígitos. Para o Brasil, compara com e sem o 9 depois do DDD (a Meta às vezes manda sem). */
    public static function autorizado(string $numero, array $lista): bool
    {
        $alvo = self::variantes($numero);
        foreach ($lista as $n) {
            if (array_intersect($alvo, self::variantes((string) $n))) return true;
        }
        return false;
    }

    private static function variantes(string $n): array
    {
        $d = preg_replace('/\D/', '', $n) ?? '';
        if ($d === '') return [];
        $v = [$d];
        if (preg_match('/^55(\d{2})9(\d{8})$/', $d, $m)) $v[] = "55{$m[1]}{$m[2]}";
        elseif (preg_match('/^55(\d{2})(\d{8})$/', $d, $m)) $v[] = "55{$m[1]}9{$m[2]}";
        return $v;
    }

    /** Extrai as mensagens do JSON do webhook: [id, de, tipo (texto|localizacao|outro), texto, lat, lon]. */
    public static function mensagens(array $payload): array
    {
        $saida = [];
        foreach ($payload['entry'] ?? [] as $entrada) {
            foreach ($entrada['changes'] ?? [] as $mudanca) {
                if (($mudanca['field'] ?? '') !== 'messages') continue;
                foreach ($mudanca['value']['messages'] ?? [] as $m) {
                    $tipo = $m['type'] ?? '';
                    $item = ['id' => (string) ($m['id'] ?? ''), 'de' => (string) ($m['from'] ?? ''), 'tipo' => 'outro', 'texto' => ''];
                    if ($tipo === 'text') {
                        $item['tipo'] = 'texto';
                        $item['texto'] = (string) ($m['text']['body'] ?? '');
                    } elseif ($tipo === 'location') {
                        $item['tipo'] = 'localizacao';
                        $item['lat'] = (string) ($m['location']['latitude'] ?? '');
                        $item['lon'] = (string) ($m['location']['longitude'] ?? '');
                    } elseif ($tipo === 'interactive' || $tipo === 'button') {
                        $item['tipo'] = 'texto';
                        $item['texto'] = (string) ($m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? '');
                    }
                    if ($item['id'] !== '' && $item['de'] !== '') $saida[] = $item;
                }
            }
        }
        return $saida;
    }

    /** Quebra textos longos em pedaços de até LIMITE caracteres, nas quebras de linha. */
    public static function dividir(string $texto): array
    {
        if (mb_strlen($texto) <= self::LIMITE) return [$texto];
        $partes = [];
        $atual = '';
        foreach (explode("\n", $texto) as $linha) {
            while (mb_strlen($linha) > self::LIMITE) {
                if ($atual !== '') { $partes[] = $atual; $atual = ''; }
                $partes[] = mb_substr($linha, 0, self::LIMITE);
                $linha = mb_substr($linha, self::LIMITE);
            }
            $candidato = $atual === '' ? $linha : $atual . "\n" . $linha;
            if (mb_strlen($candidato) > self::LIMITE) { $partes[] = $atual; $atual = $linha; }
            else $atual = $candidato;
        }
        if ($atual !== '') $partes[] = $atual;
        return $partes;
    }

    public function __construct(private string $token, private string $idNumero, private string $versao = 'v23.0')
    {
    }

    public function enviarTexto(string $para, string $texto): bool
    {
        $ok = true;
        foreach (self::dividir($texto) as $parte) {
            $ok = $this->post([
                'messaging_product' => 'whatsapp',
                'to' => $para,
                'type' => 'text',
                'text' => ['body' => $parte, 'preview_url' => false],
            ]) && $ok;
        }
        return $ok;
    }

    /** Envia um PDF: sobe o arquivo para a Meta e manda como documento. */
    public function enviarDocumento(string $para, string $bytes, string $nome, string $legenda = ''): bool
    {
        $url = 'https://graph.facebook.com/' . rawurlencode($this->versao) . '/' . rawurlencode($this->idNumero) . '/media';
        $tmp = null;
        if (class_exists('CURLStringFile')) {
            $arquivo = new CURLStringFile($bytes, $nome, 'application/pdf');
        } else {
            $tmp = tempnam(sys_get_temp_dir(), 'bo');
            file_put_contents($tmp, $bytes);
            $arquivo = new CURLFile($tmp, 'application/pdf', $nome);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token],
            CURLOPT_POSTFIELDS => ['messaging_product' => 'whatsapp', 'type' => 'application/pdf', 'file' => $arquivo],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ]);
        $resp = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($tmp !== null) { @file_put_contents($tmp, str_repeat("\0", strlen($bytes))); @unlink($tmp); }
        $id = is_string($resp) ? (json_decode($resp, true)['id'] ?? '') : '';
        if ($codigo < 200 || $codigo >= 300 || $id === '') {
            $erro = is_string($resp) ? (json_decode($resp, true)['error']['code'] ?? '?') : 'rede';
            error_log("bo-pmma-robo: upload do PDF falhou (HTTP {$codigo}, erro {$erro})");
            return false;
        }
        return $this->post([
            'messaging_product' => 'whatsapp', 'to' => $para, 'type' => 'document',
            'document' => ['id' => $id, 'filename' => $nome, 'caption' => $legenda],
        ]);
    }

    private function post(array $dados): bool
    {
        $url = 'https://graph.facebook.com/' . rawurlencode($this->versao) . '/' . rawurlencode($this->idNumero) . '/messages';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($dados, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $resp = curl_exec($ch);
        $codigo = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($codigo < 200 || $codigo >= 300) {
            // só o código e o tipo do erro, nunca o conteúdo da mensagem
            $erro = is_string($resp) ? (json_decode($resp, true)['error']['code'] ?? '?') : 'rede';
            error_log("bo-pmma-robo: envio falhou (HTTP {$codigo}, erro {$erro})");
            return false;
        }
        return true;
    }
}
