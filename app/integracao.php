<?php
declare(strict_types=1);

function integration_text(array $data, string $key, int $limit, string $default=''): string
{
    if (isset($data[$key]) && !is_string($data[$key])) {
        throw new DomainException('Campo inválido: '.$key,422);
    }
    $text=input_string($data,$key,$default);
    if (strlen($text)>$limit) throw new DomainException('Campo muito longo: '.$key,422);
    return $text;
}

function receive_external_order(PDO $db, array $payload, string $connector, bool $simulation=false): array
{
    $externalId=integration_text($payload,'pedido_externo',100);
    $customer=$payload['cliente']??[];
    $service=$payload['atendimento']??[];
    $items=$payload['itens']??[];
    if ($externalId==='' || !is_array($customer) || !is_array($service) || !is_array($items) || !array_is_list($items) || count($items)>50) {
        throw new DomainException('Confira o identificador, cliente, atendimento e itens do pedido.',422);
    }
    $phone=preg_replace('/\D/','',integration_text($customer,'telefone',25));
    if (!preg_match('/^55[0-9]{10,11}$/',$phone)) throw new DomainException('Informe telefone com país 55 e DDD.',422);
    $name=integration_text($customer,'nome',100);
    $type=integration_text($service,'tipo',20,'retirada');
    if (!in_array($type,['retirada','entrega'],true)) throw new DomainException('Atendimento deve ser retirada ou entrega.',422);
    $address=integration_text($service,'endereco',250);
    $neighborhood=integration_text($service,'bairro',100);
    $payment=integration_text($payload,'pagamento_previsto',20,'Pix');
    $summary=integration_text($payload,'resumo_cliente',2000);
    if (!$items && $summary==='') throw new DomainException('Informe itens ou um resumo para conferência.',422);
    $normalized=[];
    foreach ($items as $item) {
        if (!is_array($item)) throw new DomainException('Item inválido.',422);
        $sku=integration_text($item,'sku',40);
        $quantity=$item['quantidade']??null;
        $price=$item['preco_cotado_centavos']??null;
        if ($sku==='' || !is_int($quantity) || $quantity<1 || $quantity>500
            || ($price!==null && (!is_int($price) || $price<0 || $price>100000000))) {
            throw new DomainException('Informe SKU, quantidade inteira de 1 a 500 e preço em centavos.',422);
        }
        $customization=integration_text($item,'personalizacao',500);
        $group=integration_text($item,'grupo',36);
        if($group!==''&&!preg_match('/^[A-Za-z0-9_-]{1,36}$/',$group))throw new DomainException('Grupo de item inválido.',422);
        $itemKey=$sku.($customization!==''||$group!==''?'|'.hash('sha256',$customization.'|'.$group):'');
        if(isset($normalized[$itemKey]))throw new DomainException('Agrupe as quantidades de itens idênticos na mesma linha.',422);
        $normalized[$itemKey]=['sku'=>$sku,'quantidade'=>$quantity,'preco_cotado_centavos'=>$price];
        if ($customization!=='') $normalized[$itemKey]['personalizacao']=$customization;
        if ($group!=='') $normalized[$itemKey]['grupo']=$group;
    }
    ksort($normalized);
    $canonical=['cliente'=>['nome'=>$name,'telefone'=>$phone],'atendimento'=>['tipo'=>$type,'bairro'=>$neighborhood,'endereco'=>$address],
        'pagamento_previsto'=>$payment,'itens'=>array_values($normalized),'resumo_cliente'=>$summary];
    $fingerprint=hash('sha256',json_encode($canonical,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    $query=$db->prepare('SELECT id,fingerprint,estado FROM pedidos WHERE conector=? AND pedido_externo=?');
    $query->execute([$connector,$externalId]);
    if ($old=$query->fetch()) {
        if (!hash_equals($old['fingerprint'],$fingerprint)) throw new DomainException('Este identificador já recebeu outro conteúdo. Confira o pedido original.',409);
        return ['pedido_id'=>$old['id'],'estado'=>$old['estado'],'repetido'=>true];
    }
    $lines=[];
    $query=$db->prepare('SELECT * FROM produtos WHERE sku=?');
    foreach ($normalized as $item) {
        $query->execute([$item['sku']]);
        $product=$query->fetch();
        $menu=$product?menu_snapshot($db,$product):null;
        $lines[]=['produto_id'=>$product['id']??null,'sku'=>$item['sku'],'rotulo'=>$product['nome']??$item['sku'],
            'categoria'=>$product['categoria']??'adicional','tamanho'=>$product['tamanho']??'',
            'quantidade'=>$item['quantidade'],'preco_centavos'=>$item['preco_cotado_centavos']??($product['preco_centavos']??0),
            'prato_id'=>$product['prato_id']??null,'cardapio_id'=>$menu['id']??null,'cardapio_versao'=>$menu['versao']??null,
            'composicao'=>$menu['composicao']??'','personalizacao'=>$item['personalizacao']??'','grupo'=>$item['grupo']??''];
        if ($menu) $lines[array_key_last($lines)]['rotulo']=$menu['nome'].' · '.$product['tamanho'];
    }
    $id=save_order($db,['novo_cliente'=>$name?:'Cliente do WhatsApp','telefone'=>$phone,'pagamento'=>$payment,
        'atendimento'=>$type,'bairro'=>$neighborhood,'endereco'=>$address,'observacao'=>$summary,
        'chave'=>md5('external:'.$connector.':'.$externalId)],$simulation?'Simulador':'Automação externa',
        ['itens'=>$lines,'origem'=>$simulation?'WhatsApp · simulação':'WhatsApp','conector'=>$connector,
            'pedido_externo'=>$externalId,'fingerprint'=>$fingerprint,'solicitacao'=>$canonical],$created);

    $query=$db->prepare('SELECT fingerprint,estado FROM pedidos WHERE id=?');
    $query->execute([$id]);
    $saved=$query->fetch();
    if (!hash_equals($saved['fingerprint'],$fingerprint)) throw new DomainException('Conflito de conteúdo para o mesmo identificador.',409);
    return ['pedido_id'=>$id,'estado'=>$saved['estado'],'repetido'=>!$created];
}

function edit_customer(PDO $db, array $input): void
{
    $id=(int)($input['id']??0);
    $version=(int)($input['versao']??0);
    $query=$db->prepare('SELECT * FROM clientes WHERE id=?');$query->execute([$id]);$old=$query->fetch();
    if(!$old)throw new DomainException('Cliente não encontrado.');
    $data=customer_fields($input,$old);
    try {
        $fields=array_keys($data);$query=$db->prepare('UPDATE clientes SET '.implode(',',array_map(static fn($field)=>$field.'=?',$fields)).',versao=versao+1 WHERE id=? AND versao=?');
        $query->execute([...array_values($data),$id,$version]);
        if (!$query->rowCount()) throw new DomainException('O cadastro mudou. Atualize e confira os dados.');
    } catch(PDOException $error) {
        if (($error->errorInfo[1]??0)===1062) throw new DomainException('Este telefone ou CPF/CNPJ pertence a outro cadastro.');
        throw $error;
    }
}
