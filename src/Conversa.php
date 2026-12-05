<?php
declare(strict_types=1);

/**
 * Conversa do robô: perguntas agrupadas em 7 etapas, ou importação de um relatório colado.
 * Recebe uma mensagem e devolve a lista de respostas (texto). Não envia nada sozinho.
 */
final class Conversa
{
    public const ETAPAS = [
        'fato' => ['tipo' => 'modelo', 'campos' => ['titulo', 'data', 'hora', 'bo'], 'obrig' => ['titulo', 'data', 'hora'],
            'texto' => "*1/7 – Fato*\nCopie o modelo abaixo, preencha e envie.\nNa data vale *hoje* ou *ontem*; na hora vale *agora*. Sem o nº do B.O ainda? Deixe em branco."],
        'local' => ['tipo' => 'modelo', 'campos' => ['local', 'referencia', 'coordenadas'], 'obrig' => ['local'],
            'texto' => "*2/7 – Local*\nNo LOCAL: rua, nº, bairro e município.\nPara as coordenadas, se estiver no local, pode mandar a *localização* do WhatsApp (📎 › Localização)."],
        'equipe' => ['tipo' => 'modelo', 'campos' => ['servico', 'cpu', 'equipe'], 'obrig' => ['equipe'],
            'texto' => "*3/7 – Equipe*\nNa EQUIPE, um policial por linha (ex.: *Sgt Fulano*)."],
        'envolvidos' => ['tipo' => 'lista', 'campos' => ['vitima', 'acusado', 'comunicante', 'testemunha', 'envolvido'], 'obrig' => [],
            'texto' => "*4/7 – Envolvidos*\nEmbaixo de cada grupo: nome, CPF, nascimento, endereço e telefone, um por linha. Duas pessoas no mesmo grupo: uma linha em branco entre elas.\nApague o que não tiver. Pode mandar em várias mensagens.\nQuando terminar (ou se não houver), mande *pronto*."],
        'bens' => ['tipo' => 'lista', 'campos' => ['veiculo', 'objetos'], 'obrig' => [],
            'texto' => "*5/7 – Veículos e objetos*\nUm item por linha (ex.: *Moto Honda CG 160, placa ABC1D23, cor preta* / *1 celular Samsung (apreendido)*).\nQuando terminar (ou se não houver), mande *pronto*."],
        'procedimento' => ['tipo' => 'texto', 'campos' => ['procedimento'], 'obrig' => ['procedimento'],
            'texto' => "*6/7 – Procedimento adotado*\nEscreva o que foi feito (ex.: partes conduzidas à delegacia de plantão)."],
        'historico' => ['tipo' => 'texto', 'campos' => ['historico'], 'obrig' => ['historico'],
            'texto' => "*7/7 – Histórico*\nEscreva o histórico da ocorrência numa mensagem."],
    ];

    private const RE_PRONTO = '/^(PRONTO|OK|NAO|N|NENHUM|NENHUMA|NADA|SEM \w+|NAO HA|NAO TEM|NAO HOUVE|PROXIMO|PROXIMA)$/';

    private DateTimeImmutable $agora;

    /** @var callable|null fn(array $estadoBo): array{bytes:string,nome:string,paginas:int,fichas:array} */
    private $gerarPdf;

    public function __construct(private Armazem $armazem, private array $cfg = [], ?DateTimeImmutable $agora = null, ?callable $gerarPdf = null)
    {
        $this->gerarPdf = $gerarPdf;
        $fuso = new DateTimeZone((string) ($cfg['fuso'] ?? 'America/Fortaleza'));
        $this->agora = $agora ? $agora->setTimezone($fuso) : new DateTimeImmutable('now', $fuso);
    }

    /** @param array{tipo:string,texto?:string,lat?:float|string,lon?:float|string} $msg */
    public function processar(string $numero, array $msg): array
    {
        $estado = $this->armazem->ler($numero);
        $texto = trim((string) ($msg['texto'] ?? ''));
        $cmd = Rotulos::normalizar($texto);
        $cmd = trim($cmd, " .!");

        if (in_array($cmd, ['CANCELAR', 'APAGAR', 'SAIR', 'PARAR', 'CANCELA'], true)) {
            $this->armazem->apagar($numero);
            return [$estado ? '🗑️ BO cancelado. Os dados foram apagados daqui.' : 'Não há BO em andamento.'];
        }
        if (in_array($cmd, ['NOVO', 'NOVO BO', 'BO', 'INICIAR', 'COMECAR', 'NOVA OCORRENCIA'], true)) {
            $estado = ['etapa' => 'fato', 'secoes' => $this->padroes(), 'ultimo' => null, 'importado' => false];
            return $this->salvarE($numero, $estado, array_merge(['📝 Novo BO. São 7 etapas; a qualquer momento: *voltar*, *ver* ou *cancelar*.'], $this->perguntar('fato', $estado)));
        }
        if (in_array($cmd, ['AJUDA', 'MENU', '?', 'COMANDOS'], true)) return [$this->ajuda()];

        if ($estado === null) {
            if (($msg['tipo'] ?? '') === 'texto' && count(Rotulos::analisar($texto)['rotulos']) >= 3) {
                $estado = ['etapa' => 'fato', 'secoes' => $this->padroes(), 'ultimo' => null, 'importado' => false];
                return $this->importar($numero, $estado, $texto);
            }
            return [$this->ajuda()];
        }

        if (in_array($cmd, ['VER', 'RESUMO', 'RELATORIO', 'MOSTRAR'], true)) {
            $etapa = match ($estado['etapa']) {
                'revisao' => 'revisão', 'complementos' => 'etapa final (dados do BO)',
                default => 'etapa ' . (array_search($estado['etapa'], array_keys(self::ETAPAS), true) + 1) . '/7',
            };
            return [$this->relatorio($estado), "Você está na {$etapa}. Continue de onde parou."];
        }

        $tipo = $msg['tipo'] ?? 'texto';
        if ($tipo === 'localizacao') {
            $estado['secoes']['coordenadas'] = self::coordenadas((string) ($msg['lat'] ?? '') . ', ' . (string) ($msg['lon'] ?? ''));
            $resp = ['📍 Coordenadas anotadas: ' . $estado['secoes']['coordenadas']];
            if ($estado['etapa'] === 'revisao') $resp[] = 'Mande *ver* para conferir o relatório ou *ok* para encerrar.';
            elseif ($estado['etapa'] === 'local' && trim($estado['secoes']['local'] ?? '') === '') $resp[] = 'Agora envie o modelo do LOCAL preenchido.';
            return $this->salvarE($numero, $estado, $resp);
        }
        if ($tipo !== 'texto' || $texto === '') {
            return ['Só consigo ler *texto* e *localização*. Áudio, foto e documento ficam de fora (e não são guardados).'];
        }

        if ($estado['etapa'] === 'revisao') return $this->revisar($numero, $estado, $texto, $cmd);
        if ($estado['etapa'] === 'complementos') return $this->complementar($numero, $estado, $texto, $cmd);

        if ($cmd === 'VOLTAR') {
            $chaves = array_keys(self::ETAPAS);
            $i = max(0, (int) array_search($estado['etapa'], $chaves, true) - 1);
            $estado['etapa'] = $chaves[$i];
            $estado['ultimo'] = null;
            return $this->salvarE($numero, $estado, $this->perguntar($chaves[$i], $estado));
        }
        if ($cmd === 'PULAR') {
            $faltam = $this->faltando($estado, $estado['etapa']);
            if ($faltam) return ['Esta etapa tem campo obrigatório: ' . $this->nomes($faltam) . '.'];
            return $this->avancar($numero, $estado);
        }

        // relatório inteiro colado no meio das etapas
        if (count(Rotulos::analisar($texto)['rotulos']) >= 5) return $this->importar($numero, $estado, $texto);

        $def = self::ETAPAS[$estado['etapa']];
        return match ($def['tipo']) {
            'modelo' => $this->etapaModelo($numero, $estado, $texto),
            'lista' => $this->etapaLista($numero, $estado, $texto, $cmd),
            default => $this->etapaTexto($numero, $estado, $texto),
        };
    }

    // ---------- etapas ----------

    private function etapaModelo(string $numero, array $estado, string $texto): array
    {
        $etapa = $estado['etapa'];
        $lido = Rotulos::analisar($texto, $this->rodape());
        if ($lido['rotulos']) {
            $estado['secoes'] = $this->mesclar($estado['secoes'], $lido['secoes'], false);
        } else {
            $vazios = array_values(array_filter(self::ETAPAS[$etapa]['obrig'], fn ($k) => trim($estado['secoes'][$k] ?? '') === ''));
            if (count($vazios) !== 1) {
                return ['Não reconheci. Copie o modelo, preencha e envie mantendo os rótulos (como *DATA:*).', $this->modelo($etapa, $estado)];
            }
            $estado['secoes'][$vazios[0]] = $texto;
        }
        $erros = $this->normalizar($estado);
        $faltam = $this->faltando($estado, $etapa);
        if ($erros || $faltam) {
            $msg = array_merge($erros, $faltam ? ['Faltou: ' . $this->nomes($faltam) . '.'] : []);
            $soFaltam = array_values(array_unique(array_merge($faltam, array_keys($erros))));
            return $this->salvarE($numero, $estado, [implode("\n", $msg), $this->modelo($etapa, $estado, $soFaltam)]);
        }
        return $this->avancar($numero, $estado);
    }

    private function etapaLista(string $numero, array $estado, string $texto, string $cmd): array
    {
        $etapa = $estado['etapa'];
        $linhas = preg_split('/\r\n|\r|\n/', $texto) ?: [];
        $terminou = false;
        if ($linhas && preg_match(self::RE_PRONTO, trim(Rotulos::normalizar((string) end($linhas)), ' .!'))) {
            array_pop($linhas);
            $terminou = true;
        }
        $resto = trim(implode("\n", $linhas));
        if ($resto !== '') {
            $lido = Rotulos::analisar($resto, $this->rodape());
            if ($lido['rotulos']) {
                $estado['secoes'] = $this->mesclar($estado['secoes'], $lido['secoes'], true);
                $estado['ultimo'] = end($lido['rotulos']);
            } elseif (!empty($estado['ultimo'])) {
                $estado['secoes'] = $this->mesclar($estado['secoes'], [$estado['ultimo'] => $resto], true);
            } else {
                $ex = $etapa === 'bens' ? '*VEÍCULO:*' : '*VÍTIMA:*';
                return ["Comece pelo grupo, ex.: {$ex} e os dados embaixo. Ou mande *pronto* se não houver."];
            }
        }
        if ($terminou) return $this->avancar($numero, $estado);
        $resumo = [];
        foreach (self::ETAPAS[$etapa]['campos'] as $k) {
            $v = trim($estado['secoes'][$k] ?? '');
            if ($v === '') continue;
            $n = in_array($k, Rotulos::PESSOAS, true) ? count(preg_split("/\n\s*\n/", $v)) : count(array_filter(explode("\n", $v)));
            $resumo[] = ucfirst(mb_strtolower(Rotulos::rotulo($k))) . ": {$n}";
        }
        $txt = $resto === '' ? 'Mande os dados ou *pronto* para seguir.' : 'Anotado ✅' . ($resumo ? ' (' . implode(', ', $resumo) . ')' : '') . "\nMande mais ou *pronto* para seguir.";
        return $this->salvarE($numero, $estado, [$txt]);
    }

    private function etapaTexto(string $numero, array $estado, string $texto): array
    {
        $chave = self::ETAPAS[$estado['etapa']]['campos'][0];
        $lido = Rotulos::analisar($texto, $this->rodape());
        if ($lido['rotulos'] && $lido['rotulos'][0] === $chave) {
            $estado['secoes'] = $this->mesclar($estado['secoes'], $lido['secoes'], false);
        } else {
            $estado['secoes'][$chave] = $chave === 'historico' ? $this->tirarRodape($texto) : $texto;
        }
        if ($this->faltando($estado, $estado['etapa'])) return ['Mande o texto, por favor.'];
        return $this->avancar($numero, $estado);
    }

    private function revisar(string $numero, array $estado, string $texto, string $cmd): array
    {
        if (preg_match('/^(OK|FINALIZAR|CONCLUIR|FIM|ENCERRAR|PRONTO|CONCLUIDO)$/', $cmd)) {
            $this->armazem->apagar($numero);
            return ['✅ Encerrado. Os dados deste BO foram apagados daqui. Bom serviço!'];
        }
        if ($cmd === 'VOLTAR') {
            $estado['etapa'] = 'historico';
            return $this->salvarE($numero, $estado, $this->perguntar('historico', $estado));
        }
        [$bo, $errosBo, $vistosBo] = BoComplemento::analisar($texto, $estado['bo'] ?? [], $this->fato($estado), $this->agora);
        $semBo = implode("\n", array_filter(preg_split('/\r\n|\r|\n/', $texto) ?: [], fn ($l) => BoComplemento::identificar($l) === null));
        $lido = Rotulos::analisar($semBo, $this->rodape());
        if (!$lido['rotulos'] && !$vistosBo) {
            return ["Para corrigir, mande o campo com o valor certo, ex.: *HORA: 14:30* ou *TIPO: 2* (pode mandar vários de uma vez).\nPara encerrar e apagar os dados daqui: *ok*."];
        }
        $estado['bo'] = $bo;
        $estado['secoes'] = $this->mesclar($estado['secoes'], $lido['secoes'], false);
        $erros = array_merge($this->normalizar($estado), $errosBo);
        $nomes = array_merge(array_map(fn ($k) => Rotulos::rotulo($k), array_unique($lido['rotulos'])), array_map(fn ($k) => BoComplemento::CAMPOS[$k][0], $vistosBo));
        $resp = ['✏️ Corrigido: ' . implode(', ', $nomes) . '.'];
        if ($erros) $resp[] = implode("\n", $erros);
        return $this->finalizar($numero, $estado, $resp);
    }

    private function complementar(string $numero, array $estado, string $texto, string $cmd): array
    {
        if ($cmd === 'VOLTAR') {
            $estado['etapa'] = 'historico';
            return $this->salvarE($numero, $estado, $this->perguntar('historico', $estado));
        }
        [$bo, $errosBo, $vistosBo] = BoComplemento::analisar($texto, $estado['bo'] ?? [], $this->fato($estado), $this->agora);
        $semBo = implode("\n", array_filter(preg_split('/\r\n|\r|\n/', $texto) ?: [], fn ($l) => BoComplemento::identificar($l) === null));
        $lido = Rotulos::analisar($semBo, $this->rodape());
        if (!$vistosBo && !$lido['rotulos']) {
            return ['Não reconheci. Copie o modelo, preencha e envie mantendo os rótulos (como *TIPO:*).', $this->modeloComplementos($estado)];
        }
        $estado['bo'] = $bo;
        if ($lido['rotulos']) $estado['secoes'] = $this->mesclar($estado['secoes'], $lido['secoes'], false);
        $erros = array_merge($this->normalizar($estado), $errosBo);
        return $this->finalizar($numero, $estado, $erros ? [implode("\n", $erros)] : []);
    }

    /** Depois do relatório: pergunta o que o BO exige; se não faltar nada, gera e envia o PDF. */
    private function finalizar(string $numero, array $estado, array $resp): array
    {
        $estado['bo'] = $estado['bo'] ?? [];
        $faltam = BoComplemento::pendentes($estado['secoes'], $estado['bo']);
        $secoesFaltando = $this->secoesObrigatoriasFaltando($estado);
        if ($faltam || $secoesFaltando) {
            $estado['etapa'] = 'complementos';
            $resp[] = "*Últimos dados para o BO* (o relatório não traz). Copie o modelo abaixo, preencha e envie:\n" . BoComplemento::explicacao($faltam);
            $resp[] = BoComplemento::modelo($faltam, $secoesFaltando);
            return $this->salvarE($numero, $estado, $resp);
        }
        $estado['etapa'] = 'revisao';
        if ($this->gerarPdf === null) {
            $resp[] = $this->relatorio($estado);
            $resp[] = $this->instrucoesRevisao();
            return $this->salvarE($numero, $estado, $resp);
        }
        try {
            $bo = BoEstado::montar($estado['secoes'], $estado['bo'], (array) ($this->cfg['unidade_bo'] ?? []));
            $pdf = ($this->gerarPdf)($bo);
        } catch (Throwable $e) {
            error_log('bo-pmma-robo: falha ao gerar PDF (' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine() . ')');
            $resp[] = '⚠️ Não consegui gerar o PDF agora. Segue o relatório em texto.';
            $resp[] = $this->relatorio($estado);
            return $this->salvarE($numero, $estado, $resp);
        }
        $fichas = $pdf['fichas'] ? ' + fichas ' . implode(', ', array_map(fn ($f) => preg_replace('/ \(.*\)$/', '', $f), $pdf['fichas'])) : '';
        $resp[] = ['tipo' => 'documento', 'bytes' => $pdf['bytes'], 'nome' => $pdf['nome'], 'legenda' => "BO{$fichas} – {$pdf['paginas']} páginas"];
        $resp[] = "📄 BO gerado. Confira o PDF acima.\n"
            . "Para corrigir, mande o campo com o valor certo (ex.: *HORA: 14:30*, *TIPO: 2*, *FECHAMENTO: 23:40*) que eu gero de novo.\n"
            . "Quando terminar, mande *ok* para apagar os dados daqui.";
        return $this->salvarE($numero, $estado, $resp);
    }

    private function secoesObrigatoriasFaltando(array $estado): array
    {
        $f = [];
        foreach (['equipe', 'historico'] as $k) if (trim((string) ($estado['secoes'][$k] ?? '')) === '') $f[] = $k;
        return $f;
    }

    private function modeloComplementos(array $estado): string
    {
        return BoComplemento::modelo(BoComplemento::pendentes($estado['secoes'], $estado['bo'] ?? []), $this->secoesObrigatoriasFaltando($estado));
    }

    private function fato(array $estado): array
    {
        return ['data' => (string) ($estado['secoes']['data'] ?? ''), 'hora' => (string) ($estado['secoes']['hora'] ?? '')];
    }

    private function importar(string $numero, array $estado, string $texto): array
    {
        $lido = Rotulos::analisar($texto, $this->rodape());
        $estado['secoes'] = $this->mesclar($estado['secoes'], $lido['secoes'], false);
        $estado['importado'] = true;
        $presentes = $lido['rotulos'];
        // relatório completo: veículos e objetos ausentes significam "não houve" (o modelo omite)
        if (count(array_unique($lido['rotulos'])) >= 5) $presentes = array_merge($presentes, self::ETAPAS['envolvidos']['campos'], self::ETAPAS['bens']['campos']);
        $estado['presentes'] = array_values(array_unique(array_merge($estado['presentes'] ?? [], $presentes)));
        $erros = $this->normalizar($estado);
        $estado['etapa'] = 'fato';
        $resp = ['📥 Relatório recebido (' . count(array_unique($lido['rotulos'])) . ' campos). Vou perguntar só o que faltar.'];
        if ($erros) $resp[] = implode("\n", $erros);
        $proxima = $this->proximaIncompleta($estado, 0);
        return $this->irPara($numero, $estado, $proxima, $resp);
    }

    // ---------- navegação ----------

    private function avancar(string $numero, array $estado): array
    {
        $chaves = array_keys(self::ETAPAS);
        $i = (int) array_search($estado['etapa'], $chaves, true) + 1;
        $proxima = !empty($estado['importado']) ? $this->proximaIncompleta($estado, $i) : ($chaves[$i] ?? 'revisao');
        return $this->irPara($numero, $estado, $proxima, []);
    }

    private function irPara(string $numero, array $estado, string $etapa, array $resp): array
    {
        $estado['etapa'] = $etapa;
        $estado['ultimo'] = null;
        if ($etapa === 'revisao') {
            return $this->finalizar($numero, $estado, $resp);
        } else {
            $resp = array_merge($resp, $this->perguntar($etapa, $estado));
        }
        return $this->salvarE($numero, $estado, $resp);
    }

    private function proximaIncompleta(array $estado, int $desde): string
    {
        $chaves = array_keys(self::ETAPAS);
        for ($i = $desde; $i < count($chaves); $i++) {
            $def = self::ETAPAS[$chaves[$i]];
            if ($def['tipo'] === 'lista') {
                if (!array_intersect($def['campos'], $estado['presentes'] ?? [])) return $chaves[$i];
            } elseif ($this->faltando($estado, $chaves[$i])) {
                return $chaves[$i];
            }
        }
        return 'revisao';
    }

    private function perguntar(string $etapa, array $estado): array
    {
        $def = self::ETAPAS[$etapa];
        if ($def['tipo'] === 'texto') return [$def['texto']];
        return [$def['texto'], $this->modelo($etapa, $estado)];
    }

    /** Modelo para copiar, já com o que se sabe preenchido. */
    private function modelo(string $etapa, array $estado, ?array $so = null): string
    {
        $def = self::ETAPAS[$etapa];
        $linhas = [];
        foreach ($so ?: $def['campos'] as $k) {
            $v = $def['tipo'] === 'lista' ? '' : trim($estado['secoes'][$k] ?? '');
            $rot = Rotulos::rotulo($k);
            if ($k === 'equipe' || $def['tipo'] === 'lista') {
                $linhas[] = $rot . ':' . ($v !== '' ? "\n" . $v : '') . ($def['tipo'] === 'lista' ? "\n" : '');
            } else {
                $linhas[] = $rot . ': ' . $v;
            }
        }
        return rtrim(implode("\n", $linhas));
    }

    private function salvarE(string $numero, array $estado, array $resp): array
    {
        $this->armazem->gravar($numero, $estado);
        return $resp;
    }

    // ---------- dados ----------

    private function padroes(): array
    {
        $p = (array) ($this->cfg['padroes'] ?? []);
        $s = ['data' => $this->agora->format('d/m/Y')];
        foreach (['servico', 'cpu', 'equipe'] as $k) {
            if (trim((string) ($p[$k] ?? '')) !== '') $s[$k] = trim((string) $p[$k]);
        }
        return $s;
    }

    private function mesclar(array $atual, array $novas, bool $acrescentar): array
    {
        foreach ($novas as $k => $v) {
            $v = trim((string) $v);
            $antigo = trim((string) ($atual[$k] ?? ''));
            if ($acrescentar && $antigo !== '' && $v !== '' && !in_array($k, Rotulos::EM_LINHA, true)) {
                $atual[$k] = $antigo . (in_array($k, Rotulos::PESSOAS, true) ? "\n\n" : "\n") . $v;
            } elseif ($v !== '' || !$acrescentar) {
                $atual[$k] = $v;
            }
        }
        return $atual;
    }

    /** Ajusta data, hora e coordenadas. Devolve [chave => mensagem de erro]. */
    private function normalizar(array &$estado): array
    {
        $erros = [];
        $s = &$estado['secoes'];
        if (trim($s['data'] ?? '') !== '') {
            $d = self::data($s['data'], $this->agora);
            if ($d === null) $erros['data'] = "⚠️ Não entendi a DATA \"{$s['data']}\". Use dd/mm/aaaa, *hoje* ou *ontem*.";
            else $s['data'] = $d;
        }
        if (trim($s['hora'] ?? '') !== '') {
            $h = self::hora($s['hora'], $this->agora);
            if ($h === null) $erros['hora'] = "⚠️ Não entendi a HORA \"{$s['hora']}\". Use hh:mm ou *agora*.";
            else $s['hora'] = $h;
        }
        if (trim($s['coordenadas'] ?? '') !== '') $s['coordenadas'] = self::coordenadas($s['coordenadas']);
        foreach (array_keys($erros) as $k) $s[$k] = '';
        return $erros;
    }

    private function faltando(array $estado, string $etapa): array
    {
        return array_values(array_filter(self::ETAPAS[$etapa]['obrig'], fn ($k) => trim((string) ($estado['secoes'][$k] ?? '')) === ''));
    }

    private function nomes(array $chaves): string
    {
        return implode(', ', array_map(fn ($k) => Rotulos::rotulo($k), $chaves));
    }

    private function relatorio(array $estado): string
    {
        return Relatorio::gerar($estado['secoes'], $this->cfg['cabecalho'] ?? null, $this->cfg['rodape'] ?? null);
    }

    private function rodape(): string
    {
        return (string) ($this->cfg['rodape'] ?? Relatorio::RODAPE_PADRAO);
    }

    private function tirarRodape(string $texto): string
    {
        $lido = Rotulos::analisar("HISTÓRICO:\n" . $texto, $this->rodape());
        return $lido['secoes']['historico'] ?? $texto;
    }

    private function instrucoesRevisao(): string
    {
        return "☝️ Relatório pronto. Copie a mensagem acima e cole no site em *Criar BO pelo WhatsApp* para gerar o PDF.\n"
            . "Para corrigir, mande o campo com o valor certo, ex.: *HORA: 14:30*.\n"
            . "Quando terminar, mande *ok* para apagar os dados daqui.";
    }

    private function ajuda(): string
    {
        $h = (int) ($this->cfg['expira_horas'] ?? 6);
        return "🤖 *Robô do BO – 2º Pelotão*\n"
            . "• *novo* – começar um BO (7 etapas curtas)\n"
            . "• Ou cole um relatório no modelo do grupo: eu pergunto só o que faltar\n"
            . "• *ver* – ver como está  • *voltar* / *pular* – navegar\n"
            . "• *cancelar* – apagar tudo\n"
            . "No fim eu pergunto só o que o BO exige e você recebe o *BO em PDF* aqui mesmo. Os dados ficam aqui no máximo {$h} h e são apagados ao encerrar.";
    }

    // ---------- formatos ----------

    public static function data(string $v, DateTimeImmutable $agora): ?string
    {
        $n = Rotulos::normalizar($v);
        $rel = ['HOJE' => 0, 'ONTEM' => 1, 'ANTEONTEM' => 2];
        if (isset($rel[$n])) return $agora->modify("-{$rel[$n]} day")->format('d/m/Y');
        if (!preg_match('/^(\d{1,2})\s*[\/\-.]\s*(\d{1,2})(?:\s*[\/\-.]\s*(\d{2}|\d{4}))?$/', $n, $m)) return null;
        $a = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : (int) $agora->format('Y');
        if ($a < 100) $a += 2000;
        if (!checkdate((int) $m[2], (int) $m[1], $a)) return null;
        return sprintf('%02d/%02d/%04d', $m[1], $m[2], $a);
    }

    public static function hora(string $v, DateTimeImmutable $agora): ?string
    {
        $n = str_replace(' ', '', Rotulos::normalizar($v));
        if ($n === 'AGORA') return $agora->format('H:i');
        if (preg_match('/^(\d{1,2})(?:[:H.](\d{2})?(?:MIN)?)?(?:HS?)?$/', $n, $m) || preg_match('/^(\d{2})(\d{2})$/', $n, $m)) {
            $h = (int) $m[1];
            $mi = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 0;
            if ($h <= 23 && $mi <= 59) return sprintf('%02d:%02d', $h, $mi);
        }
        return null;
    }

    /** "-6.75, -43.02" ou "Lat: -6.75 Long: -43.02" -> "Lat: -6.75 Long: -43.02". */
    public static function coordenadas(string $v): string
    {
        preg_match_all('/-?\d{1,3}\.\d+/', $v, $m);
        if (count($m[0]) !== 2) preg_match_all('/-?\d{1,3},\d+/', $v, $m);
        if (count($m[0]) === 2) {
            [$lat, $lon] = array_map(fn ($x) => str_replace(',', '.', $x), $m[0]);
            return "Lat: {$lat} Long: {$lon}";
        }
        return trim($v);
    }
}
