<?php
declare(strict_types=1);
namespace Tests\Integration;
use Tests\Support\DatabaseTestCase;
require_once ROOT_PATH . '/src/Services/MovimentacaoAlunos.php';

final class ProgressaoAnualTest extends DatabaseTestCase
{
    private \MovimentacaoAlunos $service;
    private int $admin;
    private array $classes;
    private array $destinations;
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new \MovimentacaoAlunos();
        $this->admin = $this->insertUsuario();
        $this->classes = [$this->insertTurma('PRIMEIRO EXISTENTE', 2026), $this->insertTurma('SEGUNDO EXISTENTE', 2026), $this->insertTurma('TERCEIRO EXISTENTE', 2026)];
        $this->destinations = [1 => $this->insertTurma('SEGUNDO EXISTENTE', 2027), 2 => $this->insertTurma('TERCEIRO EXISTENTE', 2027)];
        $this->assertTrue($this->service->definirSeries([
            $this->classes[0] => '10', $this->classes[1] => '11', $this->classes[2] => '12',
            $this->destinations[1] => '11', $this->destinations[2] => '12',
        ], $this->admin));
    }
    private function close(array $selected): void
    {
        $closure = $this->service->conferenciaTurma(2027, $this->classes[2]);
        if ($selected === []) {
            $this->assertTrue($this->service->manterTurma(2027, $this->classes[2], $closure['fingerprint'], $this->admin));
            return;
        }
        $passive = new \Passivo();
        $plan = $passive->previewArquivamentoLote($selected, 'CONCLUINTES', 'nova');
        $this->assertIsArray($plan);
        $this->assertIsArray($passive->arquivarAlunosLote($selected, $plan['caixa'], 'nova', $plan['fingerprint'], $this->admin, $closure));
    }

    public function testCriaDestinoNoNovoAnoSomenteAoConfirmarProgressao(): void
    {
        $source = $this->insertTurma('1º Ano A - Ensino Fundamental - Matutino', 2026);
        $oldTarget = $this->insertTurma('2º Ano A - Ensino Fundamental - Matutino', 2026);
        $existing = $this->insertTurma('2º Ano B - Ensino Fundamental - Matutino', 2027);
        $student = $this->insertAlunoComDva('Aluno de 2026', '2099-01-01', $source);
        $alreadyEnrolled = $this->insertAlunoComDva('Aluno de 2027', '2099-01-01', $existing);
        $before = $this->pdo->query('SELECT * FROM turmas ORDER BY id')->fetchAll();

        foreach ([false, true] as $bulk) {
            $plan = $this->service->previewAnual([], 2027, [], $bulk);
            $this->assertIsArray($plan);
            $this->assertSame([$student], $plan['ids']);
            $this->assertSame('2º Ano A - Ensino Fundamental - Matutino', $plan['resumo'][0]['destino']['nome_turma']);
            $this->assertSame(2027, $plan['resumo'][0]['destino']['ano_letivo']);
            $this->assertSame($before, $this->pdo->query('SELECT * FROM turmas ORDER BY id')->fetchAll());
        }

        $batch = $this->service->confirmarAutomatico($plan, $this->admin, str_repeat('9', 32));
        $this->assertIsInt($batch);
        $this->assertSame($batch, $this->service->confirmarAutomatico($plan, $this->admin, str_repeat('9', 32)));
        $history = $this->service->historico($student)[0];
        $this->assertSame(2026, (int) $history['origem_ano']);
        $this->assertSame(2027, (int) $history['destino_ano']);
        $this->assertNotSame($oldTarget, (int) $history['destino_id']);
        $this->assertSame($existing, (int) (new \Aluno())->buscarPorId($alreadyEnrolled)['id_turma']);
        $this->assertCount(count($before) + 1, $this->service->turmas());
    }

    public function testProgressaoAnualExigeDestinoNoAnoEscolhidoMesmoComDestinoSalvo(): void
    {
        $source = $this->classes[0];
        $oldTarget = $this->classes[1];
        $newTarget = $this->destinations[1];
        $this->pdo->prepare('UPDATE turmas SET ativo = 0 WHERE id = ?')->execute([$newTarget]);
        $this->pdo->prepare('INSERT INTO turmas_progressao_destinos (origem_id, destino_id) VALUES (?, ?)')->execute([$source, $oldTarget]);
        $student = $this->insertAlunoComDva('Aluno da turma de 2026', '2099-01-01', $source);

        foreach ([false, true] as $bulk) {
            $plan = $this->service->previewAnual([], 2027, [], $bulk);
            $this->assertIsArray($plan);
            $this->assertSame(0, $plan['alunos'][0]['destino']['id']);
            $this->assertNotSame('SEGUNDO EXISTENTE', $plan['alunos'][0]['destino']['nome_turma']);
            $this->assertFalse($this->service->previewAnual([$source => $oldTarget], 2027, [], $bulk));
        }
        $this->pdo->prepare('UPDATE turmas SET ativo = 1 WHERE id = ?')->execute([$newTarget]);

        $plans = [];
        foreach ([false, true] as $bulk) {
            $plan = $this->service->previewAnual([], 2027, [], $bulk);
            $this->assertIsArray($plan);
            $this->assertSame($newTarget, (int) $plan['alunos'][0]['destino']['id']);
            $this->assertSame(2027, (int) $plan['alunos'][0]['destino']['ano_letivo']);
            $plans[] = $plan;
        }
        $this->pdo->prepare('UPDATE turmas SET ano_letivo = 2028 WHERE id = ?')->execute([$newTarget]);
        foreach ($plans as $index => $plan) {
            $this->assertFalse($this->service->confirmarAutomatico($plan, $this->admin, str_repeat((string) ($index + 1), 32)));
        }
        $this->assertSame($source, (int) (new \Aluno())->buscarPorId($student)['id_turma']);
    }

    public function testCriaPrimeiroAnoDoMedioAoProgredirNonoAno(): void
    {
        $source = $this->insertTurma('9º Ano B - Ensino Fundamental - Vespertino', 2026);
        $student = $this->insertAlunoComDva('Aluno do nono ano', '2099-01-01', $source);
        $plan = $this->service->previewAnual([], 2027);
        $this->assertIsArray($plan);
        $this->assertSame('1º Ano B - Ensino Médio - Vespertino', $plan['alunos'][0]['destino']['nome_turma']);
        $this->assertIsInt($this->service->confirmarAutomatico($plan, $this->admin, str_repeat('7', 32)));
        $this->assertSame(10, (int) $this->service->historico($student)[0]['destino_serie']);
    }

    public function testExigeEnvioDoTerceiroEProgrideTodosUmaVezSemCascata(): void
    {
        $first = $this->insertAlunoComDva('Primeiro', '2099-01-01', $this->classes[0]);
        $second = $this->insertAlunoComDva('Segundo', '2099-01-01', $this->classes[1]);
        $graduate = $this->insertAlunoComDva('Concluinte', '2099-01-01', $this->classes[2]);
        $repeater = $this->insertAlunoComDva('Reprovado terceiro', '2099-01-01', $this->classes[2]);
        $this->assertFalse($this->service->previewAnual([], 2027));
        $this->assertSame('review_required', $this->service->lastErrorCode());
        $this->close([$graduate]);
        $classesBefore = $this->pdo->query('SELECT * FROM turmas ORDER BY id')->fetchAll();
        $dvas = $this->pdo->query('SELECT * FROM dvas ORDER BY id')->fetchAll();
        $plan = $this->service->previewAnual([], 2027);
        $this->assertIsArray($plan);
        $this->assertCount(2, $plan['ids']);
        $batch = $this->service->confirmarAutomatico($plan, $this->admin, str_repeat('a', 32));
        $this->assertIsInt($batch);
        $this->assertSame([$this->destinations[1],$this->destinations[2],$this->classes[2],$this->classes[2]], array_map('intval', $this->pdo->query('SELECT id_turma FROM alunos ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN)));
        $this->assertSame([1,1,0,1], array_map('intval', $this->pdo->query('SELECT ativo FROM alunos ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN)));
        $this->assertSame($classesBefore, $this->pdo->query('SELECT * FROM turmas ORDER BY id')->fetchAll());
        $this->assertSame($dvas, $this->pdo->query('SELECT * FROM dvas ORDER BY id')->fetchAll());
        $this->assertSame($batch, $this->service->confirmarAutomatico($plan, $this->admin, str_repeat('a', 32)));
        $this->assertFalse($this->service->previewAnual([], 2027));
        $this->assertSame('year_completed', $this->service->lastErrorCode());
        $regression = $this->service->previewRegressao([$first,$second], [], 2027);
        $this->assertIsArray($regression);
        $this->assertIsInt($this->service->confirmarAutomatico($regression, $this->admin, str_repeat('b',32)));
        $this->assertSame($this->classes[0], (int)(new \Aluno())->buscarPorId($first)['id_turma']);
        $this->assertSame($this->classes[1], (int)(new \Aluno())->buscarPorId($second)['id_turma']);
        $this->assertSame(1, (int)(new \Aluno())->buscarPorId($repeater)['ativo']);
        $this->assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM security_audit WHERE action='student.progressed'")->fetchColumn());
        $this->assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM security_audit WHERE action='student.regressed'")->fetchColumn());
    }
    public function testReprovaTodosDoTerceiroSemInventarArquivamentoEInvalidaNovosAlunos(): void
    {
        $this->insertAlunoComDva('Retido', '2099-01-01', $this->classes[2]);
        $this->insertAlunoComDva('Primeiro', '2099-01-01', $this->classes[0]);
        $this->close([]);
        $plan = $this->service->previewAnual([], 2027);
        $this->assertIsArray($plan);
        $this->insertAlunoComDva('Concluinte novo', '2099-01-01', $this->classes[2]);
        $this->assertFalse($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('c',32)));
        $this->assertCount(0,$this->pdo->query('SELECT * FROM alunos_movimentacoes')->fetchAll());
        $this->assertCount(0,$this->pdo->query('SELECT * FROM alunos_passivo')->fetchAll());
    }
    public function testFalhaDeAuditoriaDesfazEnvioEEncerramento(): void
    {
        $student=$this->insertAlunoComDva('Concluinte', '2099-01-01', $this->classes[2]);
        $closure=$this->service->conferenciaTurma(2027,$this->classes[2]);
        $passive=new \Passivo();
        $plan=$passive->previewArquivamentoLote([$student],'TESTE','nova');
        $this->pdo->exec("CREATE TRIGGER fail_close BEFORE INSERT ON security_audit WHEN NEW.action='student.senior_class_closed' BEGIN SELECT RAISE(ABORT,'forced'); END");
        $this->assertFalse($passive->arquivarAlunosLote([$student],'TESTE','nova',$plan['fingerprint'],$this->admin,$closure));
        $this->assertSame(1,(int)(new \Aluno())->buscarPorId($student)['ativo']);
        $this->assertCount(0,$this->pdo->query('SELECT * FROM alunos_passivo')->fetchAll());
        $this->assertCount(0,$this->pdo->query('SELECT * FROM alunos_encerramento_turmas')->fetchAll());
    }
    public function testFalhaDeAuditoriaDesfazProgressaoAnualERecibo(): void
    {
        $student=$this->insertAlunoComDva('Primeiro', '2099-01-01', $this->classes[0]);
        $plan=$this->service->previewAnual([],2027);
        $this->assertIsArray($plan);
        $this->pdo->exec("CREATE TRIGGER fail_year BEFORE INSERT ON security_audit WHEN NEW.action='student.year_progressed' BEGIN SELECT RAISE(ABORT,'forced'); END");
        $this->assertFalse($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('d',32)));
        $this->assertSame($this->classes[0],(int)(new \Aluno())->buscarPorId($student)['id_turma']);
        foreach(['alunos_movimentacoes','alunos_progressao_anos','request_receipts'] as $table) $this->assertSame(0,(int)$this->pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
    }
    public function testExigeDestinoQuandoHaDuasTurmasDaMesmaSerie(): void
    {
        $this->insertAlunoComDva('Primeiro', '2099-01-01', $this->classes[0]);
        $this->pdo->prepare('UPDATE turmas SET nome_turma=? WHERE id=?')->execute(['ORIGEM SEM CORRESPONDENCIA',$this->classes[0]]);
        $other=$this->insertTurma('OUTRO SEGUNDO', 2027);
        $this->service->definirSeries([$other=>'11'],$this->admin);
        $this->assertFalse($this->service->previewAnual([],2027));
        $this->assertSame('destination_required',$this->service->lastErrorCode());
        $this->assertIsArray($this->service->previewAnual([$this->classes[0]=>$other],2027));
    }
    public function testProgressaoGeralNaoSeLimitaA200Alunos(): void
    {
        $insert=$this->pdo->prepare('INSERT INTO alunos(nome_completo,nome_normalizado,data_nascimento,id_turma) VALUES(?,?,?,?)');
        for($index=0;$index<205;$index++) $insert->execute(['Aluno '.$index,'aluno '.$index,'2010-01-01',$this->classes[0]]);
        $plan=$this->service->previewAnual([],2027);
        $this->assertIsArray($plan);
        $this->assertCount(205,$plan['ids']);
        $this->assertIsInt($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('e',32)));
        $this->assertSame(205,(int)$this->pdo->query('SELECT COUNT(*) FROM alunos WHERE id_turma='.$this->destinations[1])->fetchColumn());
    }
    public function testRecusaEncerramentoSeSelecaoDeOutraTurmaOuTurmaMudou(): void
    {
        $graduate=$this->insertAlunoComDva('Concluinte', '2099-01-01', $this->classes[2]);
        $outsider=$this->insertAlunoComDva('Outro', '2099-01-01', $this->classes[0]);
        $closure=$this->service->conferenciaTurma(2027,$this->classes[2]);
        $passive=new \Passivo();
        $plan=$passive->previewArquivamentoLote([$outsider],'OUTRA TURMA','nova');
        $this->assertFalse($passive->arquivarAlunosLote([$outsider],'OUTRA TURMA','nova',$plan['fingerprint'],$this->admin,$closure));
        $plan=$passive->previewArquivamentoLote([$graduate],'STALE','nova');
        $this->insertAlunoComDva('Aluno chegou depois', '2099-01-01', $this->classes[2]);
        $this->assertFalse($passive->arquivarAlunosLote([$graduate],'STALE','nova',$plan['fingerprint'],$this->admin,$closure));
        $this->assertSame(1,(int)(new \Aluno())->buscarPorId($graduate)['ativo']);
        $this->assertSame(0,(int)$this->pdo->query('SELECT COUNT(*) FROM alunos_encerramento_turmas')->fetchColumn());
    }
    public function testContagemDasTurmasNaoPedeNovoDestinoParaQuemJaProgrediuNoAno(): void
    {
        $already=$this->insertAlunoComDva('Já progrediu','2099-01-01',$this->classes[0]);
        $review=$this->service->conferencia(2027);
        $this->assertTrue($this->service->confirmarConferencia(2027,$review['fingerprint'],$this->admin));
        $oldPlan=$this->service->preview([$already],$this->classes[1],'progressao',2027);
        $this->assertIsInt($this->service->confirmar($oldPlan,$this->admin,str_repeat('f',32)));
        $new=$this->insertAlunoComDva('Ainda deve progredir','2099-01-01',$this->classes[0]);
        $this->assertSame([$this->classes[0]=>1],$this->service->contagensAnuais(2027));
        $plan=$this->service->previewAnual([],2027);
        $this->assertIsArray($plan);
        $this->assertSame([$new],$plan['ids']);
    }

    public function testProgressaoAnualReconheceEtapasETurmasSemConfiguracaoManual(): void
    {
        $first=$this->insertTurma('1º Ano A - Ens. Fundamental', 2026);
        $second=$this->insertTurma('2º Ano A - Ensino Fundamental', 2027);
        $this->insertTurma('2º Ano B - Ensino Fundamental', 2027);
        $high=$this->insertTurma('1º Ano A - Ens. Médio', 2026);
        $highNext=$this->insertTurma('2º Ano A - Ensino Médio', 2027);
        $a=$this->insertAlunoComDva('Fundamental','2099-01-01',$first);
        $b=$this->insertAlunoComDva('Médio','2099-01-01',$high);
        $this->assertSame([$first=>1,$high=>1],$this->service->contagensAnuais(2027));
        $plan=$this->service->previewAnual([],2027);
        $this->assertIsArray($plan);
        $this->assertSame([$first=>$second,$high=>$highNext],$plan['mapa']);
        $this->assertIsInt($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('1',32)));
        $regression=$this->service->previewRegressao([$a,$b],[],2027);
        $this->assertIsArray($regression);
        $this->assertSame([2,11],array_column($regression['alunos'],'serie'));
        $this->assertIsInt($this->service->confirmarAutomatico($regression,$this->admin,str_repeat('2',32)));
        $this->assertSame($first,(int)(new \Aluno())->buscarPorId($a)['id_turma']);
        $this->assertSame($high,(int)(new \Aluno())->buscarPorId($b)['id_turma']);
    }
    public function testProgressaoTodasPreservaRetidosEEncerraAnoSemSegundaConferencia(): void
    {
        $moving=$this->insertAlunoComDva('Avança','2099-01-01',$this->classes[0]);
        $retained=$this->insertAlunoComDva('Permanece','2099-01-01',$this->classes[0]);
        $senior=$this->insertAlunoComDva('Reprovado terceiro','2099-01-01',$this->classes[2]);
        $this->assertFalse($this->service->previewAnual([],2027,[$retained],true));
        $this->close([]);
        $plan=$this->service->previewAnual([],2027,[$retained],true);
        $this->assertIsArray($plan);
        $this->assertTrue($plan['todas_turmas']);
        $this->assertSame([$moving],$plan['ids']);
        $this->assertSame([$retained],$plan['manter']);
        $this->assertIsInt($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('3',32)));
        $this->assertSame($this->classes[0],(int)(new \Aluno())->buscarPorId($retained)['id_turma']);
        $this->assertSame($this->classes[2],(int)(new \Aluno())->buscarPorId($senior)['id_turma']);
        $this->assertFalse($this->service->previewAnual([],2027,[],true));
        $this->assertSame('year_completed',$this->service->lastErrorCode());
        $this->assertSame([$this->classes[0]=>$this->destinations[1]],$this->service->destinosSalvos());
    }
    public function testPreviaTodasAnualRecusaAlteracaoERetornaTudoSeAuditoriaFalhar(): void
    {
        $this->pdo->prepare('UPDATE turmas SET ativo = 0 WHERE id = ?')->execute([$this->destinations[1]]);
        $classesBefore = $this->pdo->query('SELECT * FROM turmas ORDER BY id')->fetchAll();
        $student=$this->insertAlunoComDva('Primeiro','2099-01-01',$this->classes[0]);
        $plan=$this->service->previewAnual([],2027,[],true);
        $this->assertIsArray($plan);
        $new=$this->insertAlunoComDva('Novo aluno','2099-01-01',$this->classes[0]);
        $this->assertFalse($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('4',32)));
        $plan=$this->service->previewAnual([],2027,[],true);
        $this->assertIsArray($plan);
        $this->pdo->exec("CREATE TRIGGER fail_bulk_year BEFORE INSERT ON security_audit WHEN NEW.action='student.year_progressed' BEGIN SELECT RAISE(ABORT,'forced'); END");
        $this->assertFalse($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('5',32)));
        $this->assertSame($classesBefore, $this->pdo->query('SELECT * FROM turmas ORDER BY id')->fetchAll());
        foreach([$student,$new] as $id) $this->assertSame($this->classes[0],(int)(new \Aluno())->buscarPorId($id)['id_turma']);
        foreach(['alunos_movimentacoes','alunos_progressao_anos','request_receipts','turmas_progressao_destinos'] as $table) $this->assertSame(0,(int)$this->pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
    }

    public function testTodasAgrupaResumoDeTurmaComMaisDe200ERespeitaAnoDoProximoCiclo(): void
    {
        $this->pdo->prepare('UPDATE turmas SET nome_turma=? WHERE id=?')->execute(['ORIGEM SEM CORRESPONDENCIA',$this->classes[0]]);
        $other=$this->insertTurma('OUTRO SEGUNDO', 2027);
        $this->service->definirSeries([$other=>'11'],$this->admin);
        $insert=$this->pdo->prepare('INSERT INTO alunos(nome_completo,nome_normalizado,data_nascimento,id_turma) VALUES(?,?,?,?)');
        for($index=0;$index<205;$index++) $insert->execute(['Aluno '.$index,'aluno '.$index,'2010-01-01',$this->classes[0]]);
        $plan=$this->service->previewAnual([$this->classes[0]=>$other],2027,[],true);
        $this->assertIsArray($plan);
        $this->assertCount(1,$plan['resumo']);
        $this->assertSame(205,$plan['resumo'][0]['total']);
        $this->assertIsInt($this->service->confirmarAutomatico($plan,$this->admin,str_repeat('6',32)));
        $new=$this->insertAlunoComDva('Novo ciclo','2099-01-01',$other);
        $keep = array_values(array_diff($this->pdo->query('SELECT id FROM alunos')->fetchAll(\PDO::FETCH_COLUMN), [$new]));
        $automatic = $this->service->previewAnual([], 2028, $keep, true);
        $this->assertIsArray($automatic);
        $this->assertSame(0, $automatic['resumo'][0]['destino']['id']);
        $nextTarget = $this->insertTurma('TERCEIRO EXISTENTE', 2028);
        $this->assertTrue($this->service->definirSeries([$nextTarget => '12'], $this->admin));
        $plan=$this->service->previewAnual([],2028,$keep,true);
        $this->assertIsArray($plan);
        $this->assertSame([$new],$plan['ids']);
        $this->assertSame($nextTarget,$plan['destinos'][$other]);
    }
}
