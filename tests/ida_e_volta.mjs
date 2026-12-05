// Ida e volta: o relatório do robô (PHP) precisa ser lido corretamente pelo importador do site BO PMMA.
// Uso: BO_PMMA_DIR=../bo-pmma node --test tests/ida_e_volta.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { pathToFileURL, fileURLToPath } from 'node:url';

const aqui = path.dirname(fileURLToPath(import.meta.url));
const dirSite = path.resolve(process.env.BO_PMMA_DIR || path.join(aqui, '../../bo-pmma'));
const { analisar } = await import(pathToFileURL(path.join(dirSite, 'js/importador.js')).href);

test('o site importa o relatório gerado pelo robô', () => {
  const texto = execFileSync('php', [path.join(aqui, 'exemplo_completo.php')], { encoding: 'utf8' });
  const r = analisar(texto, { municipiosConhecidos: ['Barão de Grajaú'] });
  const c = r.campos;
  assert.equal(c.servicoDia, '04/12/2026');
  assert.equal(c.cpu, '(99) 98888-0000');
  assert.match(c.titulo, /Ameaça \/ Lesão corporal/);
  assert.equal(c.numeroBo, '1234/2026');
  assert.equal(c.data, '04/12/2026');
  assert.equal(c.hora, '21:30');
  assert.equal(c.local_logradouro, 'Rua das Flores');
  assert.equal(c.local_numero, '10');
  assert.equal(c.local_bairro, 'Centro');
  assert.equal(c.local_referencia, 'perto da praça');
  assert.equal(c.latitude, '-6.7512');
  assert.equal(c.longitude, '-43.0234');
  assert.equal(c.procedimento, 'Partes conduzidas à delegacia de plantão.');
  assert.match(c.historico, /^A guarnição foi acionada/);
  assert.doesNotMatch(c.historico, /CPAI|190 anos/);
  assert.deepEqual(r.integrantes.map((p) => `${p.posto} ${p.nome}`), ['Sgt Fulano Teste', 'Sd Beltrano Teste']);
  assert.equal(c.equipeNome, 'Alfa');
  const pessoas = r.pessoas.map((p) => [p.rotulo, p.nome, p.cpf]);
  assert.deepEqual(pessoas, [['VÍTIMA', 'MARIA TESTE', '000.000.000-00'], ['ACUSADO', 'JOSÉ TESTE', '111.111.111-11'], ['TESTEMUNHA', 'PEDRO TESTE', '']]);
  assert.equal(r.pessoas[0].telefone, '(99) 90000-0000');
  assert.equal(r.pessoas[0].nascimento, '01/01/1990');
  assert.equal(r.veiculos.length, 1);
  assert.equal(r.objetos.length, 1);
});
