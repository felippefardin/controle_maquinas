<?php
function garantirChecklistsProger(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS proger_checklist (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        movimento VARCHAR(20) NOT NULL,
        tarefa VARCHAR(255) NOT NULL,
        responsavel VARCHAR(255) NULL,
        prazo DATE NULL,
        situacao ENUM('Pendente','Em andamento','Concluída','Dispensada') NOT NULL DEFAULT 'Pendente',
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_usuario (usuario_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function gerarChecklistProger(PDO $pdo, int $usuarioId, string $movimento): void {
    $tarefas = [
        'Entrada' => ['Preparar mesa e equipamentos', 'Solicitar acessos aos sistemas e pastas', 'Conferir entrega dos equipamentos'],
        'Mudança' => ['Conferir equipamentos na mesa de destino', 'Revisar acessos aos sistemas e pastas', 'Atualizar a localização no inventário'],
        'Desligamento' => ['Recolher equipamentos e conferir patrimônios', 'Solicitar revogação de acessos aos sistemas e pastas', 'Conferir a destinação dos equipamentos'],
    ];
    $q = $pdo->prepare('INSERT INTO proger_checklist (usuario_id, movimento, tarefa) VALUES (?, ?, ?)');
    foreach ($tarefas[$movimento] as $tarefa) {
        $q->execute([$usuarioId, $movimento, $tarefa]);
    }
}

function dataProgerValida(string $data): bool {
    $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
    return $valor !== false && $valor->format('Y-m-d') === $data;
}

function trechoProger(string $termo): string {
    return '%' . strtr($termo, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}
