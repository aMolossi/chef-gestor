<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
$requestPath=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH) ?: '';
if (!isset($_GET['r']) && str_starts_with($requestPath,'/api/v1/')) $_GET['r']=trim($requestPath,'/');
$apiRoute=input_string($_GET,'r');
if (str_starts_with(trim($apiRoute,'/'),'api/')) {
    require dirname(__DIR__).'/app/controllers/api.php';
    exit;
}
start_session();
try {
    $route = input_string($_GET, 'r', 'painel');
    $currentUser = user();
    if (!$currentUser && $route !== 'login') {
        redirect('login');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !valid_csrf()) {
        http_response_code(419);
        view('message', ['title' => 'Atualize a página para continuar', 'message' => 'Sua sessão de formulário expirou. Abra a página novamente e tente outra vez.']);
        exit;
    }
    if ($route === 'login') {
        if ($currentUser) {
            redirect('painel');
        }
        require dirname(__DIR__) . '/app/controllers/login.php';
        exit;
    }
    if ($route === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $_SESSION = [];
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
        session_destroy();
        redirect('login');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($route, ['salvar_pedido','mudar_estado'], true)) {
        try {
            if ($route === 'salvar_pedido') {
                $id = save_order(db(), $_POST, $currentUser['nome']);
            } else {
                $id = (int) ($_POST['id'] ?? 0);
                transition_order(db(), $id, (int) ($_POST['versao'] ?? 0), input_string($_POST,'acao'), $currentUser['nome'], input_string($_POST,'motivo'));
            }
            header('Location: ' . url('pedido',['id'=>$id]), true,303);
            exit;
        } catch (DomainException $error) {
            $_SESSION['flash'] = $error->getMessage();
            if ($route === 'salvar_pedido') {
                $_SESSION['form_pedido'] = $_POST;
                header('Location: ' . url('novo',['id'=>(int)($_POST['id']??0)]),true,303);
            } else {
                header('Location: ' . url('pedido',['id'=>(int)($_POST['id']??0)]),true,303);
            }
            exit;
        }
    }
    if ($route==='simular' && $_SERVER['REQUEST_METHOD']==='POST') {
        try {
            $draft=$_POST;
            $products=sale_catalog(db(),true);
            $items=[];
            if(isset($_POST['itens_json'])) {
                foreach(checked_cart(db(),input_string($_POST,'itens_json')) as $line)$items[]=['sku'=>$line['sku'],'quantidade'=>$line['quantidade'],'preco_cotado_centavos'=>$line['preco_centavos'],'personalizacao'=>$line['personalizacao'],'grupo'=>$line['grupo']];
            }
            $quantities=is_array($_POST['quantidades']??null)?$_POST['quantidades']:[];
            foreach (isset($_POST['itens_json'])?[]:$products as $product) {
                $value=$quantities[$product['id']]??0;
                $quantity=filter_var($value,FILTER_VALIDATE_INT);
                if ($quantity===false || $quantity<0 || $quantity>500) throw new DomainException('Informe quantidades de 0 a 500.');
                if ($quantity>0) $items[]=['sku'=>$product['sku'],'quantidade'=>$quantity,'preco_cotado_centavos'=>$product['preco_centavos'],
                    'personalizacao'=>item_customization(is_array($_POST['personalizacoes']??null)?$_POST['personalizacoes']:[],(int)$product['id'])];
            }
            $payload=['pedido_externo'=>input_string($_POST,'chave'),
                'cliente'=>['nome'=>input_string($_POST,'nome'),'telefone'=>input_string($_POST,'telefone')],
                'atendimento'=>['tipo'=>input_string($_POST,'atendimento'),'bairro'=>input_string($_POST,'bairro'),'endereco'=>input_string($_POST,'endereco')],
                'pagamento_previsto'=>input_string($_POST,'pagamento'),'itens'=>$items,'resumo_cliente'=>input_string($_POST,'resumo')];
            $result=receive_external_order(db(),$payload,'simulador',true);
            unset($_SESSION['simulador_draft']);
            header('Location: '.url('simulador',['pedido'=>$result['pedido_id']]),true,303);
        } catch(DomainException $error) {
            $_SESSION['flash']=$error->getMessage();
            $_SESSION['simulador_draft']=$_POST;
            header('Location: '.url('simulador'),true,303);
        }
        exit;
    }
    if ($route==='novidades' && $_SERVER['REQUEST_METHOD']==='GET') {
        header('Content-Type: application/json; charset=utf-8');
        $cursor=max(0,(int)($_GET['cursor']??0));
        $query=db()->prepare('SELECT e.id,e.pedido_id,e.descricao FROM pedido_eventos e WHERE e.id>? AND e.estado="recebido" AND e.id=(SELECT MIN(x.id) FROM pedido_eventos x WHERE x.pedido_id=e.pedido_id) ORDER BY e.id LIMIT 100');
        $query->execute([$cursor]);
        $events=$query->fetchAll();
        $next=$events?(int)end($events)['id']:$cursor;
        $count=(int)db()->query('SELECT COUNT(*) FROM pedidos WHERE estado IN ("recebido","aguardando_cliente")')->fetchColumn();
        echo json_encode(['eventos'=>$events,'cursor'=>$next,'pendentes'=>$count,'atuais'=>array_map('intval',db()->query('SELECT id FROM pedidos WHERE estado IN ("recebido","aguardando_cliente")')->fetchAll(PDO::FETCH_COLUMN))],JSON_UNESCAPED_UNICODE);
        exit;
    }
    $managementRoutes=['receber','despesa','aplicar_preco','atualizar_produto','cancelar','devolver','ajustar_estoque','criar_produto','editar_cliente','salvar_prato','publicar_cardapio','preferencia_estoque','registrar_custo','criar_cliente','salvar_previsao','receber_empresa'];
    if ($_SERVER['REQUEST_METHOD']==='POST' && in_array($route,$managementRoutes,true)) {
        require dirname(__DIR__).'/app/controllers/gestao.php';
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        view('message', ['title' => 'Ação indisponível', 'message' => 'Volte à operação para continuar.']);
        exit;
    }
    $pages = ['painel'=>'Visão geral','hoje' => 'Operação do dia', 'pedido' => 'Detalhe do pedido', 'cardapio' => 'Cardápio e disponibilidade', 'clientes' => 'Clientes', 'novo'=>'Lançar pedido', 'cozinha'=>'Cozinha','financeiro'=>'Financeiro','indicadores'=>'Indicadores','precificacao'=>'Precificação','cliente'=>'Histórico do cliente','simulador'=>'Pedido pelo WhatsApp'];
    $pages['custos']='Custos operacionais';
    $pages['cliente_novo']='Cadastrar cliente';
    if (!isset($pages[$route])) {
        http_response_code(404);
        view('message', ['title' => 'Página não encontrada', 'message' => 'Você pode retornar à operação do dia.']);
        exit;
    }
    require dirname(__DIR__) . '/app/controllers/pages.php';
} catch (Throwable $error) {
    error_log((string) $error);
    http_response_code(503);
    view('message', ['title' => 'Não foi possível carregar a operação', 'message' => 'Tente atualizar a página. Se continuar, confira a conexão com o banco de dados.']);
}
