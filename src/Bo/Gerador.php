<?php
declare(strict_types=1);

use setasign\Fpdi\Fpdi;

/**
 * Gera o PDF da ocorrência (BO + fichas dos envolvidos/veículos) sobre os modelos oficiais,
 * com as mesmas regras do site BO PMMA: ajuste de fonte, marca "X" e folha de continuação
 * quando o texto não cabe. Escreve o texto por cima do modelo (versão para impressão).
 */
final class BoGerador
{
    private const FONTE_MIN_LINHA = 6;
    private const FONTE_MULTI = [10, 9.5, 9];
    private const MARCA_CONT = ' [continua na folha de continuação]';
    private const ALTURA = 0.925; // (ascendente - descendente) da Helvetica / 1000
    private const DESC = 0.207;

    private Fpdi $pdf;
    private array $metaBo = [];
    private array $metaEnv = [];

    public function __construct(private string $pastaModelos)
    {
        $campos = json_decode((string) file_get_contents($pastaModelos . '/campos.json'), true);
        foreach ($campos['bo'] as $c) $this->metaBo[$c['n']] = $c;
        foreach ($campos['env'] as $c) $this->metaEnv[$c['n']] = $c;
    }

    /** @return array{bytes:string, nome:string, paginas:int, fichas:array} */
    public function gerar(array $estado): array
    {
        $this->pdf = new Fpdi('P', 'pt');
        $this->pdf->SetAutoPageBreak(false);
        $this->pdf->SetTitle($this->enc('Documento de ocorrência - PMMA'));
        $this->pdf->SetCreator('bo-pmma-robo');

        // BO
        $map = BoMapa::mapearBO($estado, $this->metaBo);
        $r = $this->preencher($this->pastaModelos . '/bo.pdf', $this->metaBo, $map);
        $secoes = [];
        foreach ($r['continuacoes'] as $c) if ($c['campo'] === 'relato') $secoes[] = ['titulo' => '5 - RELATO POLICIAL DO OCORRIDO (continuação)', 'paragrafos' => [$c['texto']]];
        if ($map['objetosExtras']) {
            $secoes[] = ['titulo' => '6 - DADOS DOS OBJETOS (continuação)', 'paragrafos' => array_map(fn ($t, $i) => (6 + $i) . '. ' . $t, $map['objetosExtras'], array_keys($map['objetosExtras']))];
        }
        foreach ($r['continuacoes'] as $c) if ($c['campo'] !== 'relato') $secoes[] = ['titulo' => $c['titulo'] ?? $c['campo'], 'paragrafos' => [$c['texto']]];
        if ($map['atendentesExtras']) $secoes[] = ['titulo' => '8 - ATENDENTE DA OCORRÊNCIA (continuação) - posto/graduação, matrícula e nome', 'assinaturas' => $map['atendentesExtras']];
        if ($r['excedentes']) $secoes[] = ['titulo' => 'CAMPOS COM TEXTO MAIOR QUE O ESPAÇO DO FORMULÁRIO (marcados com …*)', 'paragrafos' => array_map(fn ($e) => "{$e['campo']}: {$e['texto']}", $r['excedentes'])];
        if ($secoes) $this->continuacao('FOLHA DE CONTINUAÇÃO - BOLETIM DE OCORRÊNCIA', $this->identificacao($estado), $secoes);

        // fichas
        $fichas = [];
        foreach (BoMapa::planejarFichas($estado) as $f) {
            $m = BoMapa::mapearFicha($estado, $f['envolvido'], $f['veiculo']);
            $r = $this->preencher($this->pastaModelos . '/envolvidos-veiculos.pdf', $this->metaEnv, $m);
            $fichas[] = $f['rotulo'];
            $sec = [];
            foreach ($r['continuacoes'] as $c) {
                $sec[] = ['titulo' => $c['campo'] === 'relato_texto' ? 'RELATO INDIVIDUAL (continuação)' : ($c['titulo'] ?? $c['campo']), 'paragrafos' => [$c['texto']]];
            }
            if ($r['excedentes']) $sec[] = ['titulo' => 'CAMPOS COM TEXTO MAIOR QUE O ESPAÇO DO FORMULÁRIO (marcados com …*)', 'paragrafos' => array_map(fn ($e) => "{$e['campo']}: {$e['texto']}", $r['excedentes'])];
            if ($sec) {
                $id = $this->identificacao($estado);
                $id[0] .= '  -  Ficha ' . $f['rotulo'];
                $this->continuacao('FOLHA DE CONTINUAÇÃO - DOS ENVOLVIDOS E DOS VEÍCULOS', $id, $sec);
            }
        }
        return ['bytes' => $this->pdf->Output('S'), 'nome' => BoMapa::nomeArquivo($estado), 'paginas' => $this->pdf->PageNo(), 'fichas' => $fichas];
    }

    // ---------------------------------------------------------------- texto

    public function enc(string $s): string
    {
        $s = strtr($s, ['‐' => '-', '‑' => '-', '−' => '-', "\u{00A0}" => ' ', "\u{2009}" => ' ', "\u{200B}" => '', "\u{FEFF}" => '', "\t" => ' ']);
        $r = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s);
        return $r === false ? (string) preg_replace('/[^\x20-\x7E]/', '', $s) : $r;
    }

    private function largura(string $s, float $t): float
    {
        $this->pdf->SetFont('Helvetica', '', $t);
        return $this->pdf->GetStringWidth($this->enc($s));
    }

    private function cabeLinha(string $s, float $t, array $r): bool { return $this->largura($s, $t) <= ($r[2] - $r[0]) - 4; }

    private function quebrar(string $texto, float $t, float $larg): array
    {
        $linhas = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $texto)) as $par) {
            if (trim($par) === '') { $linhas[] = ''; continue; }
            $atual = '';
            foreach (preg_split('/\s+/u', trim($par)) as $pal) {
                if ($pal === '') continue;
                $tent = $atual === '' ? $pal : "{$atual} {$pal}";
                if ($this->largura($tent, $t) <= $larg) { $atual = $tent; continue; }
                if ($atual !== '') $linhas[] = $atual;
                while ($this->largura($pal, $t) > $larg && mb_strlen($pal) > 1) {
                    $n = mb_strlen($pal);
                    while ($n > 1 && $this->largura(mb_substr($pal, 0, $n), $t) > $larg) $n--;
                    $linhas[] = mb_substr($pal, 0, $n);
                    $pal = mb_substr($pal, $n);
                }
                $atual = $pal;
            }
            $linhas[] = $atual;
        }
        return $linhas;
    }

    private function alturaLinhaMulti(float $t): float { return self::ALTURA * $t * 1.2; }

    private function cabeMulti(string $s, float $t, array $r): bool
    {
        $linhas = $this->quebrar($s, $t, ($r[2] - $r[0]) - 2);
        return count($linhas) * $this->alturaLinhaMulti($t) <= ($r[3] - $r[1]) - 2 + 0.01;
    }

    private function dividirParaCaber(string $texto, callable $cabe): array
    {
        preg_match_all('/\s+/u', $texto, $m, PREG_OFFSET_CAPTURE);
        $cortes = array_map(fn ($x) => $x[1], $m[0]);
        $cortes[] = strlen($texto);
        $lo = 0; $hi = count($cortes) - 1; $melhor = -1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            if ($cabe(rtrim(substr($texto, 0, $cortes[$mid])))) { $melhor = $mid; $lo = $mid + 1; } else $hi = $mid - 1;
        }
        if ($melhor < 0) {
            $n = 0; $len = mb_strlen($texto);
            while ($n < $len && $cabe(mb_substr($texto, 0, $n + 1))) $n++;
            return [mb_substr($texto, 0, $n), mb_substr($texto, $n)];
        }
        $fim = $cortes[$melhor];
        return [rtrim(substr($texto, 0, $fim)), ltrim(substr($texto, $fim))];
    }

    // ---------------------------------------------------------------- preenchimento

    private function preencher(string $modelo, array $meta, array $map): array
    {
        $exced = []; $cont = []; $porPagina = [];
        foreach ($map['campos'] as $nome => $bruto) {
            $m = $meta[$nome] ?? null;
            if ($m === null) throw new RuntimeException("Campo inexistente no modelo: {$nome}");
            $r = $m['r']; $valor = (string) $bruto;
            if ($m['t'] === 'm') { $porPagina[$m['p']][] = ['marca', $r, 'X', min(11, ($r[3] - $r[1]) * 0.8)]; continue; }
            if (!empty($m['ml'])) {
                $t = null;
                foreach (self::FONTE_MULTI as $tt) if ($this->cabeMulti($valor, $tt, $r)) { $t = $tt; break; }
                if ($t === null) {
                    $t = self::FONTE_MULTI[0];
                    [$a, $b] = $this->dividirParaCaber($valor, fn ($s) => $this->cabeMulti($s . self::MARCA_CONT, $t, $r));
                    $valor = $a . self::MARCA_CONT;
                    $cont[] = ['campo' => $nome, 'texto' => $b];
                }
                $porPagina[$m['p']][] = ['multi', $r, $valor, $t];
                continue;
            }
            $valor = (string) preg_replace('/\s*\n\s*/', ' ', $valor);
            $max = min($m['f'], ($r[3] - $r[1]) * 0.8);
            $w1 = $this->largura($valor, 1);
            $t = $w1 > 0 ? min($max, (($r[2] - $r[0]) - 4) / $w1) : $max;
            if ($t >= self::FONTE_MIN_LINHA) $t = floor($t * 4) / 4;
            else {
                $t = self::FONTE_MIN_LINHA;
                [$a] = $this->dividirParaCaber($valor, fn ($s) => $this->cabeLinha("{$s}…*", $t, $r));
                $exced[] = ['campo' => $nome, 'texto' => $valor];
                $valor = "{$a}…*";
            }
            $porPagina[$m['p']][] = ['linha', $r, $valor, $t, $m['q'] ?? 0];
        }
        foreach ($map['blocos'] ?? [] as $bl) {
            if (($bl['texto'] ?? '') === '') continue;
            $metas = array_map(fn ($n) => $meta[$n], $bl['campos']);
            $t = min(array_map(fn ($mm) => min($mm['f'], ($mm['r'][3] - $mm['r'][1]) * 0.8), $metas));
            $resto = trim((string) preg_replace('/\s*\n\s*/', ' ', $bl['texto']));
            foreach ($metas as $i => $mm) {
                if ($resto === '') break;
                $ult = $i === count($metas) - 1;
                if ($this->cabeLinha($resto, $t, $mm['r'])) { $porPagina[$mm['p']][] = ['linha', $mm['r'], $resto, $t]; $resto = ''; break; }
                $fn = $ult ? fn ($s) => $this->cabeLinha($s . self::MARCA_CONT, $t, $mm['r']) : fn ($s) => $this->cabeLinha($s, $t, $mm['r']);
                [$a, $b] = $this->dividirParaCaber($resto, $fn);
                $porPagina[$mm['p']][] = ['linha', $mm['r'], $ult ? $a . self::MARCA_CONT : $a, $t];
                $resto = $b;
            }
            if ($resto !== '') $cont[] = ['campo' => $bl['campos'][0], 'titulo' => $bl['titulo'], 'texto' => $resto];
        }

        $n = $this->pdf->setSourceFile($modelo);
        for ($p = 1; $p <= $n; $p++) {
            $tpl = $this->pdf->importPage($p);
            $tam = $this->pdf->getTemplateSize($tpl);
            $this->pdf->AddPage($tam['orientation'], [$tam['width'], $tam['height']]);
            $this->pdf->useTemplate($tpl);
            $H = $tam['height'];
            $this->pdf->SetTextColor(1, 87, 155); // mesmo azul dos campos preenchidos no site
            foreach ($porPagina[$p - 1] ?? [] as $d) $this->desenhar($d[0], $d[1], $d[2], (float) $d[3], $H, (int) ($d[4] ?? 0));
        }
        return ['excedentes' => $exced, 'continuacoes' => $cont];
    }

    private function desenhar(string $tipo, array $r, string $txt, float $t, float $H, int $q = 0): void
    {
        $this->pdf->SetFont('Helvetica', '', $t);
        $h = $r[3] - $r[1];
        if ($tipo === 'multi') {
            $lh = $this->alturaLinhaMulti($t);
            $y = $r[3] - 1;
            foreach ($this->quebrar($txt, $t, ($r[2] - $r[0]) - 2) as $l) {
                $y -= $lh;
                if ($l !== '') $this->pdf->Text($r[0] + 1, $H - ($y + self::DESC * $t * 1.2), $this->enc($l));
            }
            return;
        }
        $base = $r[1] + ($h - self::ALTURA * $t) / 2 + self::DESC * $t;
        $x = $r[0] + 2;
        if ($q === 1) $x = $r[0] + (($r[2] - $r[0]) - $this->pdf->GetStringWidth($this->enc($txt))) / 2;
        if ($q === 2) $x = $r[2] - 2 - $this->pdf->GetStringWidth($this->enc($txt));
        if ($tipo === 'marca') $x = $r[0] + (($r[2] - $r[0]) - $this->pdf->GetStringWidth('X')) / 2;
        $this->pdf->Text($x, $H - $base, $this->enc($txt));
    }

    // ---------------------------------------------------------------- continuação

    private function identificacao(array $e): array
    {
        $o = $e['ocorrencia'];
        $l = ['Boletim de Ocorrência - Nº CIOPS/COPOM: ' . ($o['numeroBo'] !== '' ? $o['numeroBo'] : '(sem número)')];
        $extra = array_filter([
            $o['unidade'] !== '' ? "Unidade: {$o['unidade']}" : '',
            ($o['datas']['fato']['data'] ?? '') !== '' ? 'Data do fato: ' . $o['datas']['fato']['data'] . (($o['datas']['fato']['hora'] ?? '') !== '' ? ' ' . $o['datas']['fato']['hora'] : '') : '',
        ]);
        if ($extra) $l[] = implode('  |  ', $extra);
        return $l;
    }

    private function continuacao(string $titulo, array $ident, array $secoes): void
    {
        $W = 595.28; $H = 841.89; $M = 42; $larg = $W - 2 * $M; $TAM = 10; $ALT = $TAM * 1.35;
        $itens = [];
        foreach ($secoes as $s) {
            $itens[] = ['secao', $s['titulo']];
            foreach ($s['paragrafos'] ?? [] as $p) {
                foreach ($this->quebrar((string) $p, $TAM, $larg) as $l) $itens[] = ['linha', $l];
                $itens[] = ['espaco', ''];
            }
            foreach ($s['assinaturas'] ?? [] as $a) $itens[] = ['assin', $a];
        }
        $alt = ['secao' => 26, 'linha' => $ALT, 'espaco' => 6, 'assin' => 34];
        $topo = $H - $M - 74; $base = $M + 34; $paginas = []; $atual = []; $y = $topo;
        foreach ($itens as $it) {
            $h = $alt[$it[0]];
            if ($y - $h < $base && $atual) { $paginas[] = $atual; $atual = []; $y = $topo; }
            $atual[] = [$it[0], $it[1], $y];
            $y -= $h;
        }
        if ($atual) $paginas[] = $atual;
        $tot = count($paginas);
        foreach ($paginas as $i => $pag) {
            $this->pdf->AddPage('P', [$W, $H]);
            $txt = function (string $s, float $x, float $yPdf, float $t, bool $neg = false, int $cinza = 0) use ($H) {
                $this->pdf->SetFont('Helvetica', $neg ? 'B' : '', $t);
                $this->pdf->SetTextColor($cinza, $cinza, $cinza);
                $this->pdf->Text($x, $H - $yPdf, $this->enc($s));
            };
            $linha = function (float $x1, float $y1, float $x2, float $y2, float $esp, int $cinza = 0) use ($H) {
                $this->pdf->SetDrawColor($cinza, $cinza, $cinza);
                $this->pdf->SetLineWidth($esp);
                $this->pdf->Line($x1, $H - $y1, $x2, $H - $y2);
            };
            $txt('ESTADO DO MARANHÃO - POLÍCIA MILITAR', $M, $H - $M - 8, 9, false, 89);
            $txt($titulo, $M, $H - $M - 26, 13, true);
            foreach ($ident as $k => $l) $txt($l, $M, $H - $M - 42 - $k * 12, 9);
            $linha($M, $H - $M - 66, $W - $M, $H - $M - 66, 0.8);
            foreach ($pag as [$tipo, $texto, $y]) {
                if ($tipo === 'secao') $txt($texto, $M, $y - 14, 10.5, true);
                elseif ($tipo === 'linha') $txt($texto, $M, $y - $TAM, $TAM);
                elseif ($tipo === 'assin') {
                    $txt($texto, $M, $y - 22, 9.5);
                    $linha($W - $M - 190, $y - 24, $W - $M, $y - 24, 0.6);
                    $txt('Assinatura', $W - $M - 120, $y - 33, 7, false, 89);
                }
            }
            $linha($M, $M + 20, $W - $M, $M + 20, 0.5, 89);
            $txt("{$titulo} - folha " . ($i + 1) . " de {$tot} - {$ident[0]}", $M, $M + 8, 7.5, false, 89);
        }
    }
}
