<?php

declare(strict_types=1);

require_once ROOT_PATH . '/src/Core/Model.php';
require_once ROOT_PATH . '/src/Core/RequestReceipt.php';
require_once ROOT_PATH . '/src/Core/SqliteTransaction.php';
require_once ROOT_PATH . '/src/Core/TextNormalizer.php';

use src\Core\SqliteTransaction;
use src\Core\TextNormalizer;

final class EstoqueCatalogo extends Model
{
    public const MAX_BATCH_PRODUCTS = 100;

    /** @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function supplierPage(string $search, int $page): array
    {
        $term = '%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],mb_substr(trim($search),0,100)).'%';
        $from = " FROM lista_fornecedores f WHERE EXISTS (SELECT 1 FROM estoque_catalogo c WHERE c.fornecedor_id=f.id
            AND (f.nome LIKE ? ESCAPE '\\' OR c.nome LIKE ? ESCAPE '\\' OR c.marca LIKE ? ESCAPE '\\'))";
        return $this->page('SELECT COUNT(*)'.$from,
            'SELECT f.id,f.nome,f.ativo,(SELECT COUNT(*) FROM estoque_catalogo c WHERE c.fornecedor_id=f.id) AS produtos'
            .$from.' ORDER BY f.nome COLLATE NOCASE,f.id', [$term,$term,$term], $page);
    }

    /** @return array<string,mixed> */
    public function supplier(int $id): array
    {
        $query = self::getConexao()->prepare('SELECT id,nome,ativo FROM lista_fornecedores WHERE id=?');
        $query->execute([$id]);
        return $query->fetch() ?: throw new DomainException('Fornecedor não encontrado.');
    }

    /** @return list<array<string,mixed>> */
    public function products(int $supplierId): array
    {
        $query = self::getConexao()->prepare('SELECT * FROM estoque_catalogo WHERE fornecedor_id=? ORDER BY nome_normalizado,marca_normalizada,unidade,id');
        $query->execute([$supplierId]);
        return $query->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function orderProducts(int $supplierId): array
    {
        $query = self::getConexao()->prepare('SELECT c.id,c.nome,c.marca,c.unidade FROM estoque_catalogo c
            JOIN lista_fornecedores f ON f.id=c.fornecedor_id WHERE c.fornecedor_id=? AND f.ativo=1
            ORDER BY c.nome_normalizado,c.marca_normalizada,c.unidade,c.id');
        $query->execute([$supplierId]);
        return $query->fetchAll();
    }

    public function hasOrderProducts(int $supplierId): bool
    {
        $query = self::getConexao()->prepare('SELECT 1 FROM estoque_catalogo c
            JOIN lista_fornecedores f ON f.id=c.fornecedor_id WHERE c.fornecedor_id=? AND f.ativo=1 LIMIT 1');
        $query->execute([$supplierId]);
        return (bool)$query->fetchColumn();
    }

    /** @return array<int,list<array{id:int,nome:string,marca:string,unidade:string}>> */
    public function orderOptions(): array
    {
        $options = [];
        $products = self::getConexao()->query('SELECT c.id,c.fornecedor_id,c.nome,c.marca,c.unidade FROM estoque_catalogo c
            JOIN lista_fornecedores f ON f.id=c.fornecedor_id WHERE f.ativo=1 ORDER BY c.nome_normalizado,c.marca_normalizada,c.unidade,c.id');
        foreach ($products as $product) {
            $options[(int)$product['fornecedor_id']][] = [
                'id'=>(int)$product['id'], 'nome'=>(string)$product['nome'],
                'marca'=>(string)$product['marca'], 'unidade'=>(string)$product['unidade'],
            ];
        }
        return $options;
    }

    /** @return array<string,mixed> */
    public function find(int $id): array
    {
        $query = self::getConexao()->prepare('SELECT c.*,f.nome AS fornecedor,f.ativo AS fornecedor_ativo
            FROM estoque_catalogo c JOIN lista_fornecedores f ON f.id=c.fornecedor_id WHERE c.id=?');
        $query->execute([$id]);
        return $query->fetch() ?: throw new DomainException('Produto do estoque não encontrado.');
    }

    /** @return array<string,mixed> */
    public function forOrder(int $id, int $supplierId): array
    {
        $product = $this->find($id);
        if ((int)$product['fornecedor_id'] !== $supplierId || (int)$product['fornecedor_ativo'] !== 1) {
            throw new DomainException('Selecione um produto cadastrado para o fornecedor do pedido.');
        }
        return $product;
    }

    /** @param list<array{nome:string,marca:string,unidade:string,preco:string}> $products */
    public function createBatch(int $supplierId, array $products, int $actor, string $key): int
    {
        if ($products === [] || count($products) > self::MAX_BATCH_PRODUCTS) {
            throw new DomainException('Informe de 1 a '.self::MAX_BATCH_PRODUCTS.' produtos por cadastro.');
        }
        $rows = [];
        foreach ($products as $index => $product) {
            $name = $product['nome'];
            $brand = $product['marca'];
            $unit = $product['unidade'];
            $label = 'Produto '.($index + 1).'. ';
            if (!mb_check_encoding($name.$brand, 'UTF-8') || preg_match('/[\p{C}]/u', $name.$brand)) {
                throw new DomainException($label.'Nome ou marca inválidos.');
            }
            $name = TextNormalizer::displayName($name);
            $brand = TextNormalizer::displayName($brand);
            if (mb_strlen($name) < 2 || mb_strlen($name) > 150 || mb_strlen($brand) > 100
                || !in_array($unit, ['UN','K','Litros'], true)) {
                throw new DomainException($label.'Informe um nome de 2 a 150 caracteres, marca de até 100 caracteres e uma unidade válida.');
            }
            $price = trim($product['preco']);
            if ($price === '') {
                throw new DomainException($label.'Informe o preço unitário.');
            }
            try {
                $rows[] = [$name, $brand, $unit, Contrato::cents($price)];
            } catch (DomainException $e) {
                throw new DomainException($label.$e->getMessage(), 0, $e);
            }
        }
        return SqliteTransaction::immediate(self::getConexao(), function (PDO $pdo) use ($supplierId, $rows, $actor, $key): int {
            $id = RequestReceipt::run($pdo, $actor, 'stock.catalog_create_batch', $key, [$supplierId,$rows],
                function () use ($pdo, $supplierId, $rows, $actor): int {
                    if ((int)$this->supplier($supplierId)['ativo'] !== 1) {
                        throw new DomainException('Selecione um fornecedor ativo.');
                    }
                    $query = $pdo->prepare('INSERT INTO estoque_catalogo(fornecedor_id,nome,marca,unidade,nome_normalizado,marca_normalizada,preco_centavos)
                        VALUES(?,?,?,?,?,?,?) ON CONFLICT(fornecedor_id,nome_normalizado,marca_normalizada,unidade) DO NOTHING');
                    $firstId = null;
                    foreach ($rows as $index => [$name, $brand, $unit, $price]) {
                        $query->execute([$supplierId,$name,$brand,$unit,TextNormalizer::comparisonKey($name),TextNormalizer::comparisonKey($brand),$price]);
                        if ($query->rowCount() !== 1) {
                            throw new DomainException('Produto '.($index + 1).'. Este fornecedor já tem um produto com o mesmo nome, marca e unidade.');
                        }
                        $id = (int)$pdo->lastInsertId();
                        $firstId ??= $id;
                        $this->audit($pdo, $id, $actor, 'catalog_created', 'Produto cadastrado no estoque.');
                    }
                    return $firstId;
                });
            return (int)$id;
        });
    }

    /** @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int} */
    public function historyPage(int $id, int $page): array
    {
        return $this->page('SELECT COUNT(*) FROM estoque_catalogo_movimentos WHERE catalogo_id=?',
            'SELECT m.*,gse_name(u.nome,u.id) AS usuario,n.numero_pagina,n.id_pedido,
                EXISTS(SELECT 1 FROM estoque_catalogo_movimentos e WHERE e.movimento_original_id=m.id) AS estornado
            FROM estoque_catalogo_movimentos m
            JOIN usuarios u ON u.id=m.usuario_id LEFT JOIN pedido_paginas n ON n.id=m.nota_id
            WHERE m.catalogo_id=? ORDER BY m.id DESC', [$id], $page);
    }

    /** @param list<int|string> $params
     * @return array{items:list<array<string,mixed>>,total:int,page:int,pages:int}
     */
    private function page(string $countSql, string $rowsSql, array $params, int $page): array
    {
        $pdo = self::getConexao();
        $count = $pdo->prepare($countSql);
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $pages = max(1,(int)ceil($total/20));
        $page = max(1,min($page,$pages));
        $query = $pdo->prepare($rowsSql.' LIMIT 20 OFFSET ?');
        foreach ($params as $index=>$parameter) {
            $query->bindValue($index+1,$parameter,is_int($parameter) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $query->bindValue(count($params)+1,($page-1)*20,PDO::PARAM_INT);
        $query->execute();
        return ['items'=>$query->fetchAll(),'total'=>$total,'page'=>$page,'pages'=>$pages];
    }

    /** @return array<string,mixed> */
    public function reversibleMovement(int $id, int $original): array
    {
        $query = self::getConexao()->prepare("SELECT quantidade,nota_id,pedido_produto_id FROM estoque_catalogo_movimentos m
            WHERE id=? AND catalogo_id=? AND tipo IN ('entrada','saida')
            AND NOT EXISTS (SELECT 1 FROM estoque_catalogo_movimentos e WHERE e.movimento_original_id=m.id)");
        $query->execute([$original,$id]);
        return $query->fetch() ?: throw new DomainException('Movimento indisponível para estorno.');
    }

    public function move(int $id, string $type, int $quantity, string $reason, int $revision, int $actor, string $key, ?int $original = null): void
    {
        $reason = trim($reason);
        if (!in_array($type, ['saida','estorno'], true)
            || ($type === 'estorno' ? ($original === null || $quantity !== 0) : ($original !== null || $quantity < 1 || $quantity > 1000000000))
            || !mb_check_encoding($reason,'UTF-8') || mb_strlen($reason) < 3 || mb_strlen($reason) > 300 || preg_match('/[\p{C}]/u', $reason)) {
            throw new DomainException('Informe uma movimentação válida e um motivo de 3 a 300 caracteres.');
        }
        SqliteTransaction::immediate(self::getConexao(), function (PDO $pdo) use ($id, $type, $quantity, $reason, $revision, $actor, $key, $original): void {
            RequestReceipt::run($pdo, $actor, 'stock.catalog_move', $key, [$id,$type,$quantity,$reason,$revision,$original],
                function () use ($pdo, $id, $type, $quantity, $reason, $revision, $actor, $original): int {
                    $product = $this->find($id);
                    if ((int)$product['revisao'] !== $revision) {
                        throw new DomainException('O saldo mudou. Confira a quantidade disponível e revise novamente.');
                    }
                    $note = $line = null;
                    $change = -$quantity;
                    if ($original !== null) {
                        $movement = $this->reversibleMovement($id,$original);
                        $note = $movement['nota_id'] === null ? null : (int)$movement['nota_id'];
                        $line = $movement['pedido_produto_id'] === null ? null : (int)$movement['pedido_produto_id'];
                        $change = -(int)$movement['quantidade'];
                    }
                    $this->record($pdo, $product, $type, $change, $reason, $actor, $note, $line, $original);
                    return $id;
                });
        });
    }

    public function configure(int $id, ?int $minimum, ?int $maximum, int $revision, int $actor): void
    {
        SqliteTransaction::immediate(self::getConexao(), function (PDO $pdo) use ($id, $minimum, $maximum, $revision, $actor): void {
            $product = $this->find($id);
            if ((int)$product['revisao'] !== $revision) {
                throw new DomainException('O estoque mudou. Confira os dados atuais e tente novamente.');
            }
            if (($minimum !== null && ($minimum < 0 || $minimum > 1000000000))
                || ($maximum !== null && ($maximum < max(1, (int)$product['saldo'], $minimum ?? 0) || $maximum > 1000000000))) {
                throw new DomainException('Confira os limites. O máximo deve cobrir o mínimo e a quantidade disponível.');
            }
            $pdo->prepare('UPDATE estoque_catalogo SET estoque_minimo=?,estoque_maximo=?,revisao=revisao+1 WHERE id=?')
                ->execute([$minimum,$maximum,$id]);
            $this->audit($pdo, $id, $actor, 'catalog_limits', 'Alertas do produto atualizados.');
        });
    }

    /** Executado na mesma transação de confirmação da nota. */
    public function receiveNoteLine(PDO $pdo, int $id, int $note, int $line, int $quantity, int $actor): void
    {
        $this->record($pdo, $this->find($id), 'entrada', $quantity, 'Recebimento da nota', $actor, $note, $line);
    }

    /** @param array<string,mixed> $product */
    private function record(PDO $pdo, array $product, string $type, int $change, string $reason, int $actor, ?int $note, ?int $line, ?int $original = null): void
    {
        $id = (int)$product['id'];
        $balance = (int)$product['saldo'] + $change;
        if ($balance < 0) {
            throw new DomainException('A quantidade ultrapassa o saldo disponível.');
        }
        if ($change > 0 && $balance > (int)($product['estoque_maximo'] ?? 1000000000)) {
            throw new DomainException('A quantidade ultrapassa o máximo permitido para o produto.');
        }
        $pdo->prepare('UPDATE estoque_catalogo SET saldo=?,revisao=revisao+1 WHERE id=?')->execute([$balance,$id]);
        $pdo->prepare('INSERT INTO estoque_catalogo_movimentos(catalogo_id,nota_id,pedido_produto_id,usuario_id,movimento_original_id,tipo,quantidade,motivo,criado_em)
            VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,$note,$line,$actor,$original,$type,$change,$reason,gmdate('Y-m-d H:i:s')]);
        $this->audit($pdo, $id, $actor, 'catalog_'.$type, $reason);
    }

    private function audit(PDO $pdo, int $id, int $actor, string $action, string $description): void
    {
        AuditLogger::recordRequired($pdo, 'estoque.'.$action, AuditLogger::SUCCESS, $actor, null, $description, 'produto_catalogo', $id);
    }
}
