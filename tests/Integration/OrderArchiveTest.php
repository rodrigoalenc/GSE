<?php

declare(strict_types=1);

namespace Tests\Integration;

use Contrato;
use DomainException;
use PDO;
use ReflectionMethod;
use src\Core\DatabaseInitializer;
use Tests\Support\DatabaseTestCase;

final class OrderArchiveTest extends DatabaseTestCase
{
    public function testMigrationPreservesActiveAndDeletedOrders(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $schema = file_get_contents(ROOT_PATH.'/database/schema.sql');
        $migration = new ReflectionMethod(DatabaseInitializer::class, 'runMigration');
        for ($version = 1; $version <= 28; $version++) { $migration->invoke(null, $pdo, $version, $schema); }
        $pdo->exec("INSERT INTO pedidos(id,titulo,valor_total,excluido_em) VALUES
            (7,'Pedido ativo anterior',20,NULL), (9,'Pedido excluído anterior',35,'2026-11-01 12:00:00')");

        DatabaseInitializer::initialize($pdo);
        DatabaseInitializer::assertCurrent($pdo);

        self::assertSame([
            ['id'=>7,'excluido_em'=>null,'arquivado_em'=>null,'arquivado_por'=>null],
            ['id'=>9,'excluido_em'=>'2026-11-01 12:00:00','arquivado_em'=>null,'arquivado_por'=>null],
        ], $pdo->query('SELECT id,excluido_em,arquivado_em,arquivado_por FROM pedidos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    }

    public function testArchiveAndRestoreMovesOrdersBetweenListsAndPreservesTheirNotes(): void
    {
        $actor = $this->insertUsuario();
        $orders = new Contrato();
        $first = $orders->create('Pedido para arquivo', '70', '', $actor);
        $second = $orders->create('Mais um pedido para arquivo', '20', '', $actor);
        $active = $orders->create('Pedido em andamento', '10', '', $actor);
        $notes = $orders->sheets($first);

        $orders->setArchived([$first=>1, $second=>1], true, $actor);

        self::assertSame([$active], array_column($orders->list()['items'], 'id'));
        self::assertSame([$second, $first], array_column($orders->list('', 1, 'arquivados')['items'], 'id'));
        self::assertSame([$second], array_column($orders->list('Mais um', 1, 'arquivados')['items'], 'id'));
        self::assertSame([], $orders->list('', 1, 'excluidos')['items']);
        self::assertSame(1000, (int)$orders->summary()['valor_centavos']);
        self::assertSame($notes, $orders->sheets($first));
        self::assertSame($actor, (int)$orders->find($first)['arquivado_por']);
        self::assertSame(3, $orders->stockOrders('', 1)['total']);

        $orders->setArchived([$first=>2], false, $actor);

        self::assertSame([$active, $first], array_column($orders->list()['items'], 'id'));
        self::assertNull($orders->find($first)['arquivado_em']);
        self::assertSame(['contrato.archived','contrato.archived','contrato.restored'], $this->pdo->query(
            "SELECT action FROM security_audit WHERE action IN ('contrato.archived','contrato.restored') ORDER BY id"
        )->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testStaleSecondOrderRollsBackTheWholeBatch(): void
    {
        $actor = $this->insertUsuario();
        $orders = new Contrato();
        $first = $orders->create('Primeiro pedido', '10', '', $actor);
        $second = $orders->create('Segundo pedido', '20', '', $actor);
        $orders->update($second, 'Segundo pedido alterado', '20', '', 1, $actor);

        try {
            $orders->setArchived([$first=>1, $second=>1], true, $actor);
            self::fail('O lote com um pedido desatualizado deveria ser recusado.');
        } catch (DomainException) {
            self::assertCount(2, $orders->list()['items']);
            self::assertSame([], $orders->list('', 1, 'arquivados')['items']);
            self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM security_audit WHERE action='contrato.archived'")->fetchColumn());
        }
    }
}
