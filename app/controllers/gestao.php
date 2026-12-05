<?php
declare(strict_types=1);
$destination='financeiro';
$customerReturn=null;
$id=(int)($_POST['id']??0);
try {
    switch ($route) {
        case 'receber_empresa':
            $destination='cliente';$id=(int)($_POST['cliente_id']??0);receive_company_orders(db(),$_POST);break;
        case 'salvar_previsao':
            $destination='custos';save_planned_cost(db(),$_POST);break;
        case 'criar_cliente':
            $destination='cliente_novo';$id=create_customer(db(),$_POST);$destination='cliente';unset($_SESSION['cliente_form']);break;
        case 'registrar_custo':
            $destination='custos';
            record_operational_cost(db(),$_POST);
            break;
        case 'salvar_prato':
            $destination='cardapio';
            save_dish(db(),$_POST);
            break;
        case 'publicar_cardapio':
            $destination='cardapio';
            publish_menu(db(),$_POST);
            break;
        case 'preferencia_estoque':
            $destination=input_string($_POST,'voltar','cardapio');
            if (!in_array($destination,['painel','hoje','cozinha','cardapio','clientes','financeiro','indicadores','precificacao','custos'],true)) $destination='cardapio';
            stock_reminder(db(),(int)$currentUser['id'],input_string($_POST,'lembrar','sessao'));
            break;
        case 'editar_cliente':
            $destination='cliente';
            edit_customer(db(),$_POST);
            unset($_SESSION['cliente_edicao']);
            $customerReturn=customer_return_url(input_string($_POST,'cliente_retorno'));
            break;
        case 'criar_produto':
            $destination='cardapio';
            $name=input_string($_POST,'nome');
            $sku=strtoupper(input_string($_POST,'sku'));
            $category=input_string($_POST,'categoria');
            $size=input_string($_POST,'tamanho');
            $cost=decimal_cents(input_string($_POST,'custo'));
            $price=decimal_cents(input_string($_POST,'preco'));
            if ($name==='' || strlen($name)>100 || !preg_match('/^[A-Z0-9-]{2,40}$/',$sku)
                || !in_array($category,['marmita','bebida','adicional'],true)
                || ($category==='marmita' && !in_array($size,['P','M','G'],true)) || $cost<=0 || $price<=0) {
                throw new DomainException('Confira nome, código, categoria, tamanho e valores do produto.');
            }
            try {
                $query=db()->prepare('INSERT INTO produtos (sku,nome,categoria,tamanho,custo_centavos,preco_centavos,controla_estoque,referencia_custo) VALUES (?,?,?,?,?,?,?,"Cadastro manual")');
                $query->execute([$sku,$name,$category,$category==='marmita'?$size:'',$cost,$price,$category==='marmita'?0:1]);
            } catch(PDOException $error) {
                if (($error->errorInfo[1]??0)===1062) throw new DomainException('Este código já está cadastrado.');
                throw $error;
            }
            break;
        case 'ajustar_estoque':
            $destination='cardapio';
            adjust_stock(db(),$_POST);
            break;
        case 'receber':
            receive_order(db(),$id,input_string($_POST,'data'),input_string($_POST,'forma'));
            $destination='pedido';
            break;
        case 'devolver':
            refund_order(db(),$id,input_string($_POST,'data'));
            $destination='pedido';
            break;
        case 'cancelar':
            cancel_order(db(),$id,(int)($_POST['versao']??0),is_array($_POST['devolver_itens']??null)?$_POST['devolver_itens']:[],input_string($_POST,'motivo'),$currentUser['nome']);
            $destination='pedido';
            break;
        case 'despesa':
            record_expense(db(),$_POST);
            break;
        case 'aplicar_preco':
        case 'atualizar_produto':
            $destination=$route==='aplicar_preco'?'precificacao':'cardapio';
            $cost=decimal_cents(input_string($_POST,'custo'));
            $margin=decimal_cents(input_string($_POST,'margem'));
            $price=$route==='aplicar_preco'?suggested_price($cost,$margin):decimal_cents(input_string($_POST,'preco'));
            if ($cost<=0 || $price<=0 || $margin>=10000) throw new DomainException('Confira custo, preço e margem abaixo de 100%.');
            $query=db()->prepare('UPDATE produtos SET custo_centavos=?,preco_centavos=?,margem_bp=?,disponivel_hoje=? WHERE id=? AND preco_centavos=? AND custo_centavos=?');
            $query->execute([$cost,$price,$margin,isset($_POST['disponivel'])?1:0,$id,(int)($_POST['preco_anterior']??-1),(int)($_POST['custo_anterior']??-1)]);
            if (!$query->rowCount()) {
                $query=db()->prepare('SELECT custo_centavos,preco_centavos FROM produtos WHERE id=?');
                $query->execute([$id]);
                $product=$query->fetch();
                if (!$product || $product['custo_centavos']!==$cost || $product['preco_centavos']!==$price) throw new DomainException('O produto mudou. Atualize a página e revise os valores.');
            }
            break;
    }
    $_SESSION['flash']='Registro salvo.';
    $_SESSION['flash_kind']='success';
} catch (DomainException $error) {
    $_SESSION['flash']=$error->getMessage();
    unset($_SESSION['flash_kind']);
    $destination=in_array($route,['cancelar','receber','devolver'],true)?'pedido':$destination;
    if ($route==='despesa') $_SESSION['despesa_form']=$_POST;
    if ($route==='registrar_custo') $_SESSION['custo_form']=$_POST;
    if ($route==='criar_cliente') $_SESSION['cliente_form']=$_POST;
    if ($route==='editar_cliente') $_SESSION['cliente_edicao']=$_POST;
}
$returnParams=$destination==='precificacao'?['produto'=>$id]:['id'=>$id];
if ($route==='publicar_cardapio' && valid_date(input_string($_POST,'data'))) $returnParams=['data'=>input_string($_POST,'data')];
$returnAnchor='';
if($route==='atualizar_produto'&&in_array(input_string($_POST,'base_tamanho'),['P','M','G'],true)){$returnParams=['base_tamanho'=>input_string($_POST,'base_tamanho')];$returnAnchor='#precos-base';}
header('Location: '.($customerReturn??url($destination,$returnParams).$returnAnchor),true,303);
