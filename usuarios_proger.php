<?php
require 'config.php';
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirPostComCsrf();
    garantirHistoricoProger($pdo);
    garantirChecklistsProger($pdo);
    try {
        $pdo->beginTransaction();
        $acao = $_POST['acao'] ?? '';
        if ($acao === 'adicionar') {
            $q = $pdo->prepare('INSERT INTO usuarios_proger (usuario) VALUES (?)');
            $q->execute([nomeProger($_POST['usuario'] ?? '')]);
            gerarChecklistProger($pdo, (int) $pdo->lastInsertId(), 'Entrada');
        } elseif (in_array($acao, ['editar', 'arquivar', 'restaurar'], true)) {
            $id = inteiroPositivo($_POST['id'] ?? null);
            $q = $pdo->prepare('SELECT * FROM usuarios_proger WHERE id = ? FOR UPDATE');
            $q->execute([$id]); $u = $q->fetch();
            if (!$u) throw new RuntimeException('Servidor não encontrado.');
            if ($acao === 'editar') {
                $nome = nomeProger($_POST['usuario'] ?? '');
                if ($u['arquivado_em']) throw new RuntimeException('Restaure o servidor antes de editar.');
                if ($nome !== $u['usuario']) {
                    registrarHistoricoProger($pdo, $id, 'Cadastro', "Nome alterado de {$u['usuario']} para {$nome}.");
                }
                $q = $pdo->prepare('SELECT id FROM mesas WHERE usuario_proger_id = ? FOR UPDATE');
                $q->execute([$id]);
                foreach ($q->fetchAll() as $mesa) registrarLog($pdo, $mesa['id'], "Cadastro do servidor alterado de {$u['usuario']} para {$nome}. Os períodos anteriores preservam o nome original.");
                $q = $pdo->prepare('UPDATE usuarios_proger SET usuario = ? WHERE id = ?'); $q->execute([$nome, $id]);
                $q = $pdo->prepare('UPDATE mesas SET nome = ? WHERE usuario_proger_id = ?'); $q->execute([$nome, $id]);
            } elseif ($acao === 'arquivar' && !$u['arquivado_em']) {
                $agora = date('Y-m-d H:i:s');
                $q = $pdo->prepare('SELECT id FROM mesas WHERE usuario_proger_id = ? FOR UPDATE'); $q->execute([$id]);
                foreach ($q->fetchAll() as $mesa) {
                    encerrarPeriodoMesa($pdo, (int) $mesa['id'], $agora);
                    iniciarPeriodoMesa($pdo, (int) $mesa['id'], 'vazia', null, $agora);
                    registrarLog($pdo, $mesa['id'], "Servidor {$u['usuario']} arquivado. Mesa desocupada; histórico preservado.");
                    $limpar = $pdo->prepare("UPDATE mesas SET nome = 'Mesa vazia', usuario_proger_id = NULL WHERE id = ?"); $limpar->execute([$mesa['id']]);
                }
                $q = $pdo->prepare('UPDATE usuarios_proger SET arquivado_em = ? WHERE id = ?'); $q->execute([$agora, $id]);
                gerarChecklistProger($pdo, $id, 'Desligamento');
                registrarHistoricoProger($pdo, $id, 'Cadastro', 'Cadastro arquivado.');
            } elseif ($acao === 'restaurar') {
                restaurarServidorNaMesa($pdo, $u, inteiroPositivo($_POST['mesa_retorno_id'] ?? null));
            }
        } else throw new RuntimeException('Ação inválida.');
        $pdo->commit(); header('Location: usuarios_proger.php?salvo=1'); exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $erro = $e instanceof PDOException ? 'Não foi possível salvar. Verifique se esse nome já está cadastrado, inclusive nos arquivados.' : $e->getMessage();
    }
}
$arquivados = ($_GET['arquivo'] ?? '') === '1';
$usuarios = $pdo->query('SELECT * FROM usuarios_proger WHERE arquivado_em IS ' . ($arquivados ? 'NOT NULL' : 'NULL') . ' ORDER BY usuario')->fetchAll();
$mesasRetorno = $pdo->query("SELECT id FROM mesas WHERE status = 'ativo' AND usuario_proger_id IS NULL AND nome = 'Mesa vazia' ORDER BY id")->fetchAll();
$ultimasMesas = [];
if ($arquivados) {
    foreach ($pdo->query('SELECT usuario_proger_id, mesa_id FROM historico_mesas WHERE usuario_proger_id IS NOT NULL ORDER BY data_alteracao DESC, id DESC') as $registro) {
        $ultimasMesas[(int) $registro['usuario_proger_id']] ??= (int) $registro['mesa_id'];
    }
}
$contagem = $pdo->query('SELECT COUNT(*) AS total, COUNT(CASE WHEN arquivado_em IS NULL THEN 1 END) AS ativos, COUNT(CASE WHEN arquivado_em IS NOT NULL THEN 1 END) AS arquivados FROM usuarios_proger')->fetch();
require 'header.php';
?>
<main class="proger-users-page proger-organizado">
<h1>Usuários Proger</h1><p><a class="btn btn-primary proger-manage-folders" href="pastas.php">Gerenciar pastas</a></p>

<?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= e($erro) ?></div><?php endif; ?>
<?php if (isset($_GET['salvo'])): ?><div class="alert alert-success" role="status">Cadastro atualizado.</div><?php endif; ?>
<p class="text-muted proger-record-count" role="status"><strong><?= (int) $contagem['total'] ?></strong> usuários cadastrados: <strong><?= (int) $contagem['ativos'] ?></strong> ativos e <strong><?= (int) $contagem['arquivados'] ?></strong> arquivados.</p>
<div class="d-flex flex-wrap gap-2 mb-4"><a class="btn <?= !$arquivados ? 'btn-primary' : 'btn-outline-primary' ?>" href="usuarios_proger.php" <?= !$arquivados ? 'aria-current="page"' : '' ?>>Ativos (<?= (int) $contagem['ativos'] ?>)</a><a class="btn <?= $arquivados ? 'btn-secondary' : 'btn-outline-secondary' ?>" href="usuarios_proger.php?arquivo=1" <?= $arquivados ? 'aria-current="page"' : '' ?>>Arquivados (<?= (int) $contagem['arquivados'] ?>)</a></div>
<?php if (!$arquivados): ?>
<details class="card card-body mb-4"<?= $erro && ($_POST['acao'] ?? '') === 'adicionar' ? ' open' : '' ?>>
<summary>Novo servidor</summary>
<form method="POST" class="mt-3">
<?= csrfField() ?><input type="hidden" name="acao" value="adicionar">
<label class="form-label" for="novo-usuario">Novo servidor</label><div class="d-flex gap-2"><input id="novo-usuario" name="usuario" class="form-control" placeholder="nome.sobrenome" pattern="[a-zA-Z0-9._-]+" maxlength="255" required><button class="btn btn-primary">Adicionar</button></div>
</form></details><?php endif; ?>
<h2 class="h4"><?= $arquivados ? 'Servidores arquivados' : 'Servidores ativos' ?> <span class="badge text-bg-light"><?= count($usuarios) ?> registros</span></h2>
<div class="table-responsive"><table class="table align-middle proger-users-table"><thead><tr><th>Usuário</th><th>Ações</th></tr></thead><tbody>
<?php if (!$usuarios): ?><tr><td colspan="2">Nenhum servidor nesta lista.</td></tr><?php endif; ?>
<?php foreach ($usuarios as $u): ?><tr><td>
<a class="proger-nome" href="historico_proger.php?id=<?= (int) $u['id'] ?>"><?= e($u['usuario']) ?></a>
<?php if (!$arquivados): ?><details <?= $erro && ($_POST['acao'] ?? '') === 'editar' && (int) ($_POST['id'] ?? 0) === (int) $u['id'] ? 'open' : '' ?>><summary>Editar nome</summary><form method="POST" class="d-flex flex-wrap gap-2 mt-2"><?= csrfField() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input aria-label="Usuário do servidor" class="form-control" name="usuario" value="<?= e($u['usuario']) ?>" pattern="[a-zA-Z0-9._-]+" maxlength="255" required><button class="btn btn-outline-primary">Salvar edição</button></form></details>
<?php else: ?><small class="d-block">Arquivado em <?= e(date('d/m/Y H:i', strtotime($u['arquivado_em']))) ?></small><?php endif; ?>
</td><td><div class="proger-row-actions"><a class="btn btn-outline-info" href="historico_proger.php?id=<?= (int) $u['id'] ?>">Ficha e histórico</a><form method="POST" <?= !$arquivados ? 'onsubmit="return confirm(\'Arquivar este servidor e desocupar suas mesas? Os históricos serão preservados.\')"' : '' ?>><?= csrfField() ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><input type="hidden" name="acao" value="<?= $arquivados ? 'restaurar' : 'arquivar' ?>"><?php if ($arquivados): ?>
<label class="visually-hidden" for="retorno-<?= (int) $u['id'] ?>">Mesa de retorno de <?= e($u['usuario']) ?></label>
<select class="form-select mb-2" name="mesa_retorno_id" id="retorno-<?= (int) $u['id'] ?>" required>
<option value="">Selecione a mesa de retorno</option>
<?php foreach ($mesasRetorno as $mesaRetorno): $anterior = ($ultimasMesas[(int) $u['id']] ?? null) === (int) $mesaRetorno['id']; ?>
<option value="<?= (int) $mesaRetorno['id'] ?>" <?= $anterior ? 'selected' : '' ?>>Mesa #<?= (int) $mesaRetorno['id'] ?><?= $anterior ? ' — mesa anterior' : ' — disponível' ?></option>
<?php endforeach; ?>
</select>
<small class="d-block mb-2">A mesa anterior fica selecionada se estiver disponível. Você pode escolher outra mesa vazia.</small>
<?php if (!$mesasRetorno): ?><small class="d-block text-danger">Não há mesas vazias disponíveis.</small><?php endif; ?>
<?php endif; ?>
<button class="btn btn-outline-<?= $arquivados ? 'success' : 'danger' ?>"><?= $arquivados ? 'Restaurar e ocupar mesa' : 'Arquivar' ?></button></form></div></td></tr><?php endforeach; ?>
</tbody></table></div>
</main>
<?php require 'footer.php'; ?>
