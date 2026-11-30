<?php
$renderUnitSelect = require __DIR__.'/../contratos/unit-select.php';
$back = 'estoque';
foreach ($suppliers as $supplier) {
    if ((string)$supplier['id'] === $draft['fornecedor']) { $back = 'estoque/fornecedor/'.$supplier['id']; break; }
}
?>
<section class="relatorio stock-form-card">
    <p><a href="<?= e(url($back)) ?>">Voltar ao estoque</a></p>
    <?php if ($error !== ''): ?><p class="error-message" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($suppliers === []): ?>
        <p>É preciso ter um fornecedor ativo para cadastrar um produto.</p>
        <?php if (AccessPolicy::allows('certificates.access')): ?><a class="btn btn-secondary" href="<?= e(url('certidao/configurar')) ?>">Abrir Certidões e Fornecedores</a><?php else: ?><p>Solicite o cadastro do fornecedor à administração.</p><?php endif; ?>
    <?php else: ?>
        <form method="post" action="<?= e(url('estoque/cadastrar')) ?>" class="stock-action-form">
            <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="chave" value="<?= e($key) ?>">
            <label>Fornecedor
                <select class="form-select" name="fornecedor" required>
                    <option value="">Selecione o fornecedor</option>
                    <?php foreach ($suppliers as $supplier): ?><option value="<?= (int)$supplier['id'] ?>"<?= (string)$supplier['id'] === $draft['fornecedor'] ? ' selected' : '' ?>><?= e($supplier['nome']) ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Nome do produto <input class="form-control" name="nome" minlength="2" maxlength="150" required value="<?= e($draft['nome']) ?>"></label>
            <label>Marca (opcional) <input class="form-control" name="marca" maxlength="100" value="<?= e($draft['marca']) ?>"></label>
            <label>Unidade <?php $renderUnitSelect('unidade',$draft['unidade']); ?></label>
            <button class="btn btn-primary" type="submit">Cadastrar produto</button>
        </form>
    <?php endif; ?>
</section>
