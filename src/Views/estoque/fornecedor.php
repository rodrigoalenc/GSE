<?php if ((int)$supplier['ativo'] === 1): ?>
    <div class="stock-form-actions mb-3">
        <a class="btn btn-primary" href="<?= e(url('estoque/cadastrar?fornecedor='.$supplier['id'])) ?>">Cadastrar produto</a>
    </div>
<?php endif; ?>
<section class="relatorio" aria-labelledby="supplier-products-title">
    <h2 id="supplier-products-title">Produtos do fornecedor</h2>
    <?php if (!(int)$supplier['ativo']): ?><p class="warning-message">Fornecedor inativo. Os produtos continuam disponíveis para consulta e controle do saldo.</p><?php endif; ?>
    <?php if ($products === []): ?>
        <p class="empty-state">Este fornecedor ainda não tem produtos cadastrados.</p>
    <?php else: ?>
        <div class="table-scroll">
            <table class="table stock-table" aria-labelledby="supplier-products-title">
                <thead><tr><th scope="col">Produto</th><th scope="col">Preço unitário</th><th scope="col">Disponível agora</th><th scope="col">Situação</th><th scope="col">Ações</th></tr></thead>
                <tbody>
                <?php foreach ($products as $product):
                    $id = (int)$product['id'];
                    $balance = (int)$product['saldo'];
                    $low = $product['estoque_minimo'] !== null && $balance <= (int)$product['estoque_minimo'];
                    $path = url('estoque/produto/'.$id);
                    ?>
                    <tr id="produto-<?= $id ?>">
                        <td data-label="Produto"><a href="<?= e($path) ?>"><strong><?= e($product['nome']) ?></strong></a>
                            <?php if ($product['marca'] !== ''): ?><small class="stock-product-source"><?= e($product['marca']) ?></small><?php endif; ?>
                        </td>
                        <td data-label="Preço unitário"><?= $product['preco_centavos'] === null ? 'Não informado' : e(Contrato::money((int)$product['preco_centavos'])) ?></td>
                        <td data-label="Disponível agora"><strong><?= $balance ?> <?= e($product['unidade']) ?></strong></td>
                        <td data-label="Situação"><span class="stock-status<?= $low ? ' stock-status-low' : '' ?>"><?= $balance === 0 ? 'Sem estoque' : ($low ? 'Estoque baixo' : 'Normal') ?></span></td>
                        <td data-label="Ações"><div class="stock-row-actions">
                            <a class="btn btn-outline-primary btn-sm" href="<?= e($path.'#registrar-saida') ?>">Registrar consumo</a>
                            <a class="btn btn-outline-secondary btn-sm" href="<?= e($path.'#historico') ?>">Histórico</a>
                        </div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
