<?php
declare(strict_types=1);

const COST_CATEGORIES=['Aluguel','Energia','Água','Gás','Salário · cozinheiro','Salário · atendente','Provisões de pessoal','Entregadores','Alvará','Licença sanitária','Impostos','Tarifas de cartão','Internet','Limpeza e higiene','Manutenção','Controle de pragas','Sistema','Contador','Marketing','Promoções e ofertas','Compra de estoque','Outros'];

function record_operational_cost(PDO $db, array $input): void
{
    $date=input_string($input,'data');$description=input_string($input,'descricao');$category=input_string($input,'categoria');$key=input_string($input,'chave');
    $default=in_array($category,['Aluguel','Pessoal','Salário · cozinheiro','Salário · atendente','Alvará','Sistema','Contador'],true)?'fixo':($category==='Compra de estoque'?'estoque':'variavel');
    $nature=input_string($input,'natureza',$default);$item='';$quantity=null;$unit='';$productId=null;
    $amount=decimal_cents(input_string($input,'valor','0')?:'0');
    if($nature==='estoque') {
        $item=input_string($input,'item_estoque',$description);$quantityText=input_string($input,'quantidade','1');$unit=input_string($input,'unidade','un');
        if(!preg_match('/^([0-9]{1,5})(?:[,.]([0-9]{1,3}))?$/',$quantityText,$matches))throw new DomainException('Informe uma quantidade de estoque válida, com até três casas decimais.');
        $milli=(int)$matches[1]*1000+(int)str_pad($matches[2]??'',3,'0');
        if($milli<=0||$milli>50000000||!in_array($unit,['un','kg','litro','pacote'],true)||$item===''||strlen($item)>100)throw new DomainException('Confira item, quantidade e unidade da compra.');
        $quantity=number_format($milli/1000,3,'.','');
        if(isset($input['custo_unitario'])&&input_string($input,'custo_unitario')!=='')$amount=intdiv($milli*decimal_cents(input_string($input,'custo_unitario'))+500,1000);
        $productId=(int)($input['produto_id']??0)?:null;
        if($productId&&($milli%1000!==0||$unit!=='un'))throw new DomainException('Reposição de produto do catálogo exige unidades inteiras.');
    }
    if($amount<=0||$amount>2147483647||!valid_date($date)||$description===''||strlen($description)>500||$category===''||strlen($category)>80
        ||!in_array($nature,['fixo','variavel','estoque'],true)||!preg_match('/^[a-f0-9]{32}$/',$key))throw new DomainException('Confira valor, data, categoria e descrição do custo.');
    $db->beginTransaction();
    try {
        $product=null;
        if($productId){
            $query=$db->prepare('SELECT * FROM produtos WHERE id=? FOR UPDATE');$query->execute([$productId]);$product=$query->fetch();
            if(!$product||!$product['controla_estoque']||$product['categoria']==='marmita')throw new DomainException('Selecione uma bebida ou adicional com controle de estoque.');
        }
        $query=$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,categoria,forma,descricao,chave,natureza,item_estoque,quantidade,unidade,produto_id) VALUES ("despesa",?,?,?,"manual",?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $query->execute([$amount,$date,$category,$description,$key,$nature,$item,$quantity,$unit,$productId]);
        if($query->rowCount()===1 && $productId) {
            $balance=(int)$product['saldo']+(int)$quantity;
            $db->prepare('UPDATE produtos SET saldo=? WHERE id=?')->execute([$balance,$productId]);
            $db->prepare('INSERT INTO estoque_movimentos (produto_id,operacao,quantidade,saldo_resultante,motivo,criado_em,chave) VALUES (?,"reposicao",?,?,?,?,?)')
                ->execute([$productId,(int)$quantity,$balance,'Compra de estoque · '.$description,date('Y-m-d H:i:s'),'compra-'.$key]);
        }
        $db->commit();
    } catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
}

function cost_report(PDO $db, string $from, string $to): array
{
    $report=report_data($db,$from,$to);$expenses=['fixo'=>0,'variavel'=>0,'estoque'=>0];$byCategory=[];$purchases=[];
    foreach($report['movements'] as $movement) {
        if($movement['tipo']!=='despesa')continue;
        $expenses[$movement['natureza']]+=$movement['valor_centavos'];
        $key=$movement['natureza'].'|'.$movement['categoria'];
        if(!isset($byCategory[$key]))$byCategory[$key]=['natureza'=>$movement['natureza'],'categoria'=>$movement['categoria'],'valor'=>0];
        $byCategory[$key]['valor']+=$movement['valor_centavos'];
        if($movement['natureza']==='estoque')$purchases[]=$movement;
    }
    $query=$db->prepare('SELECT desconto_motivo motivo,COUNT(*) pedidos,SUM(desconto_centavos) valor FROM pedidos WHERE aceito_em>=? AND aceito_em<? AND estado NOT IN ("cancelado","recusado") AND desconto_centavos>0 GROUP BY desconto_motivo ORDER BY valor DESC');
    $query->execute([$from.' 00:00:00',(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00']);$discounts=$query->fetchAll();
    $result=$report['totals']['faturamento']-$report['totals']['custos']-$expenses['fixo']-$expenses['variavel'];
    return compact('report','expenses','byCategory','purchases','discounts','result');
}
