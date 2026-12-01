<?php
$renderUnitSelect = require __DIR__.'/../contratos/unit-select.php';
$back = 'estoque';
foreach ($suppliers as $supplier) {
    if ((string)$supplier['id'] === $supplierId) { $back = 'estoque/fornecedor/'.$supplier['id']; break; }
}
$renderProduct = static function (array $product, int $index) use ($renderUnitSelect): void {
    $prefix = 'produtos['.$index.']';
    ?>
    <fieldset class="stock-registration-product" data-stock-product>
        <legend data-stock-product-label>Produto <?= $index + 1 ?></legend>
        <div class="stock-registration-fields">
            <label>Nome do produto <input class="form-control" name="<?= $prefix ?>[nome]" minlength="2" maxlength="150" required value="<?= e($product['nome']) ?>"></label>
            <label>Marca (opcional) <input class="form-control" name="<?= $prefix ?>[marca]" maxlength="100" value="<?= e($product['marca']) ?>"></label>
            <label>Unidade <?php $renderUnitSelect($prefix.'[unidade]',$product['unidade']); ?></label>
            <label>Preço unitário (R$) <input class="form-control" name="<?= $prefix ?>[preco]" inputmode="decimal" maxlength="14" placeholder="0,00" required value="<?= e($product['preco']) ?>"></label>
        </div>
        <button class="btn btn-outline-secondary btn-sm" type="button" data-stock-remove hidden>Remover produto</button>
    </fieldset>
    <?php
};
?>
<section class="relatorio stock-registration">
    <p><a href="<?= e(url($back)) ?>">Voltar ao estoque</a></p>
    <?php if ($error !== ''): ?><p class="error-message" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($suppliers === []): ?>
        <p>É preciso ter um fornecedor ativo para cadastrar um produto.</p>
        <?php if (AccessPolicy::allows('certificates.access')): ?><a class="btn btn-secondary" href="<?= e(url('certidao/configurar')) ?>">Abrir Certidões e Fornecedores</a><?php else: ?><p>Solicite o cadastro do fornecedor à administração.</p><?php endif; ?>
    <?php else: ?>
        <form method="post" action="<?= e(url('estoque/cadastrar')) ?>" class="stock-action-form" data-stock-registration="<?= EstoqueCatalogo::MAX_BATCH_PRODUCTS ?>">
            <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="chave" value="<?= e($key) ?>">
            <label>Fornecedor
                <select class="form-select" name="fornecedor" required>
                    <option value="">Selecione o fornecedor</option>
                    <?php foreach ($suppliers as $supplier): ?><option value="<?= (int)$supplier['id'] ?>"<?= (string)$supplier['id'] === $supplierId ? ' selected' : '' ?>><?= e($supplier['nome']) ?></option><?php endforeach; ?>
                </select>
            </label>
            <div class="stock-registration-products" data-stock-products>
                <?php foreach ($products as $index => $product) { $renderProduct($product,$index); } ?>
            </div>
            <template data-stock-product-template><?php $renderProduct($blankProduct,0); ?></template>
            <div class="stock-form-actions">
                <button class="btn btn-outline-primary" type="button" data-stock-add hidden>Adicionar outro produto</button>
                <button class="btn btn-primary" type="submit">Cadastrar produtos</button>
            </div>
        </form>
    <?php endif; ?>
</section>
