<?php
declare(strict_types=1);

function checked_product_line(PDO $db, array $product, int $quantity, string $note=''): array
{
    if($product['categoria']==='marmita'&&!in_array($product['tamanho'],['P','M','G'],true))throw new DomainException('Escolha um tamanho válido de marmita.');
    if(!$product['ativo']||!$product['disponivel_hoje'])throw new DomainException('O produto '.$product['nome'].' está pausado.');
    $menu=menu_snapshot($db,$product);
    if($product['prato_id']&&!$menu)throw new DomainException('O prato não está no cardápio de hoje. Confira a seleção.');
    return ['produto_id'=>(int)$product['id'],'sku'=>$product['sku'],'rotulo'=>$menu?$menu['nome'].' · '.$product['tamanho']:$product['nome'],
        'tamanho'=>$product['tamanho'],'categoria'=>$product['categoria'],'quantidade'=>$quantity,'preco_centavos'=>(int)$product['preco_centavos'],
        'prato_id'=>$product['prato_id'],'cardapio_id'=>$menu['id']??null,'cardapio_versao'=>$menu['versao']??null,
        'composicao'=>$menu['composicao']??'','personalizacao'=>$note];
}

function checked_lines(PDO $db, array $quantities, array $customizations=[]): array
{
    $products = $db->query('SELECT * FROM produtos ORDER BY id')->fetchAll();
    $lines = [];
    foreach ($products as $product) {
        $value = $quantities[$product['id']] ?? '';
        if ($value === '' || $value === '0' || $value === 0) {
            continue;
        }
        $quantity = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range'=>1, 'max_range'=>500]]);
        if ($quantity === false) {
            throw new DomainException('Informe quantidades inteiras de 1 a 500.');
        }
        $lines[]=checked_product_line($db,$product,$quantity,item_customization($customizations,(int)$product['id']));
    }
    if (!$lines) {
        throw new DomainException('Adicione pelo menos um item ao pedido.');
    }
    return $lines;
}

function order_event(PDO $db, int $id, string $state, string $author, string $description): void
{
    $query = $db->prepare('INSERT INTO pedido_eventos (pedido_id,criado_em,estado,autor,descricao) VALUES (?,?,?,?,?)');
    $query->execute([$id,date('Y-m-d H:i:s'),$state,$author,$description]);
}

function write_lines(PDO $db, int $id, array $lines): void
{
    $query = $db->prepare('INSERT INTO pedido_itens (pedido_id,produto_id,sku,rotulo,categoria,quantidade,preco_centavos,tamanho,prato_id,cardapio_id,cardapio_versao,composicao,personalizacao,grupo,desconto_centavos) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($lines as $line) {
        $query->execute([$id,$line['produto_id'],$line['sku'],$line['rotulo'],$line['categoria'],$line['quantidade'],$line['preco_centavos'],$line['tamanho']??'',
            $line['prato_id']??null,$line['cardapio_id']??null,$line['cardapio_versao']??null,$line['composicao']??'',$line['personalizacao']??'',$line['grupo']??'',$line['desconto_centavos']??0]);
    }
}

function save_order(PDO $db, array $input, string $author, ?array $external = null, ?bool &$created = null): int
{
    $created=false;
    $lines = $external['itens'] ?? (isset($input['itens_json'])?checked_cart($db,input_string($input,'itens_json')):checked_lines($db,is_array($input['quantidades']??null)?$input['quantidades']:[],is_array($input['personalizacoes']??null)?$input['personalizacoes']:[]));
    $clientId = filter_var($input['cliente_id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: null;
    $payment = input_string($input,'pagamento','Pix');
    if (!in_array($payment,['Pix','dinheiro','crédito','débito','cartão','fiado'],true)) {
        throw new DomainException('Escolha a forma de pagamento.');
    }
    if ($payment === 'fiado' && !$clientId && input_string($input,'novo_cliente')==='') {
        throw new DomainException('Selecione um cliente para registrar fiado.');
    }
    $type = input_string($input,'atendimento','retirada');
    $neighborhood = input_string($input,'bairro');
    $address = input_string($input,'endereco');
    $customerAddress=input_string($input,'endereco_cliente')?:$address;
    if($clientId) {
        $query=$db->prepare('SELECT bairro,endereco FROM clientes WHERE id=?');$query->execute([$clientId]);
        if($customer=$query->fetch()){$neighborhood=$neighborhood?:$customer['bairro'];$address=$address?:$customer['endereco'];}
    } elseif($address===''&&$type==='entrega')$address=$customerAddress;
    $quote = $external && $type==='entrega' && ($address==='' || $neighborhood==='')
        ? ['metros'=>null,'taxa'=>null] : delivery_quote($db,$type,$neighborhood,$address);
    $note = input_string($input,'observacao');
    if (strlen($note)>2000 || strlen($address)>250) {
        throw new DomainException('Reduza a observação ou o endereço.');
    }
    $subtotal = array_sum(array_map(fn($line)=>$line['quantidade']*$line['preco_centavos'],$lines));
    $chargeDelivery=$external?true:input_string($input,'taxa_ativa','1')==='1';
    $fee=$chargeDelivery?($quote['taxa']??0):0;
    if($subtotal+$fee>2147483647)throw new DomainException('O total excede o limite por pedido. Revise as quantidades.');
    $discount=$external?0:decimal_cents(input_string($input,'desconto','0')?:'0');
    $gross=array_map(static fn($line)=>$line['quantidade']*$line['preco_centavos'],$lines);$gross['frete']=$fee;
    $allocated=allocate_discount($gross,$discount);
    foreach($lines as $key=>&$line)$line['desconto_centavos']=$allocated[$key];unset($line);
    $total = $subtotal + $fee - $discount;
    if ($total>2147483647) throw new DomainException('O total excede o limite por pedido. Revise as quantidades e preços.');
    $id = filter_var($input['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: null;
    $key = input_string($input,'chave');
    if (!$id && !preg_match('/^[a-f0-9]{32}$/',$key)) {
        throw new DomainException('Reabra o formulário para criar seu pedido.');
    }
    $db->beginTransaction();
    try {
        if (!$id) {
            $query=$db->prepare('SELECT id FROM pedidos WHERE chave_criacao=?');
            $query->execute([$key]);
            if ($existing=$query->fetchColumn()) {
                $db->commit();
                return (int)$existing;
            }
        }
        $discountReason=discount_reason($db,$input,$discount);
        $newName = input_string($input,'novo_cliente');
        if (!$clientId && $newName !== '') {
            $customerData=customer_fields(['nome'=>$newName,'telefone'=>input_string($input,'telefone'),'endereco'=>$customerAddress,'bairro'=>$neighborhood,'cep'=>input_string($input,'cep_cliente')]);
            $phone=$customerData['telefone'];
            if ($external && $phone!=='') {
                $query=$db->prepare('INSERT INTO clientes (nome,telefone,bairro,endereco,cep) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
            } else {
                $query=$db->prepare('INSERT INTO clientes (nome,telefone,bairro,endereco,cep) VALUES (?,?,?,?,?)');
            }
            $query->execute([$newName,$phone?:null,$neighborhood,$customerAddress,$customerData['cep']]);
            $clientId=(int)$db->lastInsertId();
        }
        if ($clientId) {
            $query=$db->prepare('SELECT id FROM clientes WHERE id=?');
            $query->execute([$clientId]);
            if (!$query->fetch()) throw new DomainException('Cliente não encontrado.');
        }
        if ($id) {
            $old = lock_order($db, $id);
            if (!$old || !in_array($old['estado'],['recebido','aguardando_cliente'],true)
                || $old['versao'] !== (int)($input['versao'] ?? 0)) {
                throw new DomainException('O pedido mudou. Atualize a página antes de revisar.');
            }
            if (!$old['original_json']) {
                $oldDetail=order_detail($db,$id);
                $db->prepare('UPDATE pedidos SET original_json=? WHERE id=?')->execute([json_encode(['itens'=>$oldDetail['itens'],'total'=>$old['total_centavos']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
            }
            $query=$db->prepare('UPDATE pedidos SET cliente_id=?,atendimento=?,bairro=?,endereco=?,distancia_metros=?,taxa_centavos=?,pagamento_previsto=?,total_centavos=?,observacao=?,alteracao_confirmada=?,versao=versao+1 WHERE id=?');
            $query->execute([$clientId,$type,$neighborhood,$address,$quote['metros'],$fee,$payment,$total,$note,isset($input['confirmado'])?1:0,$id]);
            $db->prepare('DELETE FROM pedido_itens WHERE pedido_id=?')->execute([$id]);
        } else {
            $query=$db->prepare('INSERT INTO pedidos (cliente_id,origem,estado,atendimento,bairro,endereco,distancia_metros,taxa_centavos,pagamento_previsto,total_centavos,observacao,criado_em,original_json,chave_criacao) VALUES (?,"Balcão","recebido",?,?,?,?,?,?,?,?,?,?,?)');
            $query->execute([$clientId,$type,$neighborhood,$address,$quote['metros'],$fee,$payment,$total,$note,date('Y-m-d H:i:s'),json_encode(['itens'=>$lines,'total'=>$total,'desconto_centavos'=>$discount],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$key]);
            $id=(int)$db->lastInsertId();
            $created=true;
        }
        if ($external) {
            $query=$db->prepare('UPDATE pedidos SET origem=?,conector=?,pedido_externo=?,fingerprint=?,original_json=? WHERE id=?');
            $query->execute([$external['origem'],$external['conector'],$external['pedido_externo'],$external['fingerprint'],json_encode(['itens'=>$lines,'total'=>$total,'solicitacao'=>$external['solicitacao']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
        }
        $db->prepare('UPDATE pedidos SET desconto_centavos=?,desconto_frete_centavos=?,desconto_motivo=?,taxa_ativa=? WHERE id=?')
            ->execute([$discount,$allocated['frete'],$discountReason,$chargeDelivery?1:0,$id]);
        write_lines($db,$id,$lines);
        order_event($db,$id,$old['estado'] ?? 'recebido',$author,isset($old)?'Proposta revisada. '.(isset($input['confirmado'])?'Cliente confirmou o combinado.':'Aguardando confirmação do cliente.'):'Pedido registrado no balcão.');
        $db->commit();
        return $id;
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if ($error instanceof PDOException && ($error->errorInfo[1] ?? 0)===1062 && !$id) {
            $query=$db->prepare('SELECT id FROM pedidos WHERE chave_criacao=?');
            $query->execute([$key]);
            if ($existing=$query->fetchColumn()) return (int)$existing;
        }
        if ($error instanceof PDOException && ($error->errorInfo[1] ?? 0)===1062) {
            throw new DomainException('Já existe cadastro com esse telefone. Selecione o cliente existente.');
        }
        throw $error;
    }
}

function transition_order(PDO $db, int $id, int $version, string $action, string $author, string $reason): void
{
    $targets=['aceitar'=>'em_producao','negociar'=>'aguardando_cliente','recusar'=>'recusado','pronto'=>'pronto','entregar'=>'entregue'];
    $allowed=['aceitar'=>['recebido','aguardando_cliente'],'negociar'=>['recebido'],'recusar'=>['recebido','aguardando_cliente'],'pronto'=>['em_producao'],'entregar'=>['pronto']];
    if (!isset($targets[$action])) throw new DomainException('Ação inválida.');
    $db->beginTransaction();
    try {
        $order = lock_order($db, $id);
        if (!$order) throw new DomainException('Pedido não encontrado.');
        if ($order['estado']===$targets[$action]) {
            $db->commit();
            return;
        }
        if ((int)$order['versao']!==$version || !in_array($order['estado'],$allowed[$action],true)) {
            throw new DomainException('O pedido foi alterado. Atualize antes de continuar.');
        }
        if (in_array($action,['negociar','recusar'],true) && ($reason==='' || strlen($reason)>500)) {
            throw new DomainException('Informe um motivo de até 500 caracteres.');
        }
        if ($action==='aceitar') {
            if (str_starts_with($order['origem'],'WhatsApp') && $order['cliente_id']) {
                $customerQuery=$db->prepare('SELECT nome FROM clientes WHERE id=?');
                $customerQuery->execute([$order['cliente_id']]);
                if ($customerQuery->fetchColumn()==='Cliente do WhatsApp') {
                    throw new DomainException('Complete o nome no cadastro do cliente antes de aceitar.');
                }
            }
            if (!$order['alteracao_confirmada']) throw new DomainException('Confirme a proposta com o cliente antes de aceitar.');
            $quote=delivery_quote($db,$order['atendimento'],$order['bairro'],$order['endereco']);
            if ($quote['taxa']===null) throw new DomainException('Confira a rota da entrega. Acima de 16 km, combine retirada.');
            if (($order['taxa_ativa']?$quote['taxa']:0)!==(int)$order['taxa_centavos'] || $quote['metros']!==$order['distancia_metros']) {
                throw new DomainException('A tarifa mudou. Revise o pedido e confirme o total.');
            }
            $query=$db->prepare('SELECT * FROM pedido_itens WHERE pedido_id=? ORDER BY produto_id');
            $query->execute([$id]);
            $lines=$query->fetchAll();
            if (!$lines) throw new DomainException('Complete os itens antes de aceitar.');
            foreach ($lines as $line) {
                $query=$db->prepare('SELECT * FROM produtos WHERE id=? FOR UPDATE');
                $query->execute([$line['produto_id']]);
                $product=$query->fetch();
                if (!$product || !$product['ativo'] || !$product['disponivel_hoje']) throw new DomainException('Um item está indisponível. Combine a troca.');
                if ($product['prato_id']) {
                    $menu=menu_snapshot($db,$product,null,true);
                    if (!$menu || (int)$menu['id']!==(int)$line['cardapio_id'] || (int)$menu['versao']!==(int)$line['cardapio_versao']) {
                        throw new DomainException('O cardápio do prato mudou. Revise os itens e confirme com o cliente.');
                    }
                } elseif ($product['categoria']==='marmita' && (int)$db->query('SELECT COUNT(*) FROM pratos WHERE ativo=1')->fetchColumn()>0) {
                    throw new DomainException('Escolha o prato e o tamanho no cardápio de hoje antes de aceitar.');
                }
                if ($product['preco_centavos']!==$line['preco_centavos']) throw new DomainException('Um preço mudou. Revise o pedido e confirme o total.');
                if ($product['categoria']!=='marmita' && $product['controla_estoque']) {
                    if ($product['saldo']<$line['quantidade']) throw new DomainException('Saldo insuficiente de '.$product['nome'].'. Combine a troca.');
                    $balance=$product['saldo']-$line['quantidade'];
                    $db->prepare('UPDATE produtos SET saldo=? WHERE id=?')->execute([$balance,$product['id']]);
                    $db->prepare('INSERT INTO estoque_movimentos (produto_id,pedido_item_id,operacao,quantidade,saldo_resultante,motivo,criado_em) VALUES (?,?,"venda",?,?,?,?)')
                        ->execute([$product['id'],$line['id'],-$line['quantidade'],$balance,'Aceite do pedido #'.$id,date('Y-m-d H:i:s')]);
                }
                $db->prepare('UPDATE pedido_itens SET custo_centavos=? WHERE id=?')->execute([$product['custo_centavos'],$line['id']]);
            }
        }
        $query=$db->prepare('UPDATE pedidos SET estado=?,versao=versao+1,aceito_em=COALESCE(aceito_em,?) WHERE id=?');
        $query->execute([$targets[$action],$action==='aceitar'?date('Y-m-d H:i:s'):null,$id]);
        order_event($db,$id,$targets[$action],$author,$reason ?: ESTADOS[$targets[$action]]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}
