<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!extension_loaded('curl')) {
    fwrite(STDERR, "A extensão cURL do PHP é necessária para o teste HTTP.\n");
    exit(1);
}

$root = dirname(__DIR__);
$options = getopt('', ['port::']);
$port = filter_var($options['port'] ?? null, FILTER_VALIDATE_INT) ?: random_int(18000, 28000);
$tempRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gse-http-' . bin2hex(random_bytes(6));
mkdir($tempRoot, 0700, true);
$database = $tempRoot . DIRECTORY_SEPARATOR . 'http.sqlite';
$cookieAdmin = $tempRoot . DIRECTORY_SEPARATOR . 'admin.cookies';
$cookieEmployee = $tempRoot . DIRECTORY_SEPARATOR . 'employee.cookies';
$cookieProduction = $tempRoot . DIRECTORY_SEPARATOR . 'production.cookies';
$cookieGuest = $tempRoot . DIRECTORY_SEPARATOR . 'guest.cookies';
$serverOut = $tempRoot . DIRECTORY_SEPARATOR . 'server.out.log';
$serverError = $tempRoot . DIRECTORY_SEPARATOR . 'server.error.log';
$process = null;
$failure = null;
$checks = 0;
$temporaryPassword = 'Temporária HTTP segura 2026!';
$permanentPassword = 'Frase definitiva HTTP 2027!';

/** @param array<string, string> $environment */
function runCli(array $arguments, array $environment): array
{
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($arguments, $descriptors, $pipes, dirname(__DIR__), $environment);

    if (!is_resource($process)) {
        throw new RuntimeException('Não foi possível iniciar o comando de teste.');
    }

    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);

    return [$exit, $stdout, $stderr];
}

/** @param array<string, string> $environment */
function startServer(int $port, array $environment, string $stdout, string $stderr): mixed
{
    $descriptors = [
        1 => ['file', $stdout, 'ab'],
        2 => ['file', $stderr, 'ab'],
    ];

    return proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:{$port}", '-t', 'public', 'public/index.php'],
        $descriptors,
        $pipes,
        dirname(__DIR__),
        $environment
    );
}

function stopServer(mixed &$process): void
{
    if (is_resource($process)) {
        $status = proc_get_status($process);

        if ($status['running'] ?? false) {
            proc_terminate($process, 15);

            for ($attempt = 0; $attempt < 20; $attempt++) {
                usleep(50_000);
                $status = proc_get_status($process);

                if (!($status['running'] ?? false)) {
                    break;
                }
            }

            if (($status['running'] ?? false) && PHP_OS_FAMILY === 'Windows') {
                $pid = (int) ($status['pid'] ?? 0);

                if ($pid > 0) {
                    exec('taskkill /PID ' . $pid . ' /T /F >NUL 2>&1');
                }
            }
        }

        proc_close($process);
        $process = null;
    }
}

/** @return array{status:int,headers:array<string,string>,body:string} */
function request(string $method, string $url, string $cookie, array $data = [], array $headers = []): array
{
    $responseHeaders = [];
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
            $length = strlen($line);

            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $key = strtolower(trim($name));
                $responseHeaders[$key] = isset($responseHeaders[$key])
                    ? $responseHeaders[$key] . ', ' . trim($value)
                    : trim($value);
            }

            return $length;
        },
    ]);

    if ($method === 'POST') {
        curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($handle, CURLOPT_HTTPHEADER, array_merge(['Content-Type: application/x-www-form-urlencoded'], $headers));
    }

    $body = curl_exec($handle);

    if ($body === false) {
        throw new RuntimeException('Falha HTTP: ' . curl_error($handle));
    }

    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);

    return ['status' => $status, 'headers' => $responseHeaders, 'body' => $body];
}

/** @return array{status:int,headers:array<string,string>,body:string} */
function requestMultipart(string $url, string $cookie, array $data): array
{
    $responseHeaders = [];
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $data,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
            $length = strlen($line);
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $responseHeaders[strtolower(trim($name))] = trim($value);
            }
            return $length;
        },
    ]);
    $body = curl_exec($handle);
    if ($body === false) {
        throw new RuntimeException('Falha HTTP multipart: ' . curl_error($handle));
    }
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);

    return ['status' => $status, 'headers' => $responseHeaders, 'body' => $body];
}

function csrf(string $html): string
{
    if (preg_match('/name="_csrf_token" value="([a-f0-9]{64})"/', $html, $match) !== 1) {
        throw new RuntimeException('Token CSRF não encontrado na resposta.');
    }

    return $match[1];
}

/** @param array<string,mixed> $filters @return array{status:int,headers:array<string,string>,body:string} */
function listRequest(string $baseUrl, string $path, string $cookie, array $filters): array
{
    $clean = request('GET', $baseUrl . '/' . ltrim($path, '/'), $cookie);
    if ($clean['status'] !== 200) { return $clean; }
    return request('POST', $baseUrl . '/' . ltrim($path, '/'), $cookie, $filters + [
        '_csrf_token' => csrf($clean['body']),
        '_list_state_action' => 'apply',
    ]);
}

function hiddenValue(string $html, string $name, int $length = 64): string
{
    $quoted = preg_quote($name, '/');
    if (preg_match('/name="' . $quoted . '" value="([a-f0-9]{' . $length . '})"/', $html, $match) !== 1) {
        throw new RuntimeException("Campo oculto {$name} não encontrado na resposta.");
    }

    return $match[1];
}

function hiddenIntegerValue(string $html, string $name, bool $allowZero = false): string
{
    $quoted = preg_quote($name, '/');
    $pattern = $allowZero ? '(?:0|[1-9][0-9]*)' : '[1-9][0-9]*';
    if (preg_match('/name="' . $quoted . '" value="(' . $pattern . ')"/', $html, $match) !== 1) {
        throw new RuntimeException("Campo inteiro oculto {$name} não encontrado na resposta.");
    }

    return $match[1];
}

function formRevision(string $html): string
{
    if (preg_match('/name="revisao" value="([1-9][0-9]*)"/', $html, $match) !== 1) {
        throw new RuntimeException('Revisão de formulário não encontrada.');
    }
    return $match[1];
}

/** @param array<string,string> $fields */
function checkEditRevision(string $url, string $cookie, string $database, string $table, array $fields, bool $redirects): void
{
    $page = request('GET', $url, $cookie);
    $revision = formRevision($page['body']);
    $pdo = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $fields['_csrf_token'] = csrf($page['body']);
    foreach ([null, '0', '-1', 'inválida'] as $invalidRevision) {
        $before = $pdo->query('SELECT * FROM ' . $table . ' WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        $data = $fields;
        if ($invalidRevision !== null) { $data['revisao'] = $invalidRevision; }
        $response = request('POST', $url, $cookie, $data);
        $feedback = $redirects ? request('GET', $url, $cookie) : $response;
        checkHttp($response['status'] === ($redirects ? 302 : 422)
            && str_contains($feedback['body'], 'sem revisão válida')
            && $before === $pdo->query('SELECT * FROM ' . $table . ' WHERE id=1')->fetch(PDO::FETCH_ASSOC),
            $table . ': servidor recusa revisão ausente ou inválida sem gravar (' . ($invalidRevision ?? 'ausente') . ')');
    }
    // A competing writer commits after the original form was opened.
    $pdo->exec('UPDATE ' . $table . ' SET atualizado_em=atualizado_em WHERE id=1');
    $before = $pdo->query('SELECT * FROM ' . $table . ' WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $response = request('POST', $url, $cookie, $fields + ['revisao' => $revision]);
    $feedback = $redirects ? request('GET', $url, $cookie) : $response;
    $reviewMatches = $table === 'alunos'
        ? str_contains($feedback['body'], 'data-conflict-review') && str_contains($feedback['body'], 'name="confirmar_revisao"') && formRevision($feedback['body']) === (string) $before['revisao']
        : str_contains($feedback['body'], 'formulário está desatualizado') && formRevision($feedback['body']) === $revision;
    checkHttp($reviewMatches
        && $before === $pdo->query('SELECT * FROM ' . $table . ' WHERE id=1')->fetch(PDO::FETCH_ASSOC),
        $table . ': formulário antigo é recusado e exige conferência antes de uma nova gravação');
}

function sessionCookieValue(string $cookieFile): string
{
    if (!is_file($cookieFile)) {
        return '';
    }

    foreach (array_reverse(file($cookieFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $line) {
        if ((!str_starts_with($line, '#') || str_starts_with($line, '#HttpOnly_'))
            && str_contains($line, "\tgse_session\t")) {
            $parts = explode("\t", $line);

            return (string) end($parts);
        }
    }

    return '';
}

function checkHttp(bool $condition, string $name, string $detail = ''): void
{
    global $checks;
    $checks++;

    if (!$condition) {
        throw new RuntimeException("FALHOU: {$name}" . ($detail !== '' ? " ({$detail})" : ''));
    }

    fwrite(STDOUT, "PASSOU: {$name}\n");
}

function waitForServer(string $url, string $cookie, array $headers = []): void
{
    for ($attempt = 0; $attempt < 50; $attempt++) {
        try {
            $response = request('GET', $url, $cookie, [], $headers);

            if ($response['status'] > 0) {
                return;
            }
        } catch (Throwable) {
        }

        usleep(100_000);
    }

    throw new RuntimeException('O servidor HTTP não ficou pronto.');
}

require_once __DIR__ . '/Support/Keyring.php';
require_once __DIR__ . '/Support/OrderFixtures.php';
require_once dirname(__DIR__) . '/src/Core/DataProtection.php';
require_once dirname(__DIR__) . '/src/Core/ProtectedBackup.php';
$httpKeyPath = test_keyring($tempRoot);
putenv('GSE_KEYRING_PATH=' . $httpKeyPath);
$baseEnvironment = array_merge(getenv(), [
    'APP_ENV' => 'testing',
    'APP_TIMEZONE' => 'America/Cuiaba',
    'APP_URL' => '',
    'APP_ALLOWED_HOSTS' => '',
    'DB_PATH' => $database,
    'CERTIDAO_STORAGE_PATH' => $tempRoot . DIRECTORY_SEPARATOR . 'certidoes',
    'CERTIDAO_MAIL_ENABLED' => 'false',
    'MAIL_ENABLED' => 'false',
    'MAIL_HOST' => ' ',
    'MAIL_USERNAME' => ' ',
    'MAIL_PASSWORD' => ' ',
    'ACCESS_HEALTH_STAFF_IDS' => ' ',
    'ACCESS_CONTACT_STAFF_IDS' => ' ',
    'ACCESS_EXPORT_STAFF_IDS' => ' ',
    'ACCESS_MANAGE_STAFF_IDS' => ' ',
    'ACCESS_APPROVAL_REFERENCE' => ' ',
    'ACCESS_APPROVAL_VALID_UNTIL' => '2000-01-01',
    'LOG_PATH' => $tempRoot . DIRECTORY_SEPARATOR . 'technical.log',
    'FORCE_HTTPS' => 'false',
    'TRUSTED_PROXIES' => '',
    'LOGIN_DELAY_BASE_MS' => '0',
    'LOGIN_DELAY_MAX_MS' => '0',
    'GSE_ADMIN_PASSWORD' => $temporaryPassword,
]);

try {
    [$exit, $stdout, $stderr] = runCli([PHP_BINARY, 'bin/init-db.php'], $baseEnvironment);
    checkHttp($exit === 0, 'Inicialização limpa do SQLite', trim($stderr));
    [$exit, $stdout, $stderr] = runCli(
        [PHP_BINARY, 'bin/create-admin.php', '--name=Administrador HTTP', '--email=admin@example.test'],
        $baseEnvironment
    );
    checkHttp($exit === 0 && str_contains($stdout, 'sucesso'), 'Criação do primeiro administrador temporário', trim($stderr));
    $verification = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    checkHttp(
        (int) $verification->query('SELECT recebe_alertas_dva FROM usuarios WHERE id = 1')->fetchColumn() === 0,
        'Primeiro administrador inicia com alertas DVA desabilitados'
    );
    $verification = null;

    unset($baseEnvironment['GSE_ADMIN_PASSWORD']);
    $process = startServer($port, $baseEnvironment, $serverOut, $serverError);
    $baseUrl = "http://127.0.0.1:{$port}";
    waitForServer($baseUrl . '/login', $cookieAdmin);

    $guestDashboard = request('GET', $baseUrl . '/dashboard', $cookieGuest);
    checkHttp($guestDashboard['status'] === 302 && str_contains($guestDashboard['headers']['location'] ?? '', '/login'), 'Acesso sem autenticação redireciona ao login');
    $guestPassive = request('GET', $baseUrl . '/passivo', $cookieGuest);
    checkHttp($guestPassive['status'] === 302 && str_contains($guestPassive['headers']['location'] ?? '', '/login'), 'Visitante do Arquivo Passivo é redirecionado ao login');

    $login = request('GET', $baseUrl . '/login', $cookieAdmin);
    $preLoginSession = sessionCookieValue($cookieAdmin);
    checkHttp($login['status'] === 200, 'GET /login', 'HTTP ' . $login['status'] . ' ' . mb_substr(strip_tags($login['body']), 0, 180));
    checkHttp(
        str_contains($login['body'], 'assets/image/logo_escola.png') && str_contains($login['body'], 'rel="icon"'),
        'Login exibe logo institucional e favicon estático'
    );
    checkHttp(isset($login['headers']['x-request-id']), 'Identificador de requisição');
    checkHttp(!str_contains($login['headers']['content-security-policy'] ?? '', 'unsafe-inline'), 'CSP sem unsafe-inline');
    checkHttp(!isset($login['headers']['strict-transport-security']), 'HSTS ausente em HTTP direto');

    $invalid = request('POST', $baseUrl . '/login/entrar', $cookieAdmin, [
        '_csrf_token' => csrf($login['body']),
        'email' => 'admin@example.test',
        'senha' => 'valor de teste incorreto',
    ]);
    checkHttp($invalid['status'] === 422 && str_contains($invalid['body'], 'E-mail ou senha inválidos'), 'Login inválido genérico');

    $login = request('GET', $baseUrl . '/login', $cookieAdmin);
    $valid = request('POST', $baseUrl . '/login/entrar', $cookieAdmin, [
        '_csrf_token' => csrf($login['body']),
        'email' => 'ADMIN@example.test',
        'senha' => $temporaryPassword,
    ]);
    checkHttp($valid['status'] === 302 && str_contains($valid['headers']['location'] ?? '', '/senha/alterar'), 'Login temporário exige troca');
    checkHttp($preLoginSession !== '' && sessionCookieValue($cookieAdmin) !== $preLoginSession, 'Identificador de sessão regenerado no login');

    $blockedDashboard = request('GET', $baseUrl . '/dashboard', $cookieAdmin);
    checkHttp($blockedDashboard['status'] === 302 && str_contains($blockedDashboard['headers']['location'] ?? '', '/senha/alterar'), 'Dashboard bloqueado até troca');

    $passwordPage = request('GET', $baseUrl . '/senha/alterar', $cookieAdmin);
    $changed = request('POST', $baseUrl . '/senha/alterar', $cookieAdmin, [
        '_csrf_token' => csrf($passwordPage['body']),
        'senha_atual' => $temporaryPassword,
        'nova_senha' => $permanentPassword,
        'confirmar_senha' => $permanentPassword,
    ]);
    checkHttp($changed['status'] === 302 && str_contains($changed['headers']['location'] ?? '', '/login'), 'Troca obrigatória força novo login');

    $login = request('GET', $baseUrl . '/login', $cookieAdmin);
    $valid = request('POST', $baseUrl . '/login/entrar', $cookieAdmin, [
        '_csrf_token' => csrf($login['body']),
        'email' => 'admin@example.test',
        'senha' => $permanentPassword,
    ]);
    checkHttp($valid['status'] === 302 && str_contains($valid['headers']['location'] ?? '', '/dashboard'), 'Login com senha definitiva');

    $dashboard = request('GET', $baseUrl . '/dashboard', $cookieAdmin);
    checkHttp(
        $dashboard['status'] === 200
        && str_contains($dashboard['body'], 'Alunos ativos')
        && str_contains($dashboard['body'], 'Alunos Sem DVA')
        && str_contains($dashboard['body'], 'assets/css/dashboard.css')
        && str_contains($dashboard['body'], 'assets/image/logo_escola.png')
        && str_contains($dashboard['body'], 'aria-current="page"'),
        'Dashboard exibe os indicadores dos alunos e DVAs'
    );

    foreach (['contrato','estoque','relatorio','relatorio/csv','relatorio/pdf'] as $moduleFivePath) {
        $guest = request('GET', $baseUrl . '/' . $moduleFivePath, $cookieGuest);
        checkHttp($guest['status'] === 302 && str_contains($guest['headers']['location'] ?? '', '/login'), 'Visitante bloqueado em ' . $moduleFivePath);
    }
    $orderFixtureDb = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $orderFixtureDb->exec("INSERT INTO lista_fornecedores(nome) VALUES('Papelaria HTTP de teste')");
    $httpOrderSupplier = (int)$orderFixtureDb->lastInsertId();
    $paperCatalog = seedHttpCatalogProduct($orderFixtureDb,$httpOrderSupplier,'Papel','UN','Marca A');
    $pencilCatalog = seedHttpCatalogProduct($orderFixtureDb,$httpOrderSupplier,'Lápis','UN');
    $orderFixtureDb = null;
    $contractForm = request('GET', $baseUrl . '/contrato/criar', $cookieAdmin);
    checkHttp($contractForm['status'] === 200, 'Formulário de contrato autenticado');
    $contractCreated = request('POST', $baseUrl . '/contrato/criar', $cookieAdmin, [
        '_csrf_token' => csrf($contractForm['body']),
        '_request_token' => hiddenValue($contractForm['body'], '_request_token', 32), 'titulo' => 'Contrato HTTP', 'valor' => '100,00', 'fornecedor' => (string)$httpOrderSupplier,
    ]);
    preg_match('#/contrato/detalhes/([0-9]+)#', $contractCreated['headers']['location'] ?? '', $contractMatch);
    checkHttp($contractCreated['status'] === 302 && isset($contractMatch[1]), 'Cadastro HTTP de contrato');
    $contractId = (int)$contractMatch[1];
    $contractDetails = request('GET', $baseUrl . '/contrato/detalhes/' . $contractId, $cookieAdmin);
    checkHttp($contractDetails['status'] === 200 && str_contains($contractDetails['body'], 'Contrato HTTP'), 'Detalhes HTTP de contrato');
    checkHttp(request('GET', $baseUrl . '/contrato/detalhes/999999', $cookieAdmin)['status'] === 404, 'Contrato inexistente retorna 404');
    checkHttp(request('GET', $baseUrl . '/contrato/detalhes/invalido', $cookieAdmin)['status'] === 404, 'ID malformado retorna 404');
    checkHttp(request('GET', $baseUrl . '/contrato/historico/999999', $cookieAdmin)['status'] === 404, 'Produto inexistente retorna 404');
    checkHttp(request('GET', $baseUrl . '/contrato/imprimir/' . $contractId . '?folha=999999', $cookieAdmin)['status'] === 404, 'Folha de outro contrato é recusada na impressão');
    $completeForm = request('GET', $baseUrl . '/contrato/criar', $cookieAdmin);
    $complete = request('POST', $baseUrl . '/contrato/criar', $cookieAdmin, [
        '_csrf_token' => csrf($completeForm['body']),
        '_request_token' => hiddenValue($completeForm['body'], '_request_token', 32), 'titulo' => 'Contrato completo HTTP', 'valor' => '40,00', 'fornecedor' => (string)$httpOrderSupplier,
        'folhas' => [
            ['observacao' => 'Primeira', 'produtos' => [['catalogo'=>(string)$paperCatalog, 'quantidade' => '2', 'preco' => '5,00']]],
            ['observacao' => 'Segunda', 'produtos' => [['catalogo'=>(string)$pencilCatalog, 'quantidade' => '1', 'preco' => '8,00']]],
        ],
    ]);
    preg_match('#/contrato/detalhes/([0-9]+)#', $complete['headers']['location'] ?? '', $completeMatch);
    checkHttp($complete['status'] === 302 && isset($completeMatch[1]), 'Cadastro HTTP de contrato com duas folhas e produtos');
    $completeDetails = request('GET', $baseUrl . '/contrato/detalhes/' . $completeMatch[1], $cookieAdmin);
    checkHttp($completeDetails['status'] === 200 && str_contains($completeDetails['body'], 'Nota 2') && str_contains($completeDetails['body'], 'Lápis'), 'Cadastro completo aparece nos detalhes');
    checkHttp(str_contains($completeDetails['body'], 'contract-print-link') && str_contains($completeDetails['body'], 'billing-note-') && str_contains($completeDetails['body'], 'Faturamento'), 'Detalhes expõem impressão e faturamento por nota');
    $printOrder = request('GET', $baseUrl . '/contrato/imprimir/' . $completeMatch[1], $cookieAdmin);
    checkHttp($printOrder['status'] === 200 && str_contains($printOrder['body'], 'data-auto-print') && str_contains($printOrder['body'], 'Nota 1') && str_contains($printOrder['body'], 'Nota 2') && str_contains($printOrder['body'], 'R$ 18,00'), 'Impressão do pedido mostra todas as notas e o total em itens');
    $deletedContract = request('POST', $baseUrl . '/contrato/excluir/' . $contractId, $cookieAdmin, [
        '_csrf_token' => csrf($contractDetails['body']), 'revisao' => '1', 'confirmar' => '1',
    ]);
    checkHttp($deletedContract['status'] === 302, 'Exclusão lógica HTTP de contrato');
    $deletedList = listRequest($baseUrl, 'contrato', $cookieAdmin, ['situacao'=>'excluidos','busca'=>'Contrato HTTP']);
    checkHttp($deletedList['status'] === 200 && str_contains($deletedList['body'], 'Contrato HTTP') && str_contains($deletedList['body'], 'excluído'), 'Contrato excluído localizado pela busca');
    checkHttp(request('GET', $baseUrl . '/contrato/editar/' . $contractId, $cookieAdmin)['status'] === 404, 'Contrato excluído não oferece edição');
    $reportPdf = request('GET', $baseUrl . '/relatorio/pdf', $cookieAdmin);
    checkHttp($reportPdf['status'] === 200 && str_starts_with($reportPdf['body'], '%PDF-'), 'PDF de relatório válido');
    checkHttp(str_starts_with($reportPdf['headers']['content-disposition'] ?? '', 'inline;')
        && str_contains($reportPdf['headers']['content-type'] ?? '', 'application/pdf')
        && str_contains($reportPdf['headers']['cache-control'] ?? '', 'no-store'), 'PDF permite visualização no navegador sem cache dos dados');
    $reportPdfPage = request('GET', $baseUrl . '/relatorio', $cookieAdmin);
    $reportPdfDownload = request('POST', $baseUrl . '/relatorio/pdf', $cookieAdmin, ['_csrf_token'=>csrf($reportPdfPage['body']),'baixar'=>'1','ativo'=>'1']);
    checkHttp($reportPdfDownload['status'] === 200 && str_starts_with($reportPdfDownload['body'], '%PDF-')
        && str_starts_with($reportPdfDownload['headers']['content-disposition'] ?? '', 'attachment;'), 'Download explícito do relatório PDF continua disponível');
    $reportPage = request('GET', $baseUrl . '/relatorio', $cookieAdmin);
    checkHttp(str_contains($reportPage['body'], 'target="_blank" rel="noopener"')
        && str_contains($reportPage['body'], 'Visualizar PDF') && str_contains($reportPage['body'], 'Baixar PDF'), 'Gerador oferece visualização em nova aba e download separado');
    $reportCsv = request('GET', $baseUrl . '/relatorio/csv', $cookieAdmin);
    checkHttp($reportCsv['status'] === 200 && str_starts_with($reportCsv['body'], "\xEF\xBB\xBF"), 'CSV de relatório com BOM UTF-8');
    checkHttp(str_starts_with($reportCsv['headers']['content-disposition'] ?? '', 'attachment;'), 'CSV continua sendo baixado');

    $createPage = request('GET', $baseUrl . '/usuario/criar', $cookieAdmin);
    $employeeTemporaryPassword = 'Inicial funcionário HTTP 2026!';
    $createdUser = request('POST', $baseUrl . '/usuario/criar', $cookieAdmin, [
        '_csrf_token' => csrf($createPage['body']),
        'nome' => 'Funcionário HTTP',
        'email' => 'employee@example.test',
        'tipo' => 'funcionario',
        'senha' => $employeeTemporaryPassword,
        'confirmar_senha' => $employeeTemporaryPassword,
        'recebe_alertas_dva' => '1',
    ]);
    checkHttp($createdUser['status'] === 302 && str_contains($createdUser['headers']['location'] ?? '', '/usuario'), 'Criação administrativa de usuário');
    $employeeAlertsList = listRequest($baseUrl, 'usuario', $cookieAdmin, ['q'=>'employee@example.test']);
    checkHttp($employeeAlertsList['status'] === 200 && str_contains($employeeAlertsList['body'], 'Funcionário HTTP')
        && str_contains($employeeAlertsList['body'], '>Habilitados</span>'), 'Funcionário cadastrado com opt-in aparece com alertas DVA habilitados');

    $editPage = request('GET', $baseUrl . '/usuario/editar/2', $cookieAdmin);
    $editedUser = request('POST', $baseUrl . '/usuario/editar/2', $cookieAdmin, [
        '_csrf_token' => csrf($editPage['body']),
        'nome' => 'Funcionário HTTP Editado',
        'email' => 'employee@example.test',
        'tipo' => 'funcionario',
        'senha' => '',
        'confirmar_senha' => '',
    ]);
    checkHttp($editedUser['status'] === 302, 'Edição administrativa de usuário');
    $employeeAlertsList = listRequest($baseUrl, 'usuario', $cookieAdmin, ['q'=>'employee@example.test']);
    checkHttp($employeeAlertsList['status'] === 200 && str_contains($employeeAlertsList['body'], 'Funcionário HTTP Editado')
        && str_contains($employeeAlertsList['body'], '>Desabilitados</span>'), 'Desmarcar alertas na edição desabilita o resumo para o funcionário');

    $classPage = request('GET', $baseUrl . '/turma/criar', $cookieAdmin);
    $createdClass = request('POST', $baseUrl . '/turma/criar', $cookieAdmin, [
        '_csrf_token' => csrf($classPage['body']),
        'nome_turma' => 'Turma Álvares',
        'ano_letivo' => date('Y'),
    ]);
    checkHttp($createdClass['status'] === 302 && str_contains($createdClass['headers']['location'] ?? '', '/turma'), 'Criação administrativa de turma');

    $classPage = request('GET', $baseUrl . '/turma/criar', $cookieAdmin);
    $duplicateClass = request('POST', $baseUrl . '/turma/criar', $cookieAdmin, [
        '_csrf_token' => csrf($classPage['body']),
        'nome_turma' => "TURMA A\u{0301}LVARES",
        'ano_letivo' => date('Y'),
    ]);
    checkHttp(
        $duplicateClass['status'] === 422 && str_contains($duplicateClass['body'], 'Já existe uma turma'),
        'Unicidade de turma reconhece caixa acentuada e NFC equivalente'
    );

    $studentPage = request('GET', $baseUrl . '/aluno/criar', $cookieAdmin);
    $initialExpiration = date('Y-m-d', strtotime('+10 days'));
    $createdStudent = request('POST', $baseUrl . '/aluno/criar', $cookieAdmin, [
        '_request_token' => bin2hex(random_bytes(16)), '_csrf_token' => csrf($studentPage['body']),
        'nome_completo' => 'João HTTP <Seguro>',
        'data_nascimento' => '2011-05-10',
        'id_turma' => '1',
        'telefone_aluno' => '(65) 99999-0000',
        'telefone_responsavel' => '(65) 3333-0000',
        'data_vencimento' => $initialExpiration,
        'observacao' => 'DVA inicial HTTP',
    ]);
    checkHttp($createdStudent['status'] === 302 && str_contains($createdStudent['headers']['location'] ?? '', '/aluno/perfil/1'), 'Cadastro de aluno com DVA inicial');

    $profile = request('GET', $baseUrl . '/aluno/perfil/1', $cookieAdmin);
    checkHttp(
        $profile['status'] === 200
        && str_contains($profile['body'], 'João HTTP &lt;Seguro&gt;')
        && str_contains($profile['body'], 'DVA inicial HTTP')
        && str_contains($profile['body'], 'WhatsApp do aluno')
        && str_contains($profile['body'], 'WhatsApp do responsável'),
        'Perfil do aluno escapa HTML e exibe DVA'
    );
    $unicodeSearch = listRequest($baseUrl, 'aluno', $cookieAdmin, ['q'=>'JOÃO']);
    $canonicalSearch = listRequest($baseUrl, 'aluno', $cookieAdmin, ['q'=>"JOA\u{0303}O"]);
    checkHttp(
        $unicodeSearch['status'] === 200 && str_contains($unicodeSearch['body'], 'João HTTP'),
        'Pesquisa de aluno reconhece caixa acentuada'
    );
    checkHttp(
        $canonicalSearch['status'] === 200 && str_contains($canonicalSearch['body'], 'João HTTP'),
        'Pesquisa de aluno reconhece representação Unicode canônica'
    );

    checkEditRevision($baseUrl . '/aluno/editar/1', $cookieAdmin, $database, 'alunos', [
        'nome_completo' => 'Não deve sobrescrever aluno', 'data_nascimento' => '2011-05-10',
        'id_turma' => '1', 'telefone_aluno' => '65999990000', 'telefone_responsavel' => '6533330000',
    ], false);
    checkEditRevision($baseUrl . '/turma/editar/1', $cookieAdmin, $database, 'turmas', [
        'nome_turma' => 'Não deve sobrescrever turma', 'ano_letivo' => '2026',
    ], false);
    $studentEdit = request('GET', $baseUrl . '/aluno/editar/1', $cookieAdmin);
    $editedStudent = request('POST', $baseUrl . '/aluno/editar/1', $cookieAdmin, [
        '_csrf_token' => csrf($studentEdit['body']),
        'revisao' => formRevision($studentEdit['body']),
        'nome_completo' => 'Aluno HTTP Editado',
        'data_nascimento' => '2011-05-10',
        'id_turma' => '1',
        'telefone_aluno' => '65999990000',
        'telefone_responsavel' => '6533330000',
    ]);
    checkHttp($editedStudent['status'] === 302, 'Edição do aluno');

    $dvaPage = request('GET', $baseUrl . '/aluno/dva/1', $cookieAdmin);
    $renewedExpiration = date('Y-m-d', strtotime('+20 days'));
    $renewedDva = request('POST', $baseUrl . '/aluno/dva/1', $cookieAdmin, [
        '_csrf_token' => csrf($dvaPage['body']),
        'dva_esperada' => hiddenIntegerValue($dvaPage['body'], 'dva_esperada', true),
        '_request_token' => hiddenValue($dvaPage['body'], '_request_token', 32),
        'data_vencimento' => $renewedExpiration,
        'observacao' => 'Renovação HTTP',
    ]);
    checkHttp($renewedDva['status'] === 302, 'Renovação de DVA');
    $profile = request('GET', $baseUrl . '/aluno/perfil/1', $cookieAdmin);
    checkHttp(str_contains($profile['body'], 'Arquivada') && str_contains($profile['body'], 'Renovação HTTP'), 'Histórico da DVA preservado');

    $dvaFilter = listRequest($baseUrl, 'dva', $cookieAdmin, ['dva'=>'a_vencer']);
    checkHttp($dvaFilter['status'] === 200 && str_contains($dvaFilter['body'], 'Aluno HTTP Editado'), 'Semáforo e filtro de DVA integrados');

    $invalidStudentCsrf = request('POST', $baseUrl . '/aluno/status/1', $cookieAdmin, ['_csrf_token' => 'invalid', 'ativo' => '0']);
    checkHttp($invalidStudentCsrf['status'] === 419, 'CSRF protege alteração de aluno');

    $profile = request('GET', $baseUrl . '/aluno/perfil/1', $cookieAdmin);
    $deactivatedStudent = request('POST', $baseUrl . '/aluno/status/1', $cookieAdmin, [
        '_csrf_token' => csrf($profile['body']),
        'ativo' => '0',
    ]);
    checkHttp($deactivatedStudent['status'] === 302, 'Administrador inativa aluno sem exclusão');

    $passive = request('GET', $baseUrl . '/passivo', $cookieAdmin);
    checkHttp(
        $passive['status'] === 200
        && str_contains($passive['body'], 'Arquivo Passivo')
        && str_contains($passive['body'], 'Caixas do acervo'),
        'Painel do Arquivo Passivo autenticado'
    );
    $passiveCreate = request('GET', $baseUrl . '/passivo/criar', $cookieAdmin);
    checkHttp($passiveCreate['status'] === 200
        && str_contains($passiveCreate['body'], 'Selecionar caixa existente')
        && str_contains($passiveCreate['body'], 'Criar próxima caixa')
        && !str_contains($passiveCreate['body'], 'name="nome_completo"'),
        'Novo Registro solicita a escolha da caixa antes dos dados do aluno');
    $incompletePassive = request('POST', $baseUrl . '/passivo/criar', $cookieAdmin, [
        '_request_token' => bin2hex(random_bytes(16)), '_csrf_token' => csrf($passiveCreate['body']), 'nome_completo' => 'Cadastro sem escolha de caixa',
        'data_nascimento' => '2000-01-01', 'numero' => '', 'caixa' => 'CX-HTTP',
    ]);
    $retainedPassive = request('GET', $baseUrl . '/passivo/criar', $cookieAdmin);
    $verification = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    checkHttp($incompletePassive['status'] === 302
        && str_ends_with($incompletePassive['headers']['location'] ?? '', '/passivo/criar')
        && str_contains($retainedPassive['body'], 'Escolha uma caixa existente ou uma nova caixa')
        && (int) $verification->query('SELECT COUNT(*) FROM alunos_passivo')->fetchColumn() === 0,
        'Servidor rejeita escolha ausente por PRG e não grava');
    $passiveStudentForm = request('GET', $baseUrl . '/passivo/criar?tipo_caixa=nova', $cookieAdmin);
    checkHttp($passiveStudentForm['status'] === 200
        && str_contains($passiveStudentForm['body'], 'name="nome_completo"')
        && str_contains($passiveStudentForm['body'], 'value="Cadastro sem escolha de caixa"')
        && !str_contains($passiveStudentForm['body'], 'name="numero"'),
        'Escolha de próxima caixa conserva dados informados e libera cadastro com número automático');
    $passiveCreated = request('POST', $baseUrl . '/passivo/criar', $cookieAdmin, [
        '_request_token' => bin2hex(random_bytes(16)), '_csrf_token' => csrf($passiveStudentForm['body']),
        'nome_completo' => 'Jose HTTP Passivo',
        'data_nascimento' => '2000-01-01',
        'tipo_caixa' => 'nova',
    ]);
    checkHttp(
        $passiveCreated['status'] === 302 && str_contains($passiveCreated['headers']['location'] ?? '', '/passivo/detalhes/1')
        && $verification->query('SELECT caixa FROM alunos_passivo WHERE id = 1')->fetchColumn() === '1'
        && $verification->query('SELECT numero FROM alunos_passivo WHERE id = 1')->fetchColumn() === '1',
        'Cadastro PRG cria primeira caixa e atribui primeiro número automaticamente'
    );
    // Retain the historical fixture name used by the edit/import/export scenarios below.
    $verification->exec("UPDATE alunos_passivo SET caixa = 'CX-HTTP', caixa_normalizada = 'cx-http' WHERE id = 1");
    $passiveSearch = listRequest($baseUrl, 'passivo', $cookieAdmin, ['q'=>'Jose']);
    checkHttp($passiveSearch['status'] === 200 && str_contains($passiveSearch['body'], 'Jose HTTP Passivo'), 'Busca global do Arquivo Passivo');
    checkHttp(request('GET', $baseUrl . '/passivo/detalhes/999999', $cookieAdmin)['status'] === 404, 'ID passivo inexistente retorna 404');

    // Simula um registro histórico no banco descartável do ensaio.
    checkEditRevision($baseUrl . '/passivo/editar/1', $cookieAdmin, $database, 'alunos_passivo', [
        'nome_completo' => 'Não deve sobrescrever arquivo', 'data_nascimento' => '2000-01-01', 'caixa' => 'CX-HTTP', 'numero' => '1',
    ], true);
    $verification->exec('UPDATE alunos_passivo SET numero = NULL, numero_normalizado = NULL, localizacao_pendente = 1 WHERE id = 1');
    $pendingEdit = request('GET', $baseUrl . '/passivo/editar/1', $cookieAdmin);
    checkHttp(preg_match('/<input[^>]+id="numero"[^>]+required/', $pendingEdit['body']) !== 1
        && str_contains($pendingEdit['body'], 'Localização pendente'), 'Interface permite editar legado sem inventar posição');
    $pendingSaved = request('POST', $baseUrl . '/passivo/editar/1', $cookieAdmin, [
        'revisao' => formRevision($pendingEdit['body']),
        '_csrf_token' => csrf($pendingEdit['body']), 'nome_completo' => 'Jose HTTP Passivo',
        'data_nascimento' => '2000-01-01', 'numero' => '', 'caixa' => 'CX-HTTP',
    ]);
    $pendingList = listRequest($baseUrl, 'passivo', $cookieAdmin, ['localizacao'=>'pendente']);
    $pendingExport = request('POST', $baseUrl . '/passivo/exportar', $cookieAdmin, [
        '_csrf_token' => csrf($pendingList['body']), 'caixa' => 'CX-HTTP',
    ]);
    checkHttp($pendingSaved['status'] === 302
        && $verification->query('SELECT numero FROM alunos_passivo WHERE id = 1')->fetchColumn() === null
        && (int) $verification->query('SELECT localizacao_pendente FROM alunos_passivo WHERE id = 1')->fetchColumn() === 1
        && str_contains($pendingList['body'], 'Jose HTTP Passivo') && str_contains($pendingList['body'], 'Localização pendente')
        && str_contains($pendingExport['body'], '[Localização pendente]'),
        'Edição histórica preserva posição vazia e pendência aparece em filtro e exportação');

    checkHttp($verification->query('SELECT numero FROM alunos_passivo WHERE id = 1')->fetchColumn() === null,
        'Consulta preserva posição histórica pendente sem renumeração manual');

    $passiveEdit = request('GET', $baseUrl . '/passivo/editar/1', $cookieAdmin);
    $passiveEdited = request('POST', $baseUrl . '/passivo/editar/1', $cookieAdmin, [
        '_csrf_token' => csrf($passiveEdit['body']),
        'revisao' => formRevision($passiveEdit['body']),
        'nome_completo' => 'Jose HTTP Passivo Editado',
        'data_nascimento' => '2000-01-01',
        'numero' => '7',
        'caixa' => 'CX-HTTP',
    ]);
    checkHttp($passiveEdited['status'] === 302, 'Edição PRG do Arquivo Passivo');

    $verification = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $passiveCountBeforeArchiveGet = (int) $verification->query('SELECT COUNT(*) FROM alunos_passivo')->fetchColumn();
    $archiveStudent = request('GET', $baseUrl . '/aluno/arquivar/1', $cookieAdmin);
    $passiveCountAfterArchiveGet = (int) $verification->query('SELECT COUNT(*) FROM alunos_passivo')->fetchColumn();
    checkHttp(
        $archiveStudent['status'] === 200 && $passiveCountAfterArchiveGet === $passiveCountBeforeArchiveGet,
        'GET de arquivamento exibe formulário sem alterar o acervo'
    );
    checkHttp(preg_match('/<input[^>]+id="archive-number"[^>]+required/', $archiveStudent['body']) === 1,
        'Interface de arquivamento individual exige posição');
    $incompleteArchive = request('POST', $baseUrl . '/aluno/arquivar/1', $cookieAdmin, [
        '_csrf_token' => csrf($archiveStudent['body']), 'caixa' => 'CX-ALUNO', 'numero' => '', 'confirmar' => '1',
    ]);
    checkHttp($incompleteArchive['status'] === 302
        && str_ends_with($incompleteArchive['headers']['location'] ?? '', '/aluno/arquivar/1')
        && (int) $verification->query('SELECT COUNT(*) FROM alunos_passivo')->fetchColumn() === $passiveCountBeforeArchiveGet,
        'Arquivamento individual rejeita posição vazia sem alterar acervo');
    $verification = null;
    $archivedStudent = request('POST', $baseUrl . '/aluno/arquivar/1', $cookieAdmin, [
        '_csrf_token' => csrf($archiveStudent['body']),
        'caixa' => 'CX-ALUNO',
        'numero' => '1',
        'confirmar' => '1',
    ]);
    checkHttp(
        $archivedStudent['status'] === 302 && str_contains($archivedStudent['headers']['location'] ?? '', '/passivo/detalhes/2'),
        'Aluno inativo enviado explicitamente ao Arquivo Passivo'
    );
    $profileAfterArchive = request('GET', $baseUrl . '/aluno/perfil/1', $cookieAdmin);
    checkHttp(
        $profileAfterArchive['status'] === 200 && str_contains($profileAfterArchive['body'], 'Renova'),
        'Envio ao passivo preserva aluno e histórico de DVA'
    );

    $passiveDetails = request('GET', $baseUrl . '/passivo/detalhes/1', $cookieAdmin);
    $invalidPassiveCsrf = request('POST', $baseUrl . '/passivo/status/1', $cookieAdmin, ['_csrf_token' => 'invalid', 'ativo' => '0']);
    checkHttp($invalidPassiveCsrf['status'] === 419, 'CSRF protege inativação do passivo');
    $passiveDeactivated = request('POST', $baseUrl . '/passivo/excluir/1', $cookieAdmin, [
        '_csrf_token' => csrf($passiveDetails['body']),
        'ativo' => '0',
    ]);
    checkHttp($passiveDeactivated['status'] === 302, 'Inativação lógica do passivo');
    $inactiveDetails = request('GET', $baseUrl . '/passivo/detalhes/1', $cookieAdmin);
    $passiveRestored = request('POST', $baseUrl . '/passivo/status/1', $cookieAdmin, [
        '_csrf_token' => csrf($inactiveDetails['body']),
        'ativo' => '1',
    ]);
    checkHttp($passiveRestored['status'] === 302, 'Restauração do passivo');

    $formulaCreatePage = request('GET', $baseUrl . '/passivo/criar?tipo_caixa=existente&caixa=CX-HTTP', $cookieAdmin);
    $formulaCreated = request('POST', $baseUrl . '/passivo/criar', $cookieAdmin, [
        '_request_token' => bin2hex(random_bytes(16)), '_csrf_token' => csrf($formulaCreatePage['body']),
        'nome_completo' => '=2+2',
        'data_nascimento' => '',
        'tipo_caixa' => 'existente',
        'caixa' => 'CX-HTTP',
    ]);
    checkHttp($formulaCreated['status'] === 302, 'Cadastro de valor para proteção de fórmula na exportação');

    $tools = listRequest($baseUrl, 'passivo', $cookieAdmin, ['caixa'=>'CX-HTTP']);
    $invalidExportCsrf = request('POST', $baseUrl . '/passivo/exportar', $cookieAdmin, [
        '_csrf_token' => 'invalid',
        'caixa' => 'CX-HTTP',
    ]);
    checkHttp($invalidExportCsrf['status'] === 419, 'Exportação TXT exige CSRF válido');
    $exported = request('POST', $baseUrl . '/passivo/exportar', $cookieAdmin, [
        '_csrf_token' => csrf($tools['body']),
        'caixa' => 'CX-HTTP',
    ]);
    checkHttp(
        $exported['status'] === 200
        && str_contains($exported['body'], '3 - Jose HTTP Passivo Editado')
        && str_contains($exported['body'], "2 - '=2+2")
        && str_starts_with($exported['headers']['content-type'] ?? '', 'text/plain; charset=UTF-8')
        && ($exported['headers']['x-content-type-options'] ?? '') === 'nosniff'
        && str_contains($exported['headers']['cache-control'] ?? '', 'no-store')
        && str_contains($exported['headers']['content-disposition'] ?? '', 'listagem-caixa-cx-http.txt'),
        'Exportação TXT usa conteúdo e headers seguros'
    );

    $importPage = request('GET', $baseUrl . '/passivo/importar', $cookieAdmin);
    checkHttp(
        $importPage['status'] === 200
        && str_contains($importPage['body'], 'href="' . $baseUrl . '/assets/modelos/arquivo-passivo.csv"')
        && str_contains($importPage['body'], 'download="modelo-arquivo-passivo.csv"'),
        'Importação oferece download do modelo CSV'
    );
    $importTemplate = request('GET', $baseUrl . '/assets/modelos/arquivo-passivo.csv', $cookieAdmin);
    checkHttp(
        $importTemplate['status'] === 200
        && str_starts_with($importTemplate['body'], "\xEF\xBB\xBF")
        && trim(substr($importTemplate['body'], 3)) === 'Nome;Data;Numero;Caixa',
        'Modelo baixado usa UTF-8 com BOM, quatro colunas e nenhum registro de exemplo'
    );
    $csvPath = $tempRoot . DIRECTORY_SEPARATOR . 'passivo-http.csv';
    file_put_contents($csvPath, $importTemplate['body'] . "CSV HTTP;2001-02-03;1;CX-CSV\r\nCSV sem posição;2001-02-03;;CX-CSV\r\n"
        . str_repeat("Outra linha inválida;2001-02-03;;CX-CSV\r\n", 50));
    $importPreview = requestMultipart($baseUrl . '/passivo/importar/preview', $cookieAdmin, [
        '_csrf_token' => csrf($importPage['body']),
        'arquivo_csv' => new CURLFile($csvPath, 'text/csv', 'passivo.csv'),
    ]);
    checkHttp($importPreview['status'] === 302 && str_contains($importPreview['headers']['location'] ?? '', 'preview='), 'Upload CSV gera prévia sem persistir');
    $importLocation = $importPreview['headers']['location'] ?? '';
    $importConfirmationPage = request('GET', str_starts_with($importLocation, 'http') ? $importLocation : $baseUrl . $importLocation, $cookieAdmin);
    checkHttp(str_contains($importConfirmationPage['body'], 'Informe uma posição válida'), 'Prévia CSV identifica posição vazia como inválida');
    checkHttp(str_contains($importConfirmationPage['body'], 'Exibindo 50 de 51 ocorrências'),
        'Prévia CSV indica quando há mais ocorrências que as exibidas');
    $importConfirmed = request('POST', $baseUrl . '/passivo/importar/confirmar', $cookieAdmin, [
        '_csrf_token' => csrf($importConfirmationPage['body']),
        'preview_token' => hiddenValue($importConfirmationPage['body'], 'preview_token'),
    ]);
    checkHttp($importConfirmed['status'] === 302, 'Importação CSV aditiva confirmada');
    $csvSearch = listRequest($baseUrl, 'passivo', $cookieAdmin, ['caixa'=>'CX-CSV']);
    checkHttp($csvSearch['status'] === 200 && str_contains($csvSearch['body'], 'CSV HTTP')
        && !str_contains($csvSearch['body'], 'CSV sem posição'), 'CSV confirmado importa completos e rejeita linha sem posição');
    $passiveStatusGet = request('GET', $baseUrl . '/passivo/status/1', $cookieAdmin);
    checkHttp(
        $passiveStatusGet['status'] === 405 && ($passiveStatusGet['headers']['allow'] ?? '') === 'POST',
        'GET não altera situação e retorna 405 com Allow'
    );
    foreach ([
        '/passivo/importar/preview' => 'prévia de importação',
        '/passivo/importar/confirmar' => 'confirmação de importação',
        '/passivo/exportar' => 'exportação',
    ] as $path => $operation) {
        $getMutation = request('GET', $baseUrl . $path, $cookieAdmin);
        checkHttp(
            $getMutation['status'] === 405 && ($getMutation['headers']['allow'] ?? '') === 'POST',
            "GET não executa {$operation} e retorna Allow"
        );
    }
    $missingStatus = request('POST', $baseUrl . '/passivo/status/999999', $cookieAdmin, [
        '_csrf_token' => csrf($passiveDetails['body']),
        'ativo' => '0',
    ]);
    checkHttp($missingStatus['status'] === 404, 'Alteração de ID passivo inexistente retorna 404');

    $wrongMethod = request('POST', $baseUrl . '/aluno/perfil/1', $cookieAdmin, ['_csrf_token' => csrf($dashboard['body'])]);
    checkHttp($wrongMethod['status'] === 405 && ($wrongMethod['headers']['allow'] ?? '') === 'GET', 'Método não permitido retorna 405 e Allow');
    checkHttp(request('GET', $baseUrl . '/rota-inexistente', $cookieAdmin)['status'] === 404, 'Rota inexistente retorna 404');
    $spoofed = request('GET', $baseUrl . '/login', $cookieEmployee, [], ['X-Forwarded-Proto: https', 'X-Forwarded-For: 203.0.113.8']);
    checkHttp(!isset($spoofed['headers']['strict-transport-security']), 'Proxy não confiável é ignorado');

    $employeeLogin = request('GET', $baseUrl . '/login', $cookieEmployee);
    $employeeAuth = request('POST', $baseUrl . '/login/entrar', $cookieEmployee, [
        '_csrf_token' => csrf($employeeLogin['body']),
        'email' => 'employee@example.test',
        'senha' => $employeeTemporaryPassword,
    ]);
    checkHttp($employeeAuth['status'] === 302 && str_contains($employeeAuth['headers']['location'] ?? '', '/senha/alterar'), 'Funcionário recebe troca obrigatória');
    $employeePasswordPage = request('GET', $baseUrl . '/senha/alterar', $cookieEmployee);
    $employeePassword = 'Frase funcionário definitiva 2027!';
    $employeeChanged = request('POST', $baseUrl . '/senha/alterar', $cookieEmployee, [
        '_csrf_token' => csrf($employeePasswordPage['body']),
        'senha_atual' => $employeeTemporaryPassword,
        'nova_senha' => $employeePassword,
        'confirmar_senha' => $employeePassword,
    ]);
    checkHttp($employeeChanged['status'] === 302, 'Funcionário altera senha temporária');
    $employeeLogin = request('GET', $baseUrl . '/login', $cookieEmployee);
    $employeeAuth = request('POST', $baseUrl . '/login/entrar', $cookieEmployee, [
        '_csrf_token' => csrf($employeeLogin['body']),
        'email' => 'employee@example.test',
        'senha' => $employeePassword,
    ]);
    checkHttp($employeeAuth['status'] === 302 && str_contains($employeeAuth['headers']['location'] ?? '', '/dashboard'), 'Login de funcionário com senha definitiva');
    checkHttp(request('GET', $baseUrl . '/usuario', $cookieEmployee)['status'] === 403, 'Funcionário recebe 403 em rota administrativa');
    checkHttp(request('GET', $baseUrl . '/aluno', $cookieEmployee)['status'] === 200, 'Funcionário autenticado consulta alunos');
    require __DIR__ . '/http-privacy-policy.php';
    checkHttp(
        request('POST', $baseUrl . '/aluno/status/1', $cookieEmployee, ['_csrf_token' => 'irrelevante', 'ativo' => '1'])['status'] === 403,
        'Funcionário recebe 403 ao tentar reativar aluno'
    );
    checkHttp(request('GET', $baseUrl . '/turma', $cookieEmployee)['status'] === 403, 'Funcionário não gerencia turmas');

    $employeePassive = listRequest($baseUrl, 'passivo', $cookieEmployee, ['q'=>'HTTP','caixa'=>'CX-HTTP','ativo'=>'todos']);
    checkHttp($employeePassive['status'] === 200 && str_contains($employeePassive['body'], 'Jose HTTP Passivo Editado'), 'Funcionário consulta, pesquisa e filtra o Arquivo Passivo');
    checkHttp(request('GET', $baseUrl . '/passivo/detalhes/1', $cookieEmployee)['status'] === 200, 'Funcionário detalha registro passivo');

    $employeeCreatePage = request('GET', $baseUrl . '/passivo/criar?tipo_caixa=nova', $cookieEmployee);
    checkHttp($employeeCreatePage['status'] === 200, 'Funcionário acessa cadastro passivo');
    $employeeCreated = request('POST', $baseUrl . '/passivo/criar', $cookieEmployee, [
        '_request_token' => bin2hex(random_bytes(16)), '_csrf_token' => csrf($employeeCreatePage['body']),
        'nome_completo' => 'Funcionário HTTP Passivo',
        'data_nascimento' => '2002-03-04',
        'tipo_caixa' => 'nova',
    ]);
    $employeeCreatedLocation = $employeeCreated['headers']['location'] ?? '';
    $employeePassiveId = preg_match('#/passivo/detalhes/(\d+)$#', $employeeCreatedLocation, $employeeIdMatch) === 1
        ? (int) $employeeIdMatch[1]
        : 0;
    checkHttp($employeeCreated['status'] === 302 && $employeePassiveId > 0, 'Funcionário cadastra registro passivo');

    $employeeEditPage = request('GET', $baseUrl . '/passivo/editar/' . $employeePassiveId, $cookieEmployee);
    checkHttp($employeeEditPage['status'] === 200, 'Funcionário acessa edição passiva');
    $employeeEdited = request('POST', $baseUrl . '/passivo/editar/' . $employeePassiveId, $cookieEmployee, [
        '_csrf_token' => csrf($employeeEditPage['body']),
        'revisao' => formRevision($employeeEditPage['body']),
        'nome_completo' => 'Funcionário HTTP Editado',
        'data_nascimento' => '2002-03-04',
        'numero' => '2',
        'caixa' => 'CX-FUNC',
    ]);
    checkHttp($employeeEdited['status'] === 302, 'Funcionário edita registro passivo');

    $employeeExport = request('POST', $baseUrl . '/passivo/exportar', $cookieEmployee, [
        '_csrf_token' => csrf($employeePassive['body']),
        'caixa' => 'CX-FUNC',
    ]);
    checkHttp(
        $employeeExport['status'] === 403 && !str_contains($employeeExport['body'], '2 - Funcionário HTTP Editado'),
        'Funcionário sem concessão não exporta TXT mesmo com POST e CSRF'
    );

    $employeeCsrf = csrf($employeePassive['body']);
    $verification = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $beforeDeletion = $verification->query('SELECT * FROM alunos_passivo WHERE id = ' . $employeePassiveId)->fetch(PDO::FETCH_ASSOC);
    $employeeDetails = request('GET', $baseUrl . '/passivo/detalhes/' . $employeePassiveId, $cookieEmployee);
    checkHttp(
        str_contains($employeeDetails['body'], '/passivo/excluir/' . $employeePassiveId)
        && str_contains($employeePassive['body'], '/passivo/inativos')
        && !str_contains($employeePassive['body'], 'href="' . $baseUrl . '/passivo/importar"')
        && !str_contains($employeePassive['body'], 'href="' . $baseUrl . '/passivo/ferramentas"'),
        'Interface do funcionário permite excluir e consultar excluídos, mantendo ferramentas administrativas ocultas'
    );
    foreach (['GET', 'POST'] as $method) {
        $guestDeletion = request($method, $baseUrl . ($method === 'GET' ? '/passivo/inativos' : '/passivo/excluir/' . $employeePassiveId), $cookieGuest);
        checkHttp($guestDeletion['status'] === 302 && str_contains($guestDeletion['headers']['location'] ?? '', '/login'), 'Visitante bloqueado no fluxo de exclusão: ' . $method);
    }
    $getDeletion = request('GET', $baseUrl . '/passivo/excluir/' . $employeePassiveId, $cookieEmployee);
    checkHttp($getDeletion['status'] === 405 && ($getDeletion['headers']['allow'] ?? '') === 'POST', 'GET não executa exclusão lógica');
    checkHttp(request('POST', $baseUrl . '/passivo/excluir/' . $employeePassiveId, $cookieEmployee, ['_csrf_token' => 'invalid'])['status'] === 419, 'CSRF inválido bloqueia exclusão pelo funcionário');
    checkHttp($beforeDeletion === $verification->query('SELECT * FROM alunos_passivo WHERE id = ' . $employeePassiveId)->fetch(PDO::FETCH_ASSOC), 'Visitante, GET e CSRF inválido não alteram o registro');
    checkHttp(request('POST', $baseUrl . '/passivo/excluir/999999', $cookieEmployee, ['_csrf_token' => $employeeCsrf])['status'] === 404, 'Exclusão de ID inexistente retorna 404');

    // A auditoria obrigatória deve abortar a alteração também pelo fluxo HTTP.
    $verification->exec("CREATE TRIGGER fail_uc004_audit BEFORE INSERT ON security_audit WHEN NEW.action = 'passive.deactivated' BEGIN SELECT RAISE(ABORT, 'forced'); END");
    $failedDeletion = request('POST', $baseUrl . '/passivo/excluir/' . $employeePassiveId, $cookieEmployee, ['_csrf_token' => $employeeCsrf]);
    checkHttp($failedDeletion['status'] === 302 && $beforeDeletion === $verification->query('SELECT * FROM alunos_passivo WHERE id = ' . $employeePassiveId)->fetch(PDO::FETCH_ASSOC), 'Falha na auditoria desfaz integralmente a exclusão HTTP');
    $verification->exec('DROP TRIGGER fail_uc004_audit');

    $employeeDeleted = request('POST', $baseUrl . '/passivo/excluir/' . $employeePassiveId, $cookieEmployee, ['_csrf_token' => $employeeCsrf]);
    $deletedRecord = $verification->query('SELECT * FROM alunos_passivo WHERE id = ' . $employeePassiveId)->fetch(PDO::FETCH_ASSOC);
    checkHttp($employeeDeleted['status'] === 302 && (int) $deletedRecord['ativo'] === 0, 'Funcionário executa exclusão lógica pela URL autorizada');
    foreach (['id', 'nome_completo', 'data_nascimento', 'numero', 'caixa', 'aluno_origem_id', 'criado_em', 'criado_por'] as $field) {
        checkHttp($beforeDeletion[$field] === $deletedRecord[$field], 'Exclusão preserva ' . $field);
    }
    $deletionAudit = $verification->query("SELECT actor_user_id, resource_type, resource_id FROM security_audit WHERE action = 'passive.deactivated' AND result = 'success' AND resource_id = " . $employeePassiveId . ' ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $employeeActorId = (int) $verification->query("SELECT id FROM usuarios WHERE email_lookup = '" . DataProtection::emailIndex('employee@example.test') . "'")->fetchColumn();
    checkHttp($deletionAudit !== false && (int) $deletionAudit['actor_user_id'] === $employeeActorId && (int) $deletedRecord['inativado_por'] === $employeeActorId && $deletionAudit['resource_type'] === 'passive_record', 'Auditoria identifica funcionário, ação e registro excluído');
    $activeSearch = listRequest($baseUrl, 'passivo', $cookieEmployee, ['q'=>'Funcionário HTTP Editado']);
    $deletedSearch = listRequest($baseUrl, 'passivo/inativos', $cookieEmployee, ['caixa'=>'CX-FUNC']);
    checkHttp(!str_contains($activeSearch['body'], 'class="passivo-name"') && str_contains($deletedSearch['body'], 'Funcionário HTTP Editado') && str_contains($deletedSearch['body'], 'value="CX-FUNC" selected'), 'Consultas padrão excluem o registro e consulta histórica mantém a caixa selecionável');
    $deletedDetails = request('GET', $baseUrl . '/passivo/detalhes/' . $employeePassiveId, $cookieEmployee);
    checkHttp($deletedDetails['status'] === 200 && !str_contains($deletedDetails['body'], 'Restaurar registro'), 'Funcionário consulta dados preservados sem ação de restauração');
    $deletedExport = request('POST', $baseUrl . '/passivo/exportar', $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'caixa' => 'CX-FUNC']);
    checkHttp($deletedExport['status'] === 403, 'Exportação de caixa continua protegida sem concessão mesmo quando não há ativos');
    $adminExportPage = request('GET', $baseUrl . '/passivo', $cookieAdmin);
    $adminDeletedExport = request('POST', $baseUrl . '/passivo/exportar', $cookieAdmin, ['_csrf_token'=>csrf($adminExportPage['body']),'caixa'=>'CX-FUNC']);
    checkHttp($adminDeletedExport['status'] === 302, 'Administrador mantém retorno de exportação sem registros ativos');
    $exportFeedback = request('GET', $adminDeletedExport['headers']['location'], $cookieAdmin);
    checkHttp($exportFeedback['status'] === 200 && str_contains($exportFeedback['body'], 'não possui registros ativos'), 'Exportação vazia explica a ausência de registros ativos ao perfil autorizado');
    // Alterar o payload da rota de exclusão nunca pode restaurar um registro.
    request('POST', $baseUrl . '/passivo/excluir/' . $employeePassiveId, $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'ativo' => '1']);
    checkHttp((int) $verification->query('SELECT ativo FROM alunos_passivo WHERE id = ' . $employeePassiveId)->fetchColumn() === 0, 'Payload ativo=1 não amplia permissão de exclusão para restauração');
    $verification = null;
    checkHttp(
        request('POST', $baseUrl . '/passivo/status/1', $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'ativo' => '0'])['status'] === 403,
        'Rota administrativa legada de situação continua protegida; exclusão usa rota específica'
    );
    checkHttp(
        request('POST', $baseUrl . '/passivo/status/1', $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'ativo' => '1'])['status'] === 403,
        'Funcionário não restaura registro pela URL direta'
    );
    checkHttp(request('GET', $baseUrl . '/passivo/importar', $cookieEmployee)['status'] === 403, 'Funcionário não acessa importação CSV');
    checkHttp(
        request('POST', $baseUrl . '/passivo/importar/preview', $cookieEmployee, ['_csrf_token' => $employeeCsrf])['status'] === 403,
        'Funcionário não inicia importação pela URL direta'
    );
    checkHttp(
        request('POST', $baseUrl . '/passivo/importar/confirmar', $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'preview_token' => str_repeat('a', 64)])['status'] === 403,
        'Funcionário não confirma importação pela URL direta'
    );
    checkHttp(request('GET', $baseUrl . '/passivo/ferramentas', $cookieEmployee)['status'] === 404, 'Ferramentas do passivo foram removidas');
    checkHttp(
        request('POST', $baseUrl . '/passivo/ferramentas/enumerar/preview', $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'caixa' => 'CX-HTTP'])['status'] === 404,
        'Rota de prévia de enumeração foi removida'
    );
    checkHttp(
        request('POST', $baseUrl . '/passivo/ferramentas/enumerar/confirmar', $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'preview_token' => str_repeat('b', 64)])['status'] === 404,
        'Rota de confirmação de enumeração foi removida'
    );
    checkHttp(request('GET', $baseUrl . '/aluno/arquivar/1', $cookieEmployee)['status'] === 403, 'Funcionário não acessa envio de aluno ao passivo');
    checkHttp(
        request('POST', $baseUrl . '/aluno/arquivar/1', $cookieEmployee, ['_csrf_token' => $employeeCsrf, 'caixa' => 'X', 'confirmar' => '1'])['status'] === 403,
        'Funcionário não envia aluno ao passivo pela URL direta'
    );

    $audit = request('GET', $baseUrl . '/auditoria', $cookieAdmin);
    checkHttp(
        $audit['status'] === 200
        && str_contains($audit['body'], '<th>Data/Hora</th><th>Usuário</th><th>Ação</th><th>Detalhes</th>')
        && str_contains($audit['body'], 'Login')
        && str_contains($audit['body'], 'Cadastrar Aluno')
        && str_contains($audit['body'], 'Passivo - Cadastrar')
        && str_contains($audit['body'], 'Passivo - Importar CSV'),
        'Auditoria administrativa apresenta ações de todos os módulos em quatro colunas'
    );
    checkHttp(
        str_contains($audit['body'], 'Digite usuário, ação ou detalhe...')
        && str_contains($audit['body'], 'assets/js/auditoria.js')
        && str_contains($audit['body'], 'Administrador HTTP')
        && str_contains($audit['body'], 'Novo aluno:')
        && str_contains($audit['body'], 'Limpar Antigos (&gt; 1 ano)')
        && !str_contains($audit['body'], 'student.created')
        && !str_contains($audit['body'], 'Ver detalhes técnicos'),
        'Auditoria exibe pesquisa única, ações legíveis e detalhes do cadastro'
    );
    checkHttp(request('GET', $baseUrl . '/auditoria', $cookieEmployee)['status'] === 403
        && request('GET', $baseUrl . '/auditoria', $cookieGuest)['status'] === 302,
        'Auditoria com nomes de usuários permanece restrita ao administrador');

    $auditDb = new PDO('sqlite:' . $database, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $auditDb->exec("INSERT INTO security_audit(occurred_at,action,result,request_id,description) VALUES
        (datetime('now','-400 days'),'test.old_audit','success','old-http-audit','Registro antigo fictício.'),
        (date('now','-365 days') || ' 00:00:00','test.boundary_audit','success','boundary-http-audit','Registro limítrofe fictício.')");
    $oldAuditCount = static fn (): int => (int) $auditDb->query("SELECT COUNT(*) FROM security_audit WHERE action='test.old_audit'")->fetchColumn();
    $auditGet = request('GET', $baseUrl . '/auditoria?acao=limpar', $cookieAdmin);
    checkHttp($auditGet['status'] === 200 && $oldAuditCount() === 1, 'Consultar logs não executa limpeza');
    checkHttp(request('POST', $baseUrl . '/auditoria', $cookieEmployee, ['acao' => 'limpar'])['status'] === 403
        && request('POST', $baseUrl . '/auditoria', $cookieGuest, ['acao' => 'limpar'])['status'] === 302
        && $oldAuditCount() === 1, 'Limpeza de logs exige administrador autenticado');
    checkHttp(request('POST', $baseUrl . '/auditoria', $cookieAdmin, ['acao' => 'limpar', '_csrf_token' => 'invalid'])['status'] === 419
        && $oldAuditCount() === 1, 'CSRF inválido preserva os logs antigos');
    checkHttp(request('POST', $baseUrl . '/auditoria', $cookieAdmin, ['acao' => 'invalida', '_csrf_token' => csrf($auditGet['body'])])['status'] === 400
        && $oldAuditCount() === 1, 'Ação inválida não limpa logs');
    $auditDb->exec("CREATE TRIGGER fail_http_audit_cleanup BEFORE INSERT ON security_audit WHEN NEW.action='audit.cleaned' BEGIN SELECT RAISE(ABORT,'forced'); END");
    try {
        $failedCleanup = request('POST', $baseUrl . '/auditoria', $cookieAdmin, ['acao' => 'limpar', '_csrf_token' => csrf($auditGet['body'])]);
        $cleanupPage = request('GET', $baseUrl . '/auditoria', $cookieAdmin);
        checkHttp($failedCleanup['status'] === 302 && $oldAuditCount() === 1
            && str_contains($cleanupPage['body'], 'Não foi possível limpar os logs')
            && !preg_match('/forced|PDOException|SQLSTATE/', $cleanupPage['body']), 'Falha na auditoria desfaz limpeza e retorna mensagem genérica');
    } finally {
        $auditDb->exec('DROP TRIGGER fail_http_audit_cleanup');
    }
    $cleanup = request('POST', $baseUrl . '/auditoria', $cookieAdmin, ['acao' => 'limpar', '_csrf_token' => csrf($cleanupPage['body'])]);
    checkHttp($cleanup['status'] === 302 && str_ends_with($cleanup['headers']['location'] ?? '', '/auditoria')
        && $oldAuditCount() === 0
        && (int) $auditDb->query("SELECT COUNT(*) FROM security_audit WHERE action='test.boundary_audit'")->fetchColumn() === 1
        && (int) $auditDb->query("SELECT COUNT(*) FROM security_audit WHERE action='audit.cleaned' AND actor_user_id=1 AND result='success'")->fetchColumn() === 1,
        'Administrador limpa somente logs antigos e registra a própria operação');
    unset($oldAuditCount);
    $auditDb = null;
    require __DIR__ . '/http-alunos-import.php';
    require __DIR__ . '/http-agenda.php';
    require __DIR__ . '/http-module-grants.php';
    require __DIR__ . '/http-contract-drafts.php';
    require __DIR__ . '/http-stock-actions.php';
    require __DIR__ . '/http-stock-receipts.php';
    require __DIR__ . '/http-stock-catalog.php';
    require __DIR__ . '/http-contract-additives.php';
    require __DIR__ . '/http-certidoes.php';
    require __DIR__ . '/http-passivo-batch.php';
    require __DIR__ . '/http-passivo-automatico.php';
    require __DIR__ . '/http-passivo-paginacao.php';
    require __DIR__ . '/http-passivo-cadastro.php';
    require __DIR__ . '/http-contrato-certidoes.php';
    require __DIR__ . '/http-profile.php';
    require __DIR__ . '/http-user-password.php';
    require __DIR__ . '/http-audit-backups.php';
    require __DIR__ . '/http-security-hardening.php';
    require __DIR__ . '/http-student-class-inputs.php';
    require __DIR__ . '/http-student-movement-edit.php';
    require __DIR__ . '/http-school-links.php';
    require __DIR__ . '/http-usabilidade.php';
    require __DIR__ . '/http-certidao-edit-review.php';
    require __DIR__ . '/http-report-class-years.php';
    require __DIR__ . '/http-auth-audit.php';
    $invalidCsrf = request('POST', $baseUrl . '/login/sair', $cookieAdmin, ['_csrf_token' => 'invalid']);
    checkHttp($invalidCsrf['status'] === 419, 'CSRF inválido retorna 419');
    $adminDashboard = request('GET', $baseUrl . '/dashboard', $cookieAdmin);
    $logout = request('POST', $baseUrl . '/login/sair', $cookieAdmin, ['_csrf_token' => csrf($adminDashboard['body'])]);
    checkHttp($logout['status'] === 302 && str_contains($logout['headers']['location'] ?? '', '/login'), 'Logout válido encerra a sessão');
    $afterLogout = request('GET', $baseUrl . '/dashboard', $cookieAdmin);
    checkHttp($afterLogout['status'] === 302 && str_contains($afterLogout['headers']['location'] ?? '', '/login'), 'Sessão anterior não é reutilizável após logout');

    stopServer($process);
    $productionPort = $port + 1;
    $productionEnvironment = array_merge($baseEnvironment, [
        'APP_ENV' => 'production',
        'APP_URL' => 'https://gse.example.test',
        'APP_ALLOWED_HOSTS' => 'gse.example.test',
        'FORCE_HTTPS' => 'true',
        'TRUSTED_PROXIES' => '127.0.0.1',
    ]);
    $process = startServer($productionPort, $productionEnvironment, $serverOut, $serverError);
    $productionUrl = "http://127.0.0.1:{$productionPort}/login";
    $proxyHeaders = ['Host: gse.example.test', 'X-Forwarded-Proto: https'];
    waitForServer($productionUrl, $cookieProduction, $proxyHeaders);
    $proxiedHttps = request('GET', $productionUrl, $cookieProduction, [], $proxyHeaders);
    checkHttp($proxiedHttps['status'] === 200, 'HTTPS reconhecido atrás de proxy confiável sem loop');
    checkHttp(isset($proxiedHttps['headers']['strict-transport-security']), 'HSTS em HTTPS reconhecido');
    checkHttp(str_contains(strtolower($proxiedHttps['headers']['set-cookie'] ?? ''), 'secure'), 'Cookie Secure em HTTPS');

    $redirect = request('GET', $productionUrl, $cookieProduction, [], ['Host: gse.example.test']);
    checkHttp($redirect['status'] === 308 && str_starts_with($redirect['headers']['location'] ?? '', 'https://gse.example.test'), 'Redirecionamento HTTPS usa APP_URL segura');
    checkHttp(request('GET', $productionUrl, $cookieProduction, [], ['Host: attacker.example.test', 'X-Forwarded-Proto: https'])['status'] === 400, 'Host inválido é recusado');

    stopServer($process);
    $brokenDatabase = $tempRoot . DIRECTORY_SEPARATOR . 'broken.sqlite';
    file_put_contents($brokenDatabase, 'conteudo de teste que nao e sqlite');
    $errorEnvironment = array_merge($productionEnvironment, ['DB_PATH' => $brokenDatabase]);
    $errorPort = $port + 2;
    $process = startServer($errorPort, $errorEnvironment, $serverOut, $serverError);
    $errorUrl = "http://127.0.0.1:{$errorPort}/login";
    waitForServer($errorUrl, $cookieProduction, $proxyHeaders);
    $productionError = request('GET', $errorUrl, $cookieProduction, [], $proxyHeaders);
    checkHttp(
        $productionError['status'] === 500
        && str_contains($productionError['body'], 'temporariamente indisponível')
        && !preg_match('/PDO|SQLite|Stack trace|Fatal error/i', $productionError['body']),
        'Erro de produção usa página 500 genérica sem detalhe técnico'
    );

    fwrite(STDOUT, "HTTP OK ({$checks} verificações).\n");
} catch (Throwable $exception) {
    $failure = $exception;
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    $serverLog = is_file($serverError) ? file_get_contents($serverError) : '';

    if ($serverLog !== '') {
        fwrite(STDERR, "Log do servidor:\n{$serverLog}\n");
    }

    $technicalLogPath = $tempRoot . DIRECTORY_SEPARATOR . 'technical.log';
    $technicalLog = is_file($technicalLogPath) ? file_get_contents($technicalLogPath) : '';

    if ($technicalLog !== '') {
        fwrite(STDERR, "Log técnico:\n{$technicalLog}\n");
    }

} finally {
    stopServer($process);
    gc_collect_cycles();

    if (is_dir($tempRoot)) {
        for ($attempt = 0; $attempt < 10 && is_dir($tempRoot); $attempt++) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($tempRoot, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }

            @rmdir($tempRoot);

            if (is_dir($tempRoot)) {
                usleep(100_000);
            }
        }

        if (is_dir($tempRoot)) {
            fwrite(STDERR, "Aviso: não foi possível remover o diretório temporário {$tempRoot}.\n");
        }
    }
}

if ($failure !== null) {
    exit(1);
}
