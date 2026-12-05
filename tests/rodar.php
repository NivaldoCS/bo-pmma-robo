<?php
declare(strict_types=1);
// Testes do robô (sem dependências). Uso: php tests/rodar.php
// Todos os dados são fictícios.

require __DIR__ . '/../src/Rotulos.php';
require __DIR__ . '/../src/Relatorio.php';
require __DIR__ . '/../src/Armazem.php';
require __DIR__ . '/../src/Conversa.php';
require __DIR__ . '/../src/WhatsApp.php';
require __DIR__ . '/../src/Webhook.php';
require __DIR__ . '/../src/Limite.php';
require __DIR__ . '/../src/Verificador.php';
require __DIR__ . '/../src/Bo/Estado.php';
require __DIR__ . '/../src/Bo/Complemento.php';
require __DIR__ . '/../src/Bo/Mapa.php';
require __DIR__ . '/../src/Bo/Gerador.php';
require __DIR__ . '/../lib/fpdf/fpdf.php';
require __DIR__ . '/../lib/fpdi/src/autoload.php';

$falhas = 0; $total = 0;
function teste(string $nome, callable $f): void {
    global $falhas, $total; $total++;
    try { $f(); echo "ok   - {$nome}\n"; }
    catch (Throwable $e) { $falhas++; echo "FALHA - {$nome}: {$e->getMessage()} (linha {$e->getLine()})\n"; }
}
function igual($esperado, $obtido, string $msg = ''): void {
    if ($esperado !== $obtido) throw new Exception($msg . "\n  esperado: " . var_export($esperado, true) . "\n  obtido:   " . var_export($obtido, true));
}
function contem(string $agulha, string $palheiro): void {
    if (!str_contains($palheiro, $agulha)) throw new Exception("não contém " . var_export($agulha, true) . " em:\n" . $palheiro);
}
function pasta(): string { $d = sys_get_temp_dir() . '/robo-teste-' . bin2hex(random_bytes(4)); mkdir($d); return $d; }

const NUM = '5599991112222';
$AGORA = new DateTimeImmutable('2026-12-04 21:30', new DateTimeZone('America/Fortaleza'));
$CFG = ['numeros_autorizados' => [NUM], 'app_secret' => 'segredo-teste', 'token_verificacao' => 'tok123',
        'padroes' => ['cpu' => '(99) 98888-0000', 'equipe' => "Sgt Fulano Teste\nSd Beltrano Teste"]];

function falar(Conversa $c, string $texto): array { return $c->processar(NUM, ['tipo' => 'texto', 'texto' => $texto]); }

// ---------- formatos ----------
teste('data: hoje, ontem, dd/mm, dd/mm/aa', function () use ($AGORA) {
    igual('04/12/2026', Conversa::data('hoje', $AGORA));
    igual('03/12/2026', Conversa::data('Ontem', $AGORA));
    igual('01/12/2026', Conversa::data('1/12', $AGORA));
    igual('05/11/2026', Conversa::data('5-11-26', $AGORA));
    igual(null, Conversa::data('31/02/2026', $AGORA));
    igual(null, Conversa::data('amanhã talvez', $AGORA));
});
teste('hora: agora, 14h, 14h30, 1430, 9:05', function () use ($AGORA) {
    igual('21:30', Conversa::hora('agora', $AGORA));
    igual('14:00', Conversa::hora('14h', $AGORA));
    igual('14:30', Conversa::hora('14h30min', $AGORA));
    igual('14:30', Conversa::hora('1430', $AGORA));
    igual('09:05', Conversa::hora('9:05', $AGORA));
    igual(null, Conversa::hora('25:00', $AGORA));
});
teste('coordenadas em vários formatos', function () {
    igual('Lat: -6.7512 Long: -43.0234', Conversa::coordenadas('-6.7512, -43.0234'));
    igual('Lat: -6.7512 Long: -43.0234', Conversa::coordenadas('Lat: -6.7512 Long: -43.0234'));
    igual('Lat: -6.7512 Long: -43.0234', Conversa::coordenadas('-6,7512 -43,0234'));
});

// ---------- rótulos ----------
teste('reconhece rótulos com asterisco, acento e variações', function () {
    igual(['bo', ''], Rotulos::identificar('*B.O*: '));
    igual(['bo', '123/2026'], Rotulos::identificar('*B.O*: 123/2026'));
    igual(['titulo', 'Ameaça'], Rotulos::identificar('*TÍTULO DA OCORRÊNCIA:* Ameaça'));
    igual(['vitima', ''], Rotulos::identificar('*VÍTIMA:*'));
    igual(['procedimento', ''], Rotulos::identificar('PROCEDIMENTO ADOTADO'));
    igual(null, Rotulos::identificar('CPF: 000.000.000-00'));
    igual(null, Rotulos::identificar('Lat: -6.75 Long: -43.02'));
    igual(null, Rotulos::identificar('Endereço: Rua A'));
});
teste('analisa o relatório gerado e ignora cabeçalho e rodapé', function () {
    $txt = Relatorio::gerar(['titulo' => 'Ameaça', 'local' => 'Rua das Flores, nº 10, bairro Centro, Barão de Grajaú MA',
        'vitima' => "MARIA TESTE\nCPF: 000.000.000-00", 'historico' => "Linha 1\nLinha 2"]);
    $s = Rotulos::analisar($txt, Relatorio::RODAPE_PADRAO)['secoes'];
    igual('Ameaça', $s['titulo']);
    igual('Rua das Flores, nº 10, bairro Centro, Barão de Grajaú MA.', $s['local']);
    igual("MARIA TESTE\nCPF: 000.000.000-00", $s['vitima']);
    igual("Linha 1\nLinha 2", $s['historico']);
    igual('', $s['acusado']);
});

// ---------- relatório ----------
teste('relatório no modelo do grupo', function () {
    $txt = Relatorio::gerar(['servico' => '04/12/2026', 'cpu' => '(99) 98888-0000', 'titulo' => 'Ameaça',
        'equipe' => "Alfa\nSgt Fulano\nSd Beltrano", 'bo' => '', 'data' => '04/12/2026', 'hora' => '21:00',
        'local' => 'Rua A, nº 1, bairro Centro, Barão de Grajaú MA', 'coordenadas' => 'Lat: -6.75 Long: -43.02',
        'procedimento' => 'Conduzidos à delegacia.', 'vitima' => 'MARIA', 'veiculo' => "Moto Honda\nCarro Fiat",
        'objetos' => '1 faca (apreendido)', 'historico' => 'Fato.'], '*CAB*', '*ROD*');
    $esperado = "*CAB*\n\n*SERVIÇO DO DIA:* 04/12/2026\n\n*CPU DO BPM:* (99) 98888-0000\n\n*TÍTULO DA OCORRÊNCIA:* Ameaça\n\n"
        . "*EQUIPE:* Alfa\nSgt Fulano\nSd Beltrano\n\n*B.O*:\n*DATA:* 04/12/2026\n*HORA:* 21:00\n*LOCAL:* Rua A, nº 1, bairro Centro, Barão de Grajaú MA.\n"
        . "*COORDENADAS:*\nLat: -6.75 Long: -43.02\n\n*PROCEDIMENTO ADOTADO:*\nConduzidos à delegacia.\n\n*VÍTIMA:*\nMARIA\n\n*ACUSADO:*\n\n"
        . "*VEÍCULO:* Moto Honda\n*VEÍCULO:* Carro Fiat\n\n*OBJETOS:*\n- 1 faca (apreendido)\n\n*HISTÓRICO:*\nFato.\n*ROD*";
    igual($esperado, $txt);
});

// ---------- armazenamento ----------
teste('armazém cifra, lê, expira e apaga', function () {
    $d = pasta();
    $a = new Armazem($d, 'x', 3600);
    $a->gravar(NUM, ['secoes' => ['vitima' => 'MARIA TESTE']]);
    $arquivos = glob("$d/c_*.dat");
    igual(1, count($arquivos));
    if (str_contains((string) file_get_contents($arquivos[0]), 'MARIA')) throw new Exception('arquivo não está cifrado');
    if (str_contains($arquivos[0], NUM)) throw new Exception('número aparece no nome do arquivo');
    igual('MARIA TESTE', $a->ler(NUM)['secoes']['vitima']);
    igual(null, (new Armazem($d, 'outra-chave', 3600))->ler(NUM), 'chave errada não lê');
    touch($arquivos[0], time() - 7200);
    igual(null, $a->ler(NUM), 'vencido');
    igual([], glob("$d/c_*.dat"), 'vencido é apagado');
    $a->gravar(NUM, ['x' => 1]);
    $a->apagar(NUM);
    igual([], glob("$d/c_*.dat"));
});
teste('mensagem repetida da Meta é ignorada', function () {
    $a = new Armazem(pasta(), 'x');
    igual(false, $a->jaVisto('wamid.1'));
    igual(true, $a->jaVisto('wamid.1'));
    igual(false, $a->jaVisto('wamid.2'));
});

// ---------- WhatsApp / webhook ----------
teste('números autorizados, com e sem o 9', function () {
    igual(true, WhatsApp::autorizado('5599991112222', ['5599991112222']));
    igual(true, WhatsApp::autorizado('559991112222', ['+55 (99) 99111-2222']));
    igual(true, WhatsApp::autorizado('5599991112222', ['559991112222']));
    igual(false, WhatsApp::autorizado('5599991113333', ['5599991112222']));
    igual(false, WhatsApp::autorizado('5599991112222', []));
});
teste('verificação do webhook (GET)', function () use ($CFG) {
    igual(200, Webhook::tratar('GET', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'tok123', 'hub_challenge' => '987'], '', '', $CFG)['status']);
    igual('987', Webhook::tratar('GET', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'tok123', 'hub_challenge' => '987'], '', '', $CFG)['corpo']);
    igual(403, Webhook::tratar('GET', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'errado', 'hub_challenge' => '987'], '', '', $CFG)['status']);
    igual(403, Webhook::tratar('GET', [], '', '', $CFG)['status'], 'abrir no navegador não mostra nada');
    igual(403, Webhook::tratar('GET', ['hub_mode' => 'subscribe', 'hub_verify_token' => '', 'hub_challenge' => '1'], '', '', ['token_verificacao' => ''])['status']);
    igual(405, Webhook::tratar('PUT', [], '', '', $CFG)['status']);
});
teste('POST: assinatura obrigatória e só números autorizados', function () use ($CFG) {
    $payload = ['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => [
        ['id' => 'w1', 'from' => NUM, 'type' => 'text', 'text' => ['body' => 'novo']],
        ['id' => 'w2', 'from' => '5511900001111', 'type' => 'text', 'text' => ['body' => 'oi']],
        ['id' => 'w3', 'from' => NUM, 'type' => 'location', 'location' => ['latitude' => -6.75, 'longitude' => -43.02]],
        ['id' => 'w4', 'from' => NUM, 'type' => 'audio'],
    ]]]]]]];
    $corpo = json_encode($payload);
    $sig = 'sha256=' . hash_hmac('sha256', $corpo, 'segredo-teste');
    igual(403, Webhook::tratar('POST', [], $corpo, '', $CFG)['status'], 'sem assinatura');
    igual(403, Webhook::tratar('POST', [], $corpo, 'sha256=' . hash_hmac('sha256', $corpo, 'outro'), $CFG)['status'], 'assinatura errada');
    $r = Webhook::tratar('POST', [], $corpo, $sig, $CFG);
    igual(200, $r['status']);
    igual(['w1', 'w3', 'w4'], array_column($r['mensagens'], 'id'));
    igual(['texto', 'localizacao', 'outro'], array_column($r['mensagens'], 'tipo'));
});
teste('textos longos são divididos nas quebras de linha', function () {
    $linha = str_repeat('a', 100);
    $partes = WhatsApp::dividir(implode("\n", array_fill(0, 90, $linha)));
    igual(3, count($partes));
    foreach ($partes as $p) if (mb_strlen($p) > WhatsApp::LIMITE) throw new Exception('parte grande demais');
    igual(90, substr_count(implode("\n", $partes), $linha));
});

// ---------- conversa ----------
function gerador(): callable { return fn (array $e) => (new BoGerador(__DIR__ . '/../modelos'))->gerar($e); }

teste('conversa completa nas 7 etapas', function () use ($CFG, $AGORA) {
    $c = new Conversa(new Armazem(pasta(), 'x'), $CFG, $AGORA, gerador());
    $r = falar($c, 'oi');
    contem('*novo*', $r[0]);
    $r = falar($c, 'Novo');
    contem('1/7', $r[1]);
    contem('DATA: 04/12/2026', $r[2]);
    $r = falar($c, "TÍTULO DA OCORRÊNCIA: Ameaça\nDATA: hoje\nHORA: 2130\nB.O:");
    contem('2/7', $r[0]);
    $r = $c->processar(NUM, ['tipo' => 'localizacao', 'lat' => '-6.7512', 'lon' => '-43.0234']);
    contem('Lat: -6.7512 Long: -43.0234', $r[0]);
    $r = falar($c, "LOCAL: Rua das Flores, nº 10, bairro Centro, Barão de Grajaú MA\nPONTO DE REFERÊNCIA: perto da praça\nCOORDENADAS: Lat: -6.7512 Long: -43.0234");
    contem('3/7', $r[0]);
    contem("EQUIPE:\nSgt Fulano Teste\nSd Beltrano Teste", $r[1]);
    contem('CPU DO BPM: (99) 98888-0000', $r[1]);
    $r = falar($c, "SERVIÇO DO DIA: 04/12/2026\nCPU DO BPM: (99) 98888-0000\nEQUIPE:\nSgt Fulano Teste\nSd Beltrano Teste");
    contem('4/7', $r[0]);
    $r = falar($c, "VÍTIMA:\nMARIA TESTE\nCPF: 000.000.000-00\n01/01/1990\nRua A, nº 1, bairro Centro\nTel.: (99) 90000-0000");
    contem('Vítima: 1', $r[0]);
    $r = falar($c, "JOANA TESTE\nCPF: 111.111.111-11");
    contem('Vítima: 2', $r[0]);
    $r = falar($c, "ACUSADO:\nJOSÉ TESTE\npronto");
    contem('5/7', $r[0]);
    $r = falar($c, 'não');
    contem('6/7', $r[0]);
    $r = falar($c, 'Partes conduzidas à delegacia de plantão.');
    contem('7/7', $r[0]);
    $r = falar($c, "A guarnição foi acionada...\nNo local, a vítima relatou...");
    contem('Últimos dados para o BO', $r[0]);
    contem("TIPO:\nAMBIENTE:\nCOMUNICAÇÃO:", $r[1]);
    $r = falar($c, "TIPO: 1\nAMBIENTE: via pública\nCOMUNICAÇÃO: =\nATENDIMENTO: 21:40\nFECHAMENTO: 04/12 23h10\nFOTOGRAFADO: não\nPC ACIONADA: sim\nPC NO LOCAL: não\nIC NO LOCAL: não\nDISPARO: não");
    contem('Confira o PDF', $r[1]);
    igual('documento', $r[0]['tipo']);
    contem('%PDF', substr($r[0]['bytes'], 0, 5));
    $r = falar($c, 'ver');
    $rel = $r[0];
    contem('*TÍTULO DA OCORRÊNCIA:* Ameaça', $rel);
    contem('*HORA:* 21:30', $rel);
    contem("*VÍTIMA:*\nMARIA TESTE\nCPF: 000.000.000-00", $rel);
    contem("Tel.: (99) 90000-0000\n\nJOANA TESTE", $rel);
    contem("*ACUSADO:*\nJOSÉ TESTE", $rel);
    contem("*HISTÓRICO:*\nA guarnição foi acionada...", $rel);
    file_put_contents(sys_get_temp_dir() . '/robo-relatorio-exemplo.txt', $rel);
    $r = falar($c, "HORA: 22h\nTIPO: 2");
    contem('Corrigido: HORA, TIPO', $r[0]);
    igual('documento', $r[1]['tipo']);
    $r = falar($c, 'ok');
    contem('apagados', $r[0]);
    contem('*novo*', falar($c, 'ver')[0], 'depois de encerrar não sobra nada');
});
teste('campos obrigatórios e data inválida', function () use ($CFG, $AGORA) {
    $c = new Conversa(new Armazem(pasta(), 'x'), $CFG, $AGORA);
    falar($c, 'novo');
    $r = falar($c, "TÍTULO DA OCORRÊNCIA:\nDATA: 45/13\nHORA: 10h");
    contem('Não entendi a DATA', $r[0]);
    contem('Faltou: TÍTULO DA OCORRÊNCIA', $r[0]);
    contem('TÍTULO DA OCORRÊNCIA:', $r[1]);
    contem('DATA:', $r[1]);
    if (str_contains($r[1], 'HORA')) throw new Exception('pediu de novo o que já estava certo');
    $r = falar($c, "TÍTULO DA OCORRÊNCIA: Furto\nDATA: ontem");
    contem('2/7', $r[0]);
    $r = falar($c, 'pular');
    contem('obrigatório', $r[0]);
    $r = falar($c, 'Rua B, s/n, Centro');
    contem('3/7', $r[0], 'resposta sem rótulo vai para o único obrigatório que falta');
    $r = falar($c, 'voltar');
    contem('2/7', $r[0]);
    contem('LOCAL: Rua B, s/n, Centro', $r[1]);
    $r = falar($c, 'cancelar');
    contem('apagados', $r[0]);
});
teste('relatório colado: pergunta só o que falta', function () use ($CFG, $AGORA) {
    $c = new Conversa(new Armazem(pasta(), 'x'), $CFG, $AGORA, gerador());
    $colado = Relatorio::CABECALHO_PADRAO . "\n\n*TÍTULO DA OCORRÊNCIA:* Lesão corporal\n\n*EQUIPE:*\nSgt Fulano\n\n*B.O*:\n*DATA:* 03/12/2026\n*HORA:* 23:10\n*LOCAL:* Povoado Teste, zona rural, Barão de Grajaú MA.\n\n"
        . "*VÍTIMA:*\nANA TESTE\n\n*ACUSADO:*\n\n*HISTÓRICO:*\nTexto do fato.\n" . Relatorio::RODAPE_PADRAO;
    $r = falar($c, $colado);
    contem('Relatório recebido', $r[0]);
    contem('6/7', $r[1], 'só falta o procedimento');
    $r = falar($c, 'Vítima orientada a procurar a delegacia.');
    contem('Últimos dados', $r[0]);
    $r = falar($c, "TIPO: comunicação\nAMBIENTE: interior\nCOMUNICAÇÃO: 03/12 23:15\nATENDIMENTO: 03/12 23:30\nFECHAMENTO: agora");
    contem('FOTOGRAFADO:', $r[count($r) - 1]);
    if (str_contains($r[count($r) - 1], 'TIPO:')) throw new Exception('perguntou de novo o que já foi respondido');
    $r = falar($c, "FOTOGRAFADO: sim\nPC ACIONADA: não\nPC NO LOCAL: não\nIC NO LOCAL: não\nDISPARO: sim 2");
    igual('documento', $r[0]['tipo']);
    $r = falar($c, 'ver');
    contem('*TÍTULO DA OCORRÊNCIA:* Lesão corporal', $r[0]);
    contem("*HISTÓRICO:*\nTexto do fato.\n*CPAI/9", $r[0]);
    igual(1, substr_count($r[0], 'CPAI/9'), 'rodapé não duplica');
});
teste('áudio e foto não são aceitos', function () use ($CFG, $AGORA) {
    $c = new Conversa(new Armazem(pasta(), 'x'), $CFG, $AGORA);
    falar($c, 'novo');
    contem('texto', $c->processar(NUM, ['tipo' => 'outro'])[0]);
});
teste('responder(): ignora repetidas', function () use ($CFG) {
    $a = new Armazem(pasta(), 'x');
    $m = [['id' => 'w9', 'de' => NUM, 'tipo' => 'texto', 'texto' => 'novo']];
    igual(3, count(Webhook::responder($m, $a, $CFG)));
    igual(0, count(Webhook::responder($m, $a, $CFG)));
});

teste('limite mensal: para antes da faixa paga e avisa uma vez', function () {
    $arq = pasta() . '/limite.json';
    $l = new Limite($arq, 5);
    $enviadas = [];
    $env = function ($para, $t) use (&$enviadas) { $enviadas[] = $t; return true; };
    igual(4, Webhook::enviar([[NUM, 'a'], [NUM, 'b'], [NUM, 'c'], [NUM, 'd']], $l, $env));
    igual(1, Webhook::enviar([[NUM, 'e']], $l, $env));
    igual(5, $l->enviadasNoMes());
    igual(1, Webhook::enviar([[NUM, 'f'], [NUM, 'g']], $l, $env), 'só o aviso');
    igual(Limite::AVISO, end($enviadas));
    igual(0, Webhook::enviar([[NUM, 'h']], $l, $env), 'depois do aviso, silêncio');
    igual(6, count($enviadas));
    file_put_contents($arq, json_encode(['mes' => '2000-01', 'enviadas' => 999, 'avisado' => true]));
    igual(1, Webhook::enviar([[NUM, 'i']], $l, $env), 'mês novo zera');
    $grande = implode("\n", array_fill(0, 90, str_repeat('x', 100)));
    $l2 = new Limite(pasta() . '/l.json', 2);
    igual(1, Webhook::enviar([[NUM, $grande]], $l2, $env), 'texto de 3 partes não cabe em 2: só aviso');
});

teste('página de privacidade pública, sem dados', function () use ($CFG) {
    $r = Webhook::tratar('GET', ['privacidade' => ''], '', '', $CFG + ['contato' => 'a@b.com']);
    igual(200, $r['status']);
    contem('Política de privacidade', $r['corpo']);
    contem('a@b.com', $r['corpo']);
    contem('cancelar', $r['corpo']);
    igual([], $r['mensagens']);
    igual(403, Webhook::tratar('GET', [], '', '', $CFG)['status'], 'sem o parâmetro continua 403');
});

teste('diagnóstico sem conteúdo', function () use ($CFG) {
    $corpo = json_encode(['entry' => [['changes' => [['field' => 'messages', 'value' => ['messages' => [
        ['id' => 'a', 'from' => NUM, 'type' => 'text', 'text' => ['body' => 'SEGREDO']],
        ['id' => 'b', 'from' => '5511900009876', 'type' => 'text', 'text' => ['body' => 'x']]]]]]]]]);
    $sig = 'sha256=' . hash_hmac('sha256', $corpo, 'segredo-teste');
    $l = Webhook::diagnostico('POST', $corpo, $sig, $CFG, Webhook::tratar('POST', [], $corpo, $sig, $CFG));
    contem('HTTP 200 | ok', $l); contem('mensagens 2 | autorizadas 1', $l); contem('...9876', $l);
    if (str_contains($l, 'SEGREDO') || str_contains($l, NUM)) throw new Exception('vazou conteúdo');
    contem('assinatura nao confere', Webhook::diagnostico('POST', $corpo, 'sha256=x', $CFG, Webhook::tratar('POST', [], $corpo, 'sha256=x', $CFG)));
    igual('', Webhook::diagnostico('GET', '', '', $CFG, ['status' => 403, 'mensagens' => []]));
});

teste('verificador: exige token e não mostra o token de acesso', function () use ($CFG) {
    $cfg = $CFG + ['id_numero' => '111', 'token_acesso' => 'TOKEN-SECRETO'];
    igual(false, Verificador::permitido([], $cfg));
    igual(false, Verificador::permitido(['verificar' => 'x'], $cfg));
    igual(true, Verificador::permitido(['verificar' => 'tok123'], $cfg));
    $chamadas = [];
    $http = function ($m, $c, $d) use (&$chamadas) {
        $chamadas[] = "$m " . strtok($c, '?');
        if (str_starts_with($c, '/debug_token')) return ['http' => 200, 'resposta' => ['data' => ['is_valid' => true, 'granular_scopes' => [['scope' => 'whatsapp_business_messaging', 'target_ids' => ['333']]]]]];
        return ['http' => 200, 'resposta' => ['ok' => true]];
    };
    $out = Verificador::executar(['verificar' => 'tok123', 'acao' => 'assinar'], $cfg, $http);
    igual(['GET /debug_token', 'POST /333/subscribed_apps', 'GET /111', 'GET /333/subscribed_apps', 'GET /333/phone_numbers'], $chamadas);
    contem('"333"', $out);
    if (str_contains($out, 'TOKEN-SECRETO')) throw new Exception('vazou token');
});

teste('complementos do BO: leitura das respostas', function () use ($AGORA) {
    $fato = ['data' => '04/12/2026', 'hora' => '21:30'];
    [$bo, $erros, $vistos] = BoComplemento::analisar("TIPO: 1 e 2\nAMBIENTE: Via Pública\nCOMUNICAÇÃO: =\nATENDIMENTO: 2140\nFECHAMENTO: agora\nFOTOGRAFADO: Não\nDISPARO: sim, 3 disparos\nSITUAÇÃO DOS OBJETOS: apreendidos", [], $fato, $AGORA);
    igual([], $erros);
    igual(['comunicacao', 'prisao_apreensao'], $bo['bo_tipos']);
    igual('via_publica', $bo['bo_ambiente']);
    igual($fato, $bo['bo_comunicacao']);
    igual(['data' => '04/12/2026', 'hora' => '21:40'], $bo['bo_atendimento']);
    igual(['data' => '04/12/2026', 'hora' => '21:30'], $bo['bo_fechamento']);
    igual('nao', $bo['bo_sn']['fotografado']);
    igual(['sim', '3'], [$bo['bo_sn']['disparo'], $bo['bo_disparo_qtd']]);
    igual(1, $bo['bo_objetos_participacao']);
    [, $erros] = BoComplemento::analisar("TIPO: xyz\nATENDIMENTO: ontem cedo", [], $fato, $AGORA);
    igual(['tipo', 'atendimento'], array_keys($erros));
    igual(['tipo', 'ambiente', 'comunicacao', 'atendimento', 'fechamento', 'fotografado', 'pc_acionada', 'pc_no_local', 'ic_no_local', 'disparo'], BoComplemento::pendentes([], []));
    igual(['objetos'], array_values(array_intersect(['objetos'], BoComplemento::pendentes(['objetos' => '1 faca'], []))));
    igual([], array_values(array_intersect(['objetos'], BoComplemento::pendentes(['objetos' => '1 faca (apreendido)'], []))));
});
teste('estado do BO a partir do relatório', function () {
    $s = Rotulos::analisar((string) shell_exec('php ' . escapeshellarg(__DIR__ . '/exemplo_completo.php')), Relatorio::RODAPE_PADRAO)['secoes'];
    $e = BoEstado::montar($s, ['bo_tipos' => ['comunicacao']]);
    igual('1234/2026', $e['ocorrencia']['numeroBo']);
    igual(['Ameaça', 'Lesão corporal', ''], array_column($e['ocorrencia']['fatos'], 'descricao'));
    igual(['Rua das Flores', '10', 'Centro', 'Barão de Grajaú'], [$e['local']['logradouro'], $e['local']['numero'], $e['local']['bairro'], $e['local']['municipio']]);
    igual(['-6.7512', '-43.0234'], [$e['local']['latitude'], $e['local']['longitude']]);
    igual(['ofendido', 'autor_do_fato', 'testemunha'], array_map(fn ($x) => $x['participacao'][0], $e['envolvidos']));
    igual('000.000.000-00', $e['envolvidos'][0]['cpf']);
    igual('01/01/1990', $e['envolvidos'][0]['nascimento']);
    igual(['99', '90000-0000'], [$e['envolvidos'][0]['res']['telDdd'], $e['envolvidos'][0]['res']['telNumero']]);
    igual(['Sgt Fulano Teste', 'Sd Beltrano Teste'], array_map(fn ($p) => "{$p['posto']} {$p['nome']}", $e['equipe']));
    igual('ABC1D23', $e['veiculos'][0]['placa']);
    igual([1, 'faca', '1'], [$e['objetos'][0]['participacao'], $e['objetos'][0]['descricao'], $e['objetos'][0]['quantidade']]);
});
teste('gera o PDF: BO + fichas, continuação do relato longo', function () {
    $s = Rotulos::analisar((string) shell_exec('php ' . escapeshellarg(__DIR__ . '/exemplo_completo.php')), Relatorio::RODAPE_PADRAO)['secoes'];
    $s['historico'] = str_repeat('Texto longo do histórico com várias palavras acentuadas: ação, órgão, você. ', 120);
    $r = (new BoGerador(__DIR__ . '/../modelos'))->gerar(BoEstado::montar($s, ['bo_tipos' => ['comunicacao']]));
    contem('%PDF', substr($r['bytes'], 0, 5));
    igual('OCORRENCIA_1234-2026.pdf', $r['nome']);
    igual(['E-1', 'E-2', 'E-3', 'V-1 (sem envolvido vinculado)'], $r['fichas']);
    if ($r['paginas'] < 11) throw new Exception('esperava BO (2) + continuação + 4 fichas (8): ' . $r['paginas']);
    $txt = sys_get_temp_dir() . '/robo-teste.pdf';
    file_put_contents($txt, $r['bytes']);
    $extraido = (string) shell_exec('pdftotext -layout ' . escapeshellarg($txt) . ' - 2>/dev/null');
    if ($extraido !== '') {
        contem('FOLHA DE CONTINUAÇÃO - BOLETIM DE OCORRÊNCIA', $extraido);
        contem('MARIA TESTE', $extraido);
        contem('Rua das Flores (-6.7512, -43.0234)', $extraido);
    }
});

echo "\n{$total} testes, {$falhas} falha(s)\n";
exit($falhas ? 1 : 0);
