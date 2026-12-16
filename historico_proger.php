<?php
require 'config.php';
$id = inteiroPositivo($_GET['id'] ?? null);
$q = $pdo->prepare('SELECT * FROM usuarios_proger WHERE id = ?'); $q->execute([$id]); $u = $q->fetch();
if (!$u) { http_response_code(404); exit('Servidor não encontrado.'); }
$q = $pdo->prepare('SELECT * FROM mesa_ocupacoes WHERE usuario_proger_id = ? ORDER BY inicio DESC, id DESC'); $q->execute([$id]); $periodos = $q->fetchAll();
garantirHistoricoProger($pdo);
$sql = "
    SELECT registrado_em AS data_evento, categoria, evento, operador, NULL AS mesa_id, id, 3 AS origem
      FROM proger_historico_usuario WHERE usuario_id = ?
    UNION ALL
    SELECT h.data_alteracao,
           CASE
               WHEN CONVERT(h.evento USING utf8mb4) COLLATE utf8mb4_unicode_ci LIKE '%manutenção%' THEN 'Manutenção'
               WHEN h.evento LIKE '%patrim%' OR h.evento LIKE '%equipamento%' OR h.evento LIKE '%item%' THEN 'Equipamentos'
               ELSE 'Mesa'
           END,
           CONVERT(h.evento USING utf8mb4) COLLATE utf8mb4_unicode_ci, NULL, h.mesa_id, h.id, 2
      FROM historico_mesas h
     WHERE h.usuario_proger_id = ?
        OR (h.usuario_proger_id IS NULL AND EXISTS (
            SELECT 1 FROM mesa_ocupacoes o
             WHERE o.usuario_proger_id = ? AND o.mesa_id = h.mesa_id
               AND h.data_alteracao > o.inicio AND (o.fim IS NULL OR h.data_alteracao < o.fim)
        ))
    UNION ALL
    SELECT criado_em, 'Cadastro', 'Cadastro criado.', NULL, NULL, id, 1
      FROM usuarios_proger WHERE id = ?
";
$inicio = (string) ($_GET['inicio'] ?? '');
$fim = (string) ($_GET['fim'] ?? '');
$patrimonio = mb_substr(trim((string) ($_GET['patrimonio'] ?? '')), 0, 255);
$categoria = (string) ($_GET['categoria'] ?? '');
$categorias = ['Mesa', 'Equipamentos', 'Manutenção', 'Cadastro', 'Pastas'];
$params = [$id, $id, $id, $id];
$filtros = [];
if (dataProgerValida($inicio)) {
    $filtros[] = 'data_evento >= ?';
    $params[] = $inicio . ' 00:00:00';
}
if (dataProgerValida($fim)) {
    $filtros[] = 'data_evento <= ?';
    $params[] = $fim . ' 23:59:59';
}
if ($patrimonio !== '') {
    $filtros[] = "evento LIKE ? ESCAPE '!'";
    $params[] = trechoProger($patrimonio);
}
if (in_array($categoria, $categorias, true)) {
    $filtros[] = 'categoria = ?';
    $params[] = $categoria;
}
$where = $filtros ? ' WHERE ' . implode(' AND ', $filtros) : '';
$q = $pdo->prepare("SELECT * FROM ($sql) AS movimentos $where ORDER BY data_evento DESC, origem DESC, id DESC");
$q->execute($params);
$logs = $q->fetchAll();

$q = $pdo->prepare("SELECT m.id, m.ip_mesa, i.id AS item_id, i.tipo, i.nome_personalizado,
                           i.patrimonio_protocolo, i.ip_maquina, i.status
    FROM mesas m LEFT JOIN itens i ON i.mesa_id = m.id
    WHERE m.usuario_proger_id = ? AND m.status = 'ativo'
    ORDER BY m.id, i.tipo, i.id");
$q->execute([$id]);
$equipamentos = $q->fetchAll();
require_once __DIR__ . '/pastas_proger.php';
garantirPastasProger($pdo);
$q = $pdo->prepare('SELECT p.nome FROM proger_pastas p JOIN proger_usuario_pastas v ON v.pasta_id = p.id WHERE v.usuario_id = ? ORDER BY p.nome');
$q->execute([$id]);
$pastas = $q->fetchAll(PDO::FETCH_COLUMN);
require 'header.php';
?>
<main><h1>Ficha de <?= e($u['usuario']) ?></h1><p><?= $u['arquivado_em'] ? 'Servidor arquivado. Históricos preservados.' : 'Servidor ativo.' ?></p><a href="usuarios_proger.php<?= $u['arquivado_em'] ? '?arquivo=1' : '' ?>" class="btn btn-secondary mb-4">Voltar</a>
<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-outline-primary" href="checklist_proger.php?id=<?= $id ?>">Checklist</a>
    <a class="btn btn-outline-primary" href="pastas.php?usuario_id=<?= $id ?>">Gerenciar pastas do usuário</a>
    <a class="btn btn-outline-primary" href="#movimentacoes">Ir para o histórico</a>
</div>
<div class="row g-3 mb-4">
    <section class="col-lg-8"><div class="card card-body h-100">
        <h2 class="h5">Mesas e equipamentos atuais</h2>
        <?php if (!$equipamentos): ?><p class="mb-0">Nenhuma mesa ativa vinculada.</p><?php else: ?>
        <div class="table-responsive"><table class="table mb-0"><thead><tr><th>Mesa</th><th>Equipamento</th><th>Patrimônio</th><th>IP</th><th>Situação</th></tr></thead><tbody>
        <?php foreach ($equipamentos as $item): ?>
            <tr><td><a href="historico_mesa.php?id=<?= (int) $item['id'] ?>">#<?= (int) $item['id'] ?></a><small class="d-block"><?= e($item['ip_mesa']) ?></small></td>
            <td><?php if ($item['item_id']): ?><a href="editar_item.php?id=<?= (int) $item['item_id'] ?>"><?= e($item['nome_personalizado'] ?: $item['tipo']) ?></a><?php else: ?>Mesa sem equipamentos<?php endif; ?></td>
            <td><?= e($item['patrimonio_protocolo']) ?></td><td><?= e($item['ip_maquina']) ?></td><td><?= e($item['status']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div></section>
    <section class="col-lg-4"><div class="card card-body h-100">
        <h2 class="h5">Pastas de acesso</h2>
        <?php if (!$pastas): ?><p class="mb-0">Nenhuma pasta vinculada.</p><?php else: ?>
        <ul class="mb-0"><?php foreach ($pastas as $pasta): ?><li class="text-break"><?= e($pasta) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </div></section>
</div>
<h2 class="h4">Ocupação de mesas</h2><div class="table-responsive"><table class="table"><thead><tr><th>Mesa</th><th>Usuário registrado</th><th>Início</th><th>Fim</th></tr></thead><tbody>
<?php if (!$periodos): ?><tr><td colspan="4">Nenhum período vinculado a este servidor.</td></tr><?php endif; ?>
<?php foreach ($periodos as $periodo): ?><tr><td><a href="historico_mesa.php?id=<?= (int) $periodo['mesa_id'] ?>">Mesa #<?= (int) $periodo['mesa_id'] ?></a></td><td><?= e($periodo['servidor']) ?></td><td><?= e(date('d/m/Y H:i', strtotime($periodo['inicio']))) ?></td><td><?= $periodo['fim'] ? e(date('d/m/Y H:i', strtotime($periodo['fim']))) : 'Em andamento' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<section class="mt-4" id="movimentacoes">
    <h2 class="h4">Movimentações</h2>
    <form method="get" action="historico_proger.php#movimentacoes" class="row g-2 align-items-end mb-3">
        <input type="hidden" name="id" value="<?= $id ?>">
        <label class="col-sm">De<input class="form-control" type="date" name="inicio" value="<?= e($inicio) ?>"></label>
        <label class="col-sm">Até<input class="form-control" type="date" name="fim" value="<?= e($fim) ?>"></label>
        <label class="col-sm">Patrimônio no evento<input class="form-control" name="patrimonio" maxlength="255" value="<?= e($patrimonio) ?>"></label>
        <label class="col-sm">Categoria<select class="form-select" name="categoria"><option value="">Todas</option>
            <?php foreach ($categorias as $opcao): ?><option <?= $opcao === $categoria ? 'selected' : '' ?>><?= e($opcao) ?></option><?php endforeach; ?>
        </select></label>
        <div class="col-sm-auto"><button class="btn btn-primary">Filtrar</button>
        <a class="btn btn-outline-secondary" href="historico_proger.php?id=<?= $id ?>#movimentacoes">Limpar</a></div>
    </form>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Data</th><th>Categoria</th><th>Mesa</th><th>Evento</th></tr></thead>
            <tbody>
                <?php if (!$logs): ?><tr><td colspan="4">Nenhuma movimentação encontrada.</td></tr><?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(date('d/m/Y H:i:s', strtotime($log['data_evento']))) ?></td>
                        <td><?= e($log['categoria']) ?></td>
                        <td>
                            <?php if ($log['mesa_id'] !== null): ?>
                                <a href="historico_mesa.php?id=<?= (int) $log['mesa_id'] ?>">#<?= (int) $log['mesa_id'] ?></a>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="text-break">
                            <?= e($log['evento']) ?>
                            <?php if ($log['operador'] !== null): ?><small class="d-block text-muted">Registrado por <?= e($log['operador']) ?></small><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="small text-muted">Eventos antigos de mesa aparecem quando vinculados ao usuário ou quando podem ser associados a um período de ocupação registrado. Movimentações de pastas passam a ser registradas com esta atualização.</p>
</section>
</main>
<?php require 'footer.php'; ?>
