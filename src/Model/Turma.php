<?php

declare(strict_types=1);

require_once ROOT_PATH . '/src/Core/Model.php';
require_once ROOT_PATH . '/src/Core/SqliteTransaction.php';
require_once ROOT_PATH . '/src/Core/TextNormalizer.php';

use src\Core\SqliteTransaction;
use src\Core\TextNormalizer;

final class Turma extends Model
{
    public const MIN_SCHOOL_YEAR = 2000;

    private ?string $lastErrorCode = null;

    /** @return list<array<string,mixed>> */
    public function listar(string $search = '', ?bool $active = null): array
    {
        $conditions = [];
        $params = [];
        try {
            $search = TextNormalizer::comparisonKey($search);
        } catch (RuntimeException) {
            $search = '';
        }

        if ($search !== '') {
            $conditions[] = "t.nome_normalizado LIKE :search ESCAPE '\\'";
            $params['search'] = '%' . self::escapeLike($search) . '%';
        }

        if ($active !== null) {
            $conditions[] = 't.ativo = :active';
            $params['active'] = $active ? 1 : 0;
        }

        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
        $statement = self::$pdo->prepare(
            "SELECT t.id, t.nome_turma, t.ano_letivo, t.ativo, t.criado_em, t.atualizado_em,
                    SUM(CASE WHEN a.ativo = 1 THEN 1 ELSE 0 END) AS alunos_ativos
             FROM turmas t
             LEFT JOIN alunos a ON a.id_turma = t.id
             {$where}
             GROUP BY t.id
             ORDER BY t.ativo DESC, t.ano_letivo DESC, t.nome_normalizado"
        );
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function ativas(): array
    {
        return $this->listar('', true);
    }

    /** @return array<string,mixed>|false */
    public function buscarPorId(int $id): array|false
    {
        if ($id < 1) {
            return false;
        }

        $statement = self::$pdo->prepare(
            'SELECT id, revisao, nome_turma, nome_normalizado, ano_letivo, ativo, criado_em, atualizado_em
             FROM turmas WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $id]);

        return $statement->fetch();
    }

    public function cadastrar(string $name, int $schoolYear, ?int $actorId = null): int|false
    {
        $this->lastErrorCode = null;
        try {
            return SqliteTransaction::immediate(self::$pdo, static fn (PDO $pdo): int =>
                self::cadastrarNaTransacao($pdo, $name, $schoolYear, $actorId));
        } catch (Throwable $exception) {
            if ($exception instanceof DomainException && $exception->getMessage() === 'invalid_data') {
                $this->lastErrorCode = 'invalid_data';
                return false;
            }
            $this->lastErrorCode = str_contains(strtolower($exception->getMessage()), 'unique')
                ? 'duplicate_class'
                : 'database_error';
            TechnicalLogger::error('class_create_failed', ['exception' => $exception::class]);

            return false;
        }
    }

    /** Cadastra e audita a turma dentro da transação da operação que a solicitou. */
    public static function cadastrarNaTransacao(PDO $pdo, string $name, int $schoolYear, ?int $actorId): int
    {
        try {
            $name = TextNormalizer::displayName($name);
            $normalizedName = TextNormalizer::comparisonKey($name);
        } catch (RuntimeException $exception) {
            throw new DomainException('invalid_data', 0, $exception);
        }
        if (!self::validData($name, $schoolYear)) {
            throw new DomainException('invalid_data');
        }
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO turmas (nome_turma, nome_normalizado, ano_letivo, ativo, criado_em, atualizado_em)
            VALUES (?, ?, ?, 1, ?, ?)')->execute([$name, $normalizedName, $schoolYear, $now, $now]);
        $id = (int) $pdo->lastInsertId();
        AuditLogger::recordRequired($pdo, 'class.created', AuditLogger::SUCCESS, $actorId, null,
            'Turma cadastrada.', 'class', $id);
        return $id;
    }

    public function atualizar(int $id, string $name, int $schoolYear, ?int $actorId = null, ?int $expectedRevision = null): bool
    {
        $this->lastErrorCode = null;
        try {
            $name = TextNormalizer::displayName($name);
            $normalizedName = TextNormalizer::comparisonKey($name);
        } catch (RuntimeException) {
            $this->lastErrorCode = 'invalid_data';

            return false;
        }

        if ($id < 1 || !self::validData($name, $schoolYear)) {
            $this->lastErrorCode = 'invalid_data';

            return false;
        }

        try {
            return SqliteTransaction::immediate(self::$pdo, function (PDO $pdo) use ($id, $name, $normalizedName, $schoolYear, $actorId, $expectedRevision): bool {
                $current = $this->buscarPorId($id);
                if (!$current) {
                    $this->lastErrorCode = 'not_found';

                    return false;
                }
                if ($expectedRevision !== null && (int) $current['revisao'] !== $expectedRevision) {
                    $this->lastErrorCode = 'stale_revision';

                    return false;
                }
                $statement = $pdo->prepare(
                    'UPDATE turmas SET nome_turma = :name, nome_normalizado = :normalized_name,
                        ano_letivo = :year, atualizado_em = :now WHERE id = :id AND revisao = :revision'
                );
                $statement->execute([
                    'name' => $name,
                    'normalized_name' => $normalizedName,
                    'year' => $schoolYear,
                    'now' => gmdate('Y-m-d H:i:s'),
                    'id' => $id,
                    'revision' => $expectedRevision ?? (int) $current['revisao'],
                ]);

                if ($statement->rowCount() !== 1) {
                    $this->lastErrorCode = 'stale_revision';

                    return false;
                }

                AuditLogger::recordRequired(
                    $pdo, 'class.updated', AuditLogger::SUCCESS, $actorId, null,
                    'Turma atualizada.', 'class', $id
                );

                return true;
            });
        } catch (Throwable $exception) {
            $this->lastErrorCode = str_contains(strtolower($exception->getMessage()), 'unique')
                ? 'duplicate_class'
                : 'database_error';
            TechnicalLogger::error('class_update_failed', ['exception' => $exception::class]);

            return false;
        }
    }

    public function definirAtiva(int $id, bool $active, ?int $actorId = null): bool
    {
        $this->lastErrorCode = null;

        if ($id < 1) {
            $this->lastErrorCode = 'invalid_data';

            return false;
        }

        try {
            return SqliteTransaction::immediate(self::$pdo, function (PDO $pdo) use ($id, $active, $actorId): bool {
                $class = $this->buscarPorId($id);

                if (!$class) {
                    $this->lastErrorCode = 'not_found';

                    return false;
                }

                if ((int) $class['ativo'] === ($active ? 1 : 0)) {
                    return true;
                }

                if (!$active) {
                    $students = $pdo->prepare('SELECT COUNT(*) FROM alunos WHERE id_turma = :id AND ativo = 1');
                    $students->execute(['id' => $id]);

                    if ((int) $students->fetchColumn() > 0) {
                        $this->lastErrorCode = 'active_students';

                        return false;
                    }
                }

                $statement = $pdo->prepare(
                    'UPDATE turmas SET ativo = :active, atualizado_em = :now WHERE id = :id AND ativo <> :active'
                );
                $statement->execute([
                    'active' => $active ? 1 : 0,
                    'now' => gmdate('Y-m-d H:i:s'),
                    'id' => $id,
                ]);
                AuditLogger::recordRequired(
                    $pdo, $active ? 'class.reactivated' : 'class.deactivated', AuditLogger::SUCCESS,
                    $actorId, null, $active ? 'Turma reativada.' : 'Turma inativada.', 'class', $id
                );

                return true;
            });
        } catch (Throwable $exception) {
            $this->lastErrorCode = str_contains(strtolower($exception->getMessage()), 'class_has_active_students')
                ? 'active_students'
                : 'database_error';
            TechnicalLogger::error('class_status_change_failed', ['exception' => $exception::class]);

            return false;
        }
    }

    public function lastErrorCode(): ?string
    {
        return $this->lastErrorCode;
    }

    public static function normalizeName(string $name): string
    {
        return TextNormalizer::displayName($name);
    }

    public static function maximumSchoolYear(): int
    {
        return (int) date('Y') + 5;
    }

    public static function validSchoolYear(int $year): bool
    {
        return $year >= self::MIN_SCHOOL_YEAR && $year <= self::maximumSchoolYear();
    }

    private static function validData(string $name, int $schoolYear): bool
    {
        return $name !== ''
            && mb_strlen($name, 'UTF-8') <= 100
            && preg_match('/[\x00-\x1f\x7f]/u', $name) !== 1
            && self::validSchoolYear($schoolYear);
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
