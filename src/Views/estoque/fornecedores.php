<nav class="stock-form-actions mb-3" aria-label="Ações do estoque">
    <a class="btn btn-primary" href="<?= e(url('estoque/cadastrar')) ?>">Cadastrar produto</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('estoque/pedidos')) ?>">Consultar estoque por pedido</a>
</nav>
<section class="relatorio" aria-labelledby="stock-suppliers-title">
    <h2 id="stock-suppliers-title">Fornecedores com produtos</h2>
    <form method="post" action="<?= e(url('estoque')) ?>" class="mb-3" role="search" data-list-state-form>
        <?= list_state_fields() ?>
        <label for="busca">Buscar fornecedor, produto ou marca</label>
        <div class="stock-form-actions">
            <input id="busca" class="form-control stock-search" name="busca" maxlength="100" value="<?= e($search) ?>">
            <button class="btn btn-primary" type="submit">Buscar</button>
            <?php if ($search !== ''): ?><button class="btn btn-outline-secondary" type="submit" form="stock-clear-search">Limpar</button><?php endif; ?>
        </div>
    </form>
    <?php if ($search !== ''): ?>
        <form id="stock-clear-search" method="post" action="<?= e(url('estoque')) ?>" data-list-state-form><?= list_state_fields() ?></form>
    <?php endif; ?>
    <?php if ($result['items'] === []): ?>
        <p class="empty-state"><?= $search === '' ? 'Cadastre um produto para começar a consultar o estoque por fornecedor.' : 'Nenhum fornecedor com produtos corresponde à busca.' ?></p>
    <?php else: ?>
        <ul class="stock-order-list">
            <?php foreach ($result['items'] as $supplier): $count = (int)$supplier['produtos']; ?>
                <li><a href="<?= e(url('estoque/fornecedor/'.$supplier['id'])) ?>">
                    <span><strong><?= e($supplier['nome']) ?></strong><?php if (!(int)$supplier['ativo']): ?><small>Fornecedor inativo</small><?php endif; ?></span>
                    <span class="stock-order-count"><?= $count ?> <?= $count === 1 ? 'produto' : 'produtos' ?></span>
                </a></li>
            <?php endforeach; ?>
        </ul>
        <?php
        $renderPagination = require __DIR__.'/../partials/pagination.php';
        $renderPagination($result['page'],$result['pages'],static fn(int $page): string => url('estoque?'.http_build_query(['busca'=>$search,'pagina'=>$page])), 'Páginas dos fornecedores');
        ?>
    <?php endif; ?>
</section>
