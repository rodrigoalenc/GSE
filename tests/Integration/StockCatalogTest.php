<?php

declare(strict_types=1);

namespace Tests\Integration;

use Contrato;
use DomainException;
use EstoqueCatalogo;
use PDO;
use ReflectionMethod;
use src\Core\DatabaseInitializer;
use Tests\Support\DatabaseTestCase;

final class StockCatalogTest extends DatabaseTestCase
{
    public function testMigrationLeavesExistingNotesAndMovementsUnlinked(): void
    {
        $pdo = new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA foreign_keys=ON');
        $schema = file_get_contents(ROOT_PATH.'/database/schema.sql');
        $migration = new ReflectionMethod(DatabaseInitializer::class,'runMigration');
        for ($version = 1; $version <= 25; $version++) { $migration->invoke(null,$pdo,$version,$schema); }
        $actor = \test_insert_user($pdo,['nome'=>'Usuário da migração','email'=>'stock-migration@example.test','senha'=>'unused','tipo'=>'administrador']);
        $pdo->exec("INSERT INTO pedidos(id,titulo,valor_total,valor_centavos) VALUES(7,'Pedido anterior',100,10000);
            INSERT INTO pedido_paginas(id,id_pedido,numero_pagina,valor_pagina,valor_centavos) VALUES(12,7,1,16,1600);
            INSERT INTO pedido_produtos(id,id_pedido,numero_pagina,nome_produto,unidade,quantidade,valor_unitario,valor_total,
                quantidade_contratada,preco_centavos,total_centavos,estoque_inicializado)
                VALUES(21,7,1,'Papel','UN',8,2,16,8,200,1600,1)");
        $pdo->prepare("INSERT INTO estoque_movimentos(produto_id,tipo,quantidade,motivo,usuario_id,criado_em,idempotencia)
            VALUES(21,'abertura',6,'Quantidade inicial',?,'2026-11-01',?)")->execute([$actor,str_repeat('a',32)]);
        $before = $pdo->query('SELECT * FROM estoque_movimentos')->fetchAll();

        DatabaseInitializer::initialize($pdo);
        DatabaseInitializer::initialize($pdo);
        DatabaseInitializer::assertCurrent($pdo);
        \Model::setConexao($pdo);
        $model = new Contrato();

        self::assertNull($model->items(7)[0]['catalogo_id']);
        self::assertSame(0, (int)$model->find(7)['usa_catalogo']);
        self::assertSame(6, (int)$model->items(7)[0]['saldo']);
        self::assertSame($before,$pdo->query('SELECT * FROM estoque_movimentos')->fetchAll());
        self::assertCount(1, $model->stockHistory(21));
        self::assertSame([], (new EstoqueCatalogo())->supplierPage('',1)['items']);
        self::assertSame([], $pdo->query('PRAGMA foreign_key_check')->fetchAll());
    }

    public function testPriceMigrationPreservesCatalogProductsWithUnknownPrices(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $schema = file_get_contents(ROOT_PATH.'/database/schema.sql');
        $migration = new ReflectionMethod(DatabaseInitializer::class, 'runMigration');
        for ($version = 1; $version <= 27; $version++) { $migration->invoke(null, $pdo, $version, $schema); }
        $pdo->exec("INSERT INTO lista_fornecedores(id,nome) VALUES(7,'Fornecedor anterior');
            INSERT INTO estoque_catalogo(id,fornecedor_id,nome,unidade,nome_normalizado,marca_normalizada,saldo)
            VALUES(21,7,'Papel','UN','papel','',6)");

        DatabaseInitializer::initialize($pdo);
        DatabaseInitializer::assertCurrent($pdo);

        self::assertSame(['id'=>21,'fornecedor_id'=>7,'nome'=>'Papel','saldo'=>6,'preco_centavos'=>null],
            $pdo->query('SELECT id,fornecedor_id,nome,saldo,preco_centavos FROM estoque_catalogo')->fetch(PDO::FETCH_ASSOC));
    }

    public function testProductMustBelongToOrderSupplierAndIsSavedFromTheCatalog(): void
    {
        [$stock, $orders, $actor, $supplier, $other, $product] = $this->fixture();
        $this->expectRejection(fn() => $orders->createDetailed('Pedido inválido', '100', (string)$other, [$this->note($product)], $actor, null, true));
        self::assertSame(0, $orders->list()['total']);
        self::assertSame([$supplier], array_column($stock->supplierPage('',1)['items'], 'id'));

        $order = $orders->createDetailed('Pedido novo', '100', (string)$supplier, [$this->note($product)], $actor, null, true);
        $item = $orders->items($order)[0];
        self::assertSame($product, (int)$item['catalogo_id']);
        self::assertSame(['Papel A4', 'Marca do catálogo', 'UN', 750], [
            $item['nome_produto'], $item['marca'], $item['unidade'], (int)$item['total_centavos'],
        ]);
        self::assertSame(0, (int)$stock->find($product)['saldo']);
        $this->expectRejection(fn() => $orders->update($order, 'Troca inválida', '100', (string)$other, 1, $actor));
        $duplicate = $orders->addSheet($order, '', 1, $actor, (int)$orders->sheets($order)[0]['id'], str_repeat('b', 32));
        self::assertGreaterThan(0, $duplicate);
        self::assertSame([$product, $product], array_column($orders->items($order), 'catalogo_id'));
    }

    public function testAnExistingOrderUsesTheAvailableCatalogForNewLines(): void
    {
        [, $orders, $actor, $supplier, , $product] = $this->fixture();
        $order = $orders->create('Pedido anterior do fornecedor','100',(string)$supplier,$actor);
        $sheet = (int)$orders->sheets($order)[0]['id'];
        $this->expectRejection(fn() => $orders->addItem($order,$sheet,[
            'nome'=>'Item livre','marca'=>'','unidade'=>'UN','quantidade'=>'1','preco'=>'2',
        ],1,$actor));
        $orders->addItem($order,$sheet,$this->note($product)['produtos'][0],1,$actor);
        self::assertSame($product,(int)$orders->items($order)[0]['catalogo_id']);
    }

    public function testReceiptsShareProductBalanceAndKeepNoteOrigin(): void
    {
        [$stock, $orders, $actor, $supplier, , $product] = $this->fixture();
        $first = $orders->createDetailed('Primeiro pedido', '100', (string)$supplier, [$this->note($product)], $actor, null, true);
        $second = $orders->createDetailed('Segundo pedido', '100', (string)$supplier, [$this->note($product)], $actor, null, true);
        $firstNote = (int)$orders->sheets($first)[0]['id'];
        $secondNote = (int)$orders->sheets($second)[0]['id'];
        $firstLine = ['id'=>(int)$orders->items($first)[0]['id'], 'revision'=>1, 'quantity'=>3, 'catalog_revision'=>1];
        $secondLine = ['id'=>(int)$orders->items($second)[0]['id'], 'revision'=>1, 'quantity'=>6, 'catalog_revision'=>1];

        $orders->receiveSheet($first, $firstNote, [$firstLine], str_repeat('a', 32), $actor);
        $orders->receiveSheet($first, $firstNote, [$firstLine], str_repeat('a', 32), $actor);
        $this->expectRejection(fn() => $orders->receiveSheet($second, $secondNote, [$secondLine], str_repeat('b', 32), $actor));
        $secondLine['catalog_revision'] = 2;
        $orders->receiveSheet($second, $secondNote, [$secondLine], str_repeat('b', 32), $actor);
        self::assertSame(9, (int)$stock->find($product)['saldo']);

        $stock->move($product, 'saida', 2, 'Consumo da secretaria', 3, $actor, str_repeat('c', 32));
        $this->expectRejection(fn() => $stock->move($product, 'saida', 8, 'Consumo da secretaria', 4, $actor, str_repeat('d', 32)));
        self::assertSame(7, (int)$orders->items($first)[0]['saldo']);
        self::assertSame(7, (int)$orders->items($second)[0]['saldo']);
        self::assertSame([null, $secondNote, $firstNote], array_column($stock->historyPage($product,1)['items'], 'nota_id'));

        $this->expectRejection(fn() => $stock->move($product, 'entrada', 4, 'Entrada sem nota', 4, $actor, str_repeat('e', 32)));
        $orders->delete($first,$firstNote,null,(int)$orders->find($first)['revisao'],$actor);
        self::assertNotNull($orders->sheet($first,$firstNote)['excluido_em']);
        self::assertSame(7,(int)$stock->find($product)['saldo']);
        self::assertSame([null,$secondNote,$firstNote],array_column($stock->historyPage($product,1)['items'],'nota_id'));
    }

    public function testReceiptOfRepeatedProductValidatesTheCombinedQuantityAtomically(): void
    {
        [$stock, $orders, $actor, $supplier, , $product] = $this->fixture();
        $note = $this->note($product);
        $note['produtos'][] = $note['produtos'][0];
        $order = $orders->createDetailed('Pedido com duas linhas', '100', (string)$supplier, [$note], $actor, null, true);
        $sheet = (int)$orders->sheets($order)[0]['id'];
        $lines = array_map(static fn(array $item): array => [
            'id'=>(int)$item['id'],'revision'=>1,'quantity'=>3,'catalog_revision'=>2,
        ], $orders->items($order));
        $stock->configure($product,null,5,1,$actor);
        $this->expectRejection(fn() => $orders->receiveSheet($order,$sheet,$lines,str_repeat('a',32),$actor));
        self::assertSame(0,(int)$stock->find($product)['saldo']);
        self::assertSame([],$stock->historyPage($product,1)['items']);

        $stock->configure($product,null,6,2,$actor);
        foreach ($lines as &$line) { $line['catalog_revision'] = 3; }
        unset($line);
        $orders->receiveSheet($order,$sheet,$lines,str_repeat('a',32),$actor);
        self::assertSame(6,(int)$stock->find($product)['saldo']);
        self::assertSame([$sheet,$sheet],array_column($stock->historyPage($product,1)['items'],'nota_id'));
    }

    private function expectRejection(callable $operation): void
    {
        try {
            $operation();
            self::fail('A operação inválida foi aceita.');
        } catch (DomainException) {
            self::assertTrue(true);
        }
    }

    private function fixture(): array
    {
        $actor = $this->insertUsuario();
        $this->pdo->exec("INSERT INTO lista_fornecedores (nome) VALUES ('Papelaria A'), ('Papelaria B')");
        $stock = new EstoqueCatalogo();
        $product = $stock->createBatch(1, [
            ['nome'=>'Papel A4','marca'=>'Marca do catálogo','unidade'=>'UN','preco'=>'3,50'],
        ], $actor, str_repeat('e', 32));
        return [$stock, new Contrato(), $actor, 1, 2, $product];
    }

    private function note(int $product): array
    {
        return ['produtos'=>[[
            'catalogo'=>(string)$product, 'nome'=>'Descrição enviada indevidamente',
            'marca'=>'Outra marca', 'unidade'=>'K', 'quantidade'=>'3', 'preco'=>'2,50',
        ]]];
    }
}
