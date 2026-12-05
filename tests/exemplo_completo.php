<?php
// Gera um relatório completo (dados fictícios) para o teste de ida e volta com o site.
require __DIR__ . '/../src/Rotulos.php';
require __DIR__ . '/../src/Relatorio.php';
echo Relatorio::gerar([
    'servico' => '04/12/2026', 'cpu' => '(99) 98888-0000', 'titulo' => 'Ameaça / Lesão corporal',
    'equipe' => "Alfa\nSgt Fulano Teste\nSd Beltrano Teste", 'bo' => '1234/2026', 'data' => '04/12/2026', 'hora' => '21:30',
    'local' => 'Rua das Flores, nº 10, bairro Centro, Barão de Grajaú MA', 'referencia' => 'perto da praça',
    'coordenadas' => 'Lat: -6.7512 Long: -43.0234', 'procedimento' => 'Partes conduzidas à delegacia de plantão.',
    'vitima' => "MARIA TESTE\nCPF: 000.000.000-00\n01/01/1990\nRua A, nº 1, bairro Centro\nTel.: (99) 90000-0000",
    'acusado' => "JOSÉ TESTE\nCPF: 111.111.111-11", 'testemunha' => 'PEDRO TESTE',
    'veiculo' => 'Moto Honda CG 160, placa ABC1D23, cor preta', 'objetos' => '1 faca (apreendido)',
    'historico' => "A guarnição foi acionada para atender ocorrência.\nNo local, a vítima relatou o fato.",
]);
