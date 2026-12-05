<?php
declare(strict_types=1);

/** Mapeamento dados -> campos dos modelos (cópia fiel de js/pdf/mapa.js do site BO PMMA). */
final class BoMapa
{
    public const PARTICIPACAO_OBJETO = [1 => 'Apreendido', 2 => 'Furtado', 3 => 'Roubado', 4 => 'Perdido', 5 => 'Encontrado', 6 => 'Recuperado'];

    private static function limpa($s): string { return rtrim((string) ($s ?? '')); }
    private static function linha($s): string { return trim(preg_replace('/\s*\n\s*/', ' ', self::limpa($s)) ?? ''); }

    public static function formatarPolicial(array $p): string
    {
        $s = implode(' ', array_filter([self::linha($p['posto'] ?? ''), self::linha($p['nome'] ?? '')]));
        $mat = self::linha($p['matricula'] ?? '');
        if ($mat !== '') $s .= ($s !== '' ? ', ' : '') . 'Mat. ' . $mat;
        return $s;
    }

    public static function formatarObjeto(array $o, array $e): string
    {
        $partes = [];
        if (!empty($o['participacao'])) $partes[] = trim($o['participacao'] . ' - ' . (self::PARTICIPACAO_OBJETO[$o['participacao']] ?? ''));
        if (self::linha($o['descricao'] ?? '') !== '') $partes[] = self::linha($o['descricao']);
        if (self::linha($o['quantidade'] ?? '') !== '') $partes[] = 'Qtd.: ' . self::linha($o['quantidade']);
        return implode(' - ', $partes);
    }

    private static function dividirTelefone($num): array
    {
        $d = str_replace(' ', '', (string) $num);
        if ($d === '') return ['', ''];
        if (str_contains($d, '-')) { $p = explode('-', $d); return [array_shift($p), implode('', $p)]; }
        $dig = preg_replace('/\D/', '', $d);
        if (strlen($dig) > 4) return [substr($dig, 0, -4), substr($dig, -4)];
        return [$d, ''];
    }

    private static function sn($v, string $campo, array &$out): void
    {
        if ($v === 'sim') $out["{$campo}__sim"] = 'X';
        elseif ($v === 'nao') $out["{$campo}__nao"] = 'X';
    }

    private static function vazios(array $c): array
    {
        return array_filter($c, fn ($v) => $v !== '' && $v !== null);
    }

    public static function logradouroComCoordenadas(array $l): string
    {
        $lat = self::linha($l['latitude'] ?? ''); $lon = self::linha($l['longitude'] ?? '');
        return implode(' ', array_filter([self::linha($l['logradouro'] ?? ''), $lat !== '' && $lon !== '' ? "({$lat}, {$lon})" : '']));
    }

    public static function mapearBO(array $e, array $nomesBo): array
    {
        $o = $e['ocorrencia']; $l = $e['local']; $c = [];
        $c['unidade'] = self::linha($o['unidade']);
        $c['ciops'] = self::linha($o['numeroBo']);
        foreach ($o['tipos'] as $t) $c["tipo__{$t}"] = 'X';
        $c['tipo_outros_texto'] = self::linha($o['tipoOutrosTexto'] ?? '');
        foreach (['fato', 'comunicacao', 'atendimento', 'fechamento'] as $k) {
            $c["{$k}_data"] = self::linha($o['datas'][$k]['data'] ?? '');
            $c["{$k}_hora"] = self::linha($o['datas'][$k]['hora'] ?? '');
        }
        foreach ($o['fatos'] as $i => $f) {
            $c['fato' . ($i + 1) . '_descricao'] = self::linha($f['descricao']);
            $ids = [];
            foreach ($f['envolvidos'] ?? [] as $uid) foreach ($e['envolvidos'] as $x) if ($x['uid'] === $uid) $ids[] = 'E-' . $x['numero'];
            $c['fato' . ($i + 1) . '_envolvidos'] = implode(', ', $ids);
        }
        $c['local_logradouro'] = self::logradouroComCoordenadas($l);
        foreach (['numero', 'bairro', 'municipio', 'cep', 'referencia'] as $k) $c["local_{$k}"] = self::linha($l[$k] ?? '');
        foreach ($e['marcas'] as $k => $v) if ($v && isset($nomesBo[$k])) $c[$k] = 'X';
        $c['meios_outros_texto'] = self::linha($e['meiosOutrosTexto'] ?? '');
        $c['relato'] = self::limpa($e['relato']);

        $linhasObj = array_values(array_filter(array_map(fn ($ob) => self::formatarObjeto($ob, $e), $e['objetos'])));
        $objetosExtras = [];
        if (count($linhasObj) > 6) {
            $objetosExtras = array_slice($linhasObj, 5);
            $linhasObj = array_slice($linhasObj, 0, 5);
            $linhasObj[] = 'Demais objetos (' . count($objetosExtras) . ') na folha de continuação deste BO.';
        }
        foreach ($linhasObj as $i => $t) $c['objeto_' . ($i + 1)] = $t;
        $c['objetos_destino'] = self::linha($e['objetosDestino'] ?? '');
        foreach ($e['sn'] as $k => $v) self::sn($v, $k, $c);
        $c['ic_responsavel'] = self::linha($e['icResponsavel'] ?? '');
        $c['disparo_quantidade'] = self::linha($e['disparoQuantidade'] ?? '');

        $atend = array_values(array_filter(array_map([self::class, 'formatarPolicial'], array_filter($e['equipe'], fn ($p) => !empty($p['noQuadro8'])))));
        $c['atendente_1'] = $atend[0] ?? '';
        $c['atendente_2'] = $atend[1] ?? '';
        $blocos = [['campos' => ['outras_providencias_1', 'outras_providencias_2'], 'texto' => self::limpa($e['outrasProvidencias']), 'titulo' => '7 - Outras providências (continuação)']];
        return ['campos' => self::vazios($c), 'blocos' => $blocos, 'objetosExtras' => $objetosExtras, 'atendentesExtras' => array_slice($atend, 2)];
    }

    public static function mapearFicha(array $est, ?array $e, ?array $v): array
    {
        $o = $est['ocorrencia']; $c = []; $blocos = []; $relato = '';
        $c['unidade'] = self::linha($o['unidade']);
        $c['ciops'] = self::linha($o['numeroBo']);
        $L = fn ($x) => self::linha($x);
        if ($e) {
            if ($e['numero'] >= 1 && $e['numero'] <= 5) $c['id__e' . $e['numero']] = 'X';
            else { $c['id__e_outro'] = 'X'; $c['id_e_outro_numero'] = (string) $e['numero']; }
            foreach ($e['participacao'] as $p) $c["participacao__{$p}"] = 'X';
            foreach ($e['acidente'] as $p) $c["acidente__{$p}"] = 'X';
            $c['nome'] = $L($e['nome']); $c['nome_mae'] = $L($e['nomeMae']); $c['nome_pai'] = $L($e['nomePai']);
            $c['nascimento'] = $L($e['nascimento']);
            if ($e['sexo'] === 'm') $c['sexo__m'] = 'X';
            if ($e['sexo'] === 'f') $c['sexo__f'] = 'X';
            $c['nacionalidade'] = $L($e['nacionalidade']); $c['natural_de'] = $L($e['naturalDe']); $c['profissao'] = $L($e['profissao']);
            if ($e['raca']) $c["raca__{$e['raca']}"] = 'X';
            $c['local_trabalho'] = $L($e['localTrabalho']);
            if ($e['estadoCivil']) $c["estado_civil__{$e['estadoCivil']}"] = 'X';
            if ($e['instrucao']) $c["instrucao__{$e['instrucao']}"] = 'X';
            $c['alcunha'] = $L($e['alcunha']); $c['nome_falso'] = $L($e['nomeFalso']);
            $c['cpf'] = $L($e['cpf']); $c['rg'] = $L($e['rg']); $c['rg_emissao'] = $L($e['rgEmissao']); $c['rg_orgao'] = $L($e['rgOrgao']); $c['rg_uf'] = $L($e['rgUf']);
            $c['cnh'] = $L($e['cnh']); $c['cnh_validade'] = $L($e['cnhValidade']); $c['cnh_uf'] = $L($e['cnhUf']);
            if ($e['naoHabilitado']) $c['nao_habilitado'] = 'X';
            foreach (['res' => $e['res'], 'com' => $e['com']] as $pre => $end) {
                $c["{$pre}_cep"] = $L($end['cep']); $c["{$pre}_caixa_postal"] = $L($end['caixaPostal']);
                $c["{$pre}_tipo_logradouro"] = $L($end['tipoLogradouro']); $c["{$pre}_logradouro"] = $L($end['logradouro']);
                $c["{$pre}_numero"] = $L($end['numero']); $c["{$pre}_complemento"] = $L($end['complemento']);
                $c["{$pre}_bairro"] = $L($end['bairro']); $c["{$pre}_municipio"] = $L($end['municipio']);
                $c["{$pre}_estado"] = $L($end['estado']); $c["{$pre}_pais"] = $L($end['pais']); $c["{$pre}_referencia"] = $L($end['referencia']);
                $c["{$pre}_tel_tipo"] = $L($end['telTipo']); $c["{$pre}_tel_ddd"] = $L($end['telDdd']);
                [$t1, $t2] = self::dividirTelefone($end['telNumero']);
                $c["{$pre}_tel_numero_1"] = $t1; $c["{$pre}_tel_numero_2"] = $t2;
                $c["{$pre}_tel_ramal"] = $L($end['telRamal']); $c["{$pre}_email"] = $L($end['email']);
            }
            foreach ($e['condicoes'] as $k) $c["condicoes__{$k}"] = 'X';
            $blocos[] = ['campos' => ['bens_1', 'bens_2'], 'texto' => self::limpa($e['bens']), 'titulo' => "Bens que portava consigo - E-{$e['numero']} (continuação)"];
            $c['relato_local'] = $L($e['relato']['local']); $c['relato_data_hora'] = $L($e['relato']['dataHora']);
            $relato = self::limpa($e['relato']['texto']);
            if ($e['algemado'] === 'sim') $c['algemado__sim'] = 'X';
            if ($e['algemado'] === 'nao') $c['algemado__nao'] = 'X';
        }
        if ($v) {
            if ($v['numero'] >= 1 && $v['numero'] <= 5) $c['veic__v' . $v['numero']] = 'X';
            else { $c['veic__v_outro'] = 'X'; $c['veic_outro_numero'] = (string) $v['numero']; }
            $c['veic_placa'] = $L($v['placa']); $c['veic_renavam_chassi'] = $L($v['renavamChassi']); $c['veic_especie'] = $L($v['especie']);
            $c['veic_marca_modelo'] = $L($v['marcaModelo']); $c['veic_cor'] = $L($v['cor']); $c['veic_ano'] = $L($v['ano']);
            $c['veic_municipio_uf'] = $L($v['municipioUf']); $c['veic_pais'] = $L($v['pais']);
        }
        $out = self::vazios($c);
        if ($relato !== '') $out['relato_texto'] = $relato;
        return ['campos' => $out, 'blocos' => $blocos];
    }

    public static function planejarFichas(array $e): array
    {
        $fichas = []; $usados = [];
        foreach ($e['envolvidos'] as $x) {
            $v = null;
            foreach ($e['veiculos'] as $ve) if ($ve['uid'] === ($x['veiculoUid'] ?? '')) $v = $ve;
            if ($v) $usados[$v['uid']] = true;
            $fichas[] = ['envolvido' => $x, 'veiculo' => $v, 'rotulo' => $v ? "E-{$x['numero']} + V-{$v['numero']}" : "E-{$x['numero']}"];
        }
        foreach ($e['veiculos'] as $ve) if (empty($usados[$ve['uid']])) $fichas[] = ['envolvido' => null, 'veiculo' => $ve, 'rotulo' => "V-{$ve['numero']} (sem envolvido vinculado)"];
        return $fichas;
    }

    public static function nomeArquivo(array $e): string
    {
        $num = trim(preg_replace('/[^0-9A-Za-z]+/', '-', self::linha($e['ocorrencia']['numeroBo'])) ?? '', '-');
        return 'OCORRENCIA_' . ($num !== '' ? $num : 'sem-numero_' . date('Y-m-d')) . '.pdf';
    }
}
