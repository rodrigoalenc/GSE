<?php

declare(strict_types=1);

final class Router
{
    /** @var list<array{method:string,pattern:string,controller:string,action:string,auth:bool,admin:bool,password_change:bool}> */
    private array $routes;

    public function __construct()
    {
        $this->routes = [
            $this->route('GET', '', 'LoginController', 'index', false, false, true),
            $this->route('GET', 'login', 'LoginController', 'index', false, false, true),
            $this->route('POST', 'login/entrar', 'LoginController', 'entrar', false, false, true),
            $this->route('POST', 'login/sair', 'LoginController', 'sair', true, false, true),
            $this->route('GET', 'dashboard', 'DashboardController', 'index', true),
            $this->route('POST', 'dashboard', 'DashboardController', 'index', true),
            $this->route('GET', 'agenda', 'AgendaController', 'index', true),
            $this->route('POST', 'agenda/cadastrar', 'AgendaController', 'cadastrar', true),
            $this->route('POST', 'agenda/editar/{id}', 'AgendaController', 'editar', true),
            $this->route('POST', 'agenda/excluir/{id}', 'AgendaController', 'excluir', true),
            $this->route('GET', 'agenda/importar', 'AgendaController', 'importar', true, true),
            $this->route('POST', 'agenda/importar', 'AgendaController', 'importar', true, true),
            $this->route('GET', 'etiqueta', 'EtiquetaController', 'index', true),
            $this->route('GET', 'etiqueta/pasta', 'EtiquetaController', 'pasta', true),
            $this->route('GET', 'etiqueta/caixa', 'EtiquetaController', 'caixa', true),
            $this->route('GET', 'formulario/rascunho', 'FormDraftController', 'read', true),
            $this->route('POST', 'formulario/rascunho', 'FormDraftController', 'save', true),
            $this->route('GET', 'contrato', 'ContratoController', 'index', true),
            $this->route('POST', 'contrato', 'ContratoController', 'index', true),
            $this->route('GET', 'estoque', 'EstoqueController', 'index', true),
            $this->route('POST', 'estoque', 'EstoqueController', 'index', true),
            $this->route('GET', 'estoque/pedidos', 'EstoqueController', 'pedidos', true),
            $this->route('POST', 'estoque/pedidos', 'EstoqueController', 'pedidos', true),
            $this->route('GET', 'estoque/pedido/{id}', 'EstoqueController', 'pedido', true),
            $this->route('GET', 'estoque/fornecedor/{id}', 'EstoqueController', 'fornecedor', true),
            $this->route('GET', 'estoque/cadastrar', 'EstoqueController', 'cadastrar', true),
            $this->route('POST', 'estoque/cadastrar', 'EstoqueController', 'cadastrar', true),
            $this->route('GET', 'estoque/produto/{id}', 'EstoqueController', 'catalogProduct', true),
            $this->route('POST', 'estoque/produto/{id}', 'EstoqueController', 'catalogProduct', true),
            $this->route('GET', 'estoque/iniciar/{id}', 'EstoqueController', 'iniciar', true),
            $this->route('POST', 'estoque/iniciar/{id}', 'EstoqueController', 'iniciar', true),
            $this->route('GET', 'estoque/receber/{id}', 'EstoqueController', 'receber', true),
            $this->route('POST', 'estoque/receber/{id}', 'EstoqueController', 'receber', true),
            $this->route('GET', 'estoque/consumir/{id}', 'EstoqueController', 'consumir', true),
            $this->route('POST', 'estoque/consumir/{id}', 'EstoqueController', 'consumir', true),
            $this->route('GET', 'estoque/alertas/{id}', 'EstoqueController', 'alertas', true),
            $this->route('POST', 'estoque/alertas/{id}', 'EstoqueController', 'alertas', true),
            $this->route('GET', 'contrato/criar', 'ContratoController', 'criar', true),
            $this->route('POST', 'contrato/criar', 'ContratoController', 'criar', true),
            $this->route('GET', 'contrato/detalhes/{id}', 'ContratoController', 'detalhes', true),
            $this->route('GET', 'contrato/recebimento/{id}', 'ContratoController', 'recebimento', true),
            $this->route('POST', 'contrato/recebimento/{id}', 'ContratoController', 'recebimento', true),
            $this->route('GET', 'contrato/editar/{id}', 'ContratoController', 'editar', true),
            $this->route('POST', 'contrato/editar/{id}', 'ContratoController', 'editar', true),
            $this->route('POST', 'contrato/folha/{id}', 'ContratoController', 'folha', true),
            $this->route('POST', 'contrato/editar-folha/{id}', 'ContratoController', 'editarFolha', true),
            $this->route('POST', 'contrato/faturar/{id}', 'ContratoController', 'faturar', true),
            $this->route('POST', 'contrato/produto/{id}', 'ContratoController', 'produto', true),
            $this->route('POST', 'contrato/estoque/{id}', 'ContratoController', 'estoque', true),
            $this->route('POST', 'contrato/conferir-abertura/{id}', 'ContratoController', 'conferirAbertura', true, true),
            $this->route('POST', 'contrato/movimentar/{id}', 'ContratoController', 'movimentar', true),
            $this->route('POST', 'contrato/excluir/{id}', 'ContratoController', 'excluir', true),
            $this->route('POST', 'contrato/arquivo', 'ContratoController', 'arquivo', true),
            $this->route('POST', 'contrato/conciliar/{id}', 'ContratoController', 'conciliar', true, true),
            $this->route('GET', 'contrato/historico/{id}', 'ContratoController', 'historico', true),
            $this->route('GET', 'contrato/imprimir/{id}', 'ContratoController', 'imprimir', true),
            $this->route('GET', 'relatorio', 'RelatorioController', 'index', true),
            $this->route('POST', 'relatorio', 'RelatorioController', 'index', true),
            $this->route('GET', 'relatorio/csv', 'RelatorioController', 'csv', true),
            $this->route('POST', 'relatorio/csv', 'RelatorioController', 'csv', true),
            $this->route('GET', 'relatorio/pdf', 'RelatorioController', 'pdf', true),
            $this->route('POST', 'relatorio/pdf', 'RelatorioController', 'pdf', true),
            $this->route('GET', 'certidao', 'CertidaoController', 'index', true),
            $this->route('POST', 'certidao', 'CertidaoController', 'index', true),
            $this->route('GET', 'certidao/cadastrar', 'CertidaoController', 'cadastrar', true),
            $this->route('POST', 'certidao/cadastrar', 'CertidaoController', 'cadastrar', true),
            $this->route('GET', 'certidao/detalhes/{id}', 'CertidaoController', 'detalhes', true),
            $this->route('GET', 'certidao/pdf/{id}', 'CertidaoController', 'pdf', true),
            $this->route('GET', 'certidao/editar/{id}', 'CertidaoController', 'editar', true),
            $this->route('POST', 'certidao/editar/{id}', 'CertidaoController', 'editar', true),
            $this->route('GET', 'certidao/renovar/{id}', 'CertidaoController', 'renovar', true),
            $this->route('POST', 'certidao/renovar/{id}', 'CertidaoController', 'renovar', true),
            $this->route('POST', 'certidao/arquivar/{id}', 'CertidaoController', 'arquivar', true),
            $this->route('POST', 'certidao/desarquivar/{id}', 'CertidaoController', 'desarquivar', true),
            $this->route('POST', 'certidao/excluir/{id}', 'CertidaoController', 'excluir', true),
            $this->route('GET', 'certidao/arquivadas', 'CertidaoController', 'arquivadas', true),
            $this->route('POST', 'certidao/arquivadas', 'CertidaoController', 'arquivadas', true),
            $this->route('GET', 'certidao/excluidas', 'CertidaoController', 'excluidas', true),
            $this->route('POST', 'certidao/excluidas', 'CertidaoController', 'excluidas', true),
            $this->route('GET', 'certidao/configurar', 'CertidaoController', 'configurar', true),
            $this->route('POST', 'certidao/configurar', 'CertidaoController', 'configurar', true),
            $this->route('GET', 'usuario/perfil', 'PerfilController', 'editar', true),
            $this->route('POST', 'usuario/perfil', 'PerfilController', 'editar', true),
            $this->route('GET', 'usuario', 'UsuarioController', 'index', true, true),
            $this->route('POST', 'usuario', 'UsuarioController', 'index', true, true),
            $this->route('GET', 'usuario/criar', 'UsuarioController', 'criar', true, true),
            $this->route('POST', 'usuario/criar', 'UsuarioController', 'criar', true, true),
            $this->route('GET', 'usuario/editar/{id}', 'UsuarioController', 'editar', true, true),
            $this->route('POST', 'usuario/editar/{id}', 'UsuarioController', 'editar', true, true),
            $this->route('POST', 'usuario/status/{id}', 'UsuarioController', 'status', true, true),
            $this->route('GET', 'senha/alterar', 'SenhaController', 'alterar', true, false, true),
            $this->route('POST', 'senha/alterar', 'SenhaController', 'alterar', true, false, true),
            $this->route('GET', 'auditoria', 'AuditoriaController', 'index', true, true),
            $this->route('POST', 'auditoria', 'AuditoriaController', 'limpar', true, true),
            $this->route('GET', 'backup', 'BackupController', 'index', true, true),
            $this->route('POST', 'backup', 'BackupController', 'index', true, true),
            $this->route('POST', 'backup/criar', 'BackupController', 'criar', true, true),
            $this->route('GET', 'backup/baixar/{nome}', 'BackupController', 'baixar', true, true),
            $this->route('GET', 'aluno', 'AlunoController', 'index', true),
            $this->route('POST', 'aluno', 'AlunoController', 'index', true),
            $this->route('GET', 'aluno/transferir/{id}', 'VinculoEscolarController', 'transferir', true, true),
            $this->route('POST', 'aluno/transferir/preview/{id}', 'VinculoEscolarController', 'previewTransferencia', true, true),
            $this->route('GET', 'passivo/retornar/{id}', 'VinculoEscolarController', 'retornar', true, true),
            $this->route('POST', 'passivo/retornar/preview/{id}', 'VinculoEscolarController', 'previewRetorno', true, true),
            $this->route('POST', 'aluno/vinculo/confirmar', 'VinculoEscolarController', 'confirmar', true, true),
            $this->route('GET', 'aluno/movimentar', 'MovimentacaoAlunosController', 'index', true, true),
            $this->route('POST', 'aluno/regredir', 'MovimentacaoAlunosController', 'selecionarRegressao', true, true),
            $this->route('POST', 'aluno/movimentar/series', 'MovimentacaoAlunosController', 'series', true, true),
            $this->route('POST', 'aluno/movimentar/conferencia', 'MovimentacaoAlunosController', 'conferencia', true, true),
            $this->route('POST', 'aluno/movimentar/preview', 'MovimentacaoAlunosController', 'preview', true, true),
            $this->route('POST', 'aluno/movimentar/confirmar', 'MovimentacaoAlunosController', 'confirmar', true, true),
            $this->route('GET', 'aluno/importar', 'AlunoImportacaoController', 'index', true, true),
            $this->route('POST', 'aluno/importar/preview', 'AlunoImportacaoController', 'preview', true, true),
            $this->route('POST', 'aluno/importar/confirmar', 'AlunoImportacaoController', 'confirm', true, true),
            $this->route('GET', 'aluno/criar', 'AlunoController', 'criar', true),
            $this->route('POST', 'aluno/criar', 'AlunoController', 'criar', true),
            $this->route('GET', 'aluno/perfil/{id}', 'AlunoController', 'perfil', true),
            $this->route('GET', 'aluno/editar/{id}', 'AlunoController', 'editar', true),
            $this->route('POST', 'aluno/editar/{id}', 'AlunoController', 'editar', true),
            $this->route('POST', 'aluno/status/{id}', 'AlunoController', 'status', true, true),
            $this->route('GET', 'aluno/dva/{id}', 'AlunoController', 'dva', true),
            $this->route('POST', 'aluno/dva/{id}', 'AlunoController', 'dva', true),
            $this->route('GET', 'dva', 'AlunoController', 'painelDva', true),
            $this->route('POST', 'dva', 'AlunoController', 'painelDva', true),
            $this->route('GET', 'passivo', 'PassivoController', 'index', true),
            $this->route('POST', 'passivo', 'PassivoController', 'index', true),
            $this->route('GET', 'passivo/criar', 'PassivoController', 'criar', true),
            $this->route('POST', 'passivo/criar', 'PassivoController', 'criar', true),
            $this->route('GET', 'passivo/detalhes/{id}', 'PassivoController', 'detalhes', true),
            $this->route('GET', 'passivo/editar/{id}', 'PassivoController', 'editar', true),
            $this->route('POST', 'passivo/editar/{id}', 'PassivoController', 'editar', true),
            $this->route('POST', 'passivo/excluir/{id}', 'PassivoController', 'excluir', true),
            $this->route('POST', 'passivo/status/{id}', 'PassivoController', 'status', true, true),
            $this->route('GET', 'passivo/inativos', 'PassivoController', 'inativos', true),
            $this->route('POST', 'passivo/inativos', 'PassivoController', 'inativos', true),
            $this->route('GET', 'passivo/importar', 'PassivoController', 'importar', true, true),
            $this->route('POST', 'passivo/importar/preview', 'PassivoController', 'previewImport', true, true),
            $this->route('POST', 'passivo/importar/confirmar', 'PassivoController', 'confirmImport', true, true),
            $this->route('POST', 'passivo/exportar', 'PassivoController', 'exportar', true),
            $this->route('POST', 'aluno/arquivar-lote/selecionar', 'PassivoController', 'selecionarLote', true, true),
            $this->route('GET', 'aluno/arquivar-lote', 'PassivoController', 'arquivarLote', true, true),
            $this->route('POST', 'aluno/arquivar-lote/preview', 'PassivoController', 'previewLote', true, true),
            $this->route('POST', 'aluno/arquivar-lote/confirmar', 'PassivoController', 'confirmarLote', true, true),
            $this->route('GET', 'aluno/arquivar/{id}', 'PassivoController', 'arquivarAluno', true, true),
            $this->route('POST', 'aluno/arquivar/{id}', 'PassivoController', 'arquivarAluno', true, true),
            $this->route('GET', 'turma', 'TurmaController', 'index', true, true),
            $this->route('POST', 'turma', 'TurmaController', 'index', true, true),
            $this->route('GET', 'turma/criar', 'TurmaController', 'criar', true, true),
            $this->route('POST', 'turma/criar', 'TurmaController', 'criar', true, true),
            $this->route('GET', 'turma/editar/{id}', 'TurmaController', 'editar', true, true),
            $this->route('POST', 'turma/editar/{id}', 'TurmaController', 'editar', true, true),
            $this->route('POST', 'turma/status/{id}', 'TurmaController', 'status', true, true),
        ];
    }

    public function dispatch(string $url, ?string $requestMethod = null): void
    {
        require_once __DIR__ . '/ListState.php';
        ListState::resetRequest();
        $path = $this->normalizePath($url);
        $method = strtoupper($requestMethod ?? (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $pathMatches = [];

        foreach ($this->routes as $route) {
            $params = $this->match($route['pattern'], $path);

            if ($params === null) {
                continue;
            }

            $pathMatches[] = $route;

            if ($route['method'] !== $method) {
                continue;
            }

            $this->authorize($route);
            require_once __DIR__ . '/AccessPolicy.php';
            $permission = match (true) {
                in_array($route['controller'], ['ContratoController', 'EstoqueController'], true) => 'orders.access',
                $route['controller'] === 'CertidaoController' => 'certificates.access',
                str_starts_with($route['pattern'], 'relatorio'), $route['pattern'] === 'passivo/exportar' => 'student.export',
                $route['pattern'] === 'dva', str_starts_with($route['pattern'], 'aluno/dva/') => 'student.health',
                in_array($route['pattern'], ['aluno/criar', 'aluno/editar/{id}', 'aluno/status/{id}'], true) => 'student.manage',
                default => null,
            };
            if ($route['auth'] && $permission !== null) {
                $operation = match ($route['pattern']) {
                    'relatorio' => 'Abrir relatórios de alunos e DVA',
                    'relatorio/csv' => 'Exportar relatório em CSV',
                    'relatorio/pdf' => 'Exportar relatório em PDF',
                    'passivo/exportar' => 'Exportar lista do Arquivo Passivo',
                    'aluno/criar' => 'Cadastrar aluno',
                    'aluno/editar/{id}' => 'Editar cadastro de aluno',
                    'aluno/status/{id}' => 'Alterar situação de aluno',
                    'dva' => 'Consultar a lista de DVAs',
                    'aluno/dva/{id}' => $method === 'POST' ? 'Salvar DVA' : 'Consultar DVA do aluno',
                    default => match ($permission) {
                        'orders.access' => 'Acessar Pedidos e Estoque',
                        'certificates.access' => 'Acessar Certidões',
                        default => null,
                    },
                };
                AccessPolicy::require($permission, $operation);
            }

            if ($method === 'POST' && $_POST === [] && $_FILES === []
                && in_array($route['pattern'], ['aluno/importar/preview', 'agenda/importar', 'certidao/cadastrar', 'certidao/renovar/{id}'], true)) {
                require_once __DIR__ . '/UploadLimits.php';
                if (UploadLimits::formTooLarge((int) ($_SERVER['CONTENT_LENGTH'] ?? 0))) {
                    render_http_error(413, 'Envio acima do limite',
                        'O PDF e os dados do formulário ultrapassam o limite do servidor. Volte e selecione um PDF menor.',
                        $route['pattern'] === 'aluno/importar/preview' ? 'aluno/importar' : $path);
                }
            }

            if ($method === 'POST' && !csrf_valido($_POST['_csrf_token'] ?? null)) {
                render_http_error(419, 'Sessão expirada', 'Atualize a página e tente enviar o formulário novamente.');
            }

            $this->prepareListState($path, $method);

            require_once __DIR__ . '/ActionBudget.php';
            try {
                if ($route['auth'] && preg_match('~(?:^(?:dashboard|aluno|dva|agenda/importar)$|^aluno/(?:perfil|dva)/[0-9]+$|exportar|imprimir|download|baixar|preview|backup/criar|relatorio/(?:csv|pdf)|certidao/(?:pdf|cadastrar|renovar|editar))~', $path) === 1) {
                    ActionBudget::consume(\src\Core\Database::getConnection(), (int) $_SESSION['usuario_id'], $route['pattern'], false);
                }
                $this->invoke($route, $params);
            } catch (ActionLimitExceeded $exception) {
                header('Retry-After: ' . $exception->retryAfter);
                render_http_error(429, 'Muitas tentativas', $exception->getMessage());
            }

            return;
        }

        if ($pathMatches !== []) {
            $allowed = array_values(array_unique(array_column($pathMatches, 'method')));
            header('Allow: ' . implode(', ', $allowed));
            render_http_error(405, 'Método não permitido', 'O método HTTP usado não é aceito nesta rota.');
        }

        render_http_error(404, 'Página não encontrada', 'A página solicitada não existe.');
    }

    private function prepareListState(string $path, string $method): void
    {
        if (!ListState::configured($path)) { return; }
        if ($method === 'GET') {
            $legacy = array_intersect(ListState::filterKeys($path), array_keys($_GET));
            if ($legacy === []) {
                $redirectFilters = ListState::consumeRedirect($path);
                if ($redirectFilters !== null) { $_GET = array_merge($_GET, $redirectFilters); }
                return;
            }
            foreach ($legacy as $key) {
                if ($key !== 'documentos' && !is_string($_GET[$key] ?? null)) {
                    render_http_error(400, 'Requisição inválida', 'O formato de um filtro não é aceito.');
                }
            }
            $state = ListState::create($path, $_GET);
            ListState::queueRedirect($path, $state['token']);
            foreach (ListState::filterKeys($path) as $key) { unset($_GET[$key]); }
            $query = http_build_query($_GET, '', '&', PHP_QUERY_RFC3986);
            redirect($path . ($query === '' ? '' : '?' . $query));
        }

        $action = input_string($_POST['_list_state_action'] ?? '');
        if ($action === 'apply') {
            $_GET = ListState::create($path, $_POST)['filters'];
        } elseif ($action === 'restore') {
            $filters = ListState::restore($path, input_string($_POST['_list_state_token'] ?? ''));
            $_GET = $filters ?? [];
            if ($filters === null) {
                definir_flash('warning', 'A pesquisa temporária expirou. A tela foi aberta com os filtros padrão.');
            }
        }
    }

    /** @return list<array<string, bool|string>> */
    public function routes(): array
    {
        return $this->routes;
    }

    /** @param array{auth:bool,admin:bool,password_change:bool} $route */
    private function authorize(array $route): void
    {
        if (!$route['auth']) {
            return;
        }

        if (!Auth::check()) {
            SessionManager::startFreshForFlash();
            definir_flash('warning', 'Faça login para acessar esta página.');
            redirect('login');
        }

        if (Auth::mustChangePassword() && !$route['password_change']) {
            definir_flash('warning', 'Altere a senha temporária antes de continuar.');
            redirect('senha/alterar');
        }

        if ($route['admin'] && !Auth::isAdmin()) {
            $userId = (int) ($_SESSION['usuario_id'] ?? 0);
            AuditLogger::record(
                'authorization.admin_denied',
                AuditLogger::BLOCKED,
                $userId ?: null,
                $userId ?: null,
                'Acesso a recurso administrativo negado.'
            );
            render_http_error(403, 'Acesso não autorizado', 'Somente administradores podem acessar este recurso.', 'dashboard');
        }
    }

    /**
     * @param array{controller:string,action:string} $route
     * @param array<string,string> $params
     */
    private function invoke(array $route, array $params): void
    {
        $controllerName = $route['controller'];
        $controllerFile = ROOT_PATH . '/src/Controllers/' . $controllerName . '.php';

        if (!is_file($controllerFile)) {
            throw new RuntimeException('Controller de rota explícita não encontrado.');
        }

        require_once $controllerFile;

        if (!class_exists($controllerName)) {
            throw new RuntimeException('Classe de controller inválida na tabela de rotas.');
        }

        $controller = new $controllerName();
        $action = $route['action'];
        $controller->{$action}(...array_values($params));
    }

    /** @return array<string, string>|null */
    private function match(string $pattern, string $path): ?array
    {
        $patternSegments = $pattern === '' ? [] : explode('/', $pattern);
        $pathSegments = $path === '' ? [] : explode('/', $path);

        if (count($patternSegments) !== count($pathSegments)) {
            return null;
        }

        $params = [];

        foreach ($patternSegments as $index => $segment) {
            if (preg_match('/^\{([a-z][a-z0-9_]*)\}$/i', $segment, $match) === 1) {
                $value = $pathSegments[$index];

                if ($match[1] === 'nome' && $pattern === 'backup/baixar/{nome}') {
                    if (preg_match('/\Aescola_backup_MANUAL_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{2}-[0-9]{2}-[0-9]{2}(?:_[a-f0-9]{32})?\.db\.gse\z/D', $value) !== 1) {
                        return null;
                    }
                    $params[$match[1]] = $value;
                    continue;
                }

                if (($match[1] === 'id' && preg_match('/^[1-9][0-9]*$/', $value) !== 1)
                    || preg_match('/^[a-z0-9_-]+$/i', $value) !== 1) {
                    return null;
                }

                $params[$match[1]] = $value;
                continue;
            }

            if (!hash_equals($segment, $pathSegments[$index])) {
                return null;
            }
        }

        return $params;
    }

    private function normalizePath(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (!is_string($path)) {
            return '__invalid__';
        }

        $decoded = rawurldecode($path);

        if (str_contains($decoded, "\0") || str_contains($decoded, '..')) {
            return '__invalid__';
        }

        return trim(str_replace('/index.php', '', $decoded), '/');
    }

    /** @return array{method:string,pattern:string,controller:string,action:string,auth:bool,admin:bool,password_change:bool} */
    private function route(
        string $method,
        string $pattern,
        string $controller,
        string $action,
        bool $auth,
        bool $admin = false,
        bool $passwordChange = false
    ): array {
        return [
            'method' => $method,
            'pattern' => $pattern,
            'controller' => $controller,
            'action' => $action,
            'auth' => $auth,
            'admin' => $admin,
            'password_change' => $passwordChange,
        ];
    }
}
