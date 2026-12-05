# Passo a passo pelo iPhone

Este guia instala o robô no seu plano Hospedagem GO da Locaweb e liga ele ao WhatsApp. Dá para fazer tudo pelo iPhone, com o Safari.

Você vai precisar de:

- um **chip novo**, que não esteja no WhatsApp;
- acesso ao Facebook que administra o portfólio **Barão Online** na Meta;
- acesso ao painel da Locaweb;
- o arquivo **bo-pmma-robo.zip**.

As telas da Meta e da Locaweb mudam com o tempo. Se algo estiver diferente do que está escrito aqui, mande um print na conversa.

> **Dica para a Meta no iPhone:** no Safari, toque em **aA** na barra de endereço e escolha **Solicitar site para computador**. Os menus aparecem completos.

---

## Parte 1 – Chip

1. Ative o chip novo. Se o iPhone aceitar dois chips, pode colocar nele, como segunda linha ou eSIM.
2. **Não** instale o WhatsApp nesse número. Um número usado pelo robô não pode estar no aplicativo WhatsApp nem no WhatsApp Business.
3. Deixe o chip à mão: a Meta vai mandar um código por SMS ou ligação.

## Parte 2 – Hospedagem (Locaweb)

1. Entre no **painel da Locaweb** e abra a hospedagem do **baraoonline.com.br**.
2. Crie um **subdomínio**, por exemplo `bo`. Se preferir um nome difícil de adivinhar, use algo como `r7k2`. Anote a **pasta** que o painel criar para ele.
3. Ative o **certificado SSL grátis** para esse subdomínio. O endereço precisa abrir com **https://**.
4. Confira se a versão do **PHP** é **8.0 ou mais nova**. Se não for, troque no painel.
5. Abra o **Gerenciador de Arquivos** e entre na pasta do subdomínio.
6. Envie o **bo-pmma-robo.zip** pelo botão de enviar arquivo, que abre o app Arquivos do iPhone. Depois use a opção **Extrair** ou **Descompactar**.
   - Se não houver a opção de extrair, me avise e eu mando os arquivos soltos.
7. Na pasta devem aparecer: `index.php`, `.htaccess`, `config.exemplo.php` e as pastas `src` e `dados`.
   - O `.htaccess` às vezes fica oculto: procure a opção **mostrar arquivos ocultos**.
8. Faça uma **cópia** do `config.exemplo.php` com o nome **`config.php`**, ou renomeie o próprio arquivo.
9. Teste: abra `https://bo.baraoonline.com.br/` no Safari.
   - Uma página **em branco** ou com **"acesso negado/403"** está **certo**: o robô não mostra nada a quem abre no navegador.
   - Se aparecer **erro 503**, o `config.php` ainda não existe.

## Parte 3 – Meta (WhatsApp)

### 3.1 Criar o app

1. Abra **developers.facebook.com** e entre com o Facebook que administra o portfólio **Barão Online**.
2. Toque em **Meus apps** e depois em **Criar app**.
3. Escolha o caso de uso de **WhatsApp**, algo como "Conectar-se com clientes pelo WhatsApp".
4. Dê o nome **BO Robô** e escolha o portfólio **Barão Online**.
   - Use um app **separado** do "Portal BaraoOnline": assim as chaves do robô não se misturam com as do Instagram.

### 3.2 Cadastrar o número do chip

1. No app, abra **WhatsApp** e depois **Configuração da API** (API Setup).
2. Toque em **Adicionar número de telefone**.
3. Preencha o **nome de exibição**, que é o nome que aparece no seu WhatsApp quando o robô responde.
   - A Meta analisa esse nome. Nomes ligados ao portfólio, como "Barão Online Assistente", costumam passar mais fácil.
   - A análise pode levar de algumas horas a 2 dias.
4. Digite o número do chip e confirme com o código que chegar.
5. Na mesma tela, copie a **Identificação do número de telefone** (*Phone number ID*). Ela vai no `id_numero` do `config.php`.

### 3.3 Token permanente

1. Abra **business.facebook.com/settings**, que são as Configurações do negócio do portfólio Barão Online.
2. Entre em **Usuários** e depois em **Usuários do sistema**, e toque em **Adicionar**.
3. Crie o usuário `bo-robo`, com função **Funcionário**.
4. Em **Atribuir ativos**, marque com **controle total**:
   - o app **BO Robô**;
   - a **conta do WhatsApp** criada no passo 3.2.
5. Toque em **Gerar token** e preencha assim:
   - app: **BO Robô**;
   - validade: **Nunca**;
   - permissões: **whatsapp_business_messaging** e **whatsapp_business_management**.
6. Copie o token. Ele só aparece uma vez e vai no `token_acesso`.

### 3.4 Chave secreta do app

1. No app, abra **Configurações do app** e depois **Básico**.
2. Em **Chave secreta do aplicativo**, toque em **Mostrar** e copie. Ela vai no `app_secret`.
3. Ainda nessa tela, preencha **URL da Política de Privacidade**. Pode ser a página de privacidade do portal. A Meta exige essa URL para o próximo passo.

### 3.5 Preencher o config.php

No Gerenciador de Arquivos da Locaweb, abra o `config.php` para editar e preencha:

| Campo | O que colocar |
|---|---|
| `token_verificacao` | uma senha que **você inventa**, só letras e números |
| `app_secret` | a chave do passo 3.4 |
| `token_acesso` | o token do passo 3.3 |
| `id_numero` | a identificação do passo 3.2 |
| `numeros_autorizados` | o **seu** número pessoal, com 55 e DDD, ex.: `'5599981234567'` |
| `padroes` | opcional: CPU e equipe que você mais usa, que já vêm preenchidas no modelo |

Salve o arquivo.

### 3.6 Ligar o webhook

1. No app, abra **WhatsApp** e depois **Configuração** (Configuration).
2. Em **Webhook**, toque em **Editar** e preencha:
   - **URL de retorno de chamada:** `https://bo.baraoonline.com.br/` (o seu subdomínio);
   - **Verificar token:** a mesma senha do `token_verificacao`.
3. Toque em **Verificar e salvar**. Se der erro, confira o https e se a senha está igual nos dois lugares.
4. Em **Campos do webhook**, encontre **messages** e toque em **Assinar**.

### 3.7 Publicar o app

1. No topo do painel do app, mude o **Modo do app** de *Desenvolvimento* para **Ativo** (Live).
   - Em desenvolvimento, a Meta **não entrega** as mensagens reais ao robô.
2. Se a Meta pedir **categoria** ou **ícone**, preencha.

## Parte 4 – Testar

1. Do **seu** WhatsApp pessoal, mande **oi** para o número do robô. Ele responde com o menu.
2. Mande **novo** e siga as 7 etapas. Ou cole um relatório no modelo do grupo: ele pergunta só o que faltar.
3. No fim, copie o relatório e cole no site em **Criar BO pelo WhatsApp** para gerar o PDF.
4. Mande **ok** para apagar os dados do servidor.

## Se não funcionar

| Problema | O que fazer |
|---|---|
| A Meta não verifica o webhook | Abra o endereço no Safari: se der **503**, falta o `config.php`. Confira se a senha está igual nos dois lugares e se o endereço abre com https. |
| O robô não responde e o `dados/diagnostico.txt` não ganha linha nova | O usuário do sistema **bo-robo** precisa ter **acesso total à conta do WhatsApp** (Configurações do negócio › Contas › Contas do WhatsApp › a conta do número › Atribuir pessoas). Depois abra `https://SEU-ENDERECO/?verificar=SEU_TOKEN_DE_VERIFICACAO&conta=ID_DA_CONTA&acao=assinar` e confira `"success": true`. |
| O robô não responde | 1) O app está em modo **Ativo**? 2) O campo **messages** está assinado? 3) O seu número está em `numeros_autorizados`? 4) O nome de exibição já foi aprovado? |
| A Meta pede cartão ou forma de pagamento | Me avise antes de cadastrar qualquer coisa. As respostas do robô entram na faixa grátis, mas a Meta muda as regras às vezes. |
| Responde para outro número | Não acontece: números fora da lista são ignorados, sem resposta. |
| Erro 500 no registro da Locaweb | O registro só mostra o arquivo e a linha do erro, nunca dados do BO. Me mande o print. |

## Segurança – resumo

- O endereço só aceita mensagens **assinadas pela Meta** com a sua chave secreta. Qualquer outra coisa recebe "acesso negado".
- O robô só conversa com os números da lista.
- O BO em andamento fica **cifrado** no servidor e é apagado quando você manda **ok** ou **cancelar**, ou depois de 6 horas sem mensagem.
- O robô não acessa o portal nem o banco de dados dele.
- Os dados passam pelos servidores da Meta (WhatsApp) e da Locaweb enquanto o BO está em andamento. Isso é decisão sua e do comando.
- Se o celular for perdido ou alguma chave vazar, gere um token novo no passo 3.3 e troque a chave secreta no passo 3.4.
