<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__) . '/bootstrap.php';
$record = null;
$suppliers = [
    ['id'=>1, 'nome'=>'Fornecedor fictício', 'ativo'=>1],
    ['id'=>2, 'nome'=>'Fornecedor com pendência', 'ativo'=>1],
];
$certificateGroups = [2 => [[
    'id' => 42, 'tipo_certidao' => 'Certidão fiscal', 'fornecedor' => 'Fornecedor com pendência',
    'data_vencimento' => '2025-09-03',
]]];
$canViewCertificates = true;
$catalogOptions = [
    1 => [
        ['id'=>11,'nome'=>'Papel <b>fictício</b>','marca'=>'Marca de teste','unidade'=>'UN'],
        ['id'=>12,'nome'=>'Produto recuperado','marca'=>'','unidade'=>'K'],
        ['id'=>13,'nome'=>'Outra nota recuperada','marca'=>'','unidade'=>'Litros'],
    ],
    2 => [['id'=>21,'nome'=>'Produto de outro fornecedor','marca'=>'','unidade'=>'UN']],
];
$draft = ['fornecedor'=>'1'];
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Novo pedido fictício</title><link href="/bootstrap.css" rel="stylesheet"><link href="/painel.css" rel="stylesheet"><link href="/modulo5.css" rel="stylesheet"><link href="/app.css" rel="stylesheet"><link href="/pedidos.css" rel="stylesheet"><script src="/pedidos.js" defer></script><script src="/app.js" defer></script></head><body><main><?php require ROOT_PATH . '/src/Views/contratos/form.php'; ?></main></body></html>
