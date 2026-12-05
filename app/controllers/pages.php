<?php
declare(strict_types=1);
$demoDate=config()['demo'] ? db()->query('SELECT DATE(MAX(aceito_em)) FROM pedidos WHERE lote_demo="dia100"')->fetchColumn() : null;
$date = input_string($_GET, 'data', date('Y-m-d'));
$state = input_string($_GET, 'estado', 'todos');
$search = input_string($_GET, 'q');
if (!valid_date($date) || ($state !== 'todos' && !isset(ESTADOS[$state])) || strlen($search) > 150) {
    http_response_code(422);
    view('message', ['title' => 'Confira os filtros', 'message' => 'Escolha uma data e um estado válidos. A busca aceita até 150 caracteres.']);
    return;
}
$title = $pages[$route];
$flash = $_SESSION['flash'] ?? '';
$flashKind = $_SESSION['flash_kind'] ?? 'error';
unset($_SESSION['flash_kind']);
unset($_SESSION['flash']);
if ($route === 'novo') {
    $clients = db()->query('SELECT * FROM clientes ORDER BY nome')->fetchAll();
    $areas = db()->query('SELECT * FROM bairros_entrega ORDER BY nome')->fetchAll();
    $id = (int) ($_GET['id'] ?? 0);
    $editing = $id ? order_detail(db(),$id) : null;
    if ($id && (!$editing || !in_array($editing['estado'],['recebido','aguardando_cliente'],true))) {
        http_response_code(409);
        view('message',['title'=>'Pedido já encaminhado','message'=>'Volte à fila para conferir a etapa atual.']);
        return;
    }
    $form = ['chave'=>bin2hex(random_bytes(16)),'quantidades'=>[]];
    if ($editing) {
        $form = $editing;
        $form['pagamento']=$editing['pagamento_previsto'];
        $form['quantidades']=array_column($editing['itens'],'quantidade','produto_id');
        $form['personalizacoes']=array_column($editing['itens'],'personalizacao','produto_id');
        $form['itens_json']=json_encode(initial_cart($editing['itens']),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        $form['desconto']=number_format($editing['desconto_centavos']/100,2,',','');
    }
    if (!$id && isset($_GET['repetir'])) {
        $previous=order_detail(db(),(int)$_GET['repetir']);
        if ($previous) {
            $form=array_intersect_key($previous,array_flip(['cliente_id','atendimento','bairro','endereco','observacao']));
            $form['quantidades']=array_column($previous['itens'],'quantidade','produto_id');
            $form['personalizacoes']=array_column($previous['itens'],'personalizacao','produto_id');
            $form['itens_json']=json_encode(initial_cart($previous['itens']),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $form['chave']=bin2hex(random_bytes(16));
            $flash='Pedido copiado. Confira os preços e a disponibilidade atuais antes de salvar.';
        }
    }
    $form = $_SESSION['form_pedido'] ?? $form;
    unset($_SESSION['form_pedido']);
    $products=sale_catalog(db(),false,array_map('intval',array_keys(array_filter($form['quantidades']??[]))));
    $checkout=checkout_catalog(db(),array_map('intval',array_keys(array_filter($form['quantidades']??[]))));
    $discountReasons=db()->query('SELECT nome FROM motivos_desconto WHERE ativo=1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
}
if ($route === 'cozinha') {
    $query = db()->query("SELECT id FROM pedidos WHERE estado IN ('em_producao','pronto') ORDER BY aceito_em,id");
    $kitchen = array_map(fn($row)=>order_detail(db(),(int)$row['id']),$query->fetchAll());
}
if ($route==='simulador') {
    $products=sale_catalog(db(),true);
    $checkout=checkout_catalog(db());
    $areas=db()->query('SELECT * FROM bairros_entrega ORDER BY nome')->fetchAll();
    $draft=$_SESSION['simulador_draft']??[];
    unset($_SESSION['simulador_draft']);
    $sent=isset($_GET['pedido'])?order_detail(db(),(int)$_GET['pedido']):null;
}
$orders = [];
$order = null;
if ($route === 'hoje') {
    $eventCursor=(int)db()->query('SELECT COALESCE(MAX(id),0) FROM pedido_eventos')->fetchColumn();
    $allOrders = day_orders(db(), $date);
    $orders = filter_orders($allOrders, $state, $search);
    $counts = array_fill_keys(array_keys(ESTADOS), 0);
    foreach ($allOrders as $row) {
        $counts[$row['estado']]++;
    }
}
if ($route === 'pedido') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $order = $id ? order_detail(db(), $id) : null;
    if (!$order) {
        http_response_code(404);
        view('message', ['title' => 'Pedido não encontrado', 'message' => 'Volte à fila e selecione um dos pedidos disponíveis.']);
        return;
    }
}
if ($route === 'cardapio') {
    $products = db()->query('SELECT p.*,pr.nome AS prato_nome FROM produtos p LEFT JOIN pratos pr ON pr.id=p.prato_id WHERE p.ativo=1 ORDER BY p.categoria,p.id')->fetchAll();
    $dishes=db()->query('SELECT * FROM pratos WHERE ativo=1 ORDER BY id')->fetchAll();
    $menuQuery=db()->prepare('SELECT * FROM cardapios_dia WHERE data=? AND ativo=1 ORDER BY id');$menuQuery->execute([$date]);$dailyMenu=$menuQuery->fetchAll();
    $versionQuery=db()->prepare('SELECT versao FROM cardapios_publicacoes WHERE data=?');$versionQuery->execute([$date]);$menuVersion=(int)$versionQuery->fetchColumn();
    $stockLevel=input_string($_GET,'estoque','alertas');
    $baseSize=input_string($_GET,'base_tamanho','P');
    if(!in_array($baseSize,['P','M','G'],true))$baseSize='P';
    $baseProduct=null;foreach($products as $entry)if($entry['categoria']==='marmita'&&!$entry['prato_id']&&$entry['tamanho']===$baseSize)$baseProduct=$entry;
    try { $stock=stock_coverage(db());$filteredStock=stock_filter($stock,$stockLevel); }
    catch(DomainException $error) { http_response_code(422);view('message',['title'=>'Confira o estoque','message'=>$error->getMessage()]);return; }
    $stockHistory=[];$stockQuery=db()->prepare('SELECT * FROM estoque_movimentos WHERE produto_id=? ORDER BY id DESC LIMIT 8');
    foreach($filteredStock as $item) {$stockQuery->execute([$item['id']]);$stockHistory[$item['id']]=$stockQuery->fetchAll();}
}
if ($route === 'clientes') {
    $query = db()->prepare('SELECT c.*, COUNT(p.id) AS pedidos, MAX(p.criado_em) AS ultima_compra
        FROM clientes c LEFT JOIN pedidos p ON p.cliente_id = c.id
        WHERE c.nome LIKE ? OR c.bairro LIKE ? OR c.telefone LIKE ? OR c.documento LIKE ? OR c.cep LIKE ? GROUP BY c.id ORDER BY c.nome');
    $numeric=preg_replace('/[^A-Za-z0-9]/','',$search)?:$search;
    $query->execute(['%'.$search.'%','%'.$search.'%','%'.$numeric.'%','%'.$numeric.'%','%'.$numeric.'%']);
    $clients = $query->fetchAll();
}
if($route==='cliente_novo'){$client=$_SESSION['cliente_form']??[];unset($_SESSION['cliente_form']);}
$expenseDraft=$_SESSION['despesa_form']??[];
if ($route==='painel') {
    try {
        $dashboard=dashboard_data(db(),input_string($_GET,'referencia',date('Y-m-d')));
        $accumulated=input_string($_GET,'grafico','diario')==='acumulado';
        $chartDaily=$dashboard['daily'];
        if ($accumulated) {$running=0;foreach($chartDaily as &$value){$running+=$value;$value=$running;}unset($value);}
    } catch(DomainException $error) { http_response_code(422);view('message',['title'=>'Confira o painel','message'=>$error->getMessage()]);return; }
}
unset($_SESSION['despesa_form']);
if ($route==='indicadores') {
    try {
        $ranges=comparison_periods($_GET,date('Y-m-d'));$comparisonFilters=comparison_filters($_GET);
        $compareDishes=db()->query('SELECT id,nome FROM pratos ORDER BY nome')->fetchAll();
        $compareProducts=db()->query('SELECT id,nome,categoria FROM produtos WHERE categoria<>"marmita" ORDER BY categoria,nome')->fetchAll();
        $chartStyle=input_string($_GET,'grafico','linha');$chartMetric=input_string($_GET,'metrica','receita');
        if(!in_array($chartStyle,['linha','barras'],true)||!in_array($chartMetric,['receita','unidades'],true))throw new DomainException('Escolha uma visualização válida.');
        if ($comparisonFilters['categoria'] === 'entrega') $chartMetric = 'receita';
        $comparison=[];foreach($ranges as $key=>$range)$comparison[$key]=comparison_data(db(),$range['from'],$range['to'],$comparisonFilters);
    }catch(DomainException $error){http_response_code(422);view('message',['title'=>'Confira a comparação','message'=>$error->getMessage()]);return;}
}
if ($route==='financeiro') {
    try {
        $reportInput=$_GET;
        if (!isset($reportInput['referencia']) && $demoDate) $reportInput['referencia']=$demoDate;
        $reference=input_string($reportInput,'referencia',date('Y-m-d'));
        [$from,$to]=report_period($reportInput);
        $size=input_string($_GET,'tamanho');
        $extra=(int)($_GET['produto']??0);
        $methods=payment_methods($_GET);
        $report=report_data(db(),$from,$to,$size,$extra,$methods);
        $paymentRows=payment_breakdown(db(),$report);
        $extras=db()->query('SELECT id,nome FROM produtos WHERE categoria<>"marmita" ORDER BY nome')->fetchAll();
    } catch (DomainException $error) {
        http_response_code(422);
        view('message',['title'=>'Confira o período','message'=>$error->getMessage()]);
        return;
    }
}
if($route==='custos') {
    try {
        $costInput=$_GET;if(!isset($costInput['periodo']))$costInput['periodo']='mes';
        [$from,$to]=report_period($costInput);$costData=cost_report(db(),$from,$to);
        $costPlan=planned_costs(db(),$from,$to,$costData['report']['totals']['faturamento']);
        $costProducts=db()->query('SELECT id,nome FROM produtos WHERE categoria<>"marmita" AND ativo=1 AND controla_estoque=1 ORDER BY nome')->fetchAll();
        $costDraft=$_SESSION['custo_form']??[];unset($_SESSION['custo_form']);
    } catch(DomainException $error){http_response_code(422);view('message',['title'=>'Confira os custos','message'=>$error->getMessage()]);return;}
}
if ($route==='precificacao') {
    $products=db()->query('SELECT * FROM produtos WHERE ativo=1 ORDER BY categoria,id')->fetchAll();
    $selected=(int)($_GET['produto']??$products[0]['id']);
    $product=null;
    foreach ($products as $entry) if ($entry['id']===$selected) $product=$entry;
    $simulation=null;
    if (isset($_GET['simular']) && $product) {
        try {
            $simCost=decimal_cents(input_string($_GET,'custo'));
            $simMargin=decimal_cents(input_string($_GET,'margem'));
            $fixed=decimal_cents(input_string($_GET,'fixos','0'));
            $simulation=suggested_price($simCost,$simMargin);
            $equilibrium=break_even($fixed,$simulation,$simCost);
        } catch(DomainException $error) { $flash=$error->getMessage(); }
    }
}
if ($route==='cliente') {
    $query=db()->prepare('SELECT * FROM clientes WHERE id=?');
    $query->execute([(int)($_GET['id']??0)]);
    $client=$query->fetch();
    if (!$client) { http_response_code(404); view('message',['title'=>'Cliente não encontrado','message'=>'Abra a lista de clientes para continuar.']); return; }
    $clientDraft=$_SESSION['cliente_edicao']??[];unset($_SESSION['cliente_edicao']);
    if((int)($clientDraft['id']??0)!==(int)$client['id'])$clientDraft=[];
    $query=db()->prepare('SELECT p.*,EXISTS(SELECT 1 FROM financeiro_movimentos m WHERE m.pedido_id=p.id AND m.tipo="recebimento") AS pago FROM pedidos p WHERE cliente_id=? ORDER BY criado_em DESC,id DESC');
    $query->execute([$client['id']]);$history=$query->fetchAll();
    if($client['tipo']==='PJ') {
        $weekReference=input_string($_GET,'semana',$history?substr($history[0]['criado_em'],0,10):date('Y-m-d'));
        try {[$companyFrom,$companyTo]=report_period(['periodo'=>'semana','referencia'=>$weekReference]);}
        catch(DomainException $error){http_response_code(422);view('message',['title'=>'Confira a semana','message'=>$error->getMessage()]);return;}
        $companyOrders=array_values(array_filter($history,static fn($entry)=>$entry['aceito_em']&&substr($entry['aceito_em'],0,10)>=$companyFrom&&substr($entry['aceito_em'],0,10)<=$companyTo&&!$entry['pago']&&$entry['total_centavos']>0&&in_array($entry['estado'],['em_producao','pronto','entregue'],true)));
    }
}
if ($route==='pedido') {
    $query=db()->prepare('SELECT * FROM financeiro_movimentos WHERE pedido_id=? ORDER BY id');
    $query->execute([$order['id']]);$payments=$query->fetchAll();
}
$stockPopup=[];
if (!empty($_SESSION['estoque_popup_pendente'])) {
    if (stock_popup_allowed(db(),(int)$currentUser['id'])) $stockPopup=stock_filter($stock??stock_coverage(db()),'alertas');
    unset($_SESSION['estoque_popup_pendente']);
}
require dirname(__DIR__) . '/views/layout.php';
