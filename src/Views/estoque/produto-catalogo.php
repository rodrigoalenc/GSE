<?php
$labels = ['entrada'=>'Recebimento','saida'=>'Consumo','estorno'=>'Estorno'];
$action = e(url($path));
$csrf = e(csrf_token());
$revision = (int)$product['revisao'];
?>
<nav class="stock-form-actions mb-3" aria-label="Navegação do produto">
    <a class="btn btn-outline-secondary" href="<?= e(url('estoque/fornecedor/'.$product['fornecedor_id'].'#produto-'.$product['id'])) ?>">Voltar aos produtos do fornecedor</a>
    <a class="btn btn-outline-secondary" href="#historico">Histórico</a>
</nav>
<section class="relatorio stock-form-card" aria-labelledby="catalog-product-balance">
    <h2 id="catalog-product-balance">Disponível agora</h2>
    <p><strong><?= (int)$product['saldo'] ?> <?= e($product['unidade']) ?></strong></p>
    <p>Preço unitário <strong><?= $product['preco_centavos'] === null ? 'Não informado' : e(Contrato::money((int)$product['preco_centavos'])) ?></strong></p>
    <p><?= e($product['fornecedor']) ?><?= $product['marca'] !== '' ? ' · '.e($product['marca']) : '' ?></p>
    <p>Registre as entradas em <strong>Registrar recebimento</strong>, na nota do pedido.</p>
    <?php if ($error !== ''): ?><p class="error-message" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($preview !== null): ?>
        <form method="post" action="<?= $action ?>" class="stock-action-form">
            <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="chave" value="<?= e($key) ?>">
            <div class="stock-confirmation" role="status">
                <p><?= e($labels[$draft['tipo']]) ?> de <strong><?= abs($preview['change']) ?> <?= e($product['unidade']) ?></strong>.</p>
                <p>A quantidade disponível passará de <strong><?= (int)$product['saldo'] ?></strong> para <strong><?= $preview['after'] ?></strong>.</p>
            </div>
            <div class="stock-form-actions">
                <button class="btn btn-primary" name="etapa" value="confirmar">Confirmar <?= e(mb_strtolower($labels[$draft['tipo']])) ?></button>
                <button class="btn btn-secondary" name="etapa" value="editar">Corrigir dados</button>
            </div>
        </form>
    <?php else: ?>
        <?php foreach (['saida'=>'Registrar consumo'] + ($isAdmin ? ['estorno'=>'Estornar movimento'] : []) as $type=>$label):
            $open = $operation !== '' && $operation !== 'alertas' && $draft['tipo'] === $type;
            ?>
            <details class="stock-catalog-action" id="registrar-<?= e($type) ?>"<?= $open ? ' open' : '' ?>>
                <summary><?= e($label) ?></summary>
                <form method="post" action="<?= $action ?>" class="stock-action-form">
                    <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="revisao" value="<?= $revision ?>">
                    <input type="hidden" name="tipo" value="<?= e($type) ?>">
                    <?php if ($type === 'estorno'): ?>
                        <label>ID do movimento original <input name="original" type="number" min="1" required value="<?= $open ? e($draft['original']) : '' ?>"></label>
                    <?php else: ?>
                        <label>Quantidade em <?= e($product['unidade']) ?> <input name="quantidade" type="number" min="1" max="1000000000" required value="<?= $open ? e($draft['quantidade']) : '' ?>"></label>
                    <?php endif; ?>
                    <label>Motivo <input class="form-control" name="motivo" minlength="3" maxlength="300" required value="<?= $open ? e($draft['motivo']) : '' ?>"></label>
                    <button class="btn btn-primary" name="etapa" value="revisar">Conferir <?= e(mb_strtolower($labels[$type])) ?></button>
                </form>
            </details>
        <?php endforeach; ?>
        <details class="stock-catalog-action"<?= $operation === 'alertas' ? ' open' : '' ?>>
            <summary>Alertas de estoque</summary>
            <form method="post" action="<?= $action ?>" class="stock-action-form">
                <input type="hidden" name="_csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="revisao" value="<?= $revision ?>">
                <label>Avisar quando restarem <input type="number" name="minimo" min="0" max="1000000000" value="<?= e($draft['minimo']) ?>"> <span><?= e($product['unidade']) ?> (opcional)</span></label>
                <label>Bloquear recebimentos acima de <input type="number" name="maximo" min="1" max="1000000000" value="<?= e($draft['maximo']) ?>"> <span><?= e($product['unidade']) ?> (opcional)</span></label>
                <button class="btn btn-primary" name="etapa" value="alertas">Salvar alertas</button>
            </form>
        </details>
    <?php endif; ?>
</section>
<section class="relatorio" id="historico" aria-labelledby="catalog-history-title">
    <h2 id="catalog-history-title">Histórico</h2>
    <?php if ($history['items'] === []): ?>
        <p class="empty-state">Nenhuma movimentação registrada.</p>
    <?php else: ?>
        <div class="table-scroll"><table class="table stock-table" aria-labelledby="catalog-history-title">
            <thead><tr><th scope="col">ID</th><th scope="col">Data e hora</th><th scope="col">Movimento</th><th scope="col">Quantidade</th><th scope="col">Origem</th><th scope="col">Responsável</th></tr></thead>
            <tbody>
            <?php foreach ($history['items'] as $move): ?>
                <tr>
                    <td data-label="ID"><?= (int)$move['id'] ?></td>
                    <td data-label="Data e hora"><?= e(UiPresentation::localDateTime($move['criado_em'])) ?></td>
                    <td data-label="Movimento"><?= e($labels[$move['tipo']]) ?>
                        <?php if ($move['movimento_original_id'] !== null): ?><small class="stock-product-source">Estorno do movimento #<?= (int)$move['movimento_original_id'] ?></small><?php endif; ?>
                        <?php if ((int)$move['estornado']): ?><small class="stock-product-source">Estornado</small><?php endif; ?>
                    </td>
                    <td data-label="Quantidade"><?= (int)$move['quantidade'] ?> <?= e($product['unidade']) ?></td>
                    <td data-label="Origem">
                        <?php if ($move['nota_id'] !== null): ?>
                            <a href="<?= e(url('contrato/detalhes/'.$move['id_pedido'].'#folha-'.$move['nota_id'])) ?>">Pedido #<?= (int)$move['id_pedido'] ?> · Nota <?= (int)$move['numero_pagina'] ?></a>
                        <?php endif; ?>
                        <span class="stock-product-source"><?= e($move['motivo']) ?></span>
                    </td>
                    <td data-label="Responsável"><?= e($move['usuario']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if ($history['pages'] > 1): ?>
            <nav class="stock-form-actions" aria-label="Páginas do histórico">
                <?php if ($history['page'] > 1): ?><a class="btn btn-outline-secondary" href="<?= e(url($path.'?pagina='.($history['page']-1).'#historico')) ?>" rel="prev">Anterior</a><?php endif; ?>
                <span>Página <?= $history['page'] ?> de <?= $history['pages'] ?></span>
                <?php if ($history['page'] < $history['pages']): ?><a class="btn btn-outline-secondary" href="<?= e(url($path.'?pagina='.($history['page']+1).'#historico')) ?>" rel="next">Próxima</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
