<?php
declare(strict_types=1);

/**
 * Campos que o BO exige e que o relatório do grupo não traz.
 * O robô pergunta só os que faltam, num único modelo para copiar e preencher.
 */
final class BoComplemento
{
    /** chave => [rótulo no modelo, dica] */
    public const CAMPOS = [
        'tipo'        => ['TIPO', '1 comunicação · 2 prisão/apreensão · 3 TCO · 4 acidente de trânsito · 5 BOA · 6 outros'],
        'ambiente'    => ['AMBIENTE', 'interior ou via pública'],
        'comunicacao' => ['COMUNICAÇÃO', 'dd/mm hh:mm ( = repete a do fato)'],
        'atendimento' => ['ATENDIMENTO', 'dd/mm hh:mm'],
        'fechamento'  => ['FECHAMENTO', 'dd/mm hh:mm ou agora'],
        'fotografado' => ['FOTOGRAFADO', 'sim ou não'],
        'pc_acionada' => ['PC ACIONADA', 'Polícia Civil foi acionada? sim/não'],
        'pc_no_local' => ['PC NO LOCAL', 'sim/não'],
        'ic_no_local' => ['IC NO LOCAL', 'Criminalística no local? sim/não'],
        'disparo'     => ['DISPARO', 'não, ou sim e a quantidade (ex.: sim 2)'],
        'objetos'     => ['SITUAÇÃO DOS OBJETOS', 'apreendido, furtado, roubado, perdido, encontrado ou recuperado'],
    ];
    private const PADROES = [
        'tipo' => 'TIPOS?( DE (DOCUMENTO|OCORRENCIA|BO))?', 'ambiente' => 'AMBIENTE|LOCAL DO FATO E',
        'comunicacao' => 'COMUNICACAO|DATA\/HORA DA COMUNICACAO', 'atendimento' => 'ATENDIMENTO', 'fechamento' => 'FECHAMENTO|ENCERRAMENTO',
        'fotografado' => 'FOTOGRAFAD[OA]S?', 'pc_acionada' => 'PC ACIONADA|POLICIA CIVIL ACIONADA', 'pc_no_local' => 'PC NO LOCAL|POLICIA CIVIL NO LOCAL',
        'ic_no_local' => 'IC NO LOCAL|CRIMINALISTICA( NO LOCAL)?|PERICIA( NO LOCAL)?', 'disparo' => 'DISPAROS?( DE ARMA DE FOGO)?',
        'objetos' => 'SITUACAO DOS OBJETOS|OBJETOS? SITUACAO|PARTICIPACAO DOS OBJETOS',
    ];
    private const TIPOS = ['1' => 'comunicacao', '2' => 'prisao_apreensao', '3' => 'termo_circunstanciado', '4' => 'acidente_transito', '5' => 'boa', '6' => 'outros'];

    /** Quais complementos ainda faltam. $bo = respostas já dadas. */
    public static function pendentes(array $secoes, array $bo): array
    {
        $f = [];
        if (empty($bo['bo_tipos'])) $f[] = 'tipo';
        if (empty($bo['bo_ambiente'])) $f[] = 'ambiente';
        foreach (['comunicacao', 'atendimento', 'fechamento'] as $k) {
            $d = $bo["bo_{$k}"] ?? [];
            if (empty($d['data']) || empty($d['hora'])) $f[] = $k;
        }
        foreach (['fotografado', 'pc_acionada', 'pc_no_local', 'ic_no_local', 'disparo'] as $k) {
            if (empty($bo['bo_sn'][$k])) $f[] = $k;
        }
        if (($bo['bo_sn']['disparo'] ?? '') === 'sim' && trim((string) ($bo['bo_disparo_qtd'] ?? '')) === '' && !in_array('disparo', $f, true)) $f[] = 'disparo';
        if (trim((string) ($secoes['objetos'] ?? '')) !== '' && empty($bo['bo_objetos_participacao'])) {
            foreach (array_filter(array_map('trim', explode("\n", (string) $secoes['objetos']))) as $l) {
                if (!preg_match('/\((apreendid|furtad|roubad|perdid|encontrad|recuperad)/iu', $l)) { $f[] = 'objetos'; break; }
            }
        }
        return $f;
    }

    public static function modelo(array $chaves, array $secoesFaltando = []): string
    {
        $l = [];
        foreach ($secoesFaltando as $k) $l[] = Rotulos::rotulo($k) . ':';
        foreach ($chaves as $k) $l[] = self::CAMPOS[$k][0] . ':';
        return implode("\n", $l);
    }

    public static function explicacao(array $chaves): string
    {
        $l = [];
        foreach ($chaves as $k) $l[] = '• *' . self::CAMPOS[$k][0] . '*: ' . self::CAMPOS[$k][1];
        return implode("\n", $l);
    }

    public static function identificar(string $linha): ?array
    {
        $p = mb_strpos($linha, ':');
        if ($p === false) return null;
        $n = trim(Rotulos::normalizar(mb_substr($linha, 0, $p)), ' .-');
        foreach (self::PADROES as $k => $pad) {
            if (preg_match('/^(' . $pad . ')$/u', $n)) return [$k, trim(mb_substr($linha, $p + 1))];
        }
        return null;
    }

    /**
     * Lê as respostas. Devolve [respostas (bo_*), erros [chave => msg], chaves reconhecidas].
     * $fato = ['data'=>..,'hora'=>..] para o "=".
     */
    public static function analisar(string $texto, array $bo, array $fato, DateTimeImmutable $agora): array
    {
        $erros = []; $vistos = [];
        foreach (preg_split('/\r\n|\r|\n/', $texto) ?: [] as $linha) {
            $id = self::identificar($linha);
            if ($id === null) continue;
            [$k, $v] = $id;
            $vistos[] = $k;
            $n = trim(Rotulos::normalizar($v), ' .');
            if ($v === '') continue;
            switch ($k) {
                case 'tipo':
                    $tipos = [];
                    foreach (preg_split('/[\s,;\/+e]+/u', $n) ?: [] as $p) {
                        if (isset(self::TIPOS[$p])) $tipos[] = self::TIPOS[$p];
                    }
                    $mapa = ['COMUNICACAO' => 'comunicacao', 'PRISAO' => 'prisao_apreensao', 'APREENSAO' => 'prisao_apreensao', 'FLAGRANTE' => 'prisao_apreensao', 'TCO' => 'termo_circunstanciado', 'TERMO' => 'termo_circunstanciado', 'ACIDENTE' => 'acidente_transito', 'BOA' => 'boa', 'OUTRO' => 'outros'];
                    foreach ($mapa as $pal => $t) if (str_contains($n, $pal)) $tipos[] = $t;
                    $tipos = array_values(array_unique($tipos));
                    if ($tipos) $bo['bo_tipos'] = $tipos; else $erros[$k] = "Não entendi o TIPO \"{$v}\". Use o número (1 a 6).";
                    if (in_array('outros', $tipos, true) && preg_match('/outros?\s*[-:(]?\s*(.+)$/iu', $v, $m) && !preg_match('/^\d/', trim($m[1]))) $bo['bo_tipo_outros'] = trim($m[1], ' )');
                    break;
                case 'ambiente':
                    if (str_contains($n, 'INTERIOR') || str_contains($n, 'DENTRO') || str_contains($n, 'RESID')) $bo['bo_ambiente'] = 'interior';
                    elseif (str_contains($n, 'VIA') || str_contains($n, 'RUA') || str_contains($n, 'PUBLIC')) $bo['bo_ambiente'] = 'via_publica';
                    else $erros[$k] = 'No AMBIENTE responda *interior* ou *via pública*.';
                    break;
                case 'comunicacao': case 'atendimento': case 'fechamento':
                    $d = self::dataHora($v, $fato, $agora);
                    if ($d === null) $erros[$k] = '⚠️ Não entendi ' . self::CAMPOS[$k][0] . " \"{$v}\". Use dd/mm hh:mm, *=* ou *agora*.";
                    else $bo["bo_{$k}"] = $d;
                    break;
                case 'disparo':
                    if (preg_match('/^(NAO|N|NENHUM)/', $n)) { $bo['bo_sn']['disparo'] = 'nao'; $bo['bo_disparo_qtd'] = ''; }
                    elseif (preg_match('/^(SIM|S)\b\D*(\d+)?/', $n, $m) || preg_match('/^(\d+)$/', $n, $m)) {
                        $bo['bo_sn']['disparo'] = 'sim';
                        $q = $m[2] ?? (ctype_digit($m[1]) ? $m[1] : '');
                        if ($q !== '') $bo['bo_disparo_qtd'] = $q;
                    } else $erros[$k] = 'No DISPARO responda *não* ou *sim* e a quantidade.';
                    break;
                case 'objetos':
                    $ops = ['APREENDID' => 1, 'FURTAD' => 2, 'ROUBAD' => 3, 'PERDID' => 4, 'ENCONTRAD' => 5, 'RECUPERAD' => 6];
                    $ok = 0;
                    foreach ($ops as $pal => $num) if (str_contains($n, $pal)) { $ok = $num; break; }
                    if (!$ok && preg_match('/^[1-6]$/', $n)) $ok = (int) $n;
                    if ($ok) $bo['bo_objetos_participacao'] = $ok; else $erros[$k] = 'Na SITUAÇÃO DOS OBJETOS use apreendido, furtado, roubado, perdido, encontrado ou recuperado.';
                    break;
                default: // sim/não
                    if (preg_match('/^(SIM|S)\b/', $n)) $bo['bo_sn'][$k] = 'sim';
                    elseif (preg_match('/^(NAO|N)\b/', $n)) $bo['bo_sn'][$k] = 'nao';
                    else $erros[$k] = 'Em ' . self::CAMPOS[$k][0] . ' responda *sim* ou *não*.';
            }
        }
        return [$bo, $erros, array_values(array_unique($vistos))];
    }

    /** "04/12/2026 21:35", "04/12 2135", "21:35" (data do fato), "=", "agora". */
    public static function dataHora(string $v, array $fato, DateTimeImmutable $agora): ?array
    {
        $n = trim(Rotulos::normalizar($v));
        if ($n === '=' || preg_match('/^(MESMA|IGUAL|IDEM)/', $n)) {
            return ($fato['data'] ?? '') !== '' ? ['data' => $fato['data'], 'hora' => $fato['hora'] ?? ''] : null;
        }
        if ($n === 'AGORA') return ['data' => $agora->format('d/m/Y'), 'hora' => $agora->format('H:i')];
        $partes = preg_split('/\s+(?:AS\s+|A\s+)?/u', $n) ?: [];
        $data = null; $hora = null;
        foreach ($partes as $p) {
            if ($data === null && preg_match('/[\/\-.]/', $p) && ($d = Conversa::data($p, $agora)) !== null) { $data = $d; continue; }
            if ($hora === null && ($h = Conversa::hora($p, $agora)) !== null) { $hora = $h; continue; }
            if (in_array($p, ['HOJE', 'ONTEM'], true)) $data = Conversa::data($p, $agora);
        }
        if ($hora === null) return null;
        return ['data' => $data ?? (($fato['data'] ?? '') !== '' ? $fato['data'] : $agora->format('d/m/Y')), 'hora' => $hora];
    }
}
