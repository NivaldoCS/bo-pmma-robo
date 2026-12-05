<?php
// Copie este arquivo como config.php (na mesma pasta) e preencha.
// Nunca envie o config.php para o GitHub: ele tem as chaves.

return [
    // Uma senha que VOCÊ inventa (letras e números). A mesma vai no painel da Meta, em "Verificar token".
    'token_verificacao' => 'TROQUE-POR-UMA-SENHA-SUA',

    // Meta > seu app > Configurações do app > Básico > "Chave secreta do aplicativo".
    'app_secret' => '',

    // Token de acesso permanente (usuário do sistema) com a permissão whatsapp_business_messaging.
    'token_acesso' => '',

    // Meta > WhatsApp > Configuração da API > "Identificação do número de telefone" (Phone number ID).
    'id_numero' => '',

    // Versão da API da Meta.
    'graph_versao' => 'v23.0',

    // Só estes números conversam com o robô (com 55 e DDD). Os outros são ignorados.
    'numeros_autorizados' => [
        '5599900000000',
    ],

    // Máximo de mensagens que o robô envia por mês. A Meta dá 1.000 grátis por mês;
    // 900 deixa folga. Ao chegar no limite, ele avisa uma vez e para até o dia 1º.
    'limite_mensal' => 900,

    // Contato mostrado na página de privacidade (endereço/?privacidade). Pode deixar em branco.
    'contato' => '',

    'fuso' => 'America/Fortaleza',

    // Depois de quantas horas sem mensagem o BO em andamento é apagado.
    'expira_horas' => 6,

    // Já vêm preenchidos no modelo (pode deixar em branco). EQUIPE: um policial por linha.
    'padroes' => [
        'servico' => '',
        'cpu' => '',
        'equipe' => '',
    ],

    // null = o mesmo cabeçalho e rodapé do site. Para trocar, escreva o texto entre aspas.
    'cabecalho' => null,
    'rodape' => null,
];
