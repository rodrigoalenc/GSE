<?php

declare(strict_types=1);

require_once ROOT_PATH . '/src/Model/Contrato.php';

final class EstoqueController extends Controller
{
    public function index(): void
    {
        $search = is_string($_GET['busca'] ?? null) ? $_GET['busca'] : '';
        $page = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 1;
        $this->view('estoque/fornecedores', [
            'title'=>'Estoque', 'search'=>$search,
            'result'=>(new EstoqueCatalogo())->supplierPage($search,$page),
        ]);
    }

    public function pedidos(): void
    {
        $search=is_string($_GET['busca'] ?? null) ? $_GET['busca'] : '';
        $page=filter_var($_GET['pagina'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 1;
        $this->view('estoque/index',['title'=>'Estoque por pedido','search'=>$search,'result'=>(new Contrato())->stockOrders($search,$page)]);
    }

    public function pedido(string $rawId): void
    {
        $model = new Contrato();
        try {
            $id = Contrato::integer($rawId, 1);
            $order = $model->find($id);
        } catch (DomainException) {
            render_http_error(404, 'Pedido indisponível', 'O pedido solicitado não está disponível no estoque.', 'estoque');
        }
        if ($order['excluido_em'] !== null) {
            render_http_error(404, 'Pedido indisponível', 'O pedido solicitado não está disponível no estoque.', 'estoque');
        }
        if ((int)$order['usa_catalogo'] === 1) {
            redirect($order['id_fornecedor'] === null ? 'estoque' : 'estoque/fornecedor/'.$order['id_fornecedor']);
        }
        $this->view('estoque/pedido', [
            'title' => 'Estoque do pedido',
            'order' => $order,
            'items' => $model->stockOrderItems($id),
        ]);
    }

    public function fornecedor(string $rawId): void
    {
        $catalog = new EstoqueCatalogo();
        try {
            $id = Contrato::integer($rawId,1);
            $supplier = $catalog->supplier($id);
        } catch (DomainException) {
            render_http_error(404,'Fornecedor indisponível','O fornecedor solicitado não está disponível.','estoque');
        }
        $this->view('estoque/fornecedor', [
            'title'=>$supplier['nome'], 'supplier'=>$supplier, 'products'=>$catalog->products($id),
        ]);
    }

    public function cadastrar(): void
    {
        $supplier = (string)(filter_var($_GET['fornecedor'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: '');
        $blankProduct = ['nome'=>'', 'marca'=>'', 'unidade'=>'UN', 'preco'=>''];
        $products = [];
        $error = '';
        $key = bin2hex(random_bytes(16));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $submittedKey = $this->field('chave');
                if (preg_match('/^[a-f0-9]{32}$/D',$submittedKey) === 1) { $key = $submittedKey; }
                $supplier = $this->field('fornecedor');
                $submitted = $_POST['produtos'] ?? [];
                if (!is_array($submitted) || count($submitted) > EstoqueCatalogo::MAX_BATCH_PRODUCTS) {
                    throw new DomainException('Informe de 1 a '.EstoqueCatalogo::MAX_BATCH_PRODUCTS.' produtos por cadastro.');
                }
                $invalidRow = null;
                foreach (array_values($submitted) as $index => $item) {
                    if (!is_array($item)) {
                        $invalidRow ??= $index + 1;
                        $item = [];
                    }
                    $row = [];
                    foreach (array_keys($blankProduct) as $field) {
                        $value = $item[$field] ?? '';
                        if (!is_string($value)) {
                            $invalidRow ??= $index + 1;
                            $value = '';
                        }
                        $row[$field] = $value;
                    }
                    $products[] = $row;
                }
                if ($invalidRow !== null) {
                    throw new DomainException('Produto '.$invalidRow.'. Confira os campos informados.');
                }
                if ($supplier === '') { throw new DomainException('Selecione o fornecedor.'); }
                $supplierId = Contrato::integer($supplier,1);
                $id = (new EstoqueCatalogo())->createBatch($supplierId,$products,(int)$_SESSION['usuario_id'],$submittedKey);
                $message = count($products) === 1 ? 'Produto cadastrado.' : count($products).' produtos cadastrados.';
                $this->redirectWithFlash('estoque/fornecedor/'.$supplierId.'#produto-'.$id,'success',$message);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            } catch (PDOException $e) {
                TechnicalLogger::error('stock_catalog_create_failed',['exception'=>$e::class]);
                $error = 'Não foi possível cadastrar. Confira os dados e tente novamente.';
            }
        }
        $this->view('estoque/cadastrar', [
            'title'=>'Cadastrar produtos','supplierId'=>$supplier,'products'=>$products ?: [$blankProduct],
            'blankProduct'=>$blankProduct,'error'=>$error,'key'=>$key,
            'suppliers'=>array_values(array_filter((new Contrato())->suppliers(),static fn(array $supplier): bool => (int)$supplier['ativo'] === 1)),
        ]);
    }

    public function catalogProduct(string $rawId): void
    {
        $catalog = new EstoqueCatalogo();
        try {
            $id = Contrato::integer($rawId,1);
            $product = $catalog->find($id);
        } catch (DomainException) {
            render_http_error(404,'Produto indisponível','O produto solicitado não está disponível.','estoque');
        }

        $path = 'estoque/produto/'.$id;
        $isAdmin = Auth::isAdmin();
        $draft = ['tipo'=>'saida','quantidade'=>'','motivo'=>'','original'=>'',
            'minimo'=>(string)($product['estoque_minimo'] ?? ''),'maximo'=>(string)($product['estoque_maximo'] ?? '')];
        $preview = null;
        $error = '';
        $operation = '';
        $key = bin2hex(random_bytes(16));
        $actor = (int)$_SESSION['usuario_id'];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $operation = $this->field('etapa');
                if ($operation === 'alertas') {
                    $draft['minimo'] = $this->field('minimo');
                    $draft['maximo'] = $this->field('maximo');
                    $catalog->configure($id,Contrato::stockLimit($draft['minimo'],false),Contrato::stockLimit($draft['maximo'],true),
                        Contrato::integer($this->field('revisao'),1),$actor);
                    $this->redirectWithFlash($path,'success','Alertas de estoque salvos.');
                }

                if (in_array($operation,['confirmar','editar'],true)) {
                    $token = $this->field('chave');
                    $saved = $_SESSION['catalog_movement_previews'][$token] ?? null;
                    if (!is_array($saved) || $saved['produto'] !== $id || $saved['actor'] !== $actor || $saved['expires'] < time()) {
                        throw new DomainException('A conferência expirou. Revise a movimentação novamente.');
                    }
                    $draft = array_replace($draft,$saved['draft']);
                    if ($operation === 'confirmar') {
                        if ($draft['tipo'] === 'estorno' && !$isAdmin) { throw new DomainException('Somente administradores podem estornar.'); }
                        $catalog->move($id,$draft['tipo'],$saved['quantity'],$draft['motivo'],$saved['revision'],$actor,$token,$saved['original']);
                        $this->redirectWithFlash($path.'#historico','success','Movimentação registrada.');
                    }
                } elseif ($operation === 'revisar') {
                    foreach (['tipo','quantidade','motivo','original'] as $field) { $draft[$field] = $this->field($field); }
                    $revision = Contrato::integer($this->field('revisao'),1);
                    if ((int)$product['revisao'] !== $revision) {
                        throw new DomainException('O saldo mudou. Confira a quantidade disponível e revise novamente.');
                    }
                    $reason = trim($draft['motivo']);
                    if (mb_strlen($reason) < 3 || mb_strlen($reason) > 300) { throw new DomainException('Informe um motivo de 3 a 300 caracteres.'); }
                    $original = null;
                    if ($draft['tipo'] === 'estorno' && $isAdmin) {
                        $original = Contrato::integer($draft['original'],1);
                        $quantity = 0;
                        $change = -(int)$catalog->reversibleMovement($id,$original)['quantidade'];
                    } elseif ($draft['tipo'] === 'saida') {
                        $quantity = Contrato::integer($draft['quantidade'],1);
                        $change = -$quantity;
                    } else {
                        throw new DomainException('Selecione um tipo de movimentação permitido.');
                    }
                    $after = (int)$product['saldo'] + $change;
                    if ($after < 0 || $after > (int)($product['estoque_maximo'] ?? 1000000000)) {
                        throw new DomainException('A movimentação ultrapassa a quantidade disponível ou o máximo do produto.');
                    }
                    $preview = ['change'=>$change,'after'=>$after];
                    $previews = array_filter($_SESSION['catalog_movement_previews'] ?? [],static fn(array $entry): bool => $entry['expires'] >= time());
                    $previews[$key] = ['produto'=>$id,'actor'=>$actor,'expires'=>time()+1800,
                        'draft'=>array_intersect_key($draft,array_flip(['tipo','quantidade','motivo','original'])),
                        'quantity'=>$quantity,'original'=>$original,'revision'=>$revision];
                    $_SESSION['catalog_movement_previews'] = array_slice($previews,-10,null,true);
                } else {
                    throw new DomainException('Operação inválida. Reabra o produto e tente novamente.');
                }
            } catch (DomainException $e) {
                $error = $e->getMessage();
            } catch (PDOException $e) {
                TechnicalLogger::error('stock_catalog_movement_failed',['exception'=>$e::class]);
                $error = 'Não foi possível concluir. Confira os dados e tente novamente.';
            }
            if ($error !== '') { $product = $catalog->find($id); }
        }

        $page = filter_var($_GET['pagina'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000000]]) ?: 1;
        $this->view('estoque/produto-catalogo', [
            'title'=>$product['nome'],'product'=>$product,'path'=>$path,'history'=>$catalog->historyPage($id,$page),
            'isAdmin'=>$isAdmin,'draft'=>$draft,'preview'=>$preview,'error'=>$error,'key'=>$key,'operation'=>$operation,
        ]);
    }

    public function iniciar(string $id): void { $this->form($id,'iniciar'); }
    public function receber(string $id): void { $this->form($id,'receber'); }
    public function consumir(string $id): void { $this->form($id,'consumir'); }
    public function alertas(string $id): void { $this->form($id,'alertas'); }

    private function field(string $name): string
    {
        $value=$_POST[$name] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || str_contains($value,"\0")) {
            throw new DomainException('Campo inválido: '.$name);
        }
        return $value;
    }

    /** @return array<string,mixed> */
    private function product(Contrato $model,int $id): array
    {
        $reference=$model->itemForHistory($id);
        if ($reference['catalogo_id'] !== null) { redirect('estoque/produto/'.$reference['catalogo_id']); }
        $contract=$model->find((int)$reference['id_pedido']);
        if ($contract['excluido_em']!==null || $reference['excluido_em']!==null) { throw new DomainException('Produto indisponível.'); }
        $activeSheet=null;
        foreach ($model->sheets((int)$reference['id_pedido']) as $sheet) {
            if ((int)$sheet['numero_pagina']===(int)$reference['numero_pagina'] && $sheet['excluido_em']===null) { $activeSheet=(int)$sheet['id']; break; }
        }
        if ($activeSheet===null) { throw new DomainException('Nota indisponível.'); }
        foreach ($model->items((int)$reference['id_pedido']) as $item) {
            if ((int)$item['id']===$id) { return $item+['contrato_titulo'=>$contract['titulo'],'folha_id'=>$activeSheet]; }
        }
        throw new DomainException('Produto não encontrado.');
    }

    /** @param array<string,mixed> $product */
    private function blocked(string $mode,array $product): string
    {
        $pending=(int)$product['estoque_inicializado']===0;
        $uncertain=(int)$product['abertura_sem_comprovacao']===1;
        if ($mode==='iniciar' && !$pending) { return $uncertain ? 'Um administrador precisa conferir a quantidade atual deste registro antigo.' : 'A quantidade inicial já foi confirmada. Consulte a quantidade disponível no estoque.'; }
        if ($mode==='iniciar' && $product['legado'] && !Auth::isAdmin()) { return 'Um administrador precisa confirmar a quantidade inicial deste produto antigo.'; }
        if (in_array($mode,['receber','consumir'],true) && ($pending || $uncertain)) { return $pending ? 'Confirme primeiro quantas unidades estão disponíveis na escola agora.' : 'Um administrador precisa conferir a quantidade atual deste registro antigo.'; }
        return '';
    }

    private function form(string $rawId,string $mode): void
    {
        $model=new Contrato();
        try { $id=Contrato::integer($rawId,1); $product=$this->product($model,$id); }
        catch (DomainException) { render_http_error(404,'Produto indisponível','O produto solicitado não está disponível.','estoque'); }
        $query=[];
        if (isset($_GET['busca']) && is_string($_GET['busca'])) { $query['busca']=mb_substr($_GET['busca'],0,100); }
        $page=filter_var($_GET['pagina'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($page!==false) { $query['pagina']=$page; }
        $stockBack='estoque/pedido/'.$product['id_pedido'].($query ? '?'.http_build_query($query) : '').'#produto-'.$id;
        $receiptBack=null;
        $sheet=filter_var($_GET['folha'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($mode==='iniciar' && $sheet===$product['folha_id']) {
            $receiptQuery=['folha'=>$sheet];
            $resume=$_GET['retomar'] ?? null;
            if (is_string($resume) && preg_match('/^[a-f0-9]{32}$/D',$resume)===1) { $receiptQuery['retomar']=$resume; }
            $receiptBack='contrato/recebimento/'.$product['id_pedido'].'?'.http_build_query($receiptQuery);
            $query+=$receiptQuery;
        }
        $suffix=$query ? '?'.http_build_query($query) : '';
        $back=$receiptBack ?? $stockBack;
        $previews=$_SESSION['stock_previews'] ?? [];
        $previews=is_array($previews) ? $previews : [];
        foreach ($previews as $token=>$saved) {
            if (!is_array($saved) || (int)($saved['expires'] ?? 0)<time()) { unset($previews[$token]); }
        }
        $_SESSION['stock_previews']=$previews;
        $error=''; $quantity=''; $preview=null; $key=bin2hex(random_bytes(16));
        $minimum=(string)($product['estoque_minimo'] ?? ''); $maximum=(string)($product['estoque_maximo'] ?? '');
        $blocked=$this->blocked($mode,$product);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST' && $blocked==='') {
            try {
                if ($mode==='alertas') { $minimum=$this->field('minimo'); $maximum=$this->field('maximo'); }
                else { $quantity=$this->field('quantidade'); }
                $revision=Contrato::integer($this->field('revisao'),1);
                if ($revision!==(int)$product['revisao']) { throw new DomainException('A quantidade ou a configuração mudou desde que você abriu o formulário. Confira os dados atuais e tente novamente.'); }
                if ($mode==='alertas') {
                    $model->configureStock((int)$product['id_pedido'],$id,Contrato::stockLimit($minimum, false),Contrato::stockLimit($maximum, true),$revision,(int)$_SESSION['usuario_id']);
                    $this->redirectWithFlash($back,'success','Alertas de estoque salvos.');
                }
                $amount=Contrato::integer($quantity,$mode==='iniciar' ? 0 : 1);
                $key=$this->field('chave');
                if (preg_match('/^[a-f0-9]{32}$/D',$key)!==1) { throw new DomainException('Formulário inválido. Confira a quantidade e tente novamente.'); }
                $balance=(int)$product['saldo'];
                $after=$mode==='iniciar' ? $amount : $balance+($mode==='consumir' ? -$amount : $amount);
                if ($after<0) { throw new DomainException('A quantidade utilizada não pode ser maior que a quantidade disponível.'); }
                if ($after>1000000000 || ($product['estoque_maximo']!==null && $after>(int)$product['estoque_maximo'])) { throw new DomainException('A quantidade ultrapassa o máximo permitido. Confira os alertas de estoque.'); }
                if ($this->field('etapa')==='confirmar') {
                    $expected=['item'=>$id,'mode'=>$mode,'quantity'=>$amount,'revision'=>$revision,'actor'=>(int)$_SESSION['usuario_id']];
                    $saved=$previews[$key] ?? null;
                    if (!is_array($saved) || ($saved['data'] ?? null)!==$expected) { throw new DomainException('Confira a quantidade antes de confirmar o registro.'); }
                    if ($mode==='iniciar') { $model->initializeStock((int)$product['id_pedido'],$id,$amount,$revision,(int)$_SESSION['usuario_id'],$key,Auth::isAdmin()); }
                    else { $model->move((int)$product['id_pedido'],$id,$mode==='consumir' ? 'saida' : 'entrada',$amount,$mode==='consumir' ? 'Consumo na escola' : 'Recebimento registrado no estoque',$key,(int)$_SESSION['usuario_id'],$revision); }
                    unset($_SESSION['stock_previews'][$key]);
                    $this->redirectWithFlash($back,'success',$mode==='iniciar' ? 'Quantidade inicial confirmada.' : ($mode==='consumir' ? 'Consumo registrado.' : 'Recebimento registrado.'));
                }
                if ($this->field('etapa')!=='editar') {
                    $preview=['quantity'=>$amount,'before'=>$balance,'after'=>$after];
                    $_SESSION['stock_previews'][$key]=['expires'=>time()+1800,'data'=>['item'=>$id,'mode'=>$mode,'quantity'=>$amount,'revision'=>$revision,'actor'=>(int)$_SESSION['usuario_id']]];
                    $_SESSION['stock_previews']=array_slice($_SESSION['stock_previews'],-10,null,true);
                } else { unset($_SESSION['stock_previews'][$key]); }
            } catch (DomainException $e) { $error=$e->getMessage(); }
            catch (PDOException $e) { TechnicalLogger::error('stock_database_error',['exception'=>$e::class]); $error='Não foi possível concluir. Confira os dados e tente novamente.'; }
        }
        if ($error!=='') {
            try { $product=$this->product($model,$id); }
            catch (DomainException) { render_http_error(404,'Produto indisponível','O produto solicitado não está mais disponível.','estoque'); }
            $blocked=$this->blocked($mode,$product);
        }
        if (preg_match('/^[a-f0-9]{32}$/D',$key)!==1 || $error!=='') { $key=bin2hex(random_bytes(16)); }
        $titles=['iniciar'=>'Quantidade inicial','receber'=>'Receber produtos','consumir'=>'Registrar consumo','alertas'=>'Alertas de estoque'];
        $this->view('estoque/form',['title'=>$titles[$mode],'mode'=>$mode,'product'=>$product,'back'=>$back,'suffix'=>$suffix,'returnToReceipt'=>$receiptBack!==null,
            'error'=>$error,'quantity'=>$quantity,'preview'=>$preview,'key'=>$key,'minimum'=>$minimum,'maximum'=>$maximum,'blocked'=>$blocked]);
    }
}
