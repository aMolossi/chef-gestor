<?php
declare(strict_types=1);

function checkout_catalog(PDO $db, array $includeIds=[]): array
{
    $products=sale_catalog($db,false,$includeIds);
    $dishes=[];$drinks=[];$addons=[];
    $fixed=['EXTRA-PROTEINA','OVO','EXTRA-FRITAS','EXTRA-SALADA'];
    foreach($products as $product) {
        if($product['categoria']==='marmita') {
            $key=(string)($product['prato_id']?:'legado');
            if(!isset($dishes[$key]))$dishes[$key]=['id'=>$key,'nome'=>$product['prato_nome']?:'Marmita sem prato definido','composicao'=>$product['composicao']??'Selecione um prato publicado para hoje.','tamanhos'=>[]];
            $dishes[$key]['tamanhos'][]=$product;
        } else {
            if($product['categoria']==='adicional' && in_array($product['sku'],$fixed,true))$addons[]=$product;
            $drinks[]=$product;
        }
    }
    return compact('dishes','drinks','addons','products');
}

function checked_cart(PDO $db, string $json): array
{
    if(strlen($json)>60000)throw new DomainException('O pedido ficou muito grande. Reduza os itens.');
    try{$items=json_decode($json,true,16,JSON_THROW_ON_ERROR);}catch(JsonException){throw new DomainException('Confira os itens do pedido.');}
    if(!is_array($items)||!array_is_list($items)||!$items||count($items)>50)throw new DomainException('Adicione de 1 a 50 linhas ao pedido.');
    $products=array_column($db->query('SELECT * FROM produtos')->fetchAll(),null,'id');$lines=[];
    foreach($items as $item) {
        if(!is_array($item))throw new DomainException('Item inválido no pedido.');
        $id=filter_var($item['produto_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $quantity=filter_var($item['quantidade']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>500]]);
        if(!$id||!$quantity||!isset($products[$id]))throw new DomainException('Confira produto, tamanho e quantidade mínima de 1.');
        $group=input_string($item,'grupo');
        if($group!==''&&!preg_match('/^[A-Za-z0-9_-]{1,36}$/',$group))throw new DomainException('Agrupamento inválido. Reabra o pedido.');
        $note=item_customization([$id=>$item['personalizacao']??''],$id);
        $line=checked_product_line($db,$products[$id],$quantity,$note);
        $line['grupo']=$group;$lines[]=$line;
    }
    return $lines;
}


function allocate_discount(array $gross, int $discount): array
{
    $total=array_sum($gross);
    if($discount<0||$discount>$total)throw new DomainException('O desconto não pode superar o total do pedido.');
    $result=array_fill_keys(array_keys($gross),0);
    if($discount===0||$total===0)return $result;
    $remainders=[];$used=0;
    foreach($gross as $key=>$value){$part=$discount*$value;$result[$key]=intdiv($part,$total);$remainders[$key]=$part%$total;$used+=$result[$key];}
    arsort($remainders,SORT_NUMERIC);
    foreach($remainders as $key=>$unused){if($used===$discount)break;$result[$key]++;$used++;}
    return $result;
}

function discount_reason(PDO $db, array $input, int $discount): string
{
    if($discount===0)return '';
    $reason=input_string($input,'desconto_motivo');
    if($reason==='novo') {
        $reason=input_string($input,'desconto_personalizado');
        if($reason===''||strlen($reason)>120)throw new DomainException('Informe um motivo de desconto de até 120 caracteres.');
        $db->prepare('INSERT INTO motivos_desconto (nome) VALUES (?) ON DUPLICATE KEY UPDATE id=id')->execute([$reason]);
        return $reason;
    }
    $query=$db->prepare('SELECT nome FROM motivos_desconto WHERE nome=? AND ativo=1');$query->execute([$reason]);
    if(!$value=$query->fetchColumn())throw new DomainException('Escolha o motivo do desconto.');
    return $value;
}

function initial_cart(array $lines): array
{
    return array_map(static fn($line)=>['produto_id'=>(int)$line['produto_id'],'quantidade'=>(int)$line['quantidade'],'personalizacao'=>$line['personalizacao']??'','grupo'=>$line['grupo']??''],array_values(array_filter($lines,static fn($line)=>$line['produto_id']!==null)));
}
