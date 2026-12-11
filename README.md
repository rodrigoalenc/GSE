# GSE — Gestor de Secretaria Escolar

Consulte as [correções da auditoria de 19/10](Documentação/CORRECOES-AUDITORIA-2026-10-30.md) e o [registro institucional de privacidade](Documentação/PRIVACIDADE-INSTITUCIONAL.md). Funcionários consultam o cadastro básico e podem consultar, registrar e renovar DVAs. Contatos, edição cadastral e exportações exigem concessões específicas com referência de aprovação e prazo vigente. O parser de PDF usa processo isolado e a manutenção periódica limpa prévias CSV expiradas.

## Ambiente e operação atuais

Use PHP **64 bits** nas linhas 8.3.36+, 8.4.27+ ou 8.5.12+, e SQLite 3.45.1+ (ou o backport 3.44.6+ da linha 3.44), mantendo os pacotes de segurança do fornecedor atualizados. WAL somente é permitido nas versões corrigidas: 3.51.3+ ou backports 3.50.7/3.44.6 da respectiva linha. Nas demais versões compatíveis, o GSE usa rollback journal **DELETE**, com sincronização FULL. O runtime privado Windows verificado nesta revisão é PHP 8.4.27 / SQLite 3.53.4; o Composer privado é 2.10.3. Os checks não abrem o banco institucional.

**Ubuntu 24.04:** PHP 8.3.6 dos pacotes oficiais na revisão `8.3.6-0ubuntu0.24.04.13` ou posterior também é aceito quando a instalação e o processo PHP são comprovados pelo verificador. O Ubuntu aplica os patches sem alterar a versão base. O Composer verifica compatibilidade de linguagem; seus eventos de instalação/atualização e o acesso ao banco executam a verificação de segurança. O SQLite 3.45.1 do Ubuntu é aceito em DELETE. Consulte [compatibilidade Ubuntu e preparo em manutenção](Documentação/COMPATIBILIDADE-UBUNTU.md).

No Windows:

```powershell
.\bin\install-runtime.ps1
.\bin\gse.ps1 composer install --no-interaction --prefer-dist
.\bin\gse.ps1 check
.\bin\gse.ps1 composer browser-test
.\bin\gse.ps1 php bin/preflight.php --json
```

O instalador verifica SHA256 de distribuições oficiais e usa `%LOCALAPPDATA%/GSE`; não altera o PHP global. `GSE_PHP_BINARY` permite selecionar outro executável compatível. Em Linux, use os comandos Composer com o PHP corrigido do servidor e execute `php bin/runtime-check.php` antes de liberar HTTP. A versão do executável SQLite de terminal não comprova a biblioteca carregada pelo PDO.

**Migração por CLI, em manutenção:** pare requisições e agendadores escritores, valide o backup conjunto de banco/PDF/chaveiro e rode a versão compatível do código. `php bin/init-db.php` aplica versões ausentes até **30**; a migração de proteção v17 em banco existente mantém o procedimento explícito de `bin/security.php`. Execute como o proprietário do banco e das chaves; no servidor configurado com arquivos privados de www-data, use `sudo -u www-data php bin/init-db.php`. Requisições web só verificam compatibilidade e não migram o banco. O servidor de desenvolvimento não inicializa o banco ao iniciar.

Documentação vigente:

- [Manual do usuário](Documentação/MANUAL-USUARIO.md)
- [Roteiro de usabilidade e aceite](Documentação/AVALIACAO-USABILIDADE.md)
- [Implantação e restauração](Documentação/OPERACAO-E-RESTAURACAO.md)
- [Atualização técnica e rastreabilidade](Documentação/ATUALIZACAO-TECNICA.md)
- [Validação desta revisão](Documentação/VALIDACAO-2026-10-22.md)

O PDF acadêmico original é um registro histórico. Os documentos acima fornecem os anexos técnicos e de uso atuais; não atribuem aprovação a profissionais que ainda não participaram da homologação.

Entrega funcional e endurecida do Gestor de Secretaria Escolar:

- UC002 — controlar usuários;
- UC003 — realizar login.
- UC001 — cadastrar, consultar, editar e inativar alunos, turmas e DVAs;
- RF006 — alertas consolidados de DVA por e-mail, quando habilitados;
- UC006 — contratos, folhas, produtos e movimentação de estoque;
- UC007 — relatórios de alunos e situação da DVA.

O sistema usa PHP corrigido de 64 bits, SQLite e MVC sem framework. O esquema atual é **v30**. A revisão de usabilidade acrescenta busca completa, rascunhos de sessão, conferência de edições concorrentes, pedidos em etapas e transferência/retorno escolar com histórico. Consulte [o escopo e a validação](Documentação/USABILIDADE-2026-10-23.md). O aceite institucional depende do ambiente e dos usuários reais.

## Módulo 4 — instalação e operação

A migração **v14** do módulo protege a revisão de fornecedores/tipos e registra tentativas de notificação. O inicializador valida um backup antes de atualizar banco existente. SMTP ocorre fora da transação SQLite, sob lock exclusivo do processo. A matriz pagina fornecedores e documentos de cada coluna, com filtro de pendências, prazo e tela cheia. Funcionários e administradores autenticados podem consultar e administrar certidões, fornecedores e tipos. O aceite institucional e a interpretação acadêmica da exclusão lógica permanecem pendentes.

- Requer `ext-fileinfo`, `ext-intl`, `ext-mbstring`, `ext-pdo_sqlite` e as demais extensões já declaradas no Composer.
- PDFs: `CERTIDAO_STORAGE_PATH` absoluto fora de `public` (padrão `storage/certidoes`), `CERTIDAO_PDF_MAX_BYTES=10485760`; PHP inicial `upload_max_filesize=10M`, `post_max_size=12M`.
- Avisos: `CERTIDAO_WARNING_DAYS=15`; `php bin/notify-certidoes.php` só envia em produção com `MAIL_ENABLED=true` e `CERTIDAO_MAIL_ENABLED=true`, após configurar SMTP e agendamento. Não depende do opt-in de DVA.
- Inventário conservador: `php bin/certidoes-maintenance.php`. Migração de arquivos legados: `php bin/migrate-certidao-pdfs.php --source=CAMINHO_ABSOLUTO` simula, sem mover/apagar originais.
- Backup operacional cobre **SQLite e PDFs**. Bloqueie os diretórios públicos legados no servidor antes da implantação.

As ações **Visualizar PDF** abrem uma nova aba nas certidões correntes, arquivadas e excluídas, nos detalhes, na edição e nos relatórios. As rotas `/certidao/pdf/{id}` e `/relatorio/pdf` enviam `Content-Disposition: inline` por padrão; **Baixar PDF** solicita `baixar=1` para download explícito. Os PDFs das certidões mantêm autenticação, verificação de integridade e `Cache-Control: private, no-store` em ambos os modos.

## Arquitetura de segurança

O front controller `public/index.php` valida o ambiente, host, HTTPS e proxy, inicializa logs, sessão e compatibilidade do esquema e entrega a requisição a uma tabela explícita de rotas. Novos métodos públicos de Controller não ficam acessíveis automaticamente.

Componentes principais:

- `Config` valida ambiente e parâmetros com comportamento de produção como fallback;
- `RequestContext` obtém host, HTTPS e IP sem confiar em headers de proxy por padrão;
- `SessionManager` aplica timeout ocioso/absoluto e renovação do identificador;
- `LoginThrottle` limita falhas por conta normalizada e IP;
- `PasswordPolicy` valida frases-senha Unicode e exige Argon2id para novos hashes;
- `TextNormalizer` gera nomes de exibição em NFC e chaves de comparação Unicode reutilizadas por alunos, turmas e migrações;
- `AuditLogger` registra eventos de segurança em tabela separada do log técnico;
- `DatabaseInitializer` aplica migrações versionadas, idempotentes e com backup preventivo;
- `Aluno`, `Turma`, `Dva`, `Passivo`, `Certidao` e `Contrato` concentram a persistência dos módulos;
- `DvaStatus` centraliza datas, filtros e o semáforo usado em telas, dashboard e notificações;
- `DvaNotificationService` usa transporte injetável, entrega consolidada e idempotência diária;
- trigger SQLite e transação `BEGIN IMMEDIATE`, executada por um helper com rollback explícito, protegem o último administrador ativo;
- `SecurityHeaders` aplica CSP sem `unsafe-inline` e HSTS somente sob HTTPS reconhecido.

## Identidade visual e acessibilidade

A interface usa a identidade azul e o brasão original da E.E. São José. Login, painel, usuários, senha, auditoria, backups, alunos, DVAs, turmas, passivo, certidões, pedidos, estoque e relatórios seguem o visual institucional moderno: menu lateral permanente de 228 px com ícones de linha e texto no desktop, fundo azul-claro e superfícies brancas. No celular, o menu abre por botão. A lista de alunos inclui uma prévia à direita do cadastro selecionado, com contatos e DVA somente para quem tem permissão; em telas menores, a prévia fica abaixo da lista. Logo, favicon e ícones usam assets locais; CSP continua sem `unsafe-inline`. Os testes de navegador verificam responsividade, navegação por teclado, seleção da prévia e restrições de acesso.

As decisões seguem as recomendações de [Authentication](https://cheatsheetseries.owasp.org/cheatsheets/Authentication_Cheat_Sheet.html), [Session Management](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html) e [Logging](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html) da OWASP, além das APIs nativas de senha do [manual do PHP](https://www.php.net/manual/en/book.password.php).

## Módulo 5 — contratos, estoque e relatórios

A criação de pedidos e de novas notas, inclusive duplicações, verifica as certidões **do fornecedor vinculado ao pedido**. Se houver certidão corrente vencida, a criação é bloqueada e o alerta identifica tipo, fornecedor e vencimento. Certidões de outros fornecedores, arquivadas ou excluídas não bloqueiam; vencimento no dia atual segue como “Vence hoje”. A verificação ocorre novamente dentro da transação de gravação. Pedidos e notas existentes exibem o alerta quando a certidão vence, e permanecem disponíveis para consulta e correção. Após regularizar os documentos, novas criações são liberadas automaticamente. O vínculo de fornecedor continua opcional; pedidos sem fornecedor não associam certidões de terceiros.

A branch `Modulo5` acrescenta contratos e notas com valores em centavos, produtos, faturamento documental, duplicação e impressão. O estoque físico possui limites, abertura confirmada, entradas/saídas, estorno administrativo e histórico auditado; a quantidade contratada permanece distinta do saldo físico. Estoque antigo marcado como aberto sem comprovação exige conferência administrativa atual, com contagem, unidade, justificativa documental, revisão e operação transacional. A central `/relatorio` consulta alunos e somente a DVA corrente, com prévia paginada e exportação PDF/CSV (Excel). Funcionários e administradores autenticados acessam contratos, estoque e relatórios; estornos, conciliação legada, conferência de abertura legada e correção de faturamento exigem administrador. A v15 implementa contratos/estoque e a v16 corrige indicadores de localização do Arquivo Passivo.

Em **Pedidos → Adicionar aditivos**, crie notas identificadas como **Aditivo**, com destaque roxo nas abas, no conteúdo e na impressão. As notas comuns consomem somente o teto original; a soma dos aditivos está limitada a 25% desse teto, calculada em centavos e arredondada para baixo. Duplicações preservam o tipo da nota e passam novamente pela validação do saldo. Reduzir o teto também verifica os dois limites. O saldo final inclui o limite adicional quando existe uma nota ativa de aditivo, com os saldos comum e adicional apresentados separadamente. Exemplo: teto original de R$ 1.000,00 permite até R$ 1.000,00 em notas comuns e R$ 250,00 em aditivos. A migração **v18** preserva notas anteriores como comuns, sem criar estoque ou mudar faturamentos.

Em **Estoque → Cadastrar produto**, selecione um fornecedor ativo e informe nome, unidade, preço unitário e, se houver, marca. Use **Adicionar outro produto** para cadastrar até 100 produtos do mesmo fornecedor na mesma tela. O preço aparece na lista do fornecedor e na tela do produto. A lista de fornecedores mostra quem tem produtos cadastrados. Em **Pedidos**, selecione o fornecedor e os produtos das notas. Informe a quantidade contratada e o preço unitário de cada linha. O pedido guarda o nome, a marca e a unidade do produto usados no momento do lançamento.

Em **Pedidos**, marque os registros da página e use **Arquivar selecionados**. O filtro **Arquivados** permite consultar os pedidos e usar **Restaurar selecionados** para devolvê-los à lista de ativos. A migração v29 acrescenta o arquivamento e preserva as notas, o faturamento e o estoque vinculado.

Em cada nota, **Registrar recebimento** preenche as quantidades contratadas para conferência. Informe quanto chegou, usando zero para pular uma linha. A confirmação grava os recebimentos juntos e identifica a nota no histórico do produto. Todas as notas vinculadas ao mesmo produto do fornecedor somam no mesmo saldo. Na tela do produto é possível registrar consumo, conferir histórico e configurar alertas. Administradores podem estornar um movimento com justificativa. A exclusão lógica de um pedido ou nota preserva os recebimentos já confirmados e o saldo do catálogo.

Em **Estoque → Consultar estoque por pedido**, os produtos anteriores ao catálogo continuam com seus saldos por nota, alertas e histórico. Confirme a quantidade inicial dos itens pendentes e use **Receber** e **Registrar consumo** como antes. Quando a contagem inicial antiga estiver sem comprovação, peça a conferência administrativa.

Para atualizar uma instalação existente, ensaie em cópia recente com as mesmas versões de PHP e SQLite. Em manutenção, interrompa as escritas, faça o backup conforme o procedimento operacional e execute `php bin/init-db.php` com o ambiente e o `DB_PATH` corretos. A v26 acrescenta o catálogo e suas movimentações e deixa as linhas históricas com vínculo vazio. A v28 acrescenta o preço unitário ao catálogo. Produtos já cadastrados aparecem com preço não informado. Antes de reabrir, verifique o estoque por pedido e percorra o cadastro, a seleção e o recebimento do catálogo em homologação.

Em **Faturamento**, informe o **Prazo para faturar** de cada nota e confirme. A lista de Pedidos destaca o prazo pendente mais antigo de cada pedido. Depois do pagamento, marque **Pedido faturado** e confirme para registrar a data do dia. A correção ou remoção de um faturamento registrado exige administrador e motivo. A v23 adiciona o prazo por nota e preserva as datas efetivas existentes.

Para desenvolver, instale dependências com `composer install`, habilite `intl`, `fileinfo`, `mbstring` e `pdo_sqlite`, e execute `composer check`. Dompdf 3.1.6 é gerenciado pelo Composer. Não aplique migração em dados institucionais sem backup e ensaio de restauração conjunto de SQLite e PDFs privados.

O ajuste de segurança dos downloads libera a guarda de repetição após 3 segundos, permitindo novas exportações PDF/CSV e atualização da prévia sem recarregar a tela. Backups manuais e preventivos verificam a exclusão do snapshot em claro; uma pendência impede sucesso completo e preserva o backup criptografado concluído. Consulte a [limpeza offline de resíduos](SECURITY-OPERATIONS.md#limpeza-verificada-dos-snapshots) e os resultados locais em [SECURITY-VALIDATION.md](SECURITY-VALIDATION.md). A criptografia continua limitada ao nome/e-mail dos usuários e aos backups protegidos, sem cifrar todos os dados pessoais, o SQLite inteiro ou o disco.

## Requisitos

- PHP de 64 bits corrigido: 8.3.36+, 8.4.27+ ou 8.5.12+ dentro da respectiva linha, ou backport oficial Ubuntu 24.04 comprovado conforme acima, com `argon2id` registrado em `password_algos()` tanto na CLI quanto no PHP-FPM;
- SQLite carregado pelo PDO: 3.45.1+ ou backport 3.44.6+ da linha 3.44; DELETE obrigatório quando não houver comprovação do patch WAL;
- Composer corrigido; a instalação privada verificada usa 2.10.3;
- extensões `curl`, `dom`, `pdo`, `pdo_sqlite`, `intl`, `fileinfo`, `mbstring`, `sodium`, `xml`, `xmlwriter`, `session`, `filter` e `hash`, além das exigidas pelas dependências do Composer.

```bash
php -v
php -m
composer --version
```

`ext-intl` é obrigatória para normalização NFC consistente. Em Windows, habilite `extension=intl` no `php.ini`; em Linux, instale o pacote `php8.3-intl` ou o equivalente da distribuição antes do Composer.

## Desenvolvimento local

```bash
git clone https://github.com/rodrigoalenc/GSE.git
cd GSE
composer install
```

No Windows, use o instalador e o comando Composer privado apresentados no início deste documento, pois o PHP global pode ser incompatível.

Antes dos comandos de inicialização, crie o keyring externo e configure `GSE_KEYRING_PATH` seguindo [SECURITY-OPERATIONS.md](SECURITY-OPERATIONS.md). Para bancos existentes com usuários, use a migração explícita desse procedimento.

No Windows:

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
# Configure o keyring e os caminhos privados antes de inicializar uma base nova.
.\bin\gse.ps1 php bin/init-db.php
.\bin\gse.ps1 php bin/create-admin.php --name="Administrador GSE" --email="admin@example.test"
.\bin\gse.ps1 serve
```

No Linux/macOS:

```bash
test -f .env || cp .env.example .env
php bin/init-db.php
php bin/create-admin.php --name="Administrador GSE" --email="admin@example.test"
php -S 127.0.0.1:8000 -t public public/index.php
```

O servidor embutido é somente para desenvolvimento/demonstração. `.env.example` facilita o ambiente local e **não deve ser usado em produção sem revisão integral**.

O launcher PowerShell valida o runtime e inicia o servidor; o banco deve estar preparado pela CLI:

```powershell
.\bin\start-server.ps1
.\bin\start-server.ps1 -Lan
```

## Primeiro administrador e senha temporária

O primeiro administrador é criado somente por CLI:

```bash
php bin/create-admin.php --name="Administrador GSE" --email="admin@example.test"
```

O comando gera uma senha temporária aleatória, mostra-a uma única vez e marca a conta para troca obrigatória. Até concluir a troca, somente `/senha/alterar` e logout ficam disponíveis. A troca pede senha atual, nova senha e confirmação; depois atualiza `password_changed_at`, incrementa `session_version`, encerra a sessão anterior e exige novo login.

Para automação controlada, `GSE_ADMIN_PASSWORD` pode ser fornecida apenas ao processo CLI. Não coloque senha em argumentos, `.env`, scripts versionados ou logs. A senha fornecida continua temporária.

Senhas definidas ou redefinidas por administrador para outras contas são temporárias e nunca são exibidas novamente pela aplicação. Ao editar a própria conta em **Usuários**, a troca exige a senha atual e grava a nova senha como definitiva: encerra as sessões anteriores, mas não exige outra troca no próximo login. O mesmo vale para **Meu perfil → Alterar senha**.

Funcionários e administradores acessam `/usuario/perfil` pelo próprio nome no rodapé do menu. Nome e e-mail só podem ser alterados para a conta da sessão, com senha atual e CSRF. A auditoria participa da mesma transação: se falhar, a alteração é desfeita. Alterar apenas o nome mantém a sessão; alterar o e-mail encerra todas as sessões anteriores e exige novo login. A troca de senha permanece em `/senha/alterar`. Perfil, situação e preferência de alertas continuam sob administração.

Alertas de DVA são opt-in. Na tela **Usuários**, marque **Receber o resumo diário de DVAs** para habilitar a preferência de um administrador ou funcionário. O primeiro administrador começa com os alertas desabilitados por padrão. Para habilitá-los ao criar essa conta por CLI, acrescente `--enable-dva-alerts`.

## Política de senhas

- 6 a 128 caracteres Unicode para novas definições. Credenciais legadas continuam verificáveis;
- espaços e frases-senha são permitidos;
- novas senhas exigem pelo menos uma letra maiúscula, um número e um caractere especial;
- senhas vazias, comuns ou muito semelhantes ao nome/e-mail são recusadas;
- senhas não são truncadas, normalizadas nem aparadas; UTF-8 inválido e bytes nulos são recusados;
- novos hashes exigem Argon2id, com os custos nativos do PHP e sem fallback; indisponibilidade ou falha impede cadastro/reset/troca sem alteração parcial ou revogação de sessões;
- login usa `password_verify()` e rehash transparente com `password_needs_rehash()`.

O login apresenta sempre a mesma mensagem para conta inexistente, inativa, senha errada ou bloqueio interno.

Hashes bcrypt legados continuam verificáveis com entradas de até 72 **bytes**, mesmo que a política mínima antiga fosse diferente. Entradas maiores são ambíguas e recebem a falha genérica, com limitação de tentativas e sem autenticação ou rehash. A mesma restrição vale para confirmação da senha atual. Senhas Argon2id acima de 72 bytes continuam verificadas integralmente, dentro dos 128 caracteres.

Após login válido e integralmente verificável, hashes legados podem migrar para Argon2id, sem sobrescrever um reset concorrente. Se Argon2id estiver indisponível ou o rehash falhar, o hash anterior é preservado e o login válido continua; nunca há downgrade. O bcrypt fictício de comparação temporal não é usado para criar senhas.

O hash bcrypt não revela o tamanho da senha original: não é possível identificar contas afetadas apenas pelo hash. Para uma conta cujo login seja recusado por senha longa, um administrador autorizado deve confirmar a identidade pelo procedimento institucional e redefinir uma senha temporária em **Usuários**, com auditoria e troca obrigatória. Não tente recuperar acesso truncando a senha. Se a conta afetada for o único administrador ativo, use o procedimento operacional supervisionado de recuperação de acesso; a CLI inicial recusa criar outro administrador enquanto houver um ativo. Não altere hashes diretamente nem desative essa proteção. Não há endpoint público de recuperação.

Confira o suporte com `php -r "var_export(password_algos());"` e valide também o runtime web. A CLI de criação inicial encerra com código diferente de zero quando não pode gerar Argon2id e informa o requisito do ambiente.

## Rate limiting

Falhas são controladas separadamente por HMAC da conta normalizada e por HMAC do IP, com preservação dos orçamentos anteriores na v17. O padrão bloqueia a conta após 5 falhas e o IP após 40 falhas dentro de 15 minutos, com bloqueio temporário de 15 minutos. O atraso exponencial, limitado a 2 segundos, acompanha o histórico da conta para não penalizar coletivamente redes escolares sob NAT.

Um login válido limpa somente o estado daquela conta. O histórico compartilhado do IP é preservado para que uma conta válida não permita contornar a proteção de rede. Os limites independentes mantêm proteção contra ataques distribuídos à mesma conta e evitam que cinco erros de uma pessoa bloqueiem toda a escola.

Trocar maiúsculas/minúsculas no e-mail não contorna o limite. `X-Forwarded-For` só é usado quando `REMOTE_ADDR` pertence a `TRUSTED_PROXIES`.

## Sessões

Padrões:

- inatividade: 30 minutos;
- duração absoluta: 8 horas;
- renovação do identificador: 15 minutos;
- cookie de sessão: `HttpOnly`, `SameSite=Lax` e `Secure` sob HTTPS;
- regeneração no login e em mudanças relevantes;
- encerramento completo no logout/expiração;
- invalidação por `session_version` após senha, perfil ou situação da conta mudar.

Uma senha alterada pelo próprio usuário encerra a sessão e exige novo login.

## Auditoria de segurança

Administradores acessam `/auditoria`, com paginação e filtros por ação, resultado e período. A interface é somente leitura. São registrados login válido/inválido/bloqueado, logout, expiração/invalidação de sessão, acesso administrativo negado, criação/alteração de conta, perfil, senha, ativação/inativação e bloqueios ligados ao próprio/último administrador.

Alterações de alunos, DVAs, turmas, contas, senhas e preferência de alertas exigem auditoria na mesma transação que salva os dados. Se o registro obrigatório falhar, a alteração e suas versões são desfeitas. O cadastro de aluno com DVA inicial exige os dois eventos. Os controllers obtêm o autor da sessão; dados pessoais, senhas e hashes não são copiados para a descrição dos eventos. Tentativas recusadas e eventos de sessão continuam usando registro independente da transação de domínio.

Cada evento registra horário UTC, ação, resultado, IDs aplicáveis, IP seguro, ID aleatório de requisição e descrição objetiva. Senhas, hashes, cookies, sessão completa e CSRF não são gravados.

`AUDIT_RETENTION_DAYS` usa 365 dias por padrão e nunca aceita menos de 90. A escola deve aprovar a retenção conforme obrigações legais e administrativas. Para proteção adicional, exporte eventos para armazenamento externo imutável/SIEM.

## Gestão de alunos e turmas

Administradores podem importar o PDF original **Relatório de Estudantes Alocados** do SGDE em **Alunos → Importar alunos (PDF)**. Escolha o ano letivo, envie o arquivo e confira a prévia antes de confirmar. Apenas a situação **Em curso** é importada; **Transferido** e todas as outras situações são ignoradas. Nome e nascimento são lidos do relatório, e a turma de cada página é vinculada ao ano escolhido. Turmas inexistentes são criadas automaticamente. Cadastros com mesmo nome normalizado e nascimento são ignorados, inclusive os inativos; seus contatos e históricos de DVA são preservados. Turmas inativas ou sem ano letivo exigem revisão. A confirmação confere novamente os cadastros e grava o lote e sua auditoria em uma transação.

O leitor usa `smalot/pdfparser`, instalado pelo Composer, sem serviço externo. Aceita o modelo de PDF com texto selecionável e cabeçalhos das colunas em cada página, até **10 MiB, 200 páginas e 5.000 alunos**; PDFs digitalizados, protegidos ou com formato incompleto são recusados. Uma página de continuação sem o campo Turma é aceita somente quando o documento inteiro identifica uma única turma. A prévia expira em 15 minutos e permanece apenas na sessão privada; o arquivo original não é conservado. Configure `upload_max_filesize=10M` e `post_max_size=12M` no PHP para usar o limite completo. O código SGDE é lido para reconhecer as linhas, mas a identificação de duplicidade segue o cadastro atual (nome e nascimento).

Funcionários e administradores autenticados podem listar, pesquisar, filtrar, cadastrar, editar e consultar o perfil de alunos. Somente administradores podem inativar/reativar alunos e administrar turmas. Não existe rota de exclusão física: a situação do cadastro muda, enquanto os dados e o histórico permanecem preservados.

Nome, nascimento, turma e telefones são validados no servidor. Telefones opcionais são normalizados para 10 ou 11 dígitos e só geram links independentes de WhatsApp após essa validação. A busca escapa `%`, `_` e `\`. `TextNormalizer` remove espaços externos, reduz sequências internas, converte para NFC e cria a chave minúscula com `mb_strtolower`, sem remover acentos nem modificar a capitalização do nome exibido. Um nome normalizado e nascimento coincidentes produzem um alerta de possível duplicidade tanto no cadastro quanto na edição e exigem confirmação explícita; consulta e gravação ocorrem na mesma transação `BEGIN IMMEDIATE`. Não há unicidade absoluta porque pessoas diferentes podem compartilhar esses dados.

Turmas possuem nome, ano letivo e situação. A combinação `nome_normalizado + ano_letivo` é única, inclusive para diferenças de caixa acentuada ou representações Unicode canonicamente equivalentes. O nome original em NFC continua sendo exibido. Uma turma com alunos ativos não pode ser inativada até que esses alunos sejam remanejados ou inativados. Turmas legadas ficam com `ano_letivo` nulo para preenchimento administrativo: a migração não inventa datas históricas.

### Movimentação de série

Administradores encontram **Movimentar alunos** em **Gestão de alunos**. A entrada apresenta **Mandar para o passivo**, **Progredir turmas para novo ano letivo** e **Regredir alunos**. Cada opção abre somente suas ações; **Escolher outra ação** retorna à entrada.

Em **Mandar para o passivo**, escolha a referência do novo ano e a turma: seus alunos ativos aparecem marcados. Desmarque os reprovados, escolha a caixa e confira a prévia antes de confirmar. Quando a turma está identificada como 3º ano do ensino médio, a mesma transação arquiva os marcados e registra os desmarcados como reprovados, mantendo-os ativos e fora da progressão anual. Não há outra conferência na progressão. Se todos reprovaram, desmarque todos e use **Todos reprovaram — manter a turma ativa**. Ao terminar, os alunos restantes ficam desmarcados. Envios comuns ao passivo continuam disponíveis para outras turmas.

Para progressão e regressão, o sistema reconhece automaticamente a série pelo nome das turmas existentes, novas e importadas: por exemplo, **1º Ano A - EF**, **2ª Série B - Ensino Médio** e **9º Ano A**. Nomes ambíguos, como **3º A**, e modalidades como EJA continuam exigindo identificação manual. A tela abre apenas as turmas ativas pendentes; use **Revisar todas as séries** para corrigir qualquer identificação. A série informada manualmente prevalece sobre o nome; escolher **Automática pelo nome** remove essa definição manual. O reconhecimento não grava alterações nos cadastros, nomes, anos letivos ou histórico. A migração v19 acrescenta somente tabelas de identificação, conferência e histórico; não movimenta nem arquiva alunos.

Os nomes **1º Ano - Ens. Fundamental** e **1º Ano - Ens. Médio** são reconhecidos como etapas diferentes. A abreviação **Ens.** equivale a **Ensino**, inclusive quando origem e destino usam formas diferentes. O 1º ano do fundamental avança para o 2º do fundamental; o 1º do médio avança para o 2º do médio.

As migrações v19 e v20 acrescentam metadados, encerramento de turmas e controle de progressão anual; não movimentam nem arquivam alunos existentes.

Em **Progredir turmas para novo ano letivo**, informe o ano de destino e use a mesma referência do envio dos concluintes. A progressão parte das turmas do ano anterior e inclui cadastros antigos sem ano letivo. O sistema identifica as turmas da série seguinte pelo ano de destino, etapa, turma e turno. A prévia indica quais turmas de destino serão criadas. A confirmação cria essas turmas e avança os alunos elegíveis em uma só transação, sem cascata e sem o limite de 200 alunos do envio ao passivo. Use **Progredir todas as turmas de uma só vez** para conferir os alunos e marcar quem deve permanecer. O ano só pode ser processado uma vez. Alunos que já progrediram naquele ano e reprovados mantidos no 3º ano ficam fora da progressão.

Para os demais reprovados, marque as caixinhas em **Gestão de alunos**: aparece **Regredir aluno(s)**. A prévia mostra somente os selecionados e seus destinos. Quando possível, o sistema restaura a turma anterior registrada no histórico; caso contrário, usa a única turma da série abaixo ou exige a escolha entre as candidatas. A regressão aceita até 200 alunos por lote, inclusive de turmas diferentes, e os mantém ativos. Ela independe do encerramento dos concluintes.

Confirmações são exclusivas de administradores, protegidas por CSRF e revalidadas sob bloqueio de escrita. Histórico, movimentação e auditoria são gravados juntos; se a auditoria falhar, a alteração é desfeita. Prévias expiram em 30 minutos e reenvios não duplicam a operação. A auditoria apresenta nomes legíveis para progressão, regressão, configuração de série, encerramento do 3º ano e resumo anual, com responsável e evidências preservadas. O perfil mostra origem, destino, referência, data e responsável. Nomes das turmas, anos cadastrados, DVAs e demais documentos são preservados.

Validação específica: `php vendor/phpunit/phpunit/phpunit tests/Integration/ProgressaoAnualTest.php tests/Integration/MovimentacaoAlunosTest.php tests/Integration/MovimentacaoMigrationTest.php tests/Integration/AuditPresentationTest.php` e `node tests/browser-alunos-movimentacao.mjs`. Os testes usam dados e chaves fictícios temporários, incluindo arquivamento, progressão anual, regressão, auditoria, rollback, reenvios, permissões e tamanhos de tela para computador, celular e paisagem.

## DVA, histórico e semáforo

Uma DVA inicial é opcional. Renovar não altera o documento anterior: em uma transação `BEGIN IMMEDIATE`, a DVA vigente é arquivada e uma nova versão é inserida. Um índice único parcial garante no banco no máximo uma DVA ativa por aluno. Registros históricos não são excluídos, inclusive após a inativação do aluno.

`DvaStatus` usa datas civis no fuso `APP_TIMEZONE` e classifica:

- `sem_dva`: nenhum registro vigente;
- `vencida`: vencimento anterior a hoje;
- `vence_hoje`: vencimento igual a hoje;
- `a_vencer`: de amanhã até `DVA_WARNING_DAYS` (30 por padrão), inclusive;
- `vigente`: após esse limite.

Datas vencidas podem ser registradas para correção histórica e são sinalizadas imediatamente. Timestamps de criação, substituição e auditoria são UTC.

## Notificações opcionais de DVA

O comando `php bin/notify-dva.php` funciona somente em CLI, consolida DVAs vencidas ou dentro de `DVA_EMAIL_WARNING_DAYS` e envia o resumo a administradores e funcionários ativos que habilitaram a preferência. A inativação da conta desabilita os alertas. O e-mail contém uma contagem agregada e um link para o GSE. A execução do mesmo dia evita duplicar entregas concluídas e permite repetir entregas com falha. Os testes usam transporte simulado.

O envio usa PHPMailer por SMTP. `tls` é mapeado para `PHPMailer::ENCRYPTION_STARTTLS`, `smtps` para `PHPMailer::ENCRYPTION_SMTPS` e `none` desativa também `SMTPAutoTLS`. Produção exige `tls` ou `smtps` e rejeita combinações incoerentes com as portas padrão; a validação de certificados não é relaxada. Com `MAIL_ENABLED=false`, o comando retorna zero sem abrir conexão. Sempre teste o SMTP institucional em homologação. Exemplo de cron diário:

```cron
25 7 * * * cd /var/www/gse && /usr/bin/php bin/notify-dva.php >> /var/log/gse/notify-dva.log 2>&1
```

Proteja o log do agendador e o `.env`; nunca coloque `MAIL_PASSWORD` no crontab ou no repositório. Em Windows, use o Agendador de Tarefas com o mesmo usuário restrito da aplicação e execute `php.exe bin\notify-dva.php` no diretório do projeto.

## Manutenção periódica

Limpezas de tentativas antigas e auditoria não são executadas durante requisições HTTP. Isso evita transformar leituras comuns em escritas SQLite e reduz contenção. Execute o comando idempotente diariamente, de preferência fora do horário de maior uso:

```bash
composer maintenance
# equivalente: php bin/maintenance.php
```

O comando usa uma transação imediata única, preserva registros recentes, informa somente quantidades removidas e retorna código diferente de zero em caso de falha. Exemplo de `cron` Linux, executado pelo mesmo usuário restrito da aplicação:

```cron
17 2 * * * cd /var/www/gse && /usr/bin/php bin/maintenance.php >> /var/log/gse/maintenance.log 2>&1
```

Proteja também o arquivo de log do cron e ajuste `/var/www/gse` ao caminho real. `LOGIN_RETENTION_DAYS` controla tentativas antigas (padrão: 7 dias) e `AUDIT_RETENTION_DAYS` controla a auditoria.

## Ambientes e variáveis

`APP_ENV` aceita somente `development`, `testing` ou `production`. Ausência/valor desconhecido assume produção.

| Variável | Padrão/uso |
|---|---|
| `APP_ENV` | fallback `production` |
| `APP_URL` | obrigatório e absoluto em produção |
| `APP_TIMEZONE` | fuso das datas civis; padrão `America/Cuiaba` |
| `APP_ALLOWED_HOSTS` | hosts adicionais separados por vírgula |
| `DB_PATH` | arquivo SQLite fora de `public/` |
| `LOG_PATH` | log técnico fora de `public/` |
| `FORCE_HTTPS` | padrão seguro `true` em produção |
| `TRUSTED_PROXIES` | IPs/CIDRs explícitos; vazio confia em nenhum proxy |
| `SESSION_IDLE_TIMEOUT` | `1800` segundos |
| `SESSION_ABSOLUTE_TIMEOUT` | `28800` segundos |
| `SESSION_RENEWAL_INTERVAL` | `900` segundos |
| `LOGIN_ACCOUNT_MAX_FAILURES` | `5`; limite restritivo por conta normalizada |
| `LOGIN_IP_MAX_FAILURES` | `40`; limite mais alto para redes compartilhadas |
| `LOGIN_THROTTLE_WINDOW_SECONDS` | `900` |
| `LOGIN_BLOCK_SECONDS` | `900` |
| `LOGIN_DELAY_BASE_MS` / `LOGIN_DELAY_MAX_MS` | `200` / `2000` |
| `LOGIN_RETENTION_DAYS` | `7` |
| `AUDIT_RETENTION_DAYS` | `365` (mínimo 90) |
| `DVA_WARNING_DAYS` | `30`; limite visual do semáforo |
| `DVA_EMAIL_WARNING_DAYS` | `15`; limite do resumo por e-mail |
| `MAIL_ENABLED` | `false` por padrão |
| `MAIL_HOST` / `MAIL_PORT` | servidor SMTP e porta (`587`) |
| `MAIL_USERNAME` / `MAIL_PASSWORD` | credenciais SMTP, nunca versionadas |
| `MAIL_ENCRYPTION` | `tls`, `smtps` ou `none` conforme o provedor |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | remetente institucional |
| `DB_DIRECTORY_MODE` | Linux: `0700` ou `0750` |
| `DB_FILE_MODE` | Linux: `0600` ou `0640` |

Use `.env.production.example` como modelo sem credenciais.

Para instalações antigas, `LOGIN_MAX_FAILURES` continua aceito como fallback somente do limite por conta e `LOGIN_WINDOW_SECONDS` como fallback da janela. O limite por IP nunca herda o valor baixo antigo: se `LOGIN_IP_MAX_FAILURES` estiver ausente ou inválido, usa 40. Migre para os nomes novos ao revisar a configuração.

## Proteção v17

Antes de iniciar a aplicação, configure um keyring privado externo e siga [o procedimento de segurança](SECURITY-OPERATIONS.md) para criação, simulação, migração, rotação e restauração. A nova camada cifra nome/e-mail dos usuários e novos backups; não cifra todo o SQLite nem os PDFs privados.

## Produção, HTTPS e proxy reverso

Em produção, `APP_URL` inválida interrompe a inicialização; host não permitido retorna 400; exceções geram página 500 genérica com ID da requisição. Detalhes ficam em `LOG_PATH`, fora de `public/`.

### Acesso direto

Deixe `TRUSTED_PROXIES=` vazio. Termine TLS no próprio servidor web, use `APP_URL=https://host-oficial`, `APP_ALLOWED_HOSTS=host-oficial` e `FORCE_HTTPS=true`.

### Servidor local sem TLS

Use apenas em `development`, com `FORCE_HTTPS=false` e `APP_URL` vazio. Não exponha o servidor embutido à internet.

### Proxy reverso

1. Termine TLS no proxy.
2. Remova headers encaminhados recebidos do cliente e defina novos valores.
3. Envie `X-Forwarded-Proto: https` e acrescente `X-Forwarded-For` corretamente.
4. Configure em `TRUSTED_PROXIES` somente o IP/CIDR do proxy que se conecta ao PHP.
5. Mantenha `APP_URL` fixa em HTTPS e teste ausência de loop.

Headers `Forwarded`, `X-Forwarded-Proto` e `X-Forwarded-For` são ignorados quando a conexão não vem de proxy confiável.

### Cloudflare Tunnel

Para `cloudflared` na mesma máquina, publique o serviço local apenas em loopback e use, por exemplo, `TRUSTED_PROXIES=127.0.0.1,::1`. Configure o hostname público em `APP_URL`/`APP_ALLOWED_HOSTS`. Se `cloudflared` estiver em outro host/container, use somente o IP/CIDR interno específico. Não adicione faixas amplas da internet e não confie diretamente em headers fornecidos pelo cliente.

Quando HTTPS é reconhecido com segurança, o sistema ativa cookie `Secure`, HSTS e URLs HTTPS. O redirecionamento usa `APP_URL`, nunca um `Host` arbitrário.

## SQLite, migrações e backups

O banco permanece fora de `public/`; em produção essa regra é validada e uma configuração insegura é recusada. No Linux, diretório e arquivos SQLite/`-wal`/`-shm` recebem permissões restritivas. No Windows, o código não tenta aplicar modos POSIX; use ACLs NTFS para o usuário do serviço.

`schema_migrations` controla versões individuais de 1 a 30. `php bin/init-db.php` exige `GSE_KEYRING_PATH` e pode ser repetido em bancos já protegidos; bancos existentes com usuários exigem a migração explícita v17 antes de abrir o HTTP. A inicialização por CLI cria esquema limpo ou aplica somente versões ausentes, em ordem, sem apagar tabelas/Models futuros. As versões 5 a 11 acrescentam o ciclo de vida de alunos, dados de turmas, histórico da DVA, recursos de auditoria, preferência de alertas, controle idempotente de entregas, comparação Unicode persistida e convergência estrutural do schema. A v12 profissionaliza o Arquivo Passivo sem apagar registros legados. A v13 acrescenta autoria, PDFs privados, renovação e exclusão lógica das certidões e controle diário de entregas. A v14 adiciona revisão às listas de fornecedores/tipos e registro de tentativas de notificação. A v15 acrescenta contratos/notas/produtos, valores em centavos, limites e movimentos de estoque, registro de operações e preservação dos valores legados. A v16 corrige indicadores de localização incompleta e impede novos registros completos sem caixa ou posição. As versões 17 a 21 acrescentam proteção de dados, aditivos, movimentação e progressão anual, revisões de edição e índices.

| Versão | Alteração |
|---|---|
| 1–4 | esquema base e hardening de usuários do Módulo 1 |
| 5 | situação, atualização e inativação de alunos |
| 6 | ano letivo, situação e timestamps de turmas |
| 7 | DVA vigente/histórica e índice único parcial |
| 8 | recurso de auditoria e preferência de alertas |
| 9 | idempotência de notificações e triggers de integridade |
| 10 | chaves de nomes em NFC/minúsculas, busca Unicode e unicidade de turmas por nome normalizado/ano |
| 11 | reconstrução transacional de `turmas` e `alunos`, `nome_normalizado NOT NULL` e guards equivalentes de INSERT/UPDATE |
| 12 | Arquivo Passivo, preservação de legado e exclusão lógica |
| 13 | Certidões, PDFs privados, autoria, histórico e entregas diárias |
| 14 | Revisão de fornecedores/tipos e tentativas de notificação |
| 15 | Contratos/notas/produtos, estoque auditado, operações idempotentes e valores legados preservados |
| 16 | Indicador de localização incompleta do passivo, guards de INSERT/UPDATE e índice, sem renumerar pastas |
| 17 | Campos de usuários cifrados, índice HMAC único, contadores protegidos, orçamentos de confirmação e recibos de idempotência |
| 18 | Classificação de notas como aditivos, preservando notas existentes |
| 19 | Movimentação escolar com histórico e confirmação idempotente |
| 20 | Progressão anual, referência letiva e controle de confirmação |
| 21 | Revisão em alunos/turmas/passivo e índices de produtos/operações |
| 22 | Histórico de vínculos escolares |
| 23 | Prazo de faturamento por nota |
| 24 | Permissões de funcionários |
| 25 | Avisos da agenda com autoria, revisão e exclusão lógica |
| 26 | Catálogo de produtos por fornecedor e saldo compartilhado entre notas |
| 27 | Repetição mensal dos avisos da Agenda, com avisos anteriores mantidos como únicos |
| 28 | Preço unitário no catálogo de estoque |
| 29 | Arquivamento de pedidos |
| 30 | Padronização dos nomes de alunos existentes, inclusive no Arquivo Passivo |

Na atualização legada, todos os alunos permanecem ativos, `atualizado_em` deriva do timestamp de criação quando disponível e anos letivos desconhecidos continuam nulos. A v6 reconstrói a restrição antiga de turmas com `foreign_keys` alterado somente fora da transação, preserva IDs e o mapa exato `aluno_id → id_turma`, compara contagens e IDs de alunos/turmas/DVAs e exige `PRAGMA foreign_key_check` vazio antes do commit e após restaurar a proteção. Qualquer divergência provoca rollback. Para múltiplas DVAs antigas, a vigente é escolhida deterministicamente por `criado_em` e, em empate, pelo maior ID; as demais viram históricas sem datas fabricadas.

Antes de aplicar migrações em banco existente, é criado um backup protegido secretstream em `backups/`, com snapshot SQLite temporário privado validado com `PRAGMA integrity_check`. O banco original nunca é substituído ou apagado. Se e-mails legados conflitarem apenas por caixa, a migração para com erro e preserva os dados para correção manual sobre uma cópia.

`Sistema::criarBackupManual()` produz `.db.gse` com secretstream após usar `VACUUM INTO` sobre o `DB_PATH` configurado e valida integridade e chaves estrangeiras. Inclui registros confirmados ainda presentes no WAL; a cópia direta do arquivo principal pode perdê-los mesmo quando sua integridade é válida. O método retorna um nome único ou `false` e grava em `backups/` ao lado do banco, fora de `public`; com `DB_PATH=/var/lib/gse/escola.sqlite`, o destino é `/var/lib/gse/backups`. A listagem publica somente backups protegidos `.db.gse`; os legados em claro ficam preservados no disco e exigem proteção CLI antes de download. Esse snapshot cobre somente SQLite. Para o backup conjunto, pare todos os processos escritores e preserve SQLite, PDFs privados e a versão compatível do código no mesmo conjunto; ensaie a restauração independente antes de usar dados institucionais.

Administradores acessam **Backups** no menu ou em `/backup`, depois de concluir a troca de senha temporária. A consulta não cria arquivos. Para gerar um snapshot, confirme sua senha atual e envie o formulário protegido por CSRF; a conta, o perfil e a versão da sessão são revalidados. A criação e o download exigem auditoria com autoria. Se a auditoria da criação falhar, somente o arquivo criado nessa tentativa é removido; backups anteriores são preservados. O download autenticado usa armazenamento privado e `no-store`, recusando nomes inválidos e links simbólicos. Essa tela gera somente o banco SQLite; a restauração e o backup conjunto de PDFs/código continuam sendo procedimentos operacionais externos.

A v10 preenche `alunos.nome_normalizado` e `turmas.nome_normalizado` sem alterar nomes, IDs, vínculos ou DVAs. Antes do commit, compara contagens, IDs e o mapa `aluno_id → id_turma`, além de exigir `PRAGMA foreign_key_check` vazio e `PRAGMA integrity_check=ok`. Se duas turmas do mesmo ano se tornarem equivalentes após NFC e conversão Unicode para minúsculas, a migração faz rollback e informa os IDs envolvidos; não exclui, mescla, renomeia nem escolhe automaticamente qual registro prevalece. Corrija a colisão em uma cópia homologada e execute novamente.

A v11 corrige a divergência deixada pela v10 em bancos atualizados, onde `nome_normalizado` podia continuar anulável. Sob `BEGIN IMMEDIATE`, ela recalcula as chaves com `TextNormalizer`, detecta colisões antes da substituição, cria tabelas com as mesmas colunas, defaults, checks e chaves estrangeiras do schema limpo, copia cada coluna explicitamente, preserva IDs, sequências de autoincremento, vínculos aluno/turma, vínculos DVA/aluno e todo o histórico da DVA. Os índices e triggers são recriados; tanto INSERT quanto UPDATE recusam chave nula, vazia ou formada apenas por whitespace Unicode. A normalização Unicode completa permanece no PHP, pois não é reproduzida de forma incompleta em SQL.

O SQLite exige `foreign_keys=OFF` fora da transação para essa substituição de tabelas. O inicializador registra o estado anterior, restaura-o em `finally` mesmo sob exceção e só conclui depois de comparar os snapshots anteriores/posteriores, executar `PRAGMA foreign_key_check` e exigir `PRAGMA integrity_check=ok`. Qualquer erro, inclusive ao registrar a versão, desfaz tabelas, índices, triggers, dados e `user_version`, sem deixar `turmas_v11` ou `alunos_v11`. Datas já registradas são copiadas sem alteração. Se um schema muito antigo nunca tiver registrado `criado_em`/`atualizado_em` e contiver `NULL`, a v11 usa um único marco técnico da migração para satisfazer a estrutura obrigatória; esse valor não deve ser interpretado como data histórica do cadastro, e o backup preserva o estado original.

Antes da produção, ensaie com uma cópia recente em homologação, com a mesma versão de PHP, `ext-intl` e SQLite. Interrompa escritas, execute `php bin/init-db.php` na cópia e valide:

```sql
PRAGMA user_version;       -- deve retornar 27 na versão atual
PRAGMA foreign_key_check;  -- não deve retornar linhas
PRAGMA integrity_check;    -- deve retornar ok
PRAGMA table_info(turmas);
PRAGMA table_info(alunos); -- nome_normalizado deve ter notnull = 1
```

Compare também contagens, IDs, `alunos.id_turma`, `dvas.id_aluno`, datas e amostras do histórico com o relatório anterior à migração. Colisões Unicode interrompem a operação antes do rebuild; resolva-as administrativamente na cópia, sem mesclar ou renomear dados reais de forma automática, e repita o ensaio. Só então abra uma janela de manutenção em produção, confirme espaço para o backup `pre-migration`, encerre processos escritores, execute a mesma versão do artefato e repita todas as verificações.

Bancos locais de teste que já executaram a versão v6 defeituosa anterior a esta correção podem ter perdido os vínculos e devem ser restaurados a partir do backup `pre-migration`; o sistema não tenta reconstruí-los por adivinhação.

Mantenha backups fora do servidor, criptografados e com restauração testada. Backups locais, bancos e sidecars estão no `.gitignore`.

Para rollback, mantenha a aplicação em manutenção e encerre todos os processos PHP e agendadores. Preserve uma cópia do estado que falhou, confirme `PRAGMA integrity_check=ok` no backup `pre-migration`, remova somente sidecars `-wal`/`-shm` depois de não haver conexões abertas e restaure SQLite e PDFs privados do mesmo snapshot, com a versão compatível do código. Reaplique permissões e execute `PRAGMA foreign_key_check`, `PRAGMA integrity_check` e `PRAGMA user_version` antes de reabrir o serviço. Faça o procedimento primeiro em homologação; o inicializador nunca restaura ou substitui automaticamente um banco existente.

## Rotas explícitas

| Método | Rota | Acesso |
|---|---|---|
| GET | `/login` | público |
| POST | `/login/entrar` | público + CSRF |
| POST | `/login/sair` | autenticado + CSRF; permitido na troca obrigatória |
| GET | `/dashboard` | autenticado após troca obrigatória |
| GET/POST | `/senha/alterar` | autenticado; permitido na troca obrigatória |
| GET/POST | `/usuario/perfil` | autenticado após troca obrigatória; senha atual e CSRF no POST |
| GET | `/usuario` | administrador |
| GET/POST | `/usuario/criar` | administrador |
| GET/POST | `/usuario/editar/{id}` | administrador |
| POST | `/usuario/status/{id}` | administrador + CSRF |
| GET | `/auditoria` | administrador, somente leitura |
| GET | `/backup` | administrador após troca obrigatória |
| POST | `/backup/criar` | administrador + senha atual + CSRF |
| GET | `/backup/baixar/{nome}` | administrador, arquivo privado e auditoria obrigatória |
| GET | `/aluno` | autenticado |
| GET/POST | `/aluno/criar` | autenticado |
| GET | `/aluno/perfil/{id}` | autenticado |
| GET/POST | `/aluno/editar/{id}` | autenticado |
| POST | `/aluno/status/{id}` | administrador + CSRF |
| GET/POST | `/aluno/dva/{id}` | autenticado |
| GET | `/dva` | autenticado |
| GET | `/turma` | administrador |
| GET/POST | `/turma/criar` | administrador |
| GET/POST | `/turma/editar/{id}` | administrador |
| POST | `/turma/status/{id}` | administrador + CSRF |

Rota desconhecida retorna 404 e método incorreto 405. Funcionário autenticado recebe 403 ao acessar recurso administrativo; visitante é redirecionado ao login nos recursos protegidos.

## Módulo 3 — Arquivo Passivo

**Novo Registro:** o cadastro avulso começa pela escolha entre caixa existente e próxima caixa automática. Caixa e aluno são gravados juntos; abrir ou cancelar o formulário não cria caixas vazias. A próxima caixa considera todas as caixas existentes, inclusive as que só possuem registros inativos, e incrementa o maior identificador numérico (também reconhece rótulos históricos `Caixa 12` e `CX-12`) sem conversão para inteiro. Rótulos históricos são preservados.

Ao salvar nesse fluxo, os registros são ordenados por caixa e por `nome_normalizado, id`, ignorando acentos e maiúsculas. A numeração dos alunos é global e contínua desde 1; inserções em caixas anteriores deslocam as seguintes. Registros inativos também participam para não reutilizar seus números. Legado sem caixa e sem número permanece pendente; registros já numerados sem caixa participam antes das caixas, sem receber localização inventada. Rótulos históricos sem identificador numérico precedem a série de caixas numeradas. Somente números e metadados dos registros que precisam de ajuste são atualizados.

A seleção é revalidada sob `BEGIN IMMEDIATE`; a próxima caixa é calculada dentro da transação. Liberação de posições, inclusão, renumeração, auditoria obrigatória e recibo idempotente confirmam ou revertem juntos. Repetir o mesmo envio retorna o registro original. Os contratos existentes de edição, importação CSV e movimentação escolar permanecem próprios desses fluxos; a reorganização global descrita aqui é executada pelo **Novo Registro**.

O Arquivo Passivo corresponde à entrega original do Módulo 3 na v12. Nesta branch, os Módulos 1–5 estão implementados e o banco atual usa `PRAGMA user_version=30`, com versões 1–30 em `schema_migrations`.

O Arquivo Passivo oferece painel de caixas, contagem por caixa, busca por nome sem acento e por número, filtro, paginação, ordenação permitida, cadastro avulso com numeração automática, detalhes, edição, exclusão lógica, restauração, importação CSV aditiva com prévia, numeração automática no envio em lote, exportação TXT e vínculo explícito de alunos inativos. Funcionários e administradores autenticados consultam, criam, editam, organizam por caixa, excluem logicamente, consultam excluídos e exportam. Somente administradores restauram, importam e enviam um aluno inativo ao passivo. A exclusão preserva os dados e a auditoria; sua interpretação acadêmica permanece pendente. Novos cadastros possuem caixa e posição completas; somente registros históricos incompletos podem continuar pendentes, sem localização inventada.

Ao enviar alunos em lote, a prévia coloca os nomes em ordem alfabética, sem distinguir acentos ou maiúsculas, e atribui os números automaticamente. **Uma nova caixa continua depois do maior número numérico existente em todo o acervo**, incluindo registros inativos: se o último número for 850, a nova caixa começa em 851. Sem números anteriores, começa em 1. Em caixa existente, o lote continua depois do maior número daquela caixa. Números e posições dos registros antigos não são alterados. A confirmação revalida a sequência sob bloqueio de escrita; se outro envio avançar o contador, é preciso gerar nova prévia. O incremento usa strings para preservar números de até 40 dígitos.

A tela e as rotas de **Ferramentas** foram removidas. Para exportar, escolha uma caixa na consulta do Arquivo Passivo e clique em **Exportar lista da caixa (TXT)**. A exportação conserva os números cadastrados e inclui a lista completa dos registros ativos da caixa escolhida, independentemente da busca pelo nome.

O CSV usa `Nome;Data;Numero;Caixa`, UTF-8, no máximo 2 MiB e 5.000 linhas. Datas podem ser `YYYY-MM-DD` ou `DD/MM/YYYY`. A prévia expira em 15 minutos, pertence à sessão e ao administrador e só pode ser confirmada uma vez. O hash do arquivo e a análise do acervo são revalidados na confirmação. Linhas válidas são adicionadas em uma única transação; duplicidades, localizações ocupadas e erros são apresentados sem apagar o acervo.

A migração v12 cria backup SQLite validado antes de escrever, executa `BEGIN IMMEDIATE`, copia colunas explicitamente, preserva IDs e `sqlite_sequence`, recalcula chaves de busca com `TextNormalizer::searchKey()`, marca `localizacao_pendente=1` quando a caixa legada está ausente e recria índices, FKs e o trigger contra `DELETE`. Colisões de caixa/número são preservadas para revisão; não são mescladas nem renumeradas. Um índice único parcial impede dois registros ativos para o mesmo `aluno_origem_id`.

Homologue a v12 em uma cópia com a mesma versão de PHP, SQLite e `ext-intl`. Valide o backup em `backups/` ao lado do arquivo resolvido por `DB_PATH` (padrão `database/backups`), compare contagens/IDs/sequências, confirme a ausência de `alunos_passivo_v12` e execute:

```sql
PRAGMA user_version;       -- 27 na versão atual (12 na entrega original do Módulo 3)
PRAGMA foreign_key_check;  -- nenhuma linha
PRAGMA integrity_check;    -- ok
```

A v16 marca como pendentes registros sem caixa ou posição e impede indicação completa para localização vazia. Não altera nomes, datas, números, caixas, autoria ou vínculos. Registros pendentes permanecem consultáveis com o indicador amarelo “Localização pendente”, filtros próprios e identificação no TXT. A edição dos demais dados históricos mantém a pendência; a conclusão valida ambos os campos, conflitos e auditoria.

Rotas adicionais:

| Método | Rota | Acesso |
|---|---|---|
| GET | `/passivo`, `/passivo/detalhes/{id}` | autenticado |
| GET/POST | `/passivo/criar`, `/passivo/editar/{id}` | autenticado |
| POST | `/passivo/excluir/{id}` | autenticado + CSRF; apenas exclusão lógica |
| GET | `/passivo/inativos` | autenticado; consulta dos excluídos |
| POST | `/passivo/status/{id}` | administrador + CSRF |
| GET/POST | `/passivo/importar*` | administrador + CSRF em POST |
| POST | `/passivo/exportar` | autenticado + CSRF |
| GET/POST | `/aluno/arquivar/{id}` | administrador + CSRF em POST |

## Agenda e etiquetas

Abra **Agenda** para navegar pelo mês ou pela semana. Funcionários e administradores podem consultar e criar avisos. O autor e os administradores podem editar e excluir avisos. O painel mostra avisos e feriados dos próximos sete dias. Os feriados nacionais e de Vicentina são calculados no próprio GSE.

Marque **Repetir todo mês** ao cadastrar ou editar um aviso. A data escolhida é a primeira ocorrência e define o dia das seguintes. A série pula meses sem esse dia e aparece no calendário mensal, na lista semanal e nos próximos compromissos do painel. **Editar série** e **Excluir série** se aplicam a todas as ocorrências. A migração v27 acrescenta a opção com a repetição desmarcada para os registros anteriores.

Administradores podem abrir **Importar calendário**, enviar o PDF escolar ou colar o texto, selecionar os avisos reconhecidos e confirmar. PDFs escaneados precisam de texto transcrito ou extraído por OCR. A prévia tem validade de 15 minutos. A migração v25 cria a agenda e acrescenta revisão e exclusão lógica aos avisos legados que já existam na mesma base.

Em **Etiquetas**, o modelo **Pasta de aluno** imprime duas fichas independentes por folha A4. O modelo **Arquivo passivo** imprime Caixa e Livro em páginas separadas e aceita listas TXT e XML do Word. Os dados digitados ficam na página até ela ser fechada ou limpa.

## Testes e comandos Composer

```bash
composer validate-project
composer lint
composer analyse
composer test
composer http-test
composer maintenance
composer notify-dva # somente após configurar MAIL_ENABLED
composer security-check
composer check
```

PHPUnit usa bancos temporários e cobre autenticação, bloqueio/expiração, sessões, senha temporária, CSRF, autorização, usuários, último administrador, alunos, turmas, DVA, semáforo, rollback, notificações, auditoria, headers, host/proxy/HTTPS, migrações até v30, limites/tokens/integridade do CSV e SQLite, certidões e estoque. `tests/http-smoke.php` inicia servidores temporários e testa fluxos HTTP dos cinco módulos em Windows/Linux, incluindo permissões do Arquivo Passivo, PDFs privados, contratos e exportação de relatórios. No PowerShell, `tests/manual-http.ps1` é um wrapper equivalente.

As regressões de auditoria provocam falhas no log e conferem rollback dos dados, histórico, preferências e versões. A criação inicial do administrador é testada pela CLI, inclusive com dois processos concorrentes; um rehash tardio não pode desfazer um reset de senha. Os testes de backup cobrem WAL sem checkpoint, restauração independente, permissões, CSRF, confirmação de senha, arquivos inexistentes e falhas de auditoria na geração e no download. Testes de permissões POSIX e links simbólicos precisam executar no Linux.

`composer analyse` executa PHPStan no nível 6 sobre o núcleo, controllers, Models ativos dos cinco módulos, serviços e comandos CLI. Views possuem uma verificação dedicada contra estilos, scripts e handlers inline. Não há baseline nem `ignoreErrors`. O workflow usa PHP 8.3, actions fixadas por SHA imutável e executa instalação limpa, validação estrita, auditoria, lint, PHPStan, PHPUnit e HTTP em pushes e pull requests.

## Roteiro de demonstração

1. Instale o runtime corrigido conforme a seção Ambiente e copie `.env.example` para `.env`. Configure chaveiro privado antes de inicializar. Execute a instalação das dependências pelo launcher.
2. Execute `php bin/init-db.php` duas vezes para demonstrar idempotência.
3. Crie o primeiro administrador e anote a senha temporária mostrada uma vez.
4. Acesse `/dashboard` sem sessão e observe o redirecionamento.
5. Entre e demonstre que somente troca de senha/logout estão disponíveis.
6. Troque a senha e faça novo login.
7. Cadastre uma turma e um aluno com DVA inicial.
8. Mostre perfil, WhatsApp validado, semáforo e filtros.
9. Renove a DVA e confirme a versão anterior no histórico.
10. Inative/reative o aluno e demonstre que não ocorre exclusão física.
11. Cadastre funcionário, demonstre e-mail `NOCASE`, senha temporária, acesso a alunos e 403 para turma/status.
12. Mostre dashboard integrado e auditoria filtrada por `student`, `dva` e `class`.
13. Com transporte SMTP de homologação, execute `php bin/notify-dva.php` duas vezes e confirme idempotência.
14. Execute `composer check`.
15. Como administrador, abra **Backups**, confirme a senha atual, gere e baixe uma cópia do banco. Confira os eventos `backup.created` e `backup.downloaded` na auditoria; ensaie a restauração em ambiente separado.

## Limitações conhecidas e fora do escopo

- não há MFA nem recuperação de senha por e-mail nesta etapa;
- auditoria local não substitui SIEM/armazenamento imutável;
- disponibilidade distribuída exigiria rate limiting e sessões em armazenamento compartilhado;
- alterações futuras do logo ou da identidade institucional dependem de aprovação da escola;
- notificações dependem de um SMTP institucional configurado e de agendamento externo;
- a edição acadêmica de 34 páginas foi lida; as ambiguidades de atores, exclusão lógica e PDF opcional, assim como a importação CSV aditiva em relação ao fluxo substitutivo descrito, exigem decisão acadêmica/institucional;
- o aceite institucional e a validação de usabilidade com os usuários permanecem pendentes.

O painel apresenta indicadores e grupos de alunos por situação da DVA. O menu principal oferece acesso aos módulos implementados, incluindo contratos, estoque e relatórios.

Antes de implantar, homologue SMTP, Nginx/PHP-FPM, HTTPS e intranet no ambiente institucional, ensaie a restauração conjunta e obtenha o aceite escolar. Leia também [SECURITY.md](SECURITY.md).
