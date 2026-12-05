<?php
declare(strict_types=1);

const PAYMENT_METHODS=['Pix','crédito','débito','dinheiro','cartão'];

function receive_company_orders(PDO $db, array $input): void
{
    $client=(int)($input['cliente_id']??0);$date=input_string($input,'data');$method=input_string($input,'forma');
    $ids=$input['pedidos']??[];
    if(!is_array($ids)||!$ids||count($ids)>500||!valid_date($date)||!in_array($method,PAYMENT_METHODS,true))throw new DomainException('Selecione os pedidos, a data e o meio de pagamento da empresa.');
    foreach($ids as $id)if((!is_string($id)&&!is_int($id))||!preg_match('/^[1-9][0-9]{0,9}$/',(string)$id))throw new DomainException('Pedido inválido na seleção.');
    $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids);
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT tipo FROM clientes WHERE id=?');$q->execute([$client]);if($q->fetchColumn()!=='PJ')throw new DomainException('O recebimento agrupado exige um cliente CNPJ.');
        $q=$db->prepare('SELECT * FROM pedidos WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY id FOR UPDATE');$q->execute($ids);$orders=$q->fetchAll();
        if(count($orders)!==count($ids))throw new DomainException('Um dos pedidos não foi encontrado. Atualize a seleção.');
        $existing=$db->prepare('SELECT id FROM financeiro_movimentos WHERE pedido_id=? AND tipo="recebimento"');
        $insert=$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,pedido_id,forma,descricao,chave) VALUES ("recebimento",?,?,?,?,?,?)');
        foreach($orders as $order){
            if((int)$order['cliente_id']!==$client||!in_array($order['estado'],['em_producao','pronto','entregue'],true)||$order['total_centavos']<=0||$date<substr($order['aceito_em'],0,10))throw new DomainException('Confira cliente, situação e data dos pedidos. Nenhum recebimento desta seleção foi lançado.');
            $existing->execute([$order['id']]);if($existing->fetchColumn())continue;
            $insert->execute([$order['total_centavos'],$date,$order['id'],$method,'Liquidação agrupada da empresa #'.$client,'receber-'.$order['id']]);
        }
        $db->commit();
    }catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
}

function payment_methods(array $input): array
{
    $methods=$input['meios']??[];
    if(!is_array($methods)||count($methods)>count(PAYMENT_METHODS))throw new DomainException('Confira os meios de pagamento.');
    foreach($methods as $method)if(!is_string($method)||!in_array($method,PAYMENT_METHODS,true))throw new DomainException('Meio de pagamento inválido.');
    return array_values(array_unique($methods));
}

function payment_breakdown(PDO $db, array $report): array
{
    $rows=[];foreach(PAYMENT_METHODS as $method)$rows[$method]=['receita'=>0,'recebido'=>0,'devolvido'=>0,'pendente'=>0];
    $query=$db->query('SELECT pedido_id,forma FROM financeiro_movimentos WHERE tipo="recebimento"');$confirmed=array_column($query->fetchAll(),'forma','pedido_id');
    foreach($report['orders'] as $order){$method=$confirmed[$order['id']]??$order['pagamento_previsto'];if(!isset($rows[$method]))$rows[$method]=array_fill_keys(['receita','recebido','devolvido','pendente'],0);$rows[$method]['receita']+=(int)$order['total_centavos'];}
    foreach($report['movements'] as $entry)if($entry['tipo']!=='despesa'){$rows[$entry['forma']][$entry['tipo']==='recebimento'?'recebido':'devolvido']+=(int)$entry['valor_centavos'];}
    $selected=array_fill_keys(array_column($report['orders'],'id'),true);
    foreach($report['pending'] as $order)if(isset($selected[$order['id']])){$method=$order['pagamento_previsto'];if(!isset($rows[$method]))$rows[$method]=array_fill_keys(['receita','recebido','devolvido','pendente'],0);$rows[$method]['pendente']+=(int)$order['total_centavos'];}
    return $rows;
}

function receive_order(PDO $db, int $id, string $date, string $method): void
{
    if (!valid_date($date) || !in_array($method, PAYMENT_METHODS, true)) {
        throw new DomainException('Confira a data e a forma do recebimento.');
    }
    $db->beginTransaction();
    try {
        $order = lock_order($db, $id);
        if (!$order || !in_array($order['estado'],['em_producao','pronto','entregue'],true)) {
            throw new DomainException('O recebimento exige um pedido aceito e ativo.');
        }
        if ($date<substr($order['aceito_em'],0,10)) {
            throw new DomainException('O recebimento deve ocorrer a partir da data do aceite.');
        }
        if($order['total_centavos']===0)throw new DomainException('Este pedido não tem saldo a receber.');
        $query=$db->prepare('SELECT id FROM financeiro_movimentos WHERE pedido_id=? AND tipo="recebimento"');
        $query->execute([$id]);
        if (!$query->fetch()) {
            $query=$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,pedido_id,forma,descricao,chave) VALUES ("recebimento",?,?,?,?,?,?)');
            $query->execute([$order['total_centavos'],$date,$id,$method,'Recebimento integral #'.$id,'receber-'.$id]);
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function record_expense(PDO $db, array $input): void
{
    record_operational_cost($db,$input);
}

function cancel_order(PDO $db, int $id, int $version, array $returns, string $reason, string $author): void
{
    if ($reason==='' || strlen($reason)>500) throw new DomainException('Informe o motivo do cancelamento.');
    $db->beginTransaction();
    try {
        $order = lock_order($db, $id);
        if (!$order) throw new DomainException('Pedido não encontrado.');
        if ($order['estado']==='cancelado') {
            $db->commit();
            return;
        }
        if (!in_array($order['estado'],['em_producao','pronto'],true) || $order['versao']!==$version) {
            throw new DomainException('Atualize o pedido antes de cancelar.');
        }
        $query=$db->prepare('SELECT m.*,i.quantidade AS vendida FROM estoque_movimentos m JOIN pedido_itens i ON i.id=m.pedido_item_id WHERE i.pedido_id=? AND m.operacao="venda" ORDER BY m.produto_id');
        $query->execute([$id]);
        foreach ($query->fetchAll() as $movement) {
            $query=$db->prepare('SELECT saldo FROM produtos WHERE id=? FOR UPDATE');
            $query->execute([$movement['produto_id']]);
            $quantity=isset($returns[$movement['pedido_item_id']]) ? (int)$movement['vendida'] : 0;
            $balance=(int)$query->fetchColumn()+$quantity;
            $db->prepare('UPDATE produtos SET saldo=? WHERE id=?')->execute([$balance,$movement['produto_id']]);
            $db->prepare('INSERT INTO estoque_movimentos (produto_id,pedido_item_id,operacao,quantidade,saldo_resultante,motivo,criado_em) VALUES (?,?,"cancelamento",?,?,?,?)')
                ->execute([$movement['produto_id'],$movement['pedido_item_id'],$quantity,$balance,$quantity?'Devolvido ao estoque':'Consumo/perda da unidade já baixada',date('Y-m-d H:i:s')]);
        }
        $db->prepare('UPDATE pedidos SET estado="cancelado",versao=versao+1 WHERE id=?')->execute([$id]);
        order_event($db,$id,'cancelado',$author,$reason);
        $db->commit();
    } catch(Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function refund_order(PDO $db, int $id, string $date): void
{
    if (!valid_date($date)) throw new DomainException('Informe a data efetiva da devolução.');
    $db->beginTransaction();
    try {
        $order = lock_order($db, $id);
        if (!$order || $order['estado']!=='cancelado') throw new DomainException('A devolução exige pedido cancelado.');
        $query=$db->prepare('SELECT * FROM financeiro_movimentos WHERE pedido_id=? AND tipo="recebimento"');
        $query->execute([$id]);
        $receipt=$query->fetch();
        if (!$receipt || $date<$receipt['data']) throw new DomainException('Confira o recebimento e a data da devolução.');
        $query=$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,pedido_id,origem_id,forma,descricao,chave) VALUES ("devolucao",?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id');
        $query->execute([$receipt['valor_centavos'],$date,$id,$receipt['id'],$receipt['forma'],'Devolução integral #'.$id,'devolver-'.$id]);
        $db->commit();
    } catch(Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}
