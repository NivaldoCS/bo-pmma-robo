<?php
declare(strict_types=1);

/**
 * Guarda a conversa em andamento de cada número, cifrada (AES-256-GCM), só pelo tempo necessário.
 * Arquivos vencidos são apagados a cada requisição. Nada de registro do conteúdo.
 */
final class Armazem
{
    private string $chave;

    public function __construct(private string $pasta, string $segredo, private int $expiraSegundos = 21600)
    {
        $this->chave = hash('sha256', 'bo-pmma-robo|dados|' . $segredo, true);
        if (!is_dir($pasta)) @mkdir($pasta, 0700, true);
    }

    private function arquivo(string $numero): string
    {
        return $this->pasta . '/c_' . substr(hash_hmac('sha256', $numero, $this->chave), 0, 32) . '.dat';
    }

    public function ler(string $numero): ?array
    {
        $arq = $this->arquivo($numero);
        if (!is_file($arq)) return null;
        if (filemtime($arq) < time() - $this->expiraSegundos) { $this->apagar($numero); return null; }
        $bruto = base64_decode((string) file_get_contents($arq), true);
        if ($bruto === false || strlen($bruto) < 29) return null;
        $iv = substr($bruto, 0, 12);
        $tag = substr($bruto, 12, 16);
        $json = openssl_decrypt(substr($bruto, 28), 'aes-256-gcm', $this->chave, OPENSSL_RAW_DATA, $iv, $tag);
        if ($json === false) return null;
        $dados = json_decode($json, true);
        return is_array($dados) ? $dados : null;
    }

    public function gravar(string $numero, array $dados): void
    {
        $iv = random_bytes(12);
        $tag = '';
        $cifrado = openssl_encrypt((string) json_encode($dados, JSON_UNESCAPED_UNICODE), 'aes-256-gcm', $this->chave, OPENSSL_RAW_DATA, $iv, $tag);
        if ($cifrado === false) throw new RuntimeException('Falha ao cifrar');
        $arq = $this->arquivo($numero);
        $tmp = $arq . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, base64_encode($iv . $tag . $cifrado), LOCK_EX);
        @chmod($tmp, 0600);
        rename($tmp, $arq);
    }

    public function apagar(string $numero): void
    {
        $arq = $this->arquivo($numero);
        if (is_file($arq)) {
            // sobrescreve antes de apagar
            @file_put_contents($arq, str_repeat("\0", (int) filesize($arq)));
            @unlink($arq);
        }
    }

    /** Apaga conversas vencidas e IDs antigos. */
    public function limpar(): void
    {
        foreach (glob($this->pasta . '/c_*.dat') ?: [] as $arq) {
            if (filemtime($arq) < time() - $this->expiraSegundos) @unlink($arq);
        }
        foreach (glob($this->pasta . '/*.tmp') ?: [] as $arq) {
            if (filemtime($arq) < time() - 300) @unlink($arq);
        }
    }

    /** A Meta pode entregar a mesma mensagem duas vezes: guarda só o hash do ID por 2 dias. */
    public function jaVisto(string $idMensagem): bool
    {
        $arq = $this->pasta . '/ids.json';
        $h = substr(hash_hmac('sha256', $idMensagem, $this->chave), 0, 24);
        $fp = fopen($arq, 'c+');
        if ($fp === false) return false;
        flock($fp, LOCK_EX);
        $ids = json_decode((string) stream_get_contents($fp), true);
        if (!is_array($ids)) $ids = [];
        $limite = time() - 172800;
        $ids = array_filter($ids, fn ($t) => $t >= $limite);
        $visto = isset($ids[$h]);
        $ids[$h] = time();
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($ids));
        flock($fp, LOCK_UN);
        fclose($fp);
        return $visto;
    }
}
