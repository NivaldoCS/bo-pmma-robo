<?php
declare(strict_types=1);

/**
 * Monta o "estado" da ocorrência (mesmo formato do site BO PMMA) a partir das seções
 * do relatório no modelo do grupo e das respostas complementares.
 */
final class BoEstado
{
    private const RE_ENDERECO = '/^(RUA|R\.|AVENIDA|AV\.?|TRAVESSA|TV\.?|POVOADO|RODOVIA|ESTRADA|PRA[CÇ]A|ALAMEDA|S[IÍ]TIO|FAZENDA|LOTEAMENTO|QUADRA|QD\.?|VILA|CONJUNTO|RESIDENCIAL|ZONA RURAL|BR[- ]?\d|MA[- ]?\d)\b|\bbairro\b/iu';
    private const RE_CPF = '/\b(\d{3})\.?(\d{3})\.?(\d{3})\s*[-.]?\s*(\d{2})\b/';
    private const RE_DATA = '/\b(\d{1,2})\/(\d{1,2})\/(\d{2,4})\b/';
    private const RE_PLACA = '/\b([A-Z]{3})[-\s]?(\d)([A-Z0-9])(\d{2})\b/i';
    private const POSTOS = '/^(CEL|TEN\.?\s*CEL|MAJ|CAP|1º\s*TEN|2º\s*TEN|TEN|ASP|SUBTEN|ST|1º\s*SGT|2º\s*SGT|3º\s*SGT|SGT|CB|SD|AL)\b\.?/iu';
    public const PAPEL = ['vitima' => 'ofendido', 'acusado' => 'autor_do_fato', 'comunicante' => 'comunicante', 'testemunha' => 'testemunha', 'envolvido' => 'a_apurar'];
    public const OBJETO = ['apreendido' => 1, 'furtado' => 2, 'roubado' => 3, 'perdido' => 4, 'encontrado' => 5, 'recuperado' => 6];

    public static function endereco(): array
    {
        return array_fill_keys(['cep', 'caixaPostal', 'tipoLogradouro', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio', 'estado', 'pais', 'referencia', 'telTipo', 'telDdd', 'telNumero', 'telRamal', 'email'], '');
    }

    public static function novoEnvolvido(int $numero): array
    {
        return [
            'uid' => 'e' . $numero, 'numero' => $numero, 'participacao' => [], 'acidente' => [],
            'nome' => '', 'nomeMae' => '', 'nomePai' => '', 'nascimento' => '', 'sexo' => '', 'sexoOutro' => '',
            'nacionalidade' => '', 'naturalDe' => '', 'profissao' => '', 'raca' => '', 'localTrabalho' => '',
            'estadoCivil' => '', 'instrucao' => '', 'situacaoInstrucao' => '', 'alcunha' => '', 'nomeFalso' => '',
            'cpf' => '', 'rg' => '', 'rgEmissao' => '', 'rgOrgao' => '', 'rgUf' => '', 'cnh' => '', 'cnhValidade' => '', 'cnhUf' => '',
            'naoHabilitado' => false, 'res' => self::endereco(), 'com' => self::endereco(), 'condicoes' => [], 'bens' => '',
            'veiculoUid' => '', 'relato' => ['local' => '', 'dataHora' => '', 'testemunhaCompromissada' => false, 'alertas' => [], 'texto' => ''],
            'algemado' => '', 'algemaJustificativas' => [], 'manifestacaoOfendido' => false,
            'declaracao' => ['eu' => '', 'funcao' => '', 'dia' => '', 'mes' => '', 'ano' => '', 'local' => '', 'pessoaQualificada' => false, 'recebiCoisas' => false],
        ];
    }

    public static function novoVeiculo(int $numero): array
    {
        return [
            'uid' => 'v' . $numero, 'numero' => $numero, 'placa' => '', 'renavamChassi' => '', 'especie' => '', 'marcaModelo' => '', 'cor' => '', 'ano' => '', 'municipioUf' => '', 'pais' => '',
            'proprietario' => array_fill_keys(['envolvidoUid', 'nome', 'cpfCnpj', 'endereco', 'bairro', 'municipioUf', 'cep', 'telefone', 'nacionalidade'], ''),
            'cinto' => '', 'ocupantes' => '', 'conduzidoPara' => '', 'estabelecimento' => '', 'transporte' => '',
            'prov' => array_fill_keys(['exameAlcoolico', 'medicao', 'tiquete', 'encaminhadoDp', 'condutorAutuado', 'cnhRecolhida', 'crlvRecolhido', 'ait', 'guinchamento', 'autoRemocao', 'empresaGuincho', 'motoristaGuincho'], '') + ['guinchadoPor' => []],
            'carga' => ['tipo' => '', 'notaFiscal' => '', 'empresa' => '', 'semCarga' => false, 'peso' => '', 'danos' => [], 'natureza' => [], 'complemento' => '', 'onu' => '', 'tacografo' => ''],
        ];
    }

    /** @param array $s seções do relatório; $c respostas complementares (bo_*); $prefs unidade/município/UF */
    public static function montar(array $s, array $c, array $prefs = []): array
    {
        $v = fn (string $k) => trim((string) ($s[$k] ?? ''));
        $unidade = (string) ($prefs['unidade'] ?? '35º BPM - 2º Pelotão - Barão de Grajaú');
        $municipioPadrao = (string) ($prefs['municipio'] ?? 'Barão de Grajaú');
        $uf = (string) ($prefs['uf'] ?? 'MA');

        $fatos = array_values(array_filter(array_map('trim', preg_split('#\s*/\s*#', $v('titulo')) ?: [])));
        $e = [
            'ocorrencia' => [
                'unidade' => $unidade,
                'numeroBo' => trim((string) ($c['bo_numero'] ?? $v('bo'))),
                'tipos' => (array) ($c['bo_tipos'] ?? []),
                'tipoOutrosTexto' => (string) ($c['bo_tipo_outros'] ?? ''),
                'datas' => [
                    'fato' => ['data' => $v('data'), 'hora' => $v('hora')],
                    'comunicacao' => (array) ($c['bo_comunicacao'] ?? ['data' => '', 'hora' => '']),
                    'atendimento' => (array) ($c['bo_atendimento'] ?? ['data' => '', 'hora' => '']),
                    'fechamento' => (array) ($c['bo_fechamento'] ?? ['data' => '', 'hora' => '']),
                ],
                'fatos' => [
                    ['descricao' => $fatos[0] ?? '', 'envolvidos' => []],
                    ['descricao' => $fatos[1] ?? '', 'envolvidos' => []],
                    ['descricao' => implode(' / ', array_slice($fatos, 2)), 'envolvidos' => []],
                ],
                'servicoDia' => $v('servico'), 'cpu' => $v('cpu'), 'equipeNome' => '', 'procedimentoAdotado' => $v('procedimento'),
            ],
            'local' => self::local($v('local'), $municipioPadrao, $uf) + ['referencia' => $v('referencia'), 'cep' => ''],
            'marcas' => [],
            'meiosOutrosTexto' => '',
            'relato' => $v('historico'),
            'objetos' => [],
            'objetosDestino' => '',
            'sn' => array_merge(['fotografado' => '', 'pc_acionada' => '', 'pc_no_local' => '', 'ic_no_local' => '', 'disparo' => ''], (array) ($c['bo_sn'] ?? [])),
            'icResponsavel' => '', 'disparoQuantidade' => (string) ($c['bo_disparo_qtd'] ?? ''),
            'outrasProvidencias' => $v('procedimento'),
            'equipe' => [], 'envolvidos' => [], 'veiculos' => [],
            'complemento' => ['incluirServico' => false, 'incluirCpu' => false, 'incluirProcedimento' => false, 'texto' => ''],
        ];
        if (!empty($c['bo_ambiente'])) $e['marcas']['amb__' . $c['bo_ambiente']] = true;

        // coordenadas
        if (preg_match_all('/-?\d{1,3}\.\d+/', $v('coordenadas'), $m) && count($m[0]) >= 2) {
            $e['local']['latitude'] = $m[0][0];
            $e['local']['longitude'] = $m[0][1];
        }

        // equipe
        $linhasEquipe = array_values(array_filter(array_map('trim', explode("\n", $v('equipe')))));
        foreach ($linhasEquipe as $i => $l) {
            $p = self::policial($l);
            if ($p === null) { if ($i === 0) $e['ocorrencia']['equipeNome'] = $l; continue; }
            $e['equipe'][] = $p;
        }

        // envolvidos
        $n = 0;
        foreach (self::PAPEL as $chave => $papel) {
            foreach (preg_split("/\n\s*\n/", $v($chave)) ?: [] as $bloco) {
                if (trim($bloco) === '') continue;
                $n++;
                $pessoa = self::pessoa($bloco, $n, $uf);
                $pessoa['participacao'] = [$papel];
                $e['envolvidos'][] = $pessoa;
            }
        }
        $todos = array_map(fn ($x) => $x['uid'], $e['envolvidos']);
        if ($e['ocorrencia']['fatos'][0]['descricao'] !== '') $e['ocorrencia']['fatos'][0]['envolvidos'] = $todos;

        // veículos e objetos
        foreach (array_values(array_filter(array_map('trim', explode("\n", $v('veiculo'))))) as $i => $l) {
            $ve = self::novoVeiculo($i + 1);
            if (preg_match(self::RE_PLACA, $l, $m)) $ve['placa'] = strtoupper("{$m[1]}{$m[2]}{$m[3]}{$m[4]}");
            if (preg_match('/\bcor\s+([\p{L} ]+?)(?:,|$)/iu', $l, $m)) $ve['cor'] = trim($m[1]);
            if (preg_match('/\bano\s+(\d{4})/i', $l, $m)) $ve['ano'] = $m[1];
            $ve['marcaModelo'] = trim(preg_split('/,\s*(placa|cor|ano)\b/i', $l)[0]);
            $e['veiculos'][] = $ve;
        }
        foreach (array_values(array_filter(array_map('trim', explode("\n", $v('objetos'))))) as $i => $l) {
            $part = 0;
            if (preg_match('/\((apreendid[oa]s?|furtad[oa]s?|roubad[oa]s?|perdid[oa]s?|encontrad[oa]s?|recuperad[oa]s?)\)/iu', $l, $m)) {
                $part = self::OBJETO[preg_replace('/[as]+$/', 'o', rtrim(mb_strtolower($m[1]), 's'))] ?? 0;
                $l = trim(str_replace($m[0], '', $l));
            }
            $qtd = '';
            if (preg_match('/^(\d+)\s+(.*)$/u', $l, $m)) { $qtd = $m[1]; $l = $m[2]; }
            $e['objetos'][] = ['uid' => 'o' . ($i + 1), 'numero' => $i + 1, 'participacao' => $part ?: (int) ($c['bo_objetos_participacao'] ?? 0), 'descricao' => $l, 'quantidade' => $qtd, 'envolvidoUid' => '', 'veiculoUid' => ''];
        }
        return $e;
    }

    /** "Rua A, nº 10, bairro Centro, Barão de Grajaú MA." */
    public static function local(string $t, string $municipioPadrao, string $uf): array
    {
        $r = ['logradouro' => '', 'numero' => '', 'bairro' => '', 'municipio' => $municipioPadrao, 'latitude' => '', 'longitude' => ''];
        $t = rtrim(trim($t), '.');
        if ($t === '') return $r;
        $partes = array_map('trim', explode(',', $t));
        $resto = [];
        foreach ($partes as $i => $p) {
            if (preg_match('/^(n[ºo°.]*|número)\s*(\S+)$/iu', $p, $m) || preg_match('/^(s\/n)$/i', $p, $m)) { $r['numero'] = $m[2] ?? 's/n'; continue; }
            if (preg_match('/^bairro\s+(.+)$/iu', $p, $m)) { $r['bairro'] = $m[1]; continue; }
            $resto[] = $p;
        }
        if (count($resto) > 1) {
            $ult = array_pop($resto);
            $r['municipio'] = trim(preg_replace('/\s*[-\/]?\s*' . preg_quote($uf, '/') . '$/iu', '', $ult) ?? $ult);
        }
        $r['logradouro'] = implode(', ', $resto);
        return $r;
    }

    public static function policial(string $l): ?array
    {
        $l = trim($l, " -•\t");
        if (!preg_match(self::POSTOS, $l, $m)) return null;
        $posto = trim($m[0]);
        $nome = trim(substr($l, strlen($m[0])), " .-");
        $mat = '';
        if (preg_match('/\s*[,(-]?\s*(mat(r[íi]cula)?\.?|n[ºo]\s*funcional)\s*:?\s*([\d\/.-]+)\)?\s*$/iu', $nome, $mm)) {
            $mat = $mm[3];
            $nome = trim(str_replace($mm[0], '', $nome));
        }
        return ['uid' => 'p' . substr(md5($l), 0, 6), 'posto' => $posto, 'nome' => $nome, 'matricula' => $mat, 'noQuadro8' => true];
    }

    public static function pessoa(string $bloco, int $numero, string $uf): array
    {
        $p = self::novoEnvolvido($numero);
        $extras = [];
        $linhas = array_values(array_filter(array_map('trim', explode("\n", $bloco))));
        foreach ($linhas as $i => $l) {
            $n = Rotulos::normalizar($l);
            if ($i === 0 && !preg_match('/^(CPF|RG|TEL|END|MAE|PAI|NASC)/', $n)) {
                if (preg_match('/\((?:vulgo|vulga|alcunha)\s+([^)]+)\)/iu', $l, $m)) { $p['alcunha'] = trim($m[1]); $l = trim(str_replace($m[0], '', $l)); }
                $p['nome'] = $l;
                continue;
            }
            if (preg_match('/^CPF\b/', $n) || (preg_match(self::RE_CPF, $l, $m) && strlen(preg_replace('/\D/', '', $l)) === 11)) {
                if (preg_match(self::RE_CPF, $l, $m)) $p['cpf'] = "{$m[1]}.{$m[2]}.{$m[3]}-{$m[4]}";
                continue;
            }
            if (preg_match('/^RG\b/', $n)) { $p['rg'] = trim(preg_replace('/^rg\s*[:.]?\s*/iu', '', $l)); continue; }
            if (preg_match('/^(MAE|GENITORA)\b/', $n)) { $p['nomeMae'] = trim(preg_replace('/^[^:]*:\s*/u', '', $l)); continue; }
            if (preg_match('/^(PAI|GENITOR)\b/', $n)) { $p['nomePai'] = trim(preg_replace('/^[^:]*:\s*/u', '', $l)); continue; }
            if (preg_match('/^(TEL|FONE|CEL|CONTATO)/', $n)) { self::telefone($p, $l); continue; }
            if (preg_match('/^(NASC|DATA DE NASC|DN)\b/', $n) || preg_match('/^\d{1,2}\/\d{1,2}\/\d{2,4}$/', $l)) {
                if (preg_match(self::RE_DATA, $l, $m)) $p['nascimento'] = sprintf('%02d/%02d/%s', $m[1], $m[2], strlen($m[3]) === 2 ? '19' . $m[3] : $m[3]);
                continue;
            }
            if (preg_match('/^(ENDERECO|RESIDENTE|END\.?)\b/', $n) || preg_match(self::RE_ENDERECO, $l)) {
                $end = trim(preg_replace('/^(endere[çc]o|residente( e domiciliad[oa])?( na| no| em)?|end\.?)\s*:?\s*/iu', '', $l));
                $loc = self::local($end, '', $uf);
                $p['res']['logradouro'] = $loc['logradouro'];
                $p['res']['numero'] = $loc['numero'];
                $p['res']['bairro'] = $loc['bairro'];
                $p['res']['municipio'] = $loc['municipio'];
                if ($loc['municipio'] !== '') $p['res']['estado'] = $uf;
                continue;
            }
            $extras[] = $l;
        }
        if ($extras) $p['bens'] = '';
        if ($extras) $p['relato']['texto'] = 'Outras informações do relatório: ' . implode('; ', $extras);
        return $p;
    }

    private static function telefone(array &$p, string $l): void
    {
        $d = preg_replace('/^[^\d(]*/u', '', $l) ?? '';
        if (preg_match('/\(?(\d{2})\)?\s*(9?\s?\d{4})[-\s]?(\d{4})/', $d, $m)) {
            $p['res']['telDdd'] = $m[1];
            $p['res']['telNumero'] = str_replace(' ', '', $m[2]) . '-' . $m[3];
        } else {
            $p['res']['telNumero'] = trim($d);
        }
    }
}
