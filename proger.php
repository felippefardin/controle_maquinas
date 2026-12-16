<?php
require_once __DIR__ . '/rotinas_proger.php';
const PROGER_INICIAIS = ['alessandra.nunes', 'andreia.costa', 'angela.domingos', 'ayla.pinto', 'camila.silveira', 'carolina.leite', 'elaine.giacomin', 'gabrielly.silva', 'graziella.monjardim', 'igor.bastos', 'julia.ramos', 'lorena.faria', 'marcelly.assis', 'marta.antunes', 'paula.fazolo', 'proger.geral', 'renata.lucas', 'roberto.moraes', 'victor.vieira', 'wilkerson.santos', 'marcos.siravegna', 'marine.simoes', 'debora.pereira', 'felippe.andreata', 'meiriely.souza', 'chirlei.souza', 'gabriela.ribeiro', 'anap.oliveira', 'pamela.muchilin', 'lorenzo.miranda'];
function garantirUsuariosProger(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios_proger (id INT AUTO_INCREMENT PRIMARY KEY, usuario VARCHAR(255) NOT NULL UNIQUE, arquivado_em DATETIME NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS proger_migracoes (versao INT PRIMARY KEY) ENGINE=InnoDB");
    if ($pdo->query('SELECT versao FROM proger_migracoes WHERE versao = 1')->fetchColumn()) return;
    garantirEstruturaOcupacao($pdo);
    foreach (['mesas', 'mesa_ocupacoes', 'historico_mesas'] as $tabela) {
        $q = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = 'usuario_proger_id'");
        $q->execute([$tabela]);
        if (!$q->fetchColumn()) $pdo->exec("ALTER TABLE {$tabela} ADD COLUMN usuario_proger_id INT NULL, ADD INDEX idx_proger (usuario_proger_id)");
    }
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('INSERT IGNORE INTO usuarios_proger (usuario) VALUES (?)');
        foreach (PROGER_INICIAIS as $nome) $q->execute([$nome]);
        // Vincula apenas nomes conhecidos; não presume a identidade dos demais registros antigos.
        $pdo->exec("UPDATE mesas m JOIN usuarios_proger u ON u.usuario = CONVERT(m.nome USING utf8mb4) COLLATE utf8mb4_unicode_ci SET m.usuario_proger_id = u.id WHERE m.usuario_proger_id IS NULL");
        $pdo->exec("UPDATE mesa_ocupacoes o JOIN usuarios_proger u ON u.usuario = CONVERT(o.servidor USING utf8mb4) COLLATE utf8mb4_unicode_ci SET o.usuario_proger_id = u.id WHERE o.usuario_proger_id IS NULL");
        $pdo->exec('INSERT IGNORE INTO proger_migracoes (versao) VALUES (1)');
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
function garantirHistoricoProger(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS proger_historico_usuario (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        usuario_id INT NOT NULL,
        categoria VARCHAR(20) NOT NULL,
        evento TEXT NOT NULL,
        operador VARCHAR(255) NOT NULL,
        registrado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_usuario_data (usuario_id, registrado_em, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function registrarHistoricoProger(PDO $pdo, int $id, string $categoria, string $evento): void {
    $q = $pdo->prepare('INSERT INTO proger_historico_usuario (usuario_id, categoria, evento, operador) VALUES (?, ?, ?, ?)');
    $q->execute([$id, $categoria, $evento, usuarioLogado() ?? 'sistema']);
}

function nomeProger(mixed $valor): string {
    $nome = trim((string) $valor);
    if (!preg_match('/^[a-zA-Z0-9._-]{1,255}$/D', $nome)) throw new RuntimeException('Informe um nome de usuário válido, sem espaços (letras, números, ponto, hífen ou sublinhado).');
    return strtolower($nome);
}
function selecionarProger(PDO $pdo): array {
    if (trim((string) ($_POST['novo_servidor'] ?? '')) !== '') {
        $nome = nomeProger($_POST['novo_servidor']);
        $q = $pdo->prepare('INSERT INTO usuarios_proger (usuario) VALUES (?)');
        $q->execute([$nome]);
        $id = (int) $pdo->lastInsertId();
        gerarChecklistProger($pdo, $id, 'Entrada');
        return ['id' => $id, 'usuario' => $nome];
    }
    $id = inteiroPositivo($_POST['usuario_proger_id'] ?? null);
    $q = $pdo->prepare('SELECT id, usuario FROM usuarios_proger WHERE id = ? AND arquivado_em IS NULL FOR UPDATE');
    $q->execute([$id]);
    $usuario = $q->fetch();
    if (!$usuario) throw new RuntimeException('Selecione um servidor ativo.');
    return $usuario;
}
function campoProger(array $usuarios, string $sufixo, ?int $atual = null): void { ?>
<div class="d-flex flex-wrap gap-2 align-items-end my-2">
<div><label class="form-label" for="servidor-<?= e($sufixo) ?>">Usuário Proger</label>
<select id="servidor-<?= e($sufixo) ?>" name="usuario_proger_id" class="form-select"><option value="">Selecione um servidor existente</option>
<?php foreach ($usuarios as $u): ?><option value="<?= (int) $u['id'] ?>" <?= $atual === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['usuario']) ?></option><?php endforeach; ?></select></div>
<div><label class="form-label" for="novo-<?= e($sufixo) ?>">Ou cadastrar novo servidor</label><input id="novo-<?= e($sufixo) ?>" class="form-control" name="novo_servidor" maxlength="255" pattern="[a-zA-Z0-9._-]+" placeholder="nome.sobrenome"></div>
</div>
<?php }



// Chamadas dentro da transação da ação para preservar cadastro e períodos juntos.
function arquivarServidorDaMesa(PDO $pdo, array $mesa, string $saida): void {
    $usuarioId = (int) ($mesa['usuario_proger_id'] ?? 0);
    if (!$usuarioId) throw new RuntimeException('Vincule esta mesa a um usuário Proger antes de desocupar.');
    $q = $pdo->prepare('SELECT id FROM usuarios_proger WHERE id = ? FOR UPDATE');
    $q->execute([$usuarioId]);
    if (!$q->fetchColumn()) throw new RuntimeException('Servidor não encontrado.');
    $q = $pdo->prepare("SELECT id FROM mesas WHERE usuario_proger_id = ? AND id <> ? AND status = 'ativo' FOR UPDATE");
    $q->execute([$usuarioId, $mesa['id']]);
    if ($q->fetchColumn()) throw new RuntimeException('Este servidor está vinculado a outras mesas. Use Excluir e arquivar em Usuários Proger para desocupar todas.');
    $q = $pdo->prepare('UPDATE usuarios_proger SET arquivado_em = ? WHERE id = ?');
    $q->execute([$saida, $usuarioId]);
    gerarChecklistProger($pdo, $usuarioId, 'Desligamento');
    registrarHistoricoProger($pdo, $usuarioId, 'Cadastro', 'Cadastro arquivado ao desocupar a mesa.');
}

function restaurarServidorNaMesa(PDO $pdo, array $usuario, int $mesaId): void {
    if (!$usuario['arquivado_em']) throw new RuntimeException('Este servidor já está ativo.');
    $q = $pdo->prepare('SELECT id FROM mesas WHERE usuario_proger_id = ? FOR UPDATE');
    $q->execute([$usuario['id']]);
    if ($q->fetchColumn()) throw new RuntimeException('Este servidor já possui uma mesa vinculada.');
    $mesa = buscarMesaAtiva($pdo, $mesaId, true);
    if (!empty($mesa['usuario_proger_id']) || strcasecmp(trim($mesa['nome']), 'Mesa vazia') !== 0) {
        throw new RuntimeException('A mesa escolhida não está vazia. Selecione outra mesa disponível.');
    }
    $agora = date('Y-m-d H:i:s');
    encerrarPeriodoMesa($pdo, $mesaId, $agora);
    iniciarPeriodoMesa($pdo, $mesaId, 'ocupada', $usuario['usuario'], $agora, (int) $usuario['id']);
    $q = $pdo->prepare('UPDATE usuarios_proger SET arquivado_em = NULL WHERE id = ?');
    $q->execute([$usuario['id']]);
    registrarHistoricoProger($pdo, (int) $usuario['id'], 'Cadastro', "Cadastro restaurado com retorno à mesa #{$mesaId}.");
    $q = $pdo->prepare('UPDATE mesas SET nome = ?, usuario_proger_id = ? WHERE id = ?');
    $q->execute([$usuario['usuario'], $usuario['id'], $mesaId]);
    gerarChecklistProger($pdo, (int) $usuario['id'], 'Entrada');
    registrarLog($pdo, $mesaId, "Servidor {$usuario['usuario']} restaurado e retornou à mesa #{$mesaId}. Novo período de ocupação iniciado; históricos anteriores preservados.");
}
