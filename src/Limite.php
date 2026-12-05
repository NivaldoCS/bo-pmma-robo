<?php
declare(strict_types=1);

/**
 * Conta as mensagens enviadas no mês (UTC, como a Meta conta) e para antes de sair da faixa grátis.
 * Guarda só o mês e o total, nada das conversas.
 */
final class Limite
{
    public const AVISO = "⛔ O robô atingiu o limite de mensagens grátis deste mês e parou de responder para não gerar cobrança.\n"
        . "Ele volta sozinho no dia 1º. Até lá, preencha o BO direto no site.";

    public function __construct(private string $arquivo, private int $limite = 900)
    {
    }

    /** Reserva $n mensagens. Devolve 'ok', 'aviso' (acabou agora: mande só o aviso) ou 'parado'. */
    public function reservar(int $n): string
    {
        return $this->comTrava(function (array $d) use ($n) {
            if ($d['enviadas'] + $n <= $this->limite) {
                $d['enviadas'] += $n;
                return ['ok', $d];
            }
            if (!$d['avisado']) {
                // o aviso é 1 mensagem além do limite (por isso o padrão fica abaixo das 1.000 grátis)
                $d['avisado'] = true;
                $d['enviadas'] += 1;
                return ['aviso', $d];
            }
            return ['parado', $d];
        });
    }

    public function enviadasNoMes(): int
    {
        return $this->comTrava(fn (array $d) => [$d['enviadas'], $d]);
    }

    private function comTrava(callable $f)
    {
        $fp = fopen($this->arquivo, 'c+');
        if ($fp === false) throw new RuntimeException('Sem acesso ao contador');
        flock($fp, LOCK_EX);
        $d = json_decode((string) stream_get_contents($fp), true);
        $mes = gmdate('Y-m');
        if (!is_array($d) || ($d['mes'] ?? '') !== $mes) $d = ['mes' => $mes, 'enviadas' => 0, 'avisado' => false];
        [$resultado, $d] = $f($d);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($d));
        flock($fp, LOCK_UN);
        fclose($fp);
        return $resultado;
    }
}
