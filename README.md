# Robô do BO PMMA (WhatsApp)

Robô de WhatsApp que transforma o relatório de ocorrência do 2º Pelotão (35º BPM) no **BO em PDF**, direto na conversa. Você cola o relatório no modelo do grupo (ou responde 7 etapas curtas), o robô pergunta só o que o BO exige e o relatório não traz (tipo, ambiente, horários de comunicação/atendimento/fechamento, perguntas de sim/não) e devolve o PDF com o BO e as fichas dos envolvidos e veículos, nos modelos oficiais, com folha de continuação quando o texto não cabe. É o mesmo preenchimento do site [BO PMMA](https://github.com/NivaldoCS/bo-pmma), refeito em PHP.

- **Uso pessoal:** só responde aos números autorizados no `config.php`. Os outros são ignorados.
- **Custo:** roda numa hospedagem PHP comum (Locaweb Hospedagem GO) e usa a WhatsApp Cloud API da Meta. As respostas a quem escreveu para o robô entram na faixa grátis da Meta.
- **Separado:** não acessa o portal nem nenhum banco de dados.

## Como funciona a conversa

| Você manda | O robô faz |
|---|---|
| `novo` | Começa um BO em 7 etapas: Fato, Local, Equipe, Envolvidos, Veículos/objetos, Procedimento e Histórico. Cada etapa traz um modelo para copiar e preencher. |
| um relatório colado | Lê os campos e pergunta só o que faltar. |
| a localização (📎 › Localização) | Anota as coordenadas. |
| `HORA: 14:30` (na revisão) | Corrige o campo e mostra o relatório de novo. |
| `ver` / `voltar` / `pular` | Mostra como está o BO, volta uma etapa ou pula uma etapa sem campo obrigatório. |
| `ok` | Encerra e apaga os dados do servidor. |
| `cancelar` | Apaga tudo. |

## Segurança

- **Webhook:** só aceita requisições com a assinatura `X-Hub-Signature-256` válida, feita com a chave secreta do app. Abrir o endereço no navegador não mostra nada (403).
- **Números:** só conversa com os números de `numeros_autorizados`. A comparação aceita os números do Brasil com e sem o 9.
- **Dados guardados:** o BO em andamento fica cifrado (AES-256-GCM) em `dados/`. O nome do arquivo não revela o número. Tudo é apagado no `ok`/`cancelar` ou após `expira_horas` sem mensagem.
- **Mensagens repetidas da Meta:** só fica guardado o hash do ID da mensagem, por 2 dias, para ignorar a repetição.
- **Registro de erros:** nunca grava o conteúdo das mensagens.
- **Arquivos protegidos:** o `.htaccess` bloqueia `config.php`, `src/` e `dados/`. O `config.php` pode ficar fora da pasta pública, como `../bo-pmma-robo-config.php`.
- **Limite grátis:** conta as mensagens enviadas no mês e, ao chegar em `limite_mensal` (900, abaixo das 1.000 grátis da Meta), manda um aviso e para até o dia 1º.
- **Fora do robô:** áudio, foto e documento não são aceitos nem guardados.

## Arquivos

```
index.php            entrada do webhook
.htaccess            só o index.php fica acessível
config.exemplo.php   modelo do config.php (chaves e números)
src/Rotulos.php      lê "RÓTULO: valor" (mesmos rótulos do site)
src/Relatorio.php    monta o relatório no modelo do grupo
src/Conversa.php     etapas, validações (data, hora, coordenadas)
src/Armazem.php      conversa em andamento, cifrada e temporária
src/WhatsApp.php     assinatura, leitura e envio pela Cloud API
src/Webhook.php      respostas HTTP (verificação, POST) e envio
src/Bo/Estado.php    relatório -> dados do BO (mesmo formato do site)
src/Bo/Complemento.php  campos do BO que o relatório não traz
src/Bo/Mapa.php      dados -> campos dos modelos (cópia de js/pdf/mapa.js)
src/Bo/Gerador.php   PDF sobre os modelos (FPDF + FPDI), com continuação
modelos/             modelos oficiais do BO e das fichas + posição dos campos
lib/                 FPDF e FPDI (licenças incluídas)
src/Limite.php       para antes de sair das mensagens grátis do mês
tests/               testes (dados fictícios)
docs/PASSO_A_PASSO.md  instalação pelo iPhone
```

## Instalação

Veja **[docs/PASSO_A_PASSO.md](docs/PASSO_A_PASSO.md)**. Para gerar o pacote da hospedagem:

```
./ferramentas/empacotar.sh   # cria dist/bo-pmma-robo.zip e dist/atualizacao.zip
```

**Atualizar** sem enviar arquivo por arquivo: envie `atualizacao.zip` para a pasta do robô e abra `https://SEU-ENDERECO/?atualizar=SEU_TOKEN_DE_VERIFICACAO`. O `config.php` e a pasta `dados/` nunca são sobrescritos.

Requisitos: PHP 8.0 ou mais novo, com `openssl`, `curl`, `mbstring`, `iconv` e `zip`, e HTTPS no endereço.

## Testes

```
php tests/rodar.php
BO_PMMA_DIR=../bo-pmma node --test tests/ida_e_volta.mjs   # o site importa o relatório do robô
```
