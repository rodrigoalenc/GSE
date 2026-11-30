<?php

declare(strict_types=1);

$agendaUrl = $baseUrl . '/agenda';
$agendaGuest = request('GET', $agendaUrl, $cookieGuest);
checkHttp($agendaGuest['status'] === 302 && str_contains($agendaGuest['headers']['location'] ?? '', '/login'),
    'Agenda exige autenticação');
$agendaEmployee = request('GET', $agendaUrl, $cookieEmployee);
checkHttp($agendaEmployee['status'] === 200 && str_contains($agendaEmployee['body'], 'Calendário mensal')
    && !str_contains($agendaEmployee['body'], 'Importar calendário'), 'Funcionário consulta o calendário');
checkHttp(request('GET', $agendaUrl . '/importar', $cookieEmployee)['status'] === 403,
    'Importação do calendário é restrita ao administrador');

$agendaAdmin = request('GET', $agendaUrl, $cookieAdmin);
preg_match('/name="data_aviso"[^>]*value="(\d{4}-\d{2}-\d{2})"/', $agendaAdmin['body'], $agendaDateMatch);
checkHttp($agendaAdmin['status'] === 200 && isset($agendaDateMatch[1]), 'Agenda carrega com o dia atual do GSE');
$agendaHoje = $agendaDateMatch[1];
$agendaFields = ['_csrf_token' => csrf($agendaAdmin['body']), 'data_aviso' => $agendaHoje, 'data' => $agendaHoje,
    'visao' => 'semana', 'titulo' => 'Reunião HTTP <em>fictícia</em>', 'descricao' => 'Dados de teste'];
checkHttp(request('POST', $agendaUrl . '/cadastrar', $cookieAdmin, array_replace($agendaFields, ['_csrf_token'=>'incorreto']))['status'] === 419,
    'Agenda recusa alterações sem token CSRF válido');
$agendaCriado = request('POST', $agendaUrl . '/cadastrar', $cookieAdmin, $agendaFields);
checkHttp($agendaCriado['status'] === 302 && str_contains($agendaCriado['headers']['location'] ?? '', 'visao=semana'),
    'Agenda cadastra aviso e mantém a vista semanal');
$agendaDb = new PDO('sqlite:' . $database, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$agendaAvisoId = (int) $agendaDb->query('SELECT MAX(id) FROM agenda_avisos')->fetchColumn();
$agendaPainel = request('GET', $baseUrl . '/dashboard', $cookieAdmin);
checkHttp(str_contains($agendaPainel['body'], 'Próximos compromissos')
    && str_contains($agendaPainel['body'], 'Reunião HTTP &lt;em&gt;fictícia&lt;/em&gt;'), 'Painel exibe o aviso com o título escapado');

$agendaEmployeeFields = array_replace($agendaFields, ['_csrf_token'=>csrf($agendaEmployee['body']), 'revisao'=>'1']);
checkHttp(request('POST', $agendaUrl . '/editar/' . $agendaAvisoId, $cookieEmployee, $agendaEmployeeFields)['status'] === 403,
    'Funcionário não edita aviso de outro usuário');
checkHttp(request('POST', $agendaUrl . '/excluir/' . $agendaAvisoId, $cookieAdmin, $agendaFields + ['revisao'=>'1'])['status'] === 302
    && (string) $agendaDb->query('SELECT excluido_em FROM agenda_avisos WHERE id=' . $agendaAvisoId)->fetchColumn() !== '',
    'Exclusão de aviso preserva a linha no banco');

$agendaImport = request('GET', $agendaUrl . '/importar', $cookieAdmin);
$agendaImportFields = ['_csrf_token'=>csrf($agendaImport['body']), 'ano'=>substr($agendaHoje, 0, 4)];
$agendaPreview = request('POST', $agendaUrl . '/importar', $cookieAdmin, $agendaImportFields + [
    'acao'=>'previsualizar', 'texto'=>"10 de março - Recesso escolar\n11 de março - Planejamento",
]);
preg_match('/name="token" value="([a-f0-9]{64})"/', $agendaPreview['body'], $agendaTokenMatch);
checkHttp($agendaPreview['status'] === 200 && isset($agendaTokenMatch[1])
    && substr_count($agendaPreview['body'], 'name="selecionados[]"') === 2,
    'Importação prepara uma prévia selecionável do calendário');
$agendaConfirmar = $agendaImportFields + ['acao'=>'confirmar', 'token'=>$agendaTokenMatch[1], 'selecionados'=>['0']];
checkHttp(request('POST', $agendaUrl . '/importar', $cookieAdmin, $agendaConfirmar)['status'] === 302
    && (int) $agendaDb->query('SELECT COUNT(*) FROM agenda_avisos WHERE excluido_em IS NULL')->fetchColumn() === 1,
    'Importação salva apenas o aviso selecionado');
$agendaRepetido = request('POST', $agendaUrl . '/importar', $cookieAdmin, $agendaConfirmar);
checkHttp($agendaRepetido['status'] === 422 && str_contains($agendaRepetido['body'], 'já foi utilizada'),
    'Agenda recusa a reutilização do token de prévia');

$agendaOcorrencia = (new DateTimeImmutable($agendaHoje))->modify('+2 days');
$agendaDataFutura = $agendaOcorrencia->format('Y-m-d');
$agendaInicioMensal = $agendaOcorrencia->modify('-4 years')->format('Y-m-d');
$agendaMensalFields = array_replace($agendaFields, [
    'data_aviso'=>$agendaInicioMensal, 'data'=>$agendaDataFutura, 'titulo'=>'Fechamento mensal da secretaria',
    'descricao'=>'Conferir documentação', 'repetir_mensal'=>'1',
]);
$agendaInvalido = request('POST', $agendaUrl . '/cadastrar', $cookieAdmin, array_replace($agendaMensalFields, ['titulo'=>'']));
checkHttp($agendaInvalido['status'] === 422
    && preg_match('/name="repetir_mensal"[^>]+checked/', $agendaInvalido['body']) === 1,
    'Agenda preserva a repetição escolhida ao corrigir um aviso');
$agendaMensal = request('POST', $agendaUrl . '/cadastrar', $cookieAdmin, $agendaMensalFields);
$agendaMensalId = (int) $agendaDb->query("SELECT id FROM agenda_avisos WHERE titulo='Fechamento mensal da secretaria' AND repetir_mensal=1")->fetchColumn();
checkHttp($agendaMensal['status'] === 302 && $agendaMensalId > 0, 'Agenda salva a série mensal a partir da data inicial');
foreach (['mes', 'semana'] as $agendaVisaoMensal) {
    $agendaOcorrenciaPage = request('GET', $agendaUrl . '?data=' . $agendaDataFutura . '&visao=' . $agendaVisaoMensal, $cookieAdmin);
    checkHttp($agendaOcorrenciaPage['status'] === 200 && str_contains($agendaOcorrenciaPage['body'], 'id="agenda-dia-' . $agendaDataFutura . '"')
        && str_contains($agendaOcorrenciaPage['body'], 'Fechamento mensal da secretaria') && str_contains($agendaOcorrenciaPage['body'], 'Excluir série'),
        'Agenda apresenta a ocorrência mensal e o alcance da exclusão na visão ' . $agendaVisaoMensal);
}
$agendaPainelMensal = request('GET', $baseUrl . '/dashboard', $cookieAdmin);
checkHttp(str_contains($agendaPainelMensal['body'], '#agenda-dia-' . $agendaDataFutura)
    && str_contains($agendaPainelMensal['body'], 'Fechamento mensal da secretaria'),
    'Painel vincula o aviso mensal à data da próxima ocorrência');
$agendaEditarMensal = request('GET', $agendaUrl . '?data=' . $agendaDataFutura . '&visao=semana&editar=' . $agendaMensalId, $cookieAdmin);
checkHttp(str_contains($agendaEditarMensal['body'], 'Editar série mensal')
    && preg_match('/name="data_aviso"[^>]+value="' . $agendaInicioMensal . '"/', $agendaEditarMensal['body']) === 1,
    'Editar uma ocorrência carrega a data inicial da série');
$agendaSalvoMensal = request('POST', $agendaUrl . '/editar/' . $agendaMensalId, $cookieAdmin,
    array_replace($agendaMensalFields, ['titulo'=>'Fechamento mensal atualizado', 'revisao'=>'1']));
checkHttp($agendaSalvoMensal['status'] === 302 && str_contains($agendaSalvoMensal['headers']['location'] ?? '', 'data=' . $agendaDataFutura),
    'Editar uma série mantém o período que estava aberto');
checkHttp(request('POST', $agendaUrl . '/excluir/' . $agendaMensalId, $cookieAdmin,
    array_replace($agendaMensalFields, ['revisao'=>'2']))['status'] === 302
    && !str_contains(request('GET', $agendaUrl . '?data=' . $agendaDataFutura, $cookieAdmin)['body'], 'Fechamento mensal atualizado'),
    'Excluir a série retira suas ocorrências e mantém o registro original');
$agendaDb = null;
