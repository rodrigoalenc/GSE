<?php

declare(strict_types=1);

/** Seeds a pre-catalog order in the disposable HTTP database. Amounts are in cents. */
function seedLegacyHttpOrder(PDO $pdo, string $title, array $sheets): int
{
    $pdo->prepare('INSERT INTO pedidos(titulo,valor_total,valor_centavos,qtd_paginas) VALUES(?,100,10000,?)')
        ->execute([$title,count($sheets)]);
    $order = (int)$pdo->lastInsertId();
    $insertNote = $pdo->prepare('INSERT INTO pedido_paginas(id_pedido,numero_pagina,valor_pagina,valor_centavos,observacao) VALUES(?,?,?,?,?)');
    $insertLine = $pdo->prepare('INSERT INTO pedido_produtos(id_pedido,numero_pagina,nome_produto,marca,unidade,quantidade,valor_unitario,valor_total,quantidade_contratada,preco_centavos,total_centavos)
        VALUES(?,?,?,?,?,?,?,?,?,?,?)');
    foreach (array_values($sheets) as $index=>[$observation,$lines]) {
        $cents = array_sum(array_map(static fn(array $line): int => $line[3]*$line[4],$lines));
        $number = $index+1;
        $insertNote->execute([$order,$number,$cents/100,$cents,$observation]);
        foreach ($lines as [$name,$brand,$unit,$quantity,$price]) {
            $total = $quantity*$price;
            $insertLine->execute([$order,$number,$name,$brand,$unit,$quantity,$price/100,$total/100,$quantity,$price,$total]);
        }
    }
    return $order;
}

function seedHttpCatalogProduct(PDO $pdo, int $supplier, string $name, string $unit, string $brand = ''): int
{
    $pdo->prepare('INSERT INTO estoque_catalogo(fornecedor_id,nome,marca,unidade,nome_normalizado,marca_normalizada) VALUES(?,?,?,?,?,?)')
        ->execute([$supplier,$name,$brand,$unit,mb_strtolower($name),mb_strtolower($brand)]);
    return (int)$pdo->lastInsertId();
}
