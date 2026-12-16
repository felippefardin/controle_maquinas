<?php
require __DIR__ . '/config.php';

$pdo->exec("CREATE TABLE IF NOT EXISTS proger_conferencia (
    item_id INT NOT NULL PRIMARY KEY,
    conferido_em DATETIME NOT NULL,
    conferido_por VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$dias = (int) ($_GET['dias'] ?? 90);
if (!in_array($dias, [30, 60, 90, 180, 365], true)) $dias = 90;
$pendentes = ($_GET['pendentes'] ?? '') === '1';
$url = 'conferencia.php?' . http_build_query(['dias' => $dias, 'pendentes' => (int) $pendentes]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirPostComCsrf();
    $id = inteiroPositivo($_POST['item_id'] ?? null);
    $q = $pdo->prepare('INSERT INTO proger_conferencia (item_id, conferido_em, conferido_por)
        SELECT id, NOW(), ? FROM itens WHERE id = ?
        ON DUPLICATE KEY UPDATE conferido_em = VALUES(conferido_em), conferido_por = VALUES(conferido_por)');
    $q->execute([usuarioLogado() ?? 'sistema', $id]);
    header('Location: ' . $url . '&salvo=1');
    exit;
}

$limite = date('Y-m-d H:i:s', strtotime("-{$dias} days"));
$where = $pendentes ? ' AND item_id IS NOT NULL AND (conferido_em IS NULL OR conferido_em < ?)' : '';
$q = $pdo->prepare("
    SELECT * FROM (
        SELECT m.id AS mesa, m.nome AS ocupante, i.id AS item_id,
               COALESCE(NULLIF(i.nome_personalizado, ''), i.tipo) AS equipamento,
               i.patrimonio_protocolo AS patrimonio, i.ip_maquina AS ip,
               i.status, c.conferido_em, c.conferido_por
          FROM mesas m LEFT JOIN itens i ON i.mesa_id = m.id
          LEFT JOIN proger_conferencia c ON c.item_id = i.id
         WHERE m.status = 'ativo' OR i.id IS NOT NULL
        UNION ALL
        SELECT NULL, NULL, i.id, COALESCE(NULLIF(i.nome_personalizado, ''), i.tipo),
               i.patrimonio_protocolo, i.ip_maquina, i.status, c.conferido_em, c.conferido_por
          FROM itens i LEFT JOIN proger_conferencia c ON c.item_id = i.id
         WHERE i.mesa_id IS NULL
    ) AS inventario WHERE 1=1 $where
    ORDER BY mesa IS NULL, mesa, equipamento, item_id
");
$q->execute($pendentes ? [$limite] : []);
$registros = $q->fetchAll();
$titulos = ['Mesa', 'Ocupante', 'Equipamento', 'Patrimônio', 'IP', 'Situação', 'Última conferência', 'Conferido por'];
function camposConferencia(array $r): array {
    return [
        $r['mesa'] ? '#' . $r['mesa'] : 'Avulso', $r['ocupante'], $r['equipamento'], $r['patrimonio'],
        $r['ip'], $r['status'], $r['conferido_em'] ? date('d/m/Y H:i', strtotime($r['conferido_em'])) : null,
        $r['conferido_por'],
    ];
}

if (isset($_GET['excel'])) {
    require __DIR__ . '/exportar_conferencia.php';
    exportarConferencia($titulos, array_map('camposConferencia', $registros));
    exit;
}

require __DIR__ . '/header.php';
?>
<main>
<h1>Conferência do inventário</h1>
<?php if (isset($_GET['salvo'])): ?><p class="alert alert-success" role="status">Conferência registrada.</p><?php endif; ?>
<form method="get" class="d-flex flex-wrap align-items-center gap-3 mb-3">
    <label>Período <select class="form-select d-inline-block w-auto" name="dias">
        <?php foreach ([30, 60, 90, 180, 365] as $opcao): ?><option value="<?= $opcao ?>" <?= $opcao === $dias ? 'selected' : '' ?>><?= $opcao ?> dias</option><?php endforeach; ?>
    </select></label>
    <label><input type="checkbox" name="pendentes" value="1" <?= $pendentes ? 'checked' : '' ?>> Sem conferência recente</label>
    <button class="btn btn-primary">Filtrar</button>
    <a class="btn btn-outline-success" href="<?= e($url . '&excel=1') ?>">Exportar para Excel</a>
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr>
    <?php foreach ($titulos as $titulo): ?><th><?= e($titulo) ?></th><?php endforeach; ?><th>Ação</th>
</tr></thead><tbody>
<?php if (!$registros): ?><tr><td colspan="9">Nenhum registro encontrado.</td></tr><?php endif; ?>
<?php foreach ($registros as $r): ?>
<tr>
    <?php foreach (camposConferencia($r) as $valor): ?><td><?= $valor === null || $valor === '' ? '—' : e($valor) ?></td><?php endforeach; ?>
    <td><?php if ($r['item_id']): ?>
        <form method="post" action="<?= e($url) ?>"><?= csrfField() ?>
            <input type="hidden" name="item_id" value="<?= (int) $r['item_id'] ?>">
            <button class="btn btn-sm btn-outline-primary">Registrar conferência</button>
        </form>
    <?php endif; ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
</main>
<?php require __DIR__ . '/footer.php'; ?>
