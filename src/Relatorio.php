<?php
declare(strict_types=1);

/** Monta o relatório no modelo do grupo, na mesma ordem e com os mesmos rótulos do site BO PMMA. */
final class Relatorio
{
    public const CABECALHO_PADRAO = "*POLICIA MILITAR DO MARANHÃO*\n"
        . "*Cmt Geral PMMA* *Cel QOEPM Wallace*\n"
        . "*Sub Cmt Geral*Cel QOEPM Márcio Silva*\n"
        . "*CPA/I-9*Ten. Cel QOEPM Sousa*\n"
        . "*35º BPM Ten Cel Fernando Lustosa*\n"
        . " *2 pel BARÃO DE GRAJAÚ*";
    public const RODAPE_PADRAO = "*CPAI/9 - Guardião do Leste Maranhense*\n*PMMA - 190 anos atendendo você*";

    private const POSTOS = '/\b(CEL|TEN|MAJ|CAP|SUB|SGT|CB|SD|ASP|AL|1º|2º|3º|ST)\b/iu';

    public static function gerar(array $s, ?string $cabecalho = null, ?string $rodape = null): string
    {
        $v = fn (string $k) => trim((string) ($s[$k] ?? ''));
        $blocos = [];
        $cab = rtrim($cabecalho ?? self::CABECALHO_PADRAO);
        if (trim($cab) !== '') $blocos[] = $cab;

        $blocos[] = rtrim('*SERVIÇO DO DIA:* ' . $v('servico'));
        $blocos[] = rtrim('*CPU DO BPM:* ' . $v('cpu'));
        $blocos[] = rtrim('*TÍTULO DA OCORRÊNCIA:* ' . $v('titulo'));
        $blocos[] = self::equipe($v('equipe'));

        $dados = [
            rtrim('*B.O*: ' . $v('bo')),
            rtrim('*DATA:* ' . $v('data')),
            rtrim('*HORA:* ' . $v('hora')),
            rtrim('*LOCAL:* ' . ($v('local') === '' ? '' : rtrim($v('local'), '.') . '.')),
        ];
        if ($v('referencia') !== '') $dados[] = '*PONTO DE REFERÊNCIA:* ' . $v('referencia');
        $dados[] = '*COORDENADAS:*';
        if ($v('coordenadas') !== '') $dados[] = $v('coordenadas');
        $blocos[] = implode("\n", $dados);

        $blocos[] = self::bloco('*PROCEDIMENTO ADOTADO:*', $v('procedimento'));

        foreach (Rotulos::PESSOAS as $k) {
            // VÍTIMA e ACUSADO aparecem sempre (como no modelo); os demais só quando houver
            if ($v($k) === '' && !in_array($k, ['vitima', 'acusado'], true)) continue;
            $blocos[] = self::bloco('*' . Rotulos::rotulo($k) . ':*', $v($k));
        }

        $veiculos = array_filter(array_map('trim', explode("\n", $v('veiculo'))));
        if ($veiculos) $blocos[] = implode("\n", array_map(fn ($x) => '*VEÍCULO:* ' . $x, $veiculos));
        $objetos = array_filter(array_map('trim', explode("\n", $v('objetos'))));
        if ($objetos) $blocos[] = "*OBJETOS:*\n" . implode("\n", array_map(fn ($x) => '- ' . $x, $objetos));

        $rod = trim($rodape ?? self::RODAPE_PADRAO);
        $blocos[] = implode("\n", array_filter(['*HISTÓRICO:*', $v('historico'), $rod], fn ($x) => $x !== ''));
        return implode("\n\n", $blocos);
    }

    private static function bloco(string $rotulo, string $valor): string
    {
        return $valor === '' ? $rotulo : $rotulo . "\n" . $valor;
    }

    /** "Alfa ⏎ Sgt Fulano ⏎ Sd Beltrano": a 1ª linha curta e sem posto vira o nome da equipe. */
    private static function equipe(string $txt): string
    {
        $linhas = array_values(array_filter(array_map('trim', explode("\n", $txt))));
        if (!$linhas) return '*EQUIPE:*';
        $nome = '';
        if (count($linhas) > 1 && !preg_match(self::POSTOS, $linhas[0]) && count(preg_split('/\s+/', $linhas[0])) <= 3) {
            $nome = array_shift($linhas);
        }
        return rtrim('*EQUIPE:* ' . $nome) . "\n" . implode("\n", $linhas);
    }
}
