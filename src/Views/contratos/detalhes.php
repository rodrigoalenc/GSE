<?php require __DIR__ . '/certidoes-alerta.php'; ?>
<?php
$allocated=$allocation['total_allocated']; $legacy=$allocation['legacy'];
$active=$record['excluido_em']===null;
$activeSheets = array_values(array_filter($sheets, static fn (array $sheet): bool => $sheet['excluido_em'] === null));
$billedSheets = count(array_filter($activeSheets, static fn (array $sheet): bool => $sheet['data_faturamento'] !== null));
$today=UiPresentation::localNow()->format('Y-m-d');
$query=[];
$back='contrato';
$formatDate=static function (?string $value,bool $dateOnly=false): string {
    if (!$value) { return 'Não registrado'; }
    try { return $dateOnly ? (new DateTimeImmutable($value))->format('d/m/Y') :
        (new DateTimeImmutable($value,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(Config::string('APP_TIMEZONE','America/Cuiaba')))->format('d/m/Y H:i'); }
    catch (Exception) { return 'Data indisponível'; }
};
$draft=$draft ?? null;
$renderUnitSelect = require __DIR__.'/unit-select.php';
$renderCatalogOptions = require __DIR__.'/catalogo-options.php';
$catalogProducts = $catalogProducts ?? [];
$usesCatalog = (int)($record['usa_catalogo'] ?? 0) === 1 || $catalogProducts !== [];
$matchesDraft=static function(string $operation,int $resource) use ($draft): bool {
    return is_array($draft) && $draft['operation']===$operation && (int)($draft['item'] ?: $draft['sheet'])===$resource;
};
$draftValue=static function(string $operation,int $resource,string $field,mixed $current='') use ($draft,$matchesDraft): string {
    if ($matchesDraft($operation,$resource) && !$draft['conflict'] && array_key_exists($field,$draft['fields'])) { return $draft['fields'][$field]; }
    return (string)($current ?? '');
};
$draftOpen=static fn(string $operation,int $resource): string => $matchesDraft($operation,$resource) ? ' open' : '';
$draftNotice=static function(string $operation,int $resource,array $current) use ($draft,$matchesDraft): void {
    if (!$matchesDraft($operation,$resource)) { return; }
    if ($draft['message']!=='') { echo '<p class="error-message" role="alert">'.e($draft['message']).'</p>'; }
    $labels=['nome'=>'Nome','marca'=>'Marca','unidade'=>'Unidade','quantidade'=>'Quantidade','preco'=>'Preço unitário R$',
        'observacao'=>'Observação','minimo'=>'Mínimo','maximo'=>'Máximo','abertura'=>'Quantidade inicial',
        'confirmar_abertura'=>'Confirmação da quantidade inicial','confirmar'=>'Confirmação da contagem física',
        'tipo'=>'Tipo de movimento','motivo'=>'Justificativa','original'=>'Movimento original','data'=>'Data do faturamento','prazo_faturamento'=>'Prazo para faturar','faturado'=>'Pedido faturado'];
    if (!$draft['conflict']) {
        echo '<p class="warning-message" role="status">Preenchimento recuperado. A tentativa não foi salva; revise os campos antes de enviar.</p>';
        foreach ($draft['fields'] as $field=>$value) {
            $invalidNumber=in_array($field,['quantidade','minimo','maximo','abertura','original'],true) && $value!=='' && filter_var($value,FILTER_VALIDATE_INT)===false;
            $invalidDate=in_array($field,['data','prazo_faturamento'],true) && $value!=='' && !CertidaoStatus::validDate($value);
            if ($invalidNumber || $invalidDate) { echo '<p>'.e($labels[$field]).' — tentativa não salva: <strong>'.e($value).'</strong></p>'; }
        }
        return;
    }
    echo '<div class="warning-message" role="alert"><p><strong>O registro mudou desde que o formulário foi aberto.</strong> Os campos abaixo usam os dados atuais. Sua tentativa não salva está disponível para conferência; revise e preencha expressamente as alterações desejadas.</p><div class="table-scroll"><table class="table"><thead><tr><th>Campo</th><th>Dados atuais</th><th>Tentativa não salva</th></tr></thead><tbody>';
    foreach ($draft['fields'] as $field=>$value) {
        echo '<tr><th>'.e($labels[$field] ?? $field).'</th><td>'.nl2br(e((string)($current[$field] ?? 'Não registrado'))).'</td><td>'.nl2br(e($value)).'</td></tr>';
    }
    echo '</tbody></table></div></div>';
};
$formContextField='<input type="hidden" name="_form_context" value="'.e($formContext ?? bin2hex(random_bytes(16))).'">';
$unavailableCurrent=is_array($draft) ? ($draft['current'] ?? []) : [];
if (is_array($draft) && $draft['unavailable']) {
    $unavailableCurrent['nome']=$unavailableCurrent['nome_produto'] ?? '';
    $unavailableCurrent['preco']=isset($unavailableCurrent['preco_centavos']) ? number_format((int)$unavailableCurrent['preco_centavos']/100,2,',','') : '';
    $unavailableCurrent['minimo']=$unavailableCurrent['estoque_minimo'] ?? '';
    $unavailableCurrent['maximo']=$unavailableCurrent['estoque_maximo'] ?? '';
    $unavailableCurrent['data']=$unavailableCurrent['data_faturamento'] ?? '';
    if (in_array($draft['operation'],['editar-produto','adicionar-produto'],true)) { $unavailableCurrent['quantidade']=$unavailableCurrent['quantidade_contratada'] ?? ''; }
    elseif (in_array($draft['operation'],['conferir-abertura','movimentar'],true)) { $unavailableCurrent['quantidade']='Saldo registrado atual: '.($unavailableCurrent['saldo'] ?? 'indisponível').' '.($unavailableCurrent['unidade'] ?? ''); }
}
?>
<nav class="contract-detail-actions" aria-label="Ações do pedido"><a class="btn-secondary" href="<?= e(url('estoque')) ?>">Estoque</a><a class="btn-secondary context-return" href="<?= e(url($back)) ?>">Voltar</a><?php if ($active): ?><a class="btn-warning" href="<?= e(url('contrato/editar/'.$record['id'])) ?>">✏️ Editar Geral</a><a class="btn-secondary contract-additive-action" href="#new-additive" data-open-details>Adicionar aditivos</a><?php endif; ?><a class="btn-primary contract-print-link" href="<?= e(url('contrato/imprimir/'.$record['id'])) ?>" target="_blank" rel="noopener">🖨️ Imprimir Pedido</a></nav>
<section class="relatorio contract-detail-overview <?= count($activeSheets) > 0 && $billedSheets === count($activeSheets) ? 'contract-all-paid' : '' ?>">
<div class="contract-detail-title-row"><div><h2><?= e($record['titulo']) ?> <?= !$active ? '(excluído)' : ($record['arquivado_em'] !== null ? '(arquivado)' : '') ?></h2>
<span class="contract-pill <?= count($activeSheets) > 0 && $billedSheets === count($activeSheets) ? 'paid' : 'pending' ?>"><?= $billedSheets ?> de <?= count($activeSheets) ?> nota(s) faturada(s)</span>
<small class="contract-billing-hint">O faturamento é controlado por nota. Para atualizar a quantidade disponível, use Registrar recebimento na nota. Registre o consumo na tela Estoque.</small></div>
<p class="contract-detail-supplier">Fornecedor: <?= e($record['fornecedor'] ?? 'Não informado') ?><?php if (!$active): ?><br>Excluído em <?= e($formatDate($record['excluido_em'])) ?> por <?= e($record['excluido_por_nome'] ?? 'Usuário indisponível') ?><?php endif; ?></p></div>
<div class="contract-detail-metrics"><div><span>Teto original do Pedido</span><strong><?= e(Contrato::money($allocation['original_limit'])) ?></strong></div><div><span>Total Gasto (Todas as notas)</span><strong><?= $legacy ? 'Revisão pendente' : e(Contrato::money($allocated)) ?></strong></div><div><span>Saldo Final Restante</span><strong class="contract-balance-remaining"><?= e(Contrato::money($allocation['remaining'])) ?></strong></div></div>
<div class="contract-budget-breakdown"><p>Saldo para notas comuns: <strong><?= e(Contrato::money($allocation['original_remaining'])) ?></strong>.</p><p>Aditivos: <strong><?= e(Contrato::money($allocation['additive_allocated'])) ?></strong> de até <strong><?= e(Contrato::money($allocation['additive_limit'])) ?></strong> (25% do teto original). Saldo para aditivos: <strong><?= e(Contrato::money($allocation['additive_remaining'])) ?></strong>.</p><?php if ($allocation['has_additive']): ?><p>Teto com aditivos: <strong><?= e(Contrato::money($allocation['final_limit'])) ?></strong>. O saldo final inclui o limite de aditivos; cada tipo de nota respeita seu próprio saldo.</p><?php else: ?><p>Use <strong>Adicionar aditivos</strong> para criar uma nota que utilize o limite adicional.</p><?php endif; ?></div>
<?php if ($record['valor_centavos']===null || $legacy): ?><div class="warning-message" role="status">Valores anteriores precisam de conferência administrativa com os documentos antes de incluir ou alterar produtos.</div><?php endif; ?>
<?php if (($allocation['original_remaining']!==null && $allocation['original_remaining']<0) || ($allocation['additive_remaining']!==null && $allocation['additive_remaining']<0)): ?><div class="warning-message" role="alert">A distribuição anterior ultrapassa o teto original ou o limite de aditivos. Confira os documentos e regularize os valores. Novos lançamentos devem respeitar os dois limites.</div><?php endif; ?>
<?php if ($isAdmin && $active && $record['valor_centavos']===null): ?><details><summary>Conciliar valor contratado legado</summary><p>Confira os documentos de origem. Os itens devem ser conciliados primeiro; a operação é auditada.</p><form method="post" action="<?= e(url('contrato/conciliar/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="produto" value=""><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>"><label>Valor confirmado R$ <input name="valor" required inputmode="decimal" data-money-input placeholder="Ex.: 1.250,00"><small data-field-hint>Use 1.250,00 ou 1250,00.</small></label><button class="btn btn-primary">Conciliar</button></form></details><?php endif; ?>
</section>
<?php if (is_array($draft) && $draft['unavailable']): ?><section class="relatorio" id="draft-review"><h2>Tentativa não salva</h2><p>O pedido, a nota ou o produto está indisponível para alteração. Confira os dados atuais e a tentativa preservada. Nenhuma alteração será reaplicada.</p><?php $draftNotice($draft['operation'],(int)($draft['item'] ?: $draft['sheet']),$unavailableCurrent); ?></section><?php endif; ?>
<?php if ($sheets !== []): ?><nav class="modulo5-tabs" aria-label="Notas do pedido" data-contract-tabs><?php foreach ($sheets as $sheet): ?><a class="<?= $sheet['data_faturamento'] !== null ? 'contract-tab-paid' : '' ?> <?= (int)$sheet['aditivo']===1 ? 'contract-tab-additive' : '' ?>" href="#folha-<?= (int)$sheet['id'] ?>">Nota <?= (int)$sheet['numero_pagina'] ?><?= (int)$sheet['aditivo']===1 ? ' · Aditivo' : '' ?></a><?php endforeach; ?><?php if ($active): ?><form method="post" action="<?= e(url('contrato/folha/'.$record['id'])) ?>" data-confirm-status="Deseja adicionar uma nova nota a este pedido?"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>"><input type="hidden" name="copiar" value=""><input type="hidden" name="chave" value=""><input type="hidden" name="observacao" value=""><button type="submit" class="contract-add-note-tab" aria-label="Adicionar nota" data-contract-note-create <?= $creationBlocked ? 'disabled' : '' ?>>➕</button></form><?php endif; ?></nav><?php endif; ?>
<?php foreach ($sheets as $sheet):
    $noteId=(int)$sheet['id'];
    $billingDate=$sheet['data_faturamento'];
    $billingDeadline=$sheet['prazo_faturamento'];
    $billingStatus=$billingDate!==null ? 'Faturada em '.UiPresentation::civilDate($billingDate) : 'Não faturada';
    $billingClass=$billingDate!==null ? 'paid' : 'pending';
    $deadlineValue=$draftValue('faturar',$noteId,'prazo_faturamento',$billingDeadline);
    if ($billingDate===null && $matchesDraft('faturar',$noteId) && !$draft['conflict']
        && !array_key_exists('prazo_faturamento',$draft['fields']) && ($draft['fields']['faturado'] ?? '')==='') {
        $deadlineValue=$draft['fields']['data'] ?? $deadlineValue;
    }
?>
<section class="relatorio modulo5-sheet contract-note-panel <?= $sheet['data_faturamento'] !== null ? 'contract-note-paid' : '' ?> <?= (int)$sheet['aditivo']===1 ? 'contract-note-additive' : '' ?>" id="folha-<?= (int)$sheet['id'] ?>">
<?php $noteEditable=$active && $sheet['excluido_em']===null; ?>
<div class="section-head contract-note-heading">
    <div class="contract-note-intro">
        <h3>Itens da nota <?= (int)$sheet['numero_pagina'] ?><?= $sheet['excluido_em']!==null ? ' (excluída)' : '' ?></h3>
        <div class="contract-note-meta">
            <?php if ((int)$sheet['aditivo']===1): ?><span class="contract-pill additive">Aditivo · limite conjunto de 25%</span><?php endif; ?>
            <span>Total acumulado desta nota: <strong><?= e(Contrato::money($sheet['valor_centavos']===null ? null : (int)$sheet['valor_centavos'])) ?></strong></span>
            <?php if ($noteEditable): ?>
                <a class="contract-pill <?= $billingClass ?>" href="#billing-note-<?= $noteId ?>" data-open-details
                    aria-label="<?= e($billingStatus.'. Abrir faturamento da nota '.(int)$sheet['numero_pagina']) ?>"><?= e($billingStatus) ?></a>
            <?php else: ?>
                <span class="contract-pill <?= $billingClass ?>"><?= e($billingStatus) ?></span>
            <?php endif; ?>
            <?php if ($billingDeadline!==null): ?>
                <span class="contract-pill <?= $billingDate===null && $billingDeadline<=$today ? 'pending' : '' ?>"><?= e($billingDate===null ? UiPresentation::billingDeadline($billingDeadline,$today) : 'Prazo previsto: '.UiPresentation::civilDate($billingDeadline)) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="contract-note-toolbar" role="group" aria-label="Ações da nota <?= (int)$sheet['numero_pagina'] ?>">
        <?php if ($noteEditable): ?>
            <div class="contract-note-actions">
                <a class="btn-primary" href="<?= e(url('contrato/recebimento/'.$record['id'].'?folha='.$noteId)) ?>">Registrar recebimento</a>
                <a class="btn-secondary" href="#add-product-<?= $noteId ?>" data-open-details>Adicionar produto</a>
            </div>
        <?php endif; ?>
        <div class="contract-note-actions contract-note-support">
            <a class="btn-secondary" href="<?= e(url('contrato/imprimir/'.$record['id'].'?folha='.$noteId)) ?>" target="_blank" rel="noopener">Imprimir nota</a>
            <?php if ($noteEditable): ?>
                <form method="post" action="<?= e(url('contrato/folha/'.$record['id'])) ?>" data-confirm-status="Duplicar esta nota e seus produtos, sem estoque nem faturamento?">
                    <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
                    <?= $formContextField ?>
                    <input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>">
                    <input type="hidden" name="copiar" value="<?= $noteId ?>">
                    <input type="hidden" name="chave" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <input type="hidden" name="observacao" value="">
                    <button class="btn-secondary" data-contract-note-create <?= $creationBlocked ? 'disabled' : '' ?>>Duplicar nota</button>
                </form>
                <a class="btn-danger" href="#delete-note-<?= $noteId ?>" data-open-details>Apagar nota</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php if ($noteEditable): ?>
<details id="billing-note-<?= $noteId ?>" class="contract-billing-inline" open>
    <summary>Faturamento</summary>
    <?php $draftNotice('faturar',$noteId,['prazo_faturamento'=>$billingDeadline ?? '','data'=>$billingDate ?? '','faturado'=>$billingDate!==null ? '1' : '']); ?>
    <p id="billing-help-<?= $noteId ?>" class="contract-billing-hint"><?php if ($billingDate===null): ?>Confirme o prazo. Depois do pagamento, marque Pedido faturado e confirme novamente.<?php elseif ($isAdmin): ?>Para corrigir o faturamento, informe o motivo. Para reabrir a pendência, desmarque Pedido faturado.<?php else: ?>Um administrador pode corrigir o faturamento já registrado.<?php endif; ?></p>
    <form method="post" action="<?= e(url('contrato/faturar/'.$record['id'])) ?>" class="contract-status-form">
        <input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>">
        <?= $formContextField ?>
        <input type="hidden" name="_billing_form" value="2">
        <input type="hidden" name="folha" value="<?= $noteId ?>">
        <input type="hidden" name="revisao" value="<?= (int)$sheet['revisao'] ?>">
        <label class="contract-status-date">Prazo para faturar
            <input type="date" name="prazo_faturamento" aria-describedby="billing-help-<?= $noteId ?>" value="<?= e($deadlineValue) ?>">
        </label>
        <label class="contract-check-inline">
            <input type="checkbox" name="faturado" value="1"<?= $draftValue('faturar',$noteId,'faturado',$billingDate!==null ? '1' : '')==='1' ? ' checked' : '' ?>>
            <span>Pedido faturado</span>
        </label>
        <?php if ($billingDate!==null && $isAdmin): ?>
            <label class="contract-status-date">Data do faturamento
                <input type="date" name="data" value="<?= e($draftValue('faturar',$noteId,'data',$billingDate)) ?>">
            </label>
        <?php endif; ?>
        <?php if (($billingDate!==null && $isAdmin) || $matchesDraft('faturar',$noteId)): ?>
            <label class="contract-status-date contract-billing-reason">Motivo de correção
                <input name="motivo" maxlength="180" value="<?= e($draftValue('faturar',$noteId,'motivo')) ?>">
            </label>
        <?php endif; ?>
        <button class="btn-secondary contract-btn-sm">Confirmar</button>
    </form>
</details>
<details id="add-product-<?= (int)$sheet['id'] ?>" class="contract-inline-product"<?= $draftOpen('adicionar-produto',(int)$sheet['id']) ?>><summary>Adicionar produto</summary><h4>Novo item para a nota #<?= (int)$sheet['numero_pagina'] ?></h4><?php $draftNotice('adicionar-produto',(int)$sheet['id'],[]); ?>
<?php if ($usesCatalog && $catalogProducts === []): ?>
    <p>Nenhum produto disponível para o fornecedor deste pedido.</p>
    <a href="<?= e(url('estoque/fornecedor/'.$record['id_fornecedor'])) ?>">Consultar fornecedor no Estoque</a>
<?php else: ?>
<form method="post" action="<?= e(url('contrato/produto/'.$record['id'])) ?>" class="contract-product-grid"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="folha" value="<?= (int)$sheet['id'] ?>"><input type="hidden" name="produto" value=""><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>">
<?php if ($usesCatalog): ?>
<label>Produto <select class="form-select" name="catalogo" required><option value="">Selecione o produto</option><?php $renderCatalogOptions($catalogProducts,$draftValue('adicionar-produto',(int)$sheet['id'],'catalogo')); ?></select></label>
<?php else: ?>
<label>Produto<input name="nome" required maxlength="150" value="<?= e($draftValue('adicionar-produto',(int)$sheet['id'],'nome')) ?>"></label><label>Marca<input name="marca" maxlength="100" placeholder="Ex: Chamex" value="<?= e($draftValue('adicionar-produto',(int)$sheet['id'],'marca')) ?>"></label>
<label>Unidade<?php $renderUnitSelect('unidade', $draftValue('adicionar-produto',(int)$sheet['id'],'unidade','UN')); ?></label>
<?php endif; ?>
<label title="Quantidade contratada">Quantidade contratada<input name="quantidade" type="number" min="1" max="1000000" required value="<?= e($draftValue('adicionar-produto',(int)$sheet['id'],'quantidade','1')) ?>"></label><label>Preço unitário (R$)<input name="preco" required value="<?= e($draftValue('adicionar-produto',(int)$sheet['id'],'preco')) ?>" inputmode="decimal" data-money-input placeholder="Ex.: 1.250,00"><small data-field-hint>Use 1.250,00 ou 1250,00.</small></label><div class="contract-inline-actions"><button class="btn-primary">Salvar</button><button type="button" class="btn-secondary" data-close-details="add-product-<?= (int)$sheet['id'] ?>" aria-label="Fechar formulário de produto">X</button></div></form>
<?php endif; ?>
</details>
<?php endif; ?>
<div class="table-scroll"><table class="table tabela-filtrada contract-products-table"><thead><tr><th>Descrição do Produto</th><th>Marca</th><th>Unidade</th><th title="Quantidade contratada, distinta do estoque físico">Quantidade contratada</th><th>Preço unitário (R$)</th><th>Subtotal</th><th>Ações</th></tr></thead><tbody>
<?php $hasItems=false; foreach ($items as $item): if ((int)$item['numero_pagina']!==(int)$sheet['numero_pagina']) { continue; } $hasItems=true; $pending=(int)$item['estoque_inicializado']===0; $uncertain=(int)$item['abertura_sem_comprovacao']===1; $balance=(int)$item['saldo']; $itemOpen=is_array($draft) && (int)$draft['item']===(int)$item['id']; $catalogId=$item['catalogo_id'] ?? null; ?>
<tr><td><strong><?= e($item['nome_produto']) ?><?= $item['excluido_em']!==null ? ' (excluído)' : '' ?></strong><small class="contract-physical-stock">Disponível agora: <?= $pending ? 'informe a quantidade inicial no Estoque' : ($uncertain ? 'quantidade anterior precisa de conferência' : $balance.' '.e($item['unidade'])) ?><?php if (!$pending && !$uncertain && $item['estoque_minimo']!==null && $balance<=(int)$item['estoque_minimo']): ?><br>Estoque baixo<?php endif; ?></small></td><td><?= e($item['marca'] ?: '—') ?></td><td><span class="contract-unit-badge"><?= e($item['unidade']) ?></span></td>
<td><span title="Quantidade contratada"><?= e($item['quantidade_contratada'] ?? $item['quantidade']) ?></span></td>
<td><?= e(Contrato::money($item['preco_centavos']===null ? null : (int)$item['preco_centavos'])) ?></td><td class="contract-product-subtotal"><?= e(Contrato::money($item['total_centavos']===null ? null : (int)$item['total_centavos'])) ?></td><td><div class="contract-item-actions"><?php if ($active && $sheet['excluido_em']===null && $item['excluido_em']===null): ?><button type="button" class="btn-warning contract-btn-sm" data-contract-item-toggle="item-actions-<?= (int)$item['id'] ?>" aria-expanded="<?= $itemOpen ? 'true' : 'false' ?>">✏️ Editar</button><a class="btn-danger contract-btn-sm" href="#delete-product-<?= (int)$item['id'] ?>" data-open-details>🗑️ Apagar</a><?php else: ?><a href="<?= e(url('contrato/historico/'.$item['id'].($query ? '?'.http_build_query($query) : ''))) ?>">Histórico</a><?php endif; ?></div></td></tr>
<?php if ($active && $sheet['excluido_em']===null && $item['excluido_em']===null): ?>
<tr id="item-actions-<?= (int)$item['id'] ?>" class="contract-item-expanded"<?= $itemOpen ? '' : ' hidden' ?>><td colspan="7">
<p><a href="<?= e(url($catalogId === null ? 'estoque/pedido/'.$record['id'] : 'estoque/produto/'.$catalogId)) ?>">Consultar e controlar na tela Estoque</a> · <a href="<?= e(url('contrato/historico/'.$item['id'])) ?>">Histórico do produto</a></p>
<?php if ($isAdmin && $item['total_centavos']===null): ?><details><summary>Conciliar item legado</summary><p>Confirme a quantidade inteira e o preço unitário contra os documentos. O valor original permanece registrado.</p><form method="post" action="<?= e(url('contrato/conciliar/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="produto" value="<?= (int)$item['id'] ?>"><input type="hidden" name="revisao" value="<?= (int)$item['revisao'] ?>"><label>Quantidade contratada <input name="quantidade" type="number" min="1" required></label><label>Preço unitário R$ <input name="preco" required inputmode="decimal" data-money-input placeholder="Ex.: 1.250,00"><small data-field-hint>Use 1.250,00 ou 1250,00.</small></label><button class="btn btn-primary">Conciliar item</button></form></details><?php endif; ?>
<?php $productCurrent=['nome'=>$item['nome_produto'],'marca'=>$item['marca'] ?? '','unidade'=>$item['unidade'],'quantidade'=>$item['quantidade_contratada'] ?? $item['quantidade'],'preco'=>$item['preco_centavos']===null ? '' : number_format((int)$item['preco_centavos']/100,2,',','')]; ?>
<details id="edit-product-<?= (int)$item['id'] ?>"<?= $draftOpen('editar-produto',(int)$item['id']) ?>><summary>Editar produto</summary><?php $draftNotice('editar-produto',(int)$item['id'],$productCurrent); ?><form method="post" action="<?= e(url('contrato/produto/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="produto" value="<?= (int)$item['id'] ?>"><input type="hidden" name="folha" value="<?= (int)$sheet['id'] ?>"><input type="hidden" name="revisao" value="<?= (int)$item['revisao'] ?>"><?php if ($catalogId === null): ?><label>Nome <input name="nome" required maxlength="150" value="<?= e($draftValue('editar-produto',(int)$item['id'],'nome',$productCurrent['nome'])) ?>"></label><label>Marca <input name="marca" maxlength="100" value="<?= e($draftValue('editar-produto',(int)$item['id'],'marca',$productCurrent['marca'])) ?>"></label><label>Unidade <?php $renderUnitSelect('unidade', $draftValue('editar-produto',(int)$item['id'],'unidade',$productCurrent['unidade']), $productCurrent['unidade']); ?></label><?php endif; ?><label>Quantidade contratada <input name="quantidade" type="number" min="1" required value="<?= e($draftValue('editar-produto',(int)$item['id'],'quantidade',$productCurrent['quantidade'])) ?>"></label><label>Preço R$ <input name="preco" required value="<?= e($draftValue('editar-produto',(int)$item['id'],'preco',$productCurrent['preco'])) ?>" inputmode="decimal" data-money-input placeholder="Ex.: 1.250,00"><small data-field-hint>Use 1.250,00 ou 1250,00.</small></label><button class="btn btn-primary">Salvar produto</button></form></details>
<?php if ($catalogId === null): ?>
<?php if ($matchesDraft('estoque',(int)$item['id'])): ?><details id="stock-config-<?= (int)$item['id'] ?>"<?= $draftOpen('estoque',(int)$item['id']) ?>><summary>Revisar configuração não salva</summary>
<p><?= $pending ? 'A quantidade inicial ainda não foi informada. Salvar somente os alertas mantém essa etapa pendente.' : ($uncertain ? 'A quantidade anterior precisa de conferência. O administrador deve registrar a contagem física atual, zero ou positiva, com justificativa documental antes de novos registros.' : 'Quantidade inicial confirmada.') ?></p>
<?php $stockCurrent=['minimo'=>$item['estoque_minimo'] ?? '','maximo'=>$item['estoque_maximo'] ?? '','abertura'=>'','confirmar_abertura'=>'']; $draftNotice('estoque',(int)$item['id'],$stockCurrent); ?>
<form method="post" action="<?= e(url('contrato/estoque/'.$record['id']).'#folha-'.$sheet['id']) ?>">
<input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="produto" value="<?= (int)$item['id'] ?>"><input type="hidden" name="revisao" value="<?= (int)$item['revisao'] ?>"><input type="hidden" name="chave" value="<?= e(bin2hex(random_bytes(16))) ?>">
<label>Mínimo <input name="minimo" type="number" min="0" value="<?= e($draftValue('estoque',(int)$item['id'],'minimo',$stockCurrent['minimo'])) ?>"></label><label>Máximo <input name="maximo" type="number" min="1" value="<?= e($draftValue('estoque',(int)$item['id'],'maximo',$stockCurrent['maximo'])) ?>"></label>
<?php if ($pending && ($isAdmin || !$item['legado'])): ?><label>Quantidade inicial conferida <input name="abertura" type="number" min="0" value="<?= e($draftValue('estoque',(int)$item['id'],'abertura')) ?>"></label><label><input type="checkbox" name="confirmar_abertura" value="1"<?= $draftValue('estoque',(int)$item['id'],'confirmar_abertura')==='1' ? ' checked' : '' ?>> Confirmo que conferi a quantidade inicial informada, inclusive se for zero.</label><?php else: ?><input type="hidden" name="abertura" value=""><input type="hidden" name="confirmar_abertura" value=""><?php endif; ?>
<button class="btn btn-primary">Salvar configuração</button></form></details><?php endif; ?>
<?php if ($isAdmin && ($uncertain || $matchesDraft('conferir-abertura',(int)$item['id']))): ?><details id="old-opening-<?= (int)$item['id'] ?>"<?= $draftOpen('conferir-abertura',(int)$item['id']) ?>><summary>Conferir quantidade anterior sem comprovação</summary><p>Registre a contagem física feita agora, inclusive zero, na unidade do produto e confira os limites. A operação registra autoria, horário atual e base documental; nenhum histórico é refeito.</p><?php $draftNotice('conferir-abertura',(int)$item['id'],['quantidade'=>$balance,'unidade'=>$item['unidade'],'minimo'=>$item['estoque_minimo'],'maximo'=>$item['estoque_maximo']]); ?><?php if ($uncertain): ?><form method="post" action="<?= e(url('contrato/conferir-abertura/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="produto" value="<?= (int)$item['id'] ?>"><input type="hidden" name="revisao" value="<?= (int)$item['revisao'] ?>"><input type="hidden" name="chave" value="<?= e(bin2hex(random_bytes(16))) ?>"><label>Quantidade física conferida <input name="quantidade" type="number" min="0" required value="<?= e($draftValue('conferir-abertura',(int)$item['id'],'quantidade')) ?>"></label><label>Unidade conferida <?php $renderUnitSelect('unidade', $draftValue('conferir-abertura',(int)$item['id'],'unidade',$item['unidade']), $item['unidade'], true); ?></label><label>Mínimo <input name="minimo" type="number" min="0" value="<?= e($draftValue('conferir-abertura',(int)$item['id'],'minimo',$item['estoque_minimo'] ?? '')) ?>"></label><label>Máximo <input name="maximo" type="number" min="1" value="<?= e($draftValue('conferir-abertura',(int)$item['id'],'maximo',$item['estoque_maximo'])) ?>"></label><label>Justificativa e documento da conferência <input name="motivo" minlength="10" maxlength="180" required value="<?= e($draftValue('conferir-abertura',(int)$item['id'],'motivo')) ?>"></label><label><input type="checkbox" name="confirmar" value="1" required<?= $draftValue('conferir-abertura',(int)$item['id'],'confirmar')==='1' ? ' checked' : '' ?>> Confirmo que realizei a contagem física atual na quantidade e unidade informadas.</label><button class="btn btn-warning">Registrar conferência atual</button></form><?php else: ?><p><strong>A quantidade inicial já foi conferida.</strong> Saldo atual: <?= $balance ?> <?= e($item['unidade']) ?>. A recuperação antiga está encerrada; use o histórico para consultar a conferência registrada.</p><?php endif; ?></details><?php endif; ?>
<?php if (!$pending && !$uncertain && $matchesDraft('movimentar',(int)$item['id'])): ?><details id="move-stock-<?= (int)$item['id'] ?>"<?= $draftOpen('movimentar',(int)$item['id']) ?>><summary>Revisar recebimento ou consumo não salvo</summary><?php $draftNotice('movimentar',(int)$item['id'],['quantidade'=>'Saldo atual: '.$balance.' '.$item['unidade']]); ?><form method="post" action="<?= e(url('contrato/movimentar/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="produto" value="<?= (int)$item['id'] ?>"><input type="hidden" name="revisao" value="<?= (int)$item['revisao'] ?>"><input type="hidden" name="chave" value="<?= e(bin2hex(random_bytes(16))) ?>"><label>Tipo <select name="tipo"><option value="entrada"<?= $draftValue('movimentar',(int)$item['id'],'tipo','entrada')==='entrada' ? ' selected' : '' ?>>Recebimento</option><option value="saida"<?= $draftValue('movimentar',(int)$item['id'],'tipo','entrada')==='saida' ? ' selected' : '' ?>>Consumo</option></select></label><label>Quantidade positiva <input name="quantidade" type="number" min="1" required value="<?= e($draftValue('movimentar',(int)$item['id'],'quantidade')) ?>"></label><label>Origem ou destino <input name="motivo" minlength="3" maxlength="300" required value="<?= e($draftValue('movimentar',(int)$item['id'],'motivo')) ?>"></label><button class="btn btn-primary">Registrar</button></form></details><?php endif; ?>
<?php if ($isAdmin && !$pending && !$uncertain): ?><details id="reverse-stock-<?= (int)$item['id'] ?>"<?= $draftOpen('estornar',(int)$item['id']) ?>><summary>Estornar movimento</summary><?php $draftNotice('estornar',(int)$item['id'],[]); ?><form method="post" action="<?= e(url('contrato/movimentar/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="produto" value="<?= (int)$item['id'] ?>"><input type="hidden" name="revisao" value="<?= (int)$item['revisao'] ?>"><input type="hidden" name="tipo" value="estorno"><input type="hidden" name="quantidade" value="1"><input type="hidden" name="chave" value="<?= e(bin2hex(random_bytes(16))) ?>"><label>ID do movimento original <input name="original" type="number" min="1" required value="<?= e($draftValue('estornar',(int)$item['id'],'original')) ?>"></label><label>Justificativa <input name="motivo" minlength="3" maxlength="300" required value="<?= e($draftValue('estornar',(int)$item['id'],'motivo')) ?>"></label><button class="btn btn-warning">Estornar</button></form></details><?php endif; ?>
<?php endif; ?>
<details id="delete-product-<?= (int)$item['id'] ?>"><summary>Excluir produto</summary><p>O registro e o histórico serão preservados. <?= $catalogId === null ? 'Destine todo saldo físico antes de excluir.' : 'O saldo do produto e os recebimentos já confirmados serão preservados.' ?></p><form method="post" action="<?= e(url('contrato/excluir/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>"><input type="hidden" name="produto" value="<?= (int)$item['id'] ?>"><label><input type="checkbox" name="confirmar" value="1" required> Confirmo a retirada das consultas, preservando o histórico deste produto</label><button class="btn-danger">Excluir produto</button></form></details>
</td></tr><?php endif; ?>
<?php endforeach; ?><?php if (!$hasItems): ?><tr><td colspan="7" class="contract-empty-products">Nenhum produto lançado nesta nota.</td></tr><?php endif; ?></tbody></table></div>
<?php if ($active && $sheet['excluido_em']===null): ?>
<details id="note-observation-<?= (int)$sheet['id'] ?>" class="contract-observation-card" open><summary>Observações da nota <?= (int)$sheet['numero_pagina'] ?></summary><?php $draftNotice('observacao',(int)$sheet['id'],['observacao'=>$sheet['observacao'] ?? '']); ?><form method="post" action="<?= e(url('contrato/editar-folha/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="folha" value="<?= (int)$sheet['id'] ?>"><input type="hidden" name="revisao" value="<?= (int)$sheet['revisao'] ?>"><textarea name="observacao" maxlength="2000" rows="3" class="form-control" aria-label="Observações da nota <?= (int)$sheet['numero_pagina'] ?>" placeholder="Escreva aqui informações adicionais desta nota..."><?= e($draftValue('observacao',(int)$sheet['id'],'observacao',$sheet['observacao'] ?? '')) ?></textarea><div class="contract-inline-actions"><button class="btn-primary">Salvar observações</button></div></form></details>
<details id="delete-note-<?= (int)$sheet['id'] ?>" class="contract-note-delete"><summary>Excluir nota</summary><p>A nota será retirada das consultas e seu histórico será preservado. Os recebimentos de produtos do catálogo serão preservados no histórico do estoque.</p><form method="post" action="<?= e(url('contrato/excluir/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>"><input type="hidden" name="folha" value="<?= (int)$sheet['id'] ?>"><label><input type="checkbox" name="confirmar" value="1" required> Confirmo a retirada desta nota das consultas, preservando o histórico</label><button class="btn-danger">Excluir nota</button></form></details>
<?php else: ?><div class="contract-observation-card"><h4>Observações da nota <?= (int)$sheet['numero_pagina'] ?></h4><p><?= nl2br(e($sheet['observacao'] ?? '')) ?></p></div><?php endif; ?>
</section>
<?php endforeach; ?>
<?php if ($active): ?><div class="contract-secondary-actions"><details id="new-note"<?= $draftOpen('nova-folha',0) ?>><summary>Nova nota com observação</summary><?php $draftNotice('nova-folha',0,[]); ?><form method="post" action="<?= e(url('contrato/folha/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>"><input type="hidden" name="copiar" value=""><input type="hidden" name="chave" value=""><label for="observacao">Observação</label><textarea id="observacao" name="observacao" maxlength="2000" class="form-control"><?= e($draftValue('nova-folha',0,'observacao')) ?></textarea><button class="btn-primary" data-contract-note-create <?= $creationBlocked ? 'disabled' : '' ?>>Adicionar nota</button></form></details>
<details id="new-additive" class="contract-new-additive"<?= $draftOpen('novo-aditivo',0) ?>><summary>Adicionar aditivos</summary><p>Crie uma nota de aditivo e inclua seus produtos. A soma de todas as notas de aditivo pode atingir até 25% do teto original: <strong><?= e(Contrato::money($allocation['additive_limit'])) ?></strong>. As notas comuns continuam limitadas ao teto original.</p><?php $draftNotice('novo-aditivo',0,[]); ?><form method="post" action="<?= e(url('contrato/folha/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>"><input type="hidden" name="copiar" value=""><input type="hidden" name="chave" value=""><input type="hidden" name="aditivo" value="1"><label for="observacao-aditivo">Observação do aditivo</label><textarea id="observacao-aditivo" name="observacao" maxlength="2000" class="form-control"><?= e($draftValue('novo-aditivo',0,'observacao')) ?></textarea><button class="btn-primary" data-contract-note-create <?= $creationBlocked || $allocation['original_limit']===null ? 'disabled' : '' ?>>Criar nota de aditivo</button></form></details>
<details id="delete-contract"><summary>Excluir pedido</summary><p>O registro e o histórico continuarão disponíveis. Os recebimentos de produtos do catálogo serão preservados no histórico do estoque.</p><form method="post" action="<?= e(url('contrato/excluir/'.$record['id'])) ?>"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><?= $formContextField ?><input type="hidden" name="revisao" value="<?= (int)$record['revisao'] ?>"><label><input type="checkbox" name="confirmar" value="1" required> Confirmo a retirada das consultas, preservando o histórico</label><button class="btn-danger">Excluir pedido</button></form></details></div><?php endif; ?>
