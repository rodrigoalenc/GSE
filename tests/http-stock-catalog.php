<?php

declare(strict_types=1);

// Uses only the temporary HTTP database and authorized fictitious accounts.
$catalogDb = new PDO('sqlite:'.$database,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$catalogDb->exec("INSERT INTO lista_fornecedores(nome) VALUES('Distribuidora Catálogo HTTP')");
$catalogSupplier = (int)$catalogDb->lastInsertId();
$catalogDb->exec("INSERT INTO lista_fornecedores(nome) VALUES('Fornecedor HTTP sem produtos')");
$emptySupplier = (int)$catalogDb->lastInsertId();
$catalogCreateUrl = $baseUrl.'/estoque/cadastrar';
$catalogForm = request('GET',$catalogCreateUrl.'?fornecedor='.$catalogSupplier,$cookieEmployee);
$catalogFields = [
    '_csrf_token'=>csrf($catalogForm['body']), 'chave'=>hiddenValue($catalogForm['body'],'chave',32),
    'fornecedor'=>(string)$catalogSupplier,'nome'=>'Detergente de teste','marca'=>'Limpeza & Cia','unidade'=>'Litros',
];
checkHttp(request('POST',$catalogCreateUrl,$cookieEmployee,array_replace($catalogFields,['_csrf_token'=>'inválido']))['status'] === 419,
    'Catálogo: cadastro exige CSRF');
checkHttp(request('GET',$catalogCreateUrl,$cookieGuest)['status'] === 302,'Catálogo: cadastro exige autenticação');
$catalogCreated = request('POST',$catalogCreateUrl,$cookieEmployee,$catalogFields);
$catalogReplay = request('POST',$catalogCreateUrl,$cookieEmployee,$catalogFields);
$catalogProduct = (int)$catalogDb->query('SELECT id FROM estoque_catalogo WHERE fornecedor_id='.$catalogSupplier)->fetchColumn();
$catalogSupplierUrl = $baseUrl.'/estoque/fornecedor/'.$catalogSupplier;
checkHttp($catalogProduct > 0 && $catalogCreated['status'] === 302
    && ($catalogReplay['headers']['location'] ?? null) === $catalogSupplierUrl.'#produto-'.$catalogProduct,
    'Catálogo: cadastro associa produto ao fornecedor e reenvio navega ao mesmo registro');
$catalogIndex = request('GET',$baseUrl.'/estoque',$cookieEmployee);
checkHttp(str_contains($catalogIndex['body'],$catalogSupplierUrl) && !str_contains($catalogIndex['body'],'estoque/fornecedor/'.$emptySupplier)
    && str_contains($catalogIndex['body'],'estoque/pedidos'),'Catálogo: estoque lista fornecedores com produtos e mantém acesso ao estoque por pedido');
$catalogSupplierPage = request('GET',$catalogSupplierUrl,$cookieEmployee);
checkHttp($catalogSupplierPage['status'] === 200 && str_contains($catalogSupplierPage['body'],'Detergente de teste')
    && !str_contains($catalogSupplierPage['body'],'Marca A'),'Catálogo: fornecedor exibe apenas seus próprios produtos');

$catalogOrderUrl = $baseUrl.'/contrato/criar';
$catalogOrderForm = request('GET',$catalogOrderUrl,$cookieEmployee);
$catalogOrderData = [
    '_csrf_token'=>csrf($catalogOrderForm['body']), '_request_token'=>hiddenValue($catalogOrderForm['body'],'_request_token',32),
    'titulo'=>'Pedido HTTP com saldo compartilhado', 'valor'=>'100,00','fornecedor'=>(string)$catalogSupplier,
    'folhas'=>[['produtos'=>[['catalogo'=>(string)$catalogProduct,'quantidade'=>'5','preco'=>'3,00']]],
        ['produtos'=>[['catalogo'=>(string)$catalogProduct,'quantidade'=>'4','preco'=>'5,00']]]],
];
$invalidCatalogData = $catalogOrderData;
$invalidCatalogData['folhas'][0]['produtos'][0]['catalogo'] = (string)$paperCatalog;
$invalidCatalogOrder = request('POST',$catalogOrderUrl,$cookieEmployee,$invalidCatalogData);
$catalogCount = static fn(): int => (int)$catalogDb->query('SELECT COUNT(*) FROM pedidos WHERE titulo=\'Pedido HTTP com saldo compartilhado\'')->fetchColumn();
checkHttp($invalidCatalogOrder['status'] === 302 && $catalogCount() === 0,'Catálogo: pedido recusa item de outro fornecedor sem gravar nenhuma nota');
$catalogOrderForm = request('GET',$catalogOrderUrl,$cookieEmployee);
$catalogOrderData['_request_token'] = hiddenValue($catalogOrderForm['body'],'_request_token',32);
$catalogOrderData['_csrf_token'] = csrf($catalogOrderForm['body']);
$catalogOrder = request('POST',$catalogOrderUrl,$cookieEmployee,$catalogOrderData);
preg_match('~/contrato/detalhes/(\d+)$~',$catalogOrder['headers']['location'] ?? '',$catalogMatch);
checkHttp(isset($catalogMatch[1]),'Catálogo: pedido salva duas notas selecionando somente produto, quantidade e preço');
$catalogOrderId = (int)$catalogMatch[1];
$catalogDetails = request('GET',$catalogOrder['headers']['location'],$cookieEmployee);
$catalogReceiptCount = static fn(): int => (int)$catalogDb->query('SELECT COUNT(*) FROM estoque_catalogo_movimentos WHERE catalogo_id='.$catalogProduct)->fetchColumn();
$catalogBalance = static fn(): int => (int)$catalogDb->query('SELECT saldo FROM estoque_catalogo WHERE id='.$catalogProduct)->fetchColumn();
$catalogNotes = $catalogDb->query('SELECT id FROM pedido_paginas WHERE id_pedido='.$catalogOrderId.' ORDER BY numero_pagina')->fetchAll(PDO::FETCH_COLUMN);
checkHttp($catalogReceiptCount() === 0 && $catalogBalance() === 0
    && contractDraftFields($catalogDetails['body'],'add-product-'.$catalogNotes[0])['catalogo'] === '',
    'Catálogo: pedido preserva estoque físico até o recebimento e usa catálogo nas inclusões posteriores');
$catalogReceiveUrl = $baseUrl.'/contrato/recebimento/'.$catalogOrderId;
foreach ($catalogNotes as $index=>$note) {
    $catalogReceivePage = request('GET',$catalogReceiveUrl.'?folha='.$note,$cookieEmployee);
    $catalogReview = request('POST',$catalogReceiveUrl,$cookieEmployee,noteReceiptFields($catalogReceivePage['body'],'note-receipt-form'));
    checkHttp($catalogReview['status'] === 200 && str_contains($catalogReview['body'],$index === 0 ? '5 Litros' : '9 Litros')
        && $catalogReceiptCount() === $index,'Catálogo: conferência calcula o saldo compartilhado antes de gravar');
    $catalogConfirm = noteReceiptFields($catalogReview['body'],'confirm-note-receipt') + ['etapa'=>'confirmar'];
    $catalogReceived = request('POST',$catalogReceiveUrl,$cookieEmployee,$catalogConfirm);
    $catalogReceivedAgain = request('POST',$catalogReceiveUrl,$cookieEmployee,$catalogConfirm);
    checkHttp($catalogReceived['status'] === 302 && $catalogReceivedAgain['status'] === 302
        && $catalogReceiptCount() === $index+1,'Catálogo: confirmar e repetir o envio da nota registra uma única entrada');
}
$catalogProductUrl = $baseUrl.'/estoque/produto/'.$catalogProduct;
$catalogProductPage = request('GET',$catalogProductUrl,$cookieEmployee);
checkHttp($catalogBalance() === 9 && str_contains($catalogProductPage['body'],'9 Litros')
    && str_contains($catalogProductPage['body'],'#folha-'.$catalogNotes[0]) && str_contains($catalogProductPage['body'],'#folha-'.$catalogNotes[1]),
    'Catálogo: as duas notas somam no mesmo saldo e ficam identificadas no histórico');
$catalogConsume = array_replace(contractDraftFields($catalogProductPage['body'],'registrar-saida'),[
    'etapa'=>'revisar','quantidade'=>'2','motivo'=>'Consumo fictício na secretaria',
]);
$catalogConsumeReview = request('POST',$catalogProductUrl,$cookieEmployee,$catalogConsume);
checkHttp($catalogConsumeReview['status'] === 200 && str_contains($catalogConsumeReview['body'],'para <strong>7</strong>')
    && $catalogBalance() === 9,'Catálogo: consumo exige conferência e apresenta o novo saldo');
$catalogConsumeConfirm = [
    '_csrf_token'=>csrf($catalogConsumeReview['body']), 'etapa'=>'confirmar',
    'chave'=>hiddenValue($catalogConsumeReview['body'],'chave',32),
];
$catalogConsumed = request('POST',$catalogProductUrl,$cookieEmployee,$catalogConsumeConfirm);
checkHttp($catalogConsumed['status'] === 302 && $catalogBalance() === 7,'Catálogo: consumo desconta do saldo consolidado');
unset($catalogCount,$catalogReceiptCount,$catalogBalance,$catalogDb);
