<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use src\Core\DatabaseInitializer;

final class StudentNameMigrationTest extends TestCase
{
    public function testMigrationFormatsExistingNamesAndPreservesStudentRecords(): void
    {
        $pdo = $this->versionTwentyNine();
        $before = $this->recordsAsideFromNames($pdo);

        DatabaseInitializer::initialize($pdo);

        $studentNames = [
            [81, 'João-Álvaro da Silva', 'joão-álvaro da silva', 2],
            [82, 'João-Álvaro da Silva', 'joão-álvaro da silva', 2],
            [83, 'Lúcia dos Santos', 'lúcia dos santos', 1],
        ];
        $archiveNames = [
            [61, 'João-Álvaro da Silva', 'joao-alvaro da silva', 2],
            [62, 'Lúcia dos Santos', 'lucia dos santos', 1],
        ];
        $this->assertSame($studentNames, $this->names($pdo, 'alunos'));
        $this->assertSame($archiveNames, $this->names($pdo, 'alunos_passivo'));
        $this->assertSame($before, $this->recordsAsideFromNames($pdo));
        $this->assertSame(30, (int) $pdo->query('PRAGMA user_version')->fetchColumn());
        $this->assertSame([], $pdo->query('PRAGMA foreign_key_check')->fetchAll());

        DatabaseInitializer::initialize($pdo);

        $this->assertSame($studentNames, $this->names($pdo, 'alunos'));
        $this->assertSame($archiveNames, $this->names($pdo, 'alunos_passivo'));
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations WHERE version = 30')->fetchColumn());
    }

    public function testFailureInArchiveRollsBackChangesInBothTables(): void
    {
        $pdo = $this->versionTwentyNine();
        $studentNames = $this->names($pdo, 'alunos');
        $archiveNames = $this->names($pdo, 'alunos_passivo');
        $pdo->exec("CREATE TRIGGER force_student_name_rollback BEFORE UPDATE OF nome_completo ON alunos_passivo
            BEGIN SELECT RAISE(ABORT, 'forced student name migration failure'); END");

        try {
            DatabaseInitializer::initialize($pdo);
            $this->fail('Expected the archive update to fail.');
        } catch (PDOException $exception) {
            $this->assertStringContainsString('forced student name migration failure', $exception->getMessage());
        }

        $this->assertSame($studentNames, $this->names($pdo, 'alunos'));
        $this->assertSame($archiveNames, $this->names($pdo, 'alunos_passivo'));
        $this->assertSame(29, (int) $pdo->query('PRAGMA user_version')->fetchColumn());
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations WHERE version = 30')->fetchColumn());
    }

    private function versionTwentyNine(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $migration = new ReflectionMethod(DatabaseInitializer::class, 'runMigration');
        $schema = (string) file_get_contents(ROOT_PATH . '/database/schema.sql');
        foreach (range(1, 29) as $version) {
            $migration->invoke(null, $pdo, $version, $schema);
        }

        $pdo->exec("INSERT INTO turmas (id,nome_turma,nome_normalizado,ano_letivo) VALUES (71,'TURMA TESTE','turma teste',2026);
            INSERT INTO alunos (id,nome_completo,nome_normalizado,data_nascimento,id_turma,ativo) VALUES
                (81,'JOÃO-ÁLVARO DA SILVA','JOÃO-ÁLVARO DA SILVA','2010-01-01',71,1),
                (82,'joão-álvaro da silva','joão-álvaro da silva','2010-01-01',71,0),
                (83,'Lúcia dos Santos','lúcia dos santos','2010-01-02',71,1);
            INSERT INTO dvas (id,id_aluno,data_vencimento) VALUES (91,82,'2027-01-01');
            INSERT INTO alunos_passivo (id,nome_completo,nome_normalizado,aluno_origem_id,ativo,localizacao_pendente)
                VALUES (61,'jOÃo-ÁLvArO dA sIlVa','joão-álvaro da silva',82,0,1),
                       (62,'Lúcia dos Santos','lucia dos santos',NULL,1,1)");

        return $pdo;
    }

    private function names(PDO $pdo, string $table): array
    {
        return $pdo->query("SELECT id,nome_completo,nome_normalizado,revisao FROM {$table} ORDER BY id")->fetchAll(PDO::FETCH_NUM);
    }

    private function recordsAsideFromNames(PDO $pdo): array
    {
        $records = [];
        foreach (['alunos', 'alunos_passivo', 'turmas', 'dvas'] as $table) {
            $records[$table] = $pdo->query("SELECT * FROM {$table} ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        }
        foreach (['alunos', 'alunos_passivo'] as $table) {
            foreach ($records[$table] as &$row) {
                unset($row['nome_completo'], $row['nome_normalizado'], $row['revisao']);
            }
            unset($row);
        }

        return $records;
    }
}
