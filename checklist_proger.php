<?php
require __DIR__ . '/config.php';
$id = inteiroPositivo($_GET['id'] ?? null);
$q = $pdo->prepare('SELECT usuario FROM usuarios_proger WHERE id = ?');
$q->execute([$id]);
$nome = $q->fetchColumn();
if ($nome === false) { http_response_code(404); exit('Usuário não encontrado.'); }

garantirChecklistsProger($pdo);
$situacoes = ['Pendente', 'Em andamento', 'Concluída', 'Dispensada'];
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirPostComCsrf();
    $tarefa = inteiroPositivo($_POST['tarefa'] ?? null);
    $prazo = trim((string) ($_POST['prazo'] ?? ''));
    $responsavel = trim((string) ($_POST['responsavel'] ?? ''));
    $situacao = (string) ($_POST['situacao'] ?? '');
    if (!in_array($situacao, $situacoes, true) || ($prazo !== '' && !dataProgerValida($prazo)) || mb_strlen($responsavel) > 255) {
        $erro = 'Confira a situação, o prazo e o nome do responsável.';
    } else {
        $q = $pdo->prepare('UPDATE proger_checklist SET responsavel = ?, prazo = ?, situacao = ? WHERE id = ? AND usuario_id = ?');
        $q->execute([$responsavel !== '' ? $responsavel : null, $prazo !== '' ? $prazo : null, $situacao, $tarefa, $id]);
        header('Location: checklist_proger.php?id=' . $id . '&salvo=1#tarefa-' . $tarefa);
        exit;
    }
}
$q = $pdo->prepare('SELECT * FROM proger_checklist WHERE usuario_id = ? ORDER BY id DESC');
$q->execute([$id]);
$tarefas = $q->fetchAll();
require __DIR__ . '/header.php';
?>
<main>
<a href="historico_proger.php?id=<?= $id ?>" class="btn btn-outline-secondary mb-3">Voltar à ficha</a>
<h1>Checklist de <?= e($nome) ?></h1>
<?php if ($erro): ?><p class="alert alert-danger" role="alert"><?= e($erro) ?></p><?php endif; ?>
<?php if (isset($_GET['salvo'])): ?><p class="alert alert-success" role="status">Tarefa atualizada.</p><?php endif; ?>
<?php if (!$tarefas): ?><p>Nenhuma tarefa registrada para este usuário.</p><?php endif; ?>
<?php foreach ($tarefas as $t): $tarefaId = (int) $t['id']; ?>
    <form method="post" id="tarefa-<?= $tarefaId ?>" class="card card-body mb-2">
        <?= csrfField() ?><input type="hidden" name="tarefa" value="<?= $tarefaId ?>">
        <h2 class="h6 mb-1"><?= e($t['tarefa']) ?></h2>
        <p class="small text-muted"><?= e($t['movimento']) ?> · <?= e(date('d/m/Y H:i', strtotime($t['criado_em']))) ?></p>
        <div class="row g-2 align-items-end">
            <label class="col-sm">Responsável<input class="form-control" name="responsavel" maxlength="255" value="<?= e($t['responsavel']) ?>"></label>
            <label class="col-sm">Prazo<input type="date" class="form-control" name="prazo" value="<?= e($t['prazo']) ?>"></label>
            <label class="col-sm">Situação<select class="form-select" name="situacao">
            <?php foreach ($situacoes as $s): ?><option <?= $t['situacao'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
            </select></label>
            <div class="col-sm-auto"><button class="btn btn-outline-primary">Salvar tarefa</button></div>
        </div>
    </form>
<?php endforeach; ?>
</main>
<?php require __DIR__ . '/footer.php'; ?>
