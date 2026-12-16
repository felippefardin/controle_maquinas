<?php
require __DIR__ . '/config.php';
$termo = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 255);
$resultados = [];
if ($termo !== '') {
    $filtro = trechoProger($termo);
    $mesa = preg_replace('/^(?:mesa\s*#?\s*|#)/i', '', $termo);
    $q = $pdo->prepare("
        SELECT 'Usuário' AS tipo, u.id, CONVERT(u.usuario USING utf8mb4) COLLATE utf8mb4_unicode_ci AS nome,
               IF(u.arquivado_em IS NULL, 'Ativo', 'Arquivado') AS localizacao
          FROM usuarios_proger u WHERE u.usuario LIKE ? ESCAPE '!'
        UNION ALL
        SELECT 'Mesa', m.id, CONCAT('Mesa #', m.id), CONVERT(CONCAT_WS(' · ', m.nome, m.ip_mesa, m.status) USING utf8mb4) COLLATE utf8mb4_unicode_ci
          FROM mesas m WHERE CAST(m.id AS CHAR) = ? OR m.nome LIKE ? ESCAPE '!' OR m.ip_mesa LIKE ? ESCAPE '!'
        UNION ALL
        SELECT 'Equipamento', i.id, CONVERT(CONCAT_WS(' · ', COALESCE(NULLIF(i.nome_personalizado, ''), i.tipo),
               i.patrimonio_protocolo, NULLIF(i.ip_maquina, '')) USING utf8mb4) COLLATE utf8mb4_unicode_ci,
               CONCAT_WS(' · ', IF(m.id IS NULL, 'Itens avulsos', CONCAT('Mesa #', m.id, ' · ', CONVERT(m.nome USING utf8mb4) COLLATE utf8mb4_unicode_ci)), CONVERT(i.status USING utf8mb4) COLLATE utf8mb4_unicode_ci)
          FROM itens i LEFT JOIN mesas m ON m.id = i.mesa_id
         WHERE i.patrimonio_protocolo LIKE ? ESCAPE '!' OR i.ip_maquina LIKE ? ESCAPE '!'
            OR i.tipo LIKE ? ESCAPE '!' OR i.nome_personalizado LIKE ? ESCAPE '!'
        ORDER BY tipo, nome LIMIT 201
    ");
    $q->execute([$filtro, $mesa, $filtro, $filtro, $filtro, $filtro, $filtro, $filtro]);
    $resultados = $q->fetchAll();
}
require __DIR__ . '/header.php';
?>
<main>
<h1>Busca geral</h1>
<form method="get" class="d-flex flex-wrap gap-2 mb-4">
    <label class="visually-hidden" for="busca">Nome, mesa, patrimônio ou IP</label>
    <input id="busca" name="q" class="form-control w-auto flex-grow-1" value="<?= e($termo) ?>" placeholder="Nome, número da mesa, patrimônio ou IP" maxlength="255" required>
    <button class="btn btn-primary">Buscar</button>
</form>
<?php if ($termo !== ''): ?>
    <?php if (!$resultados): ?><p>Nenhum resultado encontrado.</p><?php else: ?>
    <?php if (count($resultados) > 200): ?><p>Exibindo 200 resultados. Refine a busca para localizar um registro específico.</p><?php endif; ?>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Tipo</th><th>Registro</th><th>Localização ou situação</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($resultados, 0, 200) as $r):
            $pagina = match ($r['tipo']) {
                'Usuário' => 'historico_proger.php',
                'Mesa' => 'historico_mesa.php',
                default => 'editar_item.php',
            };
        ?>
            <tr><td><?= e($r['tipo']) ?></td><td><a href="<?= $pagina ?>?id=<?= (int) $r['id'] ?>"><?= e($r['nome']) ?></a></td><td><?= e($r['localizacao']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
<?php endif; ?>
</main>
<?php require __DIR__ . '/footer.php'; ?>
