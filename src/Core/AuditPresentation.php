<?php

declare(strict_types=1);

/** Textos de apresentação; os códigos e as descrições gravados permanecem intactos. */
final class AuditPresentation
{
    /** @var array<string,string> */
    private const ACTION_LABELS = [
        'admin.last_admin_change_blocked' => 'Usuario - Alteração Bloqueada',
        'audit.cleaned' => 'Sistema',
        'authorization.admin_denied' => 'Sistema - Acesso Negado',
        'authorization.data_denied' => 'Privacidade - Acesso Negado',
        'backup.created' => 'Sistema',
        'backup.downloaded' => 'Sistema',
        'certidao.archived' => 'Certidao - Arquivar',
        'certidao.archived_by_renewal' => 'Certidao - Arquivar',
        'certidao.created' => 'Certidao - Cadastrar',
        'certidao.deleted' => 'Certidao - Apagar',
        'certidao.pdf_migrated' => 'Certidao - Migrar PDF',
        'certidao.renewed' => 'Certidao - Renovar',
        'certidao.restored' => 'Certidao - Desarquivar',
        'certidao.updated' => 'Certidao - Editar',
        'class.created' => 'Cadastrar Turma',
        'class.deactivated' => 'Inativar Turma',
        'class.reactivated' => 'Reativar Turma',
        'class.series_configured' => 'Turma - Configurar Série',
        'class.status_change_blocked' => 'Alterar Situação da Turma',
        'class.updated' => 'Editar Turma',
        'contrato.additive_sheet_created' => 'Pedido - Cadastrar Aditivo',
        'contrato.archived' => 'Pedido - Arquivar',
        'contrato.created' => 'Pedido - Cadastrar',
        'contrato.deleted' => 'Pedido - Excluir',
        'contrato.item_created' => 'Pedido - Cadastrar Produto',
        'contrato.item_updated' => 'Pedido - Editar Produto',
        'contrato.legacy_contract_reconciled' => 'Pedido - Conciliar Valor',
        'contrato.legacy_item_reconciled' => 'Pedido - Conciliar Produto',
        'contrato.old_opening_recovered' => 'Estoque - Conferir Abertura',
        'contrato.old_zero_opening_confirmed' => 'Estoque - Confirmar Abertura Zerada',
        'contrato.restored' => 'Pedido - Restaurar',
        'contrato.sheet_billed' => 'Pedido - Editar Nota',
        'contrato.sheet_billing_deadline_updated' => 'Pedido - Alterar Prazo de Faturamento',
        'contrato.sheet_created' => 'Pedido - Cadastrar Nota',
        'contrato.sheet_duplicated' => 'Pedido - Cadastrar Nota',
        'contrato.sheet_updated' => 'Pedido - Editar Nota',
        'contrato.stock_configured' => 'Estoque - Configurar Alertas',
        'contrato.stock_entrada' => 'Estoque - Recebimento',
        'contrato.stock_estorno' => 'Estoque - Estornar',
        'contrato.stock_opened' => 'Estoque - Confirmar Quantidade Inicial',
        'contrato.stock_saida' => 'Estoque - Consumo',
        'contrato.sheet_received' => 'Estoque - Recebimento da Nota',
        'contrato.updated' => 'Pedido - Editar',
        'dva.created' => 'Registrou DVA',
        'dva.renewed' => 'Renovou DVA',
        'estoque.catalog_created' => 'Estoque - Cadastrar Produto',
        'estoque.catalog_entrada' => 'Estoque - Recebimento',
        'estoque.catalog_estorno' => 'Estoque - Estornar',
        'estoque.catalog_limits' => 'Estoque - Configurar Alertas',
        'estoque.catalog_saida' => 'Estoque - Consumo',
        'fornecedor.created' => 'Certidao - Cadastrar Opcao',
        'fornecedor.deactivated' => 'Certidao - Excluir Opcao',
        'fornecedor.updated' => 'Certidao - Editar Opcao',
        'login.blocked' => 'Login - Bloqueado',
        'login.invalid' => 'Login - Falha',
        'login.success' => 'Login',
        'logout' => 'Logout',
        'passive.batch_archived' => 'Passivo - Arquivar Alunos',
        'passive.conflict' => 'Passivo - Conflito',
        'passive.created' => 'Passivo - Cadastrar',
        'passive.deactivated' => 'Passivo - Excluir',
        'passive.enumerated' => 'Passivo - Numerar',
        'passive.enumeration_previewed' => 'Passivo - Conferir Numeração',
        'passive.exported' => 'Passivo - Exportar',
        'passive.import_completed' => 'Passivo - Importar CSV',
        'passive.import_failed' => 'Passivo - Falha na Importação',
        'passive.import_previewed' => 'Passivo - Conferir Importação',
        'passive.reactivated' => 'Passivo - Restaurar',
        'passive.student_archived' => 'Passivo - Arquivar Aluno',
        'passive.student_returned' => 'Passivo - Retorno à Escola',
        'passive.updated' => 'Passivo - Editar',
        'password.changed' => 'Usuario - Alterar Senha',
        'password.rehashed' => 'Usuario - Atualizar Proteção da Senha',
        'password.reset' => 'Usuario - Redefinir Senha',
        'privacy.operational_data_redacted' => 'Privacidade - Descartar Dados Operacionais',
        'relatorio.csv_generated' => 'Relatório - Exportar CSV',
        'relatorio.pdf_generated' => 'Relatório - Exportar PDF',
        'session.expired' => 'Sessão - Expirada',
        'session.invalidated' => 'Sessão - Invalidada',
        'student.created' => 'Cadastrar Aluno',
        'student.deactivated' => 'Inativar Aluno',
        'student.import_completed' => 'Alunos - Importar PDF',
        'agenda.notice_created' => 'Agenda - Criar Aviso',
        'agenda.notice_updated' => 'Agenda - Editar Aviso',
        'agenda.notice_deleted' => 'Agenda - Excluir Aviso',
        'agenda.calendar_imported' => 'Agenda - Importar Calendário',
        'student.import_previewed' => 'Alunos - Conferir Importação',
        'student.import_failed' => 'Alunos - Falha na Importação',
        'student.progressed' => 'Progredir Aluno',
        'student.profile_read' => 'Consultou cadastro de aluno',
        'student.sensitive_read' => 'Aluno - Consultar Dados Restritos',
        'student.reactivated' => 'Reativar Aluno',
        'student.regressed' => 'Regredir Aluno',
        'student.transferred' => 'Transferir Aluno',
        'student.returned_from_passive' => 'Retornar Aluno à Escola',
        'student.senior_class_closed' => 'Turma - Conferir 3º Ano',
        'student.senior_reviewed' => 'Alunos - Conferir 3º Ano',
        'student.status_failed' => 'Alterar Situação do Aluno',
        'student.updated' => 'Editou cadastro de aluno',
        'student.year_progressed' => 'Alunos - Progredir Ano Letivo',
        'tipo.created' => 'Certidao - Cadastrar Opcao',
        'tipo.deactivated' => 'Certidao - Excluir Opcao',
        'tipo.updated' => 'Certidao - Editar Opcao',
        'user.activated' => 'Usuario - Ativar',
        'user.created' => 'Usuario - Criar',
        'user.deactivated' => 'Usuario - Inativar',
        'user.dva_alerts_updated' => 'Usuario - Editar Alertas de DVA',
        'user.staff_permissions_updated' => 'Alterou permissões de funcionário',
        'user.identity_updated' => 'Editou dados da conta',
        'user.initial_admin_created' => 'Usuario - Criar',
        'user.profile_updated' => 'Usuario - Editar',
        'user.role_updated' => 'Alterou perfil de acesso',
        'user.self_deactivation_blocked' => 'Usuario - Inativação Bloqueada',
        'user.status_change_failed' => 'Usuario - Alterar Situação',
    ];

    /** @var array<string,string> */
    private const RESOURCE_LABELS = [
        'audit' => 'Logs de Auditoria',
        'backup' => 'Cópia de segurança',
        'certidao' => 'Certidão',
        'class' => 'Turma',
        'agenda_notice' => 'Aviso de agenda',
        'contrato' => 'Pedido',
        'dva' => 'DVA',
        'folha' => 'Nota do pedido',
        'fornecedor' => 'Fornecedor',
        'passive_box' => 'Caixa do Arquivo Passivo',
        'passive_import' => 'Importação do Arquivo Passivo',
        'passive_record' => 'Registro do Arquivo Passivo',
        'produto' => 'Item do pedido',
        'produto_catalogo' => 'Produto do estoque',
        'privacy' => 'Tratamento de dados operacionais',
        'relatorio' => 'Relatório de alunos e DVA',
        'student' => 'Aluno',
        'student_import' => 'Importação de alunos',
        'student_progression' => 'Progressão anual de alunos',
        'tipo' => 'Tipo de certidão',
        'user' => 'Usuário',
    ];

    /** @var array<string,string> */
    private const LEGACY_CONTRACT_DESCRIPTIONS = [
        'additive_sheet_created' => 'Nota de aditivo cadastrada no contrato.',
        'created' => 'Contrato cadastrado.',
        'deleted' => 'Registro excluído no módulo de contratos.',
        'item_created' => 'Item cadastrado no contrato.',
        'item_updated' => 'Item do contrato atualizado.',
        'legacy_contract_reconciled' => 'Valor de contrato antigo conciliado.',
        'legacy_item_reconciled' => 'Item de contrato antigo conciliado.',
        'sheet_created' => 'Folha criada no contrato.',
        'sheet_duplicated' => 'Folha do contrato duplicada.',
        'sheet_updated' => 'Folha do contrato atualizada.',
        'stock_configured' => 'Alertas do estoque configurados.',
        'stock_entrada' => 'Recebimento de produto registrado no estoque.',
        'stock_estorno' => 'Estorno de movimentação registrado no estoque.',
        'stock_opened' => 'Quantidade inicial do estoque confirmada.',
        'stock_saida' => 'Consumo de produto registrado no estoque.',
        'sheet_received' => 'Recebimento dos produtos da nota registrado no estoque.',
        'updated' => 'Contrato atualizado.',
    ];

    /** @var array<string,string> Textos atuais; as frases antigas acima continuam reconhecidas. */
    private const CONTRACT_DESCRIPTIONS = [
        'additive_sheet_created' => 'Nota de aditivo cadastrada no pedido.',
        'created' => 'Pedido cadastrado.',
        'deleted' => 'Registro excluído no módulo de pedidos.',
        'item_created' => 'Item cadastrado no pedido.',
        'item_updated' => 'Item do pedido atualizado.',
        'legacy_contract_reconciled' => 'Valor de pedido antigo conciliado.',
        'legacy_item_reconciled' => 'Item de pedido antigo conciliado.',
        'sheet_created' => 'Nota criada no pedido.',
        'sheet_duplicated' => 'Nota do pedido duplicada.',
        'sheet_updated' => 'Nota do pedido atualizada.',
        'updated' => 'Pedido atualizado.',
    ] + self::LEGACY_CONTRACT_DESCRIPTIONS;

    /** @var array<string,list<string>> */
    private const GENERIC_DESCRIPTIONS = [
        'login.success' => ['Autenticação concluída.'],
        'student.created' => ['Cadastro de aluno concluído.', 'Aluno cadastrado.'],
        'student.updated' => ['Dados cadastrais do aluno atualizados.'],
        'student.deactivated' => ['Aluno inativado.'],
        'student.reactivated' => ['Aluno reativado.'],
        'user.created' => ['Conta criada.'],
        'passive.created' => ['Registro do arquivo passivo criado.'],
        'passive.updated' => ['Registro do arquivo passivo atualizado.'],
        'passive.deactivated' => ['Registro do arquivo passivo inativado.'],
        'passive.reactivated' => ['Registro do arquivo passivo restaurado.'],
    ];

    /** @return array<string,string> */
    public static function actionLabels(): array
    {
        return self::sortedLabels(self::ACTION_LABELS);
    }

    public static function actionLabel(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? 'Evento não identificado';
    }

    /** Aceita o código do evento ou o texto exibido na coluna Ação. */
    public static function actionClass(string $action): string
    {
        $label = mb_strtolower(self::ACTION_LABELS[$action] ?? $action, 'UTF-8');
        if (str_contains($label, 'apagar') || str_contains($label, 'excluir')) {
            return 'acao-apagar';
        }
        if (str_contains($label, 'cadastrar') || str_contains($label, 'criar')) {
            return 'acao-cadastrar';
        }
        if (str_contains($label, 'editar') || str_contains($label, 'editou') || str_contains($label, 'atualizar')) {
            return 'acao-editar';
        }
        return str_contains($label, 'login') ? 'acao-login' : '';
    }

    /** @param array<string,mixed> $item
     *  @return array{action:string,details:string,user:string,date:string,action_class:string,result:string,result_code:string} */
    public static function logEntry(array $item): array
    {
        $action = self::text($item, 'action');
        $label = self::actionLabel($action);
        $result = self::text($item, 'result');
        $rawDescription = self::text($item, 'description');
        $description = self::description($action, $rawDescription, self::text($item, 'resource_name'));
        $actor = self::text($item, 'actor_name');
        $actorId = self::text($item, 'actor_user_id');
        if ($actor === '') {
            $actor = $actorId !== '' ? 'Usuário #' . $actorId : 'Sistema';
        }

        if ($action === 'contrato.deleted') {
            $label = match (self::text($item, 'resource_type')) {
                'folha' => 'Pedido - Excluir Nota',
                'produto' => 'Pedido - Excluir Produto',
                default => $label,
            };
        }

        if ($action === 'student.sensitive_read' && $result === 'success'
            && preg_match('/\AContexto=(painel|lista_alunos|lista_dva|dva_individual); quantidade=(\d+)(?:; dados=(DVA e telefones|DVA|telefones))?\.?\z/', $rawDescription, $read) === 1) {
            $label = match ($read[1]) {
                'painel' => 'Carregou dados de DVA no Painel geral',
                'lista_alunos' => 'Consultou a lista de alunos',
                'lista_dva' => 'Consultou a lista de DVAs',
                'dva_individual' => 'Abriu a DVA do aluno',
            };
            $count = (int) $read[2];
            $details = $read[1] === 'dva_individual' ? '' : ($count === 1 ? '1 entrada carregada.' : $count . ' entradas carregadas.');
            if (isset($read[3])) {
                $details = self::joinDetails($details, 'Dados incluídos: ' . $read[3] . '.');
            } elseif ($read[1] === 'lista_alunos') {
                $details = self::joinDetails($details, 'A lista incluiu dados restritos.');
            }
            $details = self::withContext($details, $item);
        } elseif ($action === 'authorization.data_denied' && str_starts_with($rawDescription, 'Operação solicitada: ')) {
            [$operation, $reason] = array_pad(explode('. Motivo: ', substr($rawDescription, strlen('Operação solicitada: ')), 2), 2, '');
            $label = $operation . ' — acesso negado';
            $details = self::withContext($reason, $item);
        } elseif (in_array($action, ['relatorio.csv_generated', 'relatorio.pdf_generated'], true) && $result === 'success' && $description !== $rawDescription) {
            $label = match (true) {
                str_ends_with($rawDescription, '; entrega=inline') => 'Gerou PDF para visualização',
                str_ends_with($rawDescription, '; entrega=attachment') => $action === 'relatorio.pdf_generated'
                    ? 'Gerou PDF para download' : 'Gerou CSV para download',
                default => $label,
            };
            $details = $description;
        } elseif (!isset(self::ACTION_LABELS[$action])) {
            $details = self::withContext(self::joinDetails('Ação: ' . $action . '.', $description), $item);
        } elseif ($result !== 'success') {
            // Um evento sem confirmação não recebe uma descrição de operação concluída.
            $details = self::withContext($rawDescription, $item);
        } elseif (!self::isGenericDescription($action, $rawDescription)) {
            $details = self::withContext($description, $item);
        } else {
            $details = self::successDetails($action, $item, $actor);
            if ($details === '') {
                $details = self::withContext($description, $item);
            }
        }

        return [
            'action' => $label,
            'details' => $details,
            'user' => $actor,
            'date' => self::dateTime(self::text($item, 'occurred_at')),
            'action_class' => self::actionClass($label),
            'result' => self::resultLabel($result),
            'result_code' => in_array($result, ['success', 'failure', 'blocked'], true) ? $result : 'unknown',
        ];
    }

    public static function resultLabel(string $result): string
    {
        return match ($result) {
            'success' => 'Concluído',
            'failure' => 'Falhou',
            'blocked' => 'Bloqueado',
            default => 'Resultado não identificado',
        };
    }

    /** @return array<string,string> */
    public static function resourceLabels(): array
    {
        return self::sortedLabels(self::RESOURCE_LABELS);
    }

    public static function resourceLabel(string $resource): string
    {
        return self::RESOURCE_LABELS[$resource] ?? 'Registro';
    }

    public static function description(string $action, string $description, string $className = ''): string
    {
        // Traduz somente formatos conhecidos, sem substituir palavras em texto livre.
        if (str_starts_with($action, 'contrato.')) {
            $operation = substr($action, strlen('contrato.'));
            if (isset(self::CONTRACT_DESCRIPTIONS[$operation])
                && in_array($description, ['Módulo 5: ' . $operation, self::LEGACY_CONTRACT_DESCRIPTIONS[$operation]], true)) {
                return self::CONTRACT_DESCRIPTIONS[$operation];
            }
        }

        if ($action === 'backup.created' && str_starts_with($description, 'Snapshot SQLite criado: ')) {
            return 'Cópia de segurança do banco de dados criada: ' . substr($description, strlen('Snapshot SQLite criado: '));
        }

        if ($action === 'backup.downloaded' && str_starts_with($description, 'Download de snapshot SQLite autorizado: ')) {
            return 'Transferência da cópia de segurança do banco de dados autorizada: '
                . substr($description, strlen('Download de snapshot SQLite autorizado: '));
        }

        if (in_array($action, ['relatorio.csv_generated', 'relatorio.pdf_generated'], true)
            && preg_match('/\AFiltros turma=([0-9]*); dva=(|sem_dva|vencida|vence_hoje|a_vencer|vigente); ativo=(0|1|todos); total=([0-9]+)(?:; entrega=(inline|attachment))?\z/', $description, $matches) === 1) {
            $class = $matches[1] === '' ? 'todas' : ($className !== '' ? $className . ' (#' . $matches[1] . ')' : '#' . $matches[1]);
            $dva = match ($matches[2]) {
                '' => 'todas',
                'sem_dva' => 'sem DVA',
                'vencida' => 'vencida',
                'vence_hoje' => 'vence hoje',
                'a_vencer' => 'a vencer',
                'vigente' => 'vigente',
                default => $matches[2],
            };
            $students = match ($matches[3]) { '0' => 'inativos', '1' => 'ativos', 'todos' => 'todos', default => $matches[3] };
            $count = (int) $matches[4];
            $total = isset($matches[5]) ? ($count === 1 ? '1 registro no arquivo.' : $count . ' registros no arquivo.') : 'Total de resultados: ' . $count . '.';
            $scope = $matches[1] === '' ? 'Todas as turmas.' : 'Turma ' . $class . '.';
            return $total . ' ' . $scope . ' DVA: ' . $dva . '. Alunos: ' . $students . '.';
        }

        return $description;
    }

    public static function dateTime(string $value): string
    {
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $value) !== 1) {
            return $value;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d H:i:s') !== $value) {
            return $value;
        }
        try {
            $zone = new DateTimeZone(Config::string('APP_TIMEZONE', 'America/Campo_Grande'));
        } catch (Exception) {
            $zone = new DateTimeZone('America/Campo_Grande');
        }
        return $date->setTimezone($zone)->format('d/m/Y H:i:s');
    }

    /** @param array<string,mixed> $item */
    private static function successDetails(string $action, array $item, string $actor): string
    {
        $resource = self::resourceDetails($item);
        $name = self::text($item, 'resource_name');
        $id = self::text($item, 'resource_id');
        $box = self::text($item, 'resource_box');
        $target = self::text($item, 'target_name');
        $targetId = self::text($item, 'target_user_id');
        if ($target === '') {
            $target = $name !== '' ? $name : ($targetId !== '' ? 'Usuário #' . $targetId : $resource);
        }

        return match ($action) {
            'login.success' => self::text($item, 'actor_user_id') === '' ? 'Acesso ao sistema registrado.' : 'Usuário ' . $actor . ' acessou o sistema.',
            'backup.created' => str_starts_with(self::text($item, 'description'), 'Snapshot SQLite criado: ')
                ? 'Criou backup manual via painel.' : '',
            'backup.downloaded' => str_starts_with(self::text($item, 'description'), 'Download de snapshot SQLite autorizado: ')
                ? 'Download do backup: ' . substr(self::text($item, 'description'), strlen('Download de snapshot SQLite autorizado: ')) : '',
            'student.created' => 'Novo aluno: ' . $resource,
            'student.updated' => 'Editou: ' . $resource,
            'student.deactivated' => 'Inativou: ' . $resource,
            'student.reactivated' => 'Reativou: ' . $resource,
            'user.created', 'user.initial_admin_created' => 'Criou: ' . $target,
            'passive.created' => 'Adicionou: ' . ($name !== '' ? $name : $resource) . ($box !== '' ? ' na Caixa ' . $box : ''),
            'passive.updated' => $id !== '' ? 'ID: ' . $id . ' editado.' : 'Registro do arquivo passivo editado.',
            'passive.deactivated' => 'Removido ' . ($id !== '' ? 'ID: ' . $id : 'registro') . ($name !== '' ? ' (' . $name . ')' : ''),
            'passive.reactivated' => 'Restaurou: ' . $resource,
            'certidao.created', 'certidao.updated', 'certidao.archived',
            'certidao.archived_by_renewal', 'certidao.restored', 'certidao.deleted' => self::documentDetails($action, $item),
            'fornecedor.created', 'tipo.created', 'fornecedor.updated', 'tipo.updated' => self::optionDetails($action, $item),
            'fornecedor.deactivated', 'tipo.deactivated' => 'Inativou opção: ' . $resource,
            'contrato.archived' => 'Arquivou pedido: ' . $resource,
            'contrato.restored' => 'Restaurou pedido: ' . $resource,
            'contrato.created', 'contrato.updated', 'contrato.deleted', 'contrato.sheet_created',
            'contrato.sheet_duplicated', 'contrato.sheet_updated', 'contrato.sheet_billed',
            'contrato.item_created', 'contrato.item_updated' => self::contractDetails($action, $item),
            default => '',
        };
    }

    /** @param array<string,mixed> $item */
    private static function documentDetails(string $action, array $item): string
    {
        $resource = self::resourceDetails($item);
        $name = self::text($item, 'resource_name');
        $id = self::text($item, 'resource_id');
        $type = self::text($item, 'resource_document_type_id');
        $supplier = self::text($item, 'resource_supplier_id');

        return match ($action) {
            'certidao.created' => $type !== '' && $supplier !== ''
                ? 'ID Tipo: ' . $type . ' | ID Fornecedor: ' . $supplier
                : 'Nova certidão: ' . $resource,
            'certidao.updated' => $id !== '' && $type !== '' && $supplier !== ''
                ? 'Atualizou certidão ID: ' . $id . ' | Tipo ID: ' . $type . ' | Fornecedor ID: ' . $supplier
                : 'Atualizou certidão: ' . $resource,
            'certidao.archived' => $id !== '' ? 'Arquivou certidão ID: ' . $id : 'Arquivou certidão: ' . $resource,
            'certidao.archived_by_renewal' => $id !== '' ? 'Arquivou certidão renovada ID: ' . $id : 'Arquivou a certidão anterior após renovação: ' . $resource,
            'certidao.restored' => $id !== '' ? 'Desarquivou certidão ID: ' . $id : 'Desarquivou certidão: ' . $resource,
            'certidao.deleted' => 'Apagou: ' . ($name !== '' ? $name : $resource),
            default => '',
        };
    }

    /** @param array<string,mixed> $item */
    private static function optionDetails(string $action, array $item): string
    {
        $name = self::text($item, 'resource_name');
        $id = self::text($item, 'resource_id');
        $list = str_starts_with($action, 'fornecedor.') ? 'fornecedores' : 'tipos';
        if (str_ends_with($action, '.created')) {
            return $name !== '' ? "Adicionou '" . $name . "' em " . $list : 'Cadastrou opção: ' . self::resourceDetails($item);
        }
        return $id !== '' && $name !== ''
            ? 'Atualizou opção ID ' . $id . ' em ' . $list . " para '" . $name . "'"
            : 'Editou opção: ' . self::resourceDetails($item);
    }

    /** @param array<string,mixed> $item */
    private static function contractDetails(string $action, array $item): string
    {
        $resource = self::resourceDetails($item);
        $name = self::text($item, 'resource_name');
        $id = self::text($item, 'resource_id');
        $parent = self::text($item, 'resource_parent_id');
        $number = self::text($item, 'resource_number');

        if (self::text($item, 'resource_type') === 'contrato'
            && in_array($action, ['contrato.sheet_created', 'contrato.sheet_duplicated'], true)) {
            $parent = $id;
        }

        return match ($action) {
            'contrato.created' => $name !== '' ? "Novo pedido '" . $name . "' cadastrado." : 'Novo pedido cadastrado: ' . $resource . '.',
            'contrato.updated' => 'Pedido' . ($id !== '' ? ' #' . $id : '') . ($name !== '' ? " atualizado para '" . $name . "'." : ' atualizado.'),
            'contrato.deleted' => self::deletedContractDetails($item),
            'contrato.sheet_created' => $parent !== '' ? 'Adicionou nova nota ao pedido #' . $parent . '.' : 'Cadastrou nota: ' . self::contractResourceDetails($item) . '.',
            'contrato.sheet_duplicated' => $parent !== '' ? 'Duplicou nota no pedido #' . $parent . '.' : 'Duplicou nota: ' . self::contractResourceDetails($item) . '.',
            'contrato.sheet_updated' => $number !== '' && $parent !== ''
                ? 'Atualizou observações da nota ' . $number . ' do pedido #' . $parent . '.'
                : 'Editou nota: ' . self::contractResourceDetails($item) . '.',
            'contrato.sheet_billed' => $number !== '' && $parent !== ''
                ? 'Atualizou faturamento da nota ' . $number . ' do pedido #' . $parent . '.'
                : 'Atualizou faturamento da nota: ' . self::contractResourceDetails($item) . '.',
            'contrato.item_created' => $name !== '' && $number !== '' && $parent !== ''
                ? "Adicionou produto '" . $name . "' na nota " . $number . ' do pedido #' . $parent . '.'
                : 'Cadastrou produto: ' . self::contractResourceDetails($item) . '.',
            'contrato.item_updated' => $id !== '' && $parent !== ''
                ? 'Atualizou produto ID ' . $id . ' no pedido #' . $parent . '.'
                : 'Editou produto: ' . self::contractResourceDetails($item) . '.',
            default => '',
        };
    }

    /** @param array<string,mixed> $item */
    private static function deletedContractDetails(array $item): string
    {
        $name = self::text($item, 'resource_name');
        $id = self::text($item, 'resource_id');
        $parent = self::text($item, 'resource_parent_id');
        $number = self::text($item, 'resource_number');
        $type = self::text($item, 'resource_type');
        if ($type === 'contrato' && $id !== '' && $name !== '') {
            return 'Pedido #' . $id . " ('" . $name . "') excluído.";
        }
        if ($type === 'folha' && $number !== '' && $parent !== '') {
            return 'Excluiu a nota ' . $number . ' do pedido #' . $parent . '.';
        }
        if ($type === 'produto' && $name !== '' && $id !== '' && $parent !== '') {
            return "Excluiu produto '" . $name . "' (ID " . $id . ') do pedido #' . $parent . '.';
        }
        return 'Excluiu: ' . self::resourceLabel($type) . ' ' . self::contractResourceDetails($item) . '.';
    }

    /** @param array<string,mixed> $item */
    private static function resourceDetails(array $item): string
    {
        $name = self::text($item, 'resource_name');
        $id = self::text($item, 'resource_id');
        if ($name !== '') {
            return $name . ($id !== '' ? ' (ID: ' . $id . ')' : '');
        }
        return $id !== '' ? 'ID: ' . $id : self::resourceLabel(self::text($item, 'resource_type'));
    }

    /** @param array<string,mixed> $item */
    private static function contractResourceDetails(array $item): string
    {
        $details = self::resourceDetails($item);
        $number = self::text($item, 'resource_number');
        $parent = self::text($item, 'resource_parent_id');
        if ($number !== '') {
            $details .= '; número: ' . $number;
        }
        return $details . ($parent !== '' ? '; pedido #' . $parent : '');
    }

    /** @param array<string,mixed> $item */
    private static function withContext(string $description, array $item): string
    {
        $resourceType = self::text($item, 'resource_type');
        $resourceId = self::text($item, 'resource_id');
        $target = self::text($item, 'target_name');
        $targetId = self::text($item, 'target_user_id');
        $context = '';
        if ($resourceType === 'dva' && $resourceId !== '') {
            $studentId = self::text($item, 'resource_student_id');
            $context = 'DVA #' . $resourceId . '.' . ($studentId !== '' ? ' Aluno #' . $studentId . '.' : '');
        } elseif ($resourceId !== '' || self::text($item, 'resource_name') !== '') {
            $context = self::resourceLabel($resourceType) . ': ' . self::resourceDetails($item) . '.';
        } elseif ($target !== '' || $targetId !== '') {
            $context = 'Usuário: ' . ($target !== '' ? $target : '#' . $targetId) . ($target !== '' && $targetId !== '' ? ' (ID: ' . $targetId . ')' : '') . '.';
        }
        return self::joinDetails($description, $context);
    }

    private static function isGenericDescription(string $action, string $description): bool
    {
        if (($action === 'backup.created' && str_starts_with($description, 'Snapshot SQLite criado: '))
            || ($action === 'backup.downloaded' && str_starts_with($description, 'Download de snapshot SQLite autorizado: '))) {
            return true;
        }
        if ($description === '' || in_array($description, self::GENERIC_DESCRIPTIONS[$action] ?? [], true)) {
            return true;
        }
        if (str_starts_with($action, 'contrato.')) {
            $operation = substr($action, strlen('contrato.'));
            return isset(self::CONTRACT_DESCRIPTIONS[$operation])
                && in_array($description, ['Módulo 5: ' . $operation, self::LEGACY_CONTRACT_DESCRIPTIONS[$operation], self::CONTRACT_DESCRIPTIONS[$operation]], true);
        }
        return (str_starts_with($action, 'certidao.') || str_starts_with($action, 'fornecedor.') || str_starts_with($action, 'tipo.'))
            && $description === 'Operação de certidões e fornecedores.';
    }

    private static function joinDetails(string $first, string $second): string
    {
        return $first === '' ? $second : ($second === '' ? $first : $first . ' ' . $second);
    }

    /** @param array<string,mixed> $item */
    private static function text(array $item, string $key): string
    {
        $value = $item[$key] ?? null;
        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** @param array<string,string> $labels
     *  @return array<string,string> */
    private static function sortedLabels(array $labels): array
    {
        $collator = new Collator('pt_BR');
        $collator->asort($labels);
        return $labels;
    }
}
