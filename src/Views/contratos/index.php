<?php
$params = ['busca' => $search, 'situacao' => $status];
$canSelect = $status !== 'excluidos';
$isArchived = $status === 'arquivados';
$listTitle = match ($status) {
    'arquivados' => 'Pedidos Arquivados',
    'excluidos' => 'Pedidos Excluídos',
    default => 'Pedidos Cadastrados',
};
$dateField = match ($status) {
    'arquivados' => 'arquivado_em',
    'excluidos' => 'excluido_em',
    default => 'criado_em',
};
$dateLabel = match ($status) {
    'arquivados' => 'Data de arquivamento',
    'excluidos' => 'Data de exclusão',
    default => 'Data de registro',
};
$today = UiPresentation::localNow()->format('Y-m-d');
$date = static function (?string $value): string {
    if (!$value) { return '—'; }
    try {
        return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(Config::string('APP_TIMEZONE', 'America/Cuiaba')))->format('d/m/Y H:i');
    } catch (Exception) { return 'Data indisponível'; }
};
?>
<?php require __DIR__ . '/certidoes-alerta.php'; ?>
<?php if ($summary !== null): ?>
<section class="contract-overview" aria-label="Visão geral dos pedidos cadastrados">
    <div><h2>Visão geral dos pedidos cadastrados</h2><p>Use esta tela para acompanhar rapidamente os pedidos, a quantidade de notas e o valor total já registrado.</p></div>
    <div class="contract-overview-stats">
        <span><strong><?= (int) $summary['contratos'] ?></strong>Pedidos cadastrados</span>
        <span><strong><?= (int) $summary['notas'] ?></strong>Notas geradas</span>
        <span><strong><?= e(Contrato::money((int) $summary['valor_centavos'])) ?></strong>Valor total<?= (int) $summary['valores_pendentes'] > 0 ? ' · ' . (int) $summary['valores_pendentes'] . ' pendente(s)' : '' ?></span>
        <span><strong><?= (int) $summary['faturadas'] ?></strong>Notas faturadas</span>
    </div>
</section>
<?php endif; ?>

<div class="contract-list-intro"><div><h2>Lista principal</h2><p>Abra os detalhes para acompanhar notas, produtos e saldo de cada pedido.</p></div><div class="contract-list-create-action"><a class="btn-primary" href="<?= e(url('contrato/criar')) ?>">+ Novo Pedido</a></div></div>

<section class="relatorio contract-list-panel" aria-labelledby="contract-list-title">
    <div class="contract-list-heading"><h2 id="contract-list-title"><?= e($listTitle) ?></h2>
        <form method="post" action="<?= e(url('contrato')) ?>" class="contract-list-filters" data-list-state-form><?= list_state_fields() ?>
            <label for="busca">Buscar pedido<input id="busca" name="busca" value="<?= e($search) ?>" placeholder="Título do pedido"></label>
            <label for="situacao">Situação<select id="situacao" name="situacao"><option value="ativos" <?= $status === 'ativos' ? 'selected' : '' ?>>Ativos</option><option value="arquivados" <?= $isArchived ? 'selected' : '' ?>>Arquivados</option><option value="excluidos" <?= $status === 'excluidos' ? 'selected' : '' ?>>Excluídos</option></select></label>
            <button class="btn-secondary" type="submit">Consultar</button>
        </form>
    </div>
    <?php if ($result['items'] === []): ?><p class="empty-state">Nenhum pedido encontrado para os filtros.</p><?php else: ?>
    <?php if ($canSelect): ?>
    <form method="post" action="<?= e(url('contrato/arquivo')) ?>" data-order-archive-selection
          data-confirm-status="<?= $isArchived ? 'Restaurar os pedidos selecionados para a lista de ativos?' : 'Arquivar os pedidos selecionados?' ?>">
        <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="_list_state_token" value="<?= e(ListState::currentToken()) ?>">
        <input type="hidden" name="acao" value="<?= $isArchived ? 'restaurar' : 'arquivar' ?>">
        <div class="contract-selection-actions">
            <button class="btn-secondary" type="button" data-order-select-page hidden>Marcar todos nesta página</button>
            <button class="btn-secondary" type="button" data-order-clear-selection hidden>Desmarcar todos</button>
            <button class="btn-primary" type="submit"><?= $isArchived ? 'Restaurar selecionados' : 'Arquivar selecionados' ?></button>
            <span role="status" data-order-selection-count hidden></span>
        </div>
    <?php endif; ?>
    <div class="table-scroll"><table class="contract-list-table"><thead><tr><?php if ($canSelect): ?><th scope="col">Selecionar</th><?php endif; ?><th>ID</th><th>Título do pedido</th><th>Notas</th><th>Valor total</th><th>Faturamento</th><th>Média por nota</th><th><?= e($dateLabel) ?></th><th>Ações</th></tr></thead><tbody>
        <?php foreach ($result['items'] as $row): ?>
            <?php $noteCount = (int) $row['notas']; $billedCount = (int) $row['notas_faturadas']; ?>
            <tr class="<?= $noteCount > 0 && $billedCount === $noteCount ? 'contract-row-paid' : '' ?>">
                <?php if ($canSelect): ?><td class="contract-selection-cell"><input type="checkbox" name="pedidos[<?= (int)$row['id'] ?>]" value="<?= (int)$row['revisao'] ?>" data-order-selection-id="<?= (int)$row['id'] ?>" aria-label="<?= e('Selecionar pedido #'.$row['id'].' '.$row['titulo']) ?>"></td><?php endif; ?>
                <td class="contract-id">#<?= (int) $row['id'] ?></td>
                <td class="contract-title"><strong><?= e($row['titulo']) ?></strong><small>Pedido criado para controle financeiro e distribuição em notas.</small><?php if ($row['fornecedor']): ?><small><?= e($row['fornecedor']) ?></small><?php endif; ?><?php if ($status === 'excluidos'): ?><small>Pedido excluído</small><?php endif; ?></td>
                <td><span class="contract-pill"><?= $noteCount ?> nota(s)</span></td>
                <td class="contract-money"><?= e(Contrato::money($row['valor_centavos'] === null ? null : (int) $row['valor_centavos'])) ?></td>
                <td><span class="contract-pill <?= $billedCount > 0 ? 'paid' : 'pending' ?>"><?= $billedCount ?> de <?= $noteCount ?> nota(s)</span>
                    <?php if ($status === 'ativos' && $row['proximo_prazo_faturamento'] !== null): ?>
                        <div><small><?= e(UiPresentation::billingDeadline($row['proximo_prazo_faturamento'], $today)) ?></small></div>
                    <?php endif; ?>
                </td>
                <td><span class="contract-average"><?= $row['valor_centavos'] !== null && $noteCount > 0 ? e(Contrato::money((int) round((int) $row['valor_centavos'] / $noteCount))) : '—' ?></span></td>
                <td class="contract-date"><?php $registeredParts = explode(' ', $date($row[$dateField]), 2); ?><?= e($registeredParts[0]) ?><?php if (isset($registeredParts[1])): ?><small><?= e($registeredParts[1]) ?></small><?php endif; ?><?php if ($status !== 'ativos'): ?><small>Por <?= e($row[$isArchived ? 'arquivado_por_nome' : 'excluido_por_nome'] ?? 'Usuário indisponível') ?></small><?php endif; ?></td>
                <td><div class="contract-row-actions"><a class="btn-secondary contract-details-link" href="<?= e(url('contrato/detalhes/' . $row['id'])) ?>">Ver detalhes</a><?php if ($status === 'ativos'): ?><a class="contract-delete-link" href="<?= e(url('contrato/detalhes/' . $row['id'] . '#delete-contract')) ?>">🗑️ Apagar</a><?php endif; ?></div></td>
            </tr>
        <?php endforeach; ?>
    </tbody></table></div>
    <?php if ($canSelect): ?></form><?php endif; ?>
    <?php $renderPagination = require __DIR__ . '/../partials/pagination.php'; $renderPagination((int) $result['page'], (int) $result['pages'], static fn (int $p): string => url('contrato?' . http_build_query(array_merge($params, ['pagina' => $p]))), 'Páginas de pedidos'); ?>
    <?php endif; ?>
</section>
