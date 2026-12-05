<?php
declare(strict_types=1);

/**
 * Rótulos do relatório no modelo do grupo (os mesmos que o site BO PMMA gera e importa).
 * Lê um texto com "RÓTULO: valor" e devolve as seções.
 */
final class Rotulos
{
    /** chave => [rótulo de saída, padrão (texto normalizado, sem acento e em maiúsculas)] */
    public const DEFS = [
        'servico'      => ['SERVIÇO DO DIA', 'SERVICOS? DO DIA|SERVICO'],
        'cpu'          => ['CPU DO BPM', 'CPU( DO (BPM|BATALHAO|PELOTAO))?|TELEFONE DA CPU'],
        'titulo'       => ['TÍTULO DA OCORRÊNCIA', 'TITULO( DA OCORRENCIA)?|NATUREZAS?( DA OCORRENCIA)?'],
        'equipe'       => ['EQUIPE', 'EQUIPE( DE SERVICO)?|GUARNICAO|GU|COMPOSICAO( DA EQUIPE)?'],
        'bo'           => ['B.O', 'B ?\.? ?O\.?( N[O.]*)?|BOLETIM( DE OCORRENCIA)?|(NUMERO|N[O.]*) DO B\.? ?O\.?'],
        'data'         => ['DATA', 'DATA( DO FATO)?'],
        'hora'         => ['HORA', 'HORA( DO FATO)?|HORARIO'],
        'local'        => ['LOCAL', 'LOCAL( DO FATO| DA OCORRENCIA)?|ENDERECO DO FATO'],
        'referencia'   => ['PONTO DE REFERÊNCIA', '(PONTO DE )?REFERENCIA'],
        'coordenadas'  => ['COORDENADAS', 'COORDENADAS?|LOCALIZACAO'],
        'procedimento' => ['PROCEDIMENTO ADOTADO', 'PROCEDIMENTOS?( ADOTADOS?)?|PROVIDENCIAS?( ADOTADAS?)?'],
        'vitima'       => ['VÍTIMA', 'VITIMAS?|VITIMA\(S\)|OFENDIDOS?'],
        'acusado'      => ['ACUSADO', 'ACUSADOS?|ACUSADO\(S\)|AUTOR(ES)?( DO FATO)?|SUSPEITOS?|CONDUZIDOS?'],
        'comunicante'  => ['COMUNICANTE', 'COMUNICANTES?|SOLICITANTES?'],
        'testemunha'   => ['TESTEMUNHA', 'TESTEMUNHAS?'],
        'envolvido'    => ['ENVOLVIDO', 'ENVOLVIDOS?|OUTROS ENVOLVIDOS'],
        'veiculo'      => ['VEÍCULO', 'VEICULOS?|VEICULO\(S\)'],
        'objetos'      => ['OBJETOS', 'OBJETOS?( APREENDIDOS?)?|MATERIA(L|IS) APREENDIDOS?'],
        'historico'    => ['HISTÓRICO', 'HISTORICO( DA OCORRENCIA)?|RELATO'],
    ];

    /** Seções de uma linha (continuações viram espaço); as demais guardam as quebras de linha. */
    public const EM_LINHA = ['servico', 'cpu', 'titulo', 'bo', 'data', 'hora', 'local', 'referencia', 'coordenadas'];
    public const PESSOAS = ['vitima', 'acusado', 'comunicante', 'testemunha', 'envolvido'];

    public static function rotulo(string $chave): string
    {
        return self::DEFS[$chave][0];
    }

    public static function normalizar(string $s): string
    {
        $s = preg_replace('/[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}\x{20E3}]/u', '', $s) ?? $s;
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A',
            'é' => 'e', 'ê' => 'e', 'è' => 'e', 'É' => 'E', 'Ê' => 'E', 'È' => 'E',
            'í' => 'i', 'î' => 'i', 'Í' => 'I', 'Î' => 'I',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O',
            'ú' => 'u', 'ü' => 'u', 'Ú' => 'U', 'Ü' => 'U', 'ç' => 'c', 'Ç' => 'C', 'º' => 'O', '°' => 'O', 'ª' => 'A',
            '*' => '', '_' => '', '~' => '',
        ]);
        $s = mb_strtoupper($s, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }

    /** Se a linha começa com um rótulo, devolve [chave, resto]; senão null. */
    public static function identificar(string $linha): ?array
    {
        $limpa = trim($linha);
        if ($limpa === '') return null;
        $pos = mb_strpos($limpa, ':');
        if ($pos !== false && $pos <= 45) {
            $chave = self::chaveDe(mb_substr($limpa, 0, $pos));
            if ($chave !== null) return [$chave, self::limparValor(mb_substr($limpa, $pos + 1))];
        }
        $chave = self::chaveDe($limpa);
        return $chave !== null ? [$chave, ''] : null;
    }

    private static function chaveDe(string $candidato): ?string
    {
        $n = trim(self::normalizar($candidato), " .-–");
        if ($n === '' || mb_strlen($n) > 40) return null;
        foreach (self::DEFS as $chave => [, $padrao]) {
            if (preg_match('/^(' . $padrao . ')$/u', $n)) return $chave;
        }
        return null;
    }

    public static function limparValor(string $v): string
    {
        return trim(str_replace(['*', '_'], '', $v));
    }

    /**
     * Lê o texto e devolve ['secoes' => [chave => valor], 'rotulos' => [chaves encontradas, na ordem]].
     * Linhas antes do primeiro rótulo (cabeçalho do comando) são ignoradas.
     * O HISTÓRICO vai até o fim, sem o rodapé.
     */
    public static function analisar(string $texto, string $rodape = ''): array
    {
        $linhas = preg_split('/\r\n|\r|\n/', $texto) ?: [];
        $secoes = [];
        $ordem = [];
        $atual = null;
        $buffer = [];

        $fechar = function () use (&$secoes, &$atual, &$buffer) {
            if ($atual === null) return;
            $valor = self::juntar($atual, $buffer);
            if (isset($secoes[$atual]) && $secoes[$atual] !== '' && $valor !== '' && !in_array($atual, self::EM_LINHA, true)) {
                $sep = in_array($atual, self::PESSOAS, true) ? "\n\n" : "\n";
                $secoes[$atual] .= $sep . $valor;
            } elseif ($valor !== '' || !isset($secoes[$atual])) {
                $secoes[$atual] = $valor;
            }
            $buffer = [];
        };

        foreach ($linhas as $linha) {
            if ($atual !== 'historico') {
                $id = self::identificar($linha);
                if ($id !== null) {
                    $fechar();
                    [$atual, $resto] = $id;
                    $ordem[] = $atual;
                    if ($resto !== '') $buffer[] = $resto;
                    continue;
                }
            }
            if ($atual !== null) $buffer[] = rtrim($linha);
        }
        if ($atual === 'historico') $buffer = self::semRodape($buffer, $rodape);
        $fechar();
        return ['secoes' => $secoes, 'rotulos' => $ordem];
    }

    private static function juntar(string $chave, array $buffer): string
    {
        if (in_array($chave, self::EM_LINHA, true)) {
            $partes = array_filter(array_map(fn ($l) => self::limparValor($l), $buffer), fn ($l) => $l !== '');
            return trim(implode(' ', $partes));
        }
        $l = array_map(fn ($x) => $chave === 'historico' ? rtrim(str_replace('*', '', $x)) : self::limparValor($x), $buffer);
        if ($chave === 'objetos') $l = array_map(fn ($x) => preg_replace('/^[-•]\s*/u', '', $x) ?? $x, $l);
        if ($chave === 'veiculo') $l = array_map(fn ($x) => self::limparValor(preg_replace('/^\*?VE[IÍ]CULOS?\*?:\*?/iu', '', $x) ?? $x), $l);
        $txt = implode("\n", $l);
        $txt = preg_replace("/\n{3,}/", "\n\n", $txt) ?? $txt;
        return trim($txt);
    }

    private static function semRodape(array $buffer, string $rodape): array
    {
        $doRodape = array_filter(array_map([self::class, 'normalizar'], preg_split('/\n/', $rodape) ?: []));
        while ($buffer) {
            $ultima = self::normalizar((string) end($buffer));
            if ($ultima === '' || in_array($ultima, $doRodape, true) || preg_match('/CPAI|190 ANOS|GUARDIAO DO LESTE/', $ultima)) {
                array_pop($buffer);
                continue;
            }
            break;
        }
        return $buffer;
    }
}
