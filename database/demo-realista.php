<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
if(!config()['demo'])throw new RuntimeException('Carga restrita ao ambiente de demonstração.');
$db=db();$marker='seed_chef_realista_v1';
$query=$db->prepare('SELECT version FROM schema_migrations WHERE version=?');$query->execute([$marker]);
if($query->fetch()){echo "Demonstração realista já aplicada; registros atuais preservados.\n";exit;}
if((int)$db->query('SELECT COUNT(*) FROM pratos')->fetchColumn()<3)throw new RuntimeException('Execute seed-pratos.php antes.');
mt_srand(16112026);
$db->beginTransaction();
try {
    foreach([['EXTRA-PROTEINA','Porção extra de proteína',350,600],['EXTRA-FRITAS','Porção de batata frita',220,400],['EXTRA-SALADA','Porção de salada',100,250]] as [$sku,$name,$cost,$price]) {
        $db->prepare('INSERT INTO produtos (sku,nome,categoria,custo_centavos,preco_centavos,controla_estoque,saldo,referencia_custo) VALUES (?,?,"adicional",?,?,1,0,"Valores fictícios de demonstração; edite conforme sua operação") ON DUPLICATE KEY UPDATE id=id')->execute([$sku,$name,$cost,$price]);
    }
    $dishes=$db->query('SELECT * FROM pratos WHERE ativo=1 ORDER BY id')->fetchAll();
    $products=$db->query('SELECT * FROM produtos WHERE ativo=1')->fetchAll();$sizes=[];$drinks=[];$addons=[];$skuMap=[];
    foreach($products as $product){$skuMap[$product['sku']]=$product;if($product['prato_id'])$sizes[$product['prato_id']][$product['tamanho']]=$product;elseif($product['categoria']==='bebida')$drinks[]=$product;elseif(in_array($product['sku'],['EXTRA-PROTEINA','OVO','EXTRA-FRITAS','EXTRA-SALADA'],true))$addons[]=$product;}
    $drinkPool=array_values(array_filter($drinks,static fn($p)=>$p['sku']!=='AGUA'));
    $colaNormal=$skuMap['COCA-LATA']??$skuMap['REFRI']??$drinkPool[0];$colaZero=$skuMap['COCA-ZERO-LATA']??$colaNormal;
    $areas=$db->query('SELECT * FROM bairros_entrega WHERE distancia_metros IS NOT NULL AND distancia_metros<=16000 ORDER BY nome')->fetchAll();
    $clients=$db->query('SELECT * FROM clientes WHERE tipo="PF" ORDER BY id LIMIT 65')->fetchAll();
    if(!$clients||!$areas)throw new RuntimeException('Cadastre clientes e bairros antes da carga.');
    foreach($clients as $index=>$client) {
        $db->prepare('UPDATE clientes SET cep=IF(cep="",?,cep),cidade=IF(cidade="","Sinop",cidade),uf=IF(uf="","MT",uf) WHERE id=?')->execute([sprintf('7855%04d',$index),$client['id']]);
    }
    $companies=[];
    foreach(['Horizonte Serviços','Norte Oficina','Madeireira Ipê','Logística Cerrado'] as $index=>$name) {
        $area=$areas[($index*5)%count($areas)];
        $db->prepare('INSERT INTO clientes (nome,tipo,documento,razao_social,bairro,endereco,cep,logradouro,numero,cidade,uf,observacoes) VALUES (?,"PJ",?,?,?,?,?,?,"100","Sinop","MT","Empresa e documento fictícios de demonstração")')
            ->execute([$name.' · demonstração',sprintf('00000000000%03d',$index+1),$name.' Demonstração Ltda.',$area['nome'],'Rua de Demonstração Empresarial, 100',sprintf('7855%04d',900+$index),'Rua de Demonstração Empresarial']);
        $companies[]=['id'=>(int)$db->lastInsertId(),'bairro'=>$area['nome'],'endereco'=>'Rua de Demonstração Empresarial, 100'];
    }
    $start=(new DateTimeImmutable('first day of this month'))->modify('-2 months');$end=new DateTimeImmutable('yesterday');
    $fixtureDates=$db->query('SELECT DISTINCT DATE(aceito_em) FROM pedidos WHERE lote_demo="dia100"')->fetchAll(PDO::FETCH_COLUMN);
    $payments=[];$orderCount=0;$mealCount=0;$daysCount=0;$clientOffset=0;
    $orderInsert=$db->prepare('INSERT INTO pedidos (cliente_id,origem,estado,atendimento,bairro,endereco,distancia_metros,taxa_centavos,pagamento_previsto,total_centavos,observacao,criado_em,aceito_em,lote_demo,chave_criacao,desconto_centavos,desconto_frete_centavos,desconto_motivo,taxa_ativa) VALUES (?,"Demonstração","entregue",?,?,?,?,?,"fiado",?,?,?,?,"chef-realista-v1",?,?,?,?,?)');
    foreach(new DatePeriod($start,new DateInterval('P1D'),$end->modify('+1 day')) as $day) {
        $iso=$day->format('Y-m-d');$weekday=(int)$day->format('N');if($weekday===7||in_array($iso,$fixtureDates,true))continue;$daysCount++;
        $menus=[];
        foreach([0,1,2] as $offset) {
            $dish=$dishes[((int)$day->format('W')+$weekday+$offset*3)%count($dishes)];
            $db->prepare('INSERT INTO cardapios_dia (data,prato_id,nome,composicao) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)')->execute([$iso,$dish['id'],$dish['nome'],$dish['composicao']]);
            $menus[]=$dish+['menu_id'=>(int)$db->lastInsertId()];
        }
        $db->prepare('INSERT IGNORE INTO cardapios_publicacoes (data,versao) VALUES (?,1)')->execute([$iso]);
        $target=mt_rand(92,118);$orders=[];$companyMeals=0;
        if($weekday<=5)for($n=0;$n<2;$n++){$company=$companies[($weekday+$n*2+(int)$day->format('W'))%4];$quantity=mt_rand(5,30);$companyMeals+=$quantity;$orders[]=['client'=>$company,'quantity'=>$quantity,'company'=>true];}
        $remaining=max(35,$target-$companyMeals);$personalCount=min(65,max(30,(int)floor($remaining/1.3)));$quantities=array_fill(0,$personalCount,1);
        for($n=$personalCount;$n<$remaining;$n++)$quantities[mt_rand(0,$personalCount-1)]++;
        for($n=0;$n<$personalCount;$n++){$client=$clients[($clientOffset+$n)%count($clients)];$area=$areas[($clientOffset+$n)%count($areas)];$client['bairro']=$area['nome'];$orders[]=['client'=>$client,'quantity'=>$quantities[$n],'company'=>false,'drink'=>$n<(int)round($personalCount*.4)];}$clientOffset+=7;
        $waterLeft=(int)floor(($orderCount+count($orders))*.03)-(int)floor($orderCount*.03);
        foreach($orders as $n=>$spec) {
            $client=$spec['client'];$dish=$menus[mt_rand(0,99)<55?0:mt_rand(1,2)];$lines=[];$group=md5($iso.'-'.$n);$isOctober=$day->format('m')==='10';$roll=mt_rand(1,100);$size=$roll<=($isOctober?15:30)?'P':($roll<=($isOctober?80:75)?'M':'G');
            $product=$sizes[$dish['id']][$size];$lines[]=checked_demo_line($product,$spec['quantity'],$dish,$group);
            if(!$spec['company']&&$spec['drink']) {
                $roll=mt_rand(1,100);$drink=$waterLeft>0?($skuMap['AGUA']??$drinks[0]):($roll<=50?$colaNormal:($roll<=78?$colaZero:$drinkPool[mt_rand(0,count($drinkPool)-1)]));if($waterLeft>0)$waterLeft--;
                $lines[]=checked_demo_line($drink,1,null,'');
            }
            if(!$spec['company']&&mt_rand(1,100)<=15)$lines[]=checked_demo_line($addons[mt_rand(0,count($addons)-1)],$spec['quantity'],null,$group);
            if(!$spec['company']&&mt_rand(1,100)<=10)$lines[0]['personalizacao']=mt_rand(0,1)?'Sem arroz.':'Sem feijão.';
            $delivery=$spec['company']||mt_rand(1,100)<=70;$quote=$delivery?delivery_quote($db,'entrega',$client['bairro'],$client['endereco']?:'Rua de Demonstração, 10'):['metros'=>null,'taxa'=>0];
            $charge=mt_rand(1,100)>12;$fee=$charge?($quote['taxa']??0):0;$gross=array_map(static fn($line)=>$line['quantidade']*$line['preco_centavos'],$lines);$gross['frete']=$fee;
            $discount=!$spec['company']&&mt_rand(1,100)<=10?mt_rand(1,3)*100:0;$allocation=allocate_discount($gross,$discount);
            foreach($lines as $i=>&$line)$line['desconto_centavos']=$allocation[$i];unset($line);
            $stamp=$iso.' '.sprintf('%02d:%02d:00',10+intdiv($n,35),$n%60);$total=array_sum($gross)-$discount;$reason=$discount?'Campanha de marketing':'';
            $orderInsert->execute([$client['id'],$delivery?'entrega':'retirada',$delivery?$client['bairro']:'',$delivery?$client['endereco']:'',$quote['metros'],$fee,$total,'Dados fictícios de demonstração',$stamp,$stamp,md5('chef-realista-'.$iso.'-'.$n),$discount,$allocation['frete'],$reason,$charge?1:0]);
            $id=(int)$db->lastInsertId();write_lines($db,$id,$lines);
            foreach($lines as $line){$db->prepare('UPDATE pedido_itens SET custo_centavos=? WHERE pedido_id=? AND produto_id=?')->execute([$line['demo_custo'],$id,$line['produto_id']]);}
            $db->prepare('UPDATE pedidos SET original_json=? WHERE id=?')->execute([json_encode(['itens'=>$lines,'total'=>$total,'desconto_centavos'=>$discount],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$id]);
            order_event($db,$id,'entregue','Demonstração','Venda fictícia concluída.');
            $payDate=$spec['company']?$day->modify('friday this week')->format('Y-m-d'):$iso;
            if($payDate<=$end->format('Y-m-d'))$payments[]=['id'=>$id,'date'=>$payDate,'amount'=>$total,'company'=>$spec['company']];
            $orderCount++;$mealCount+=$spec['quantity'];
        }
    }
    for($i=count($payments)-1;$i>0;$i--){$j=mt_rand(0,$i);[$payments[$i],$payments[$j]]=[$payments[$j],$payments[$i]];}
    $majority=(int)floor(count($payments)*.8);
    foreach($payments as $index=>$payment){$method=$index<$majority?(mt_rand(0,1)?'Pix':'crédito'):(mt_rand(0,1)?'dinheiro':'débito');$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,pedido_id,forma,descricao,chave) VALUES ("recebimento",?,?,?,?,?,?)')->execute([$payment['amount'],$payment['date'],$payment['id'],$method,$payment['company']?'Liquidação semanal · demonstração':'Recebimento · demonstração','receber-'.$payment['id']]);if(!$payment['company'])$db->prepare('UPDATE pedidos SET pagamento_previsto=? WHERE id=?')->execute([$method,$payment['id']]);}
    foreach([0,1,2] as $offset){$month=$start->modify('+'.$offset.' months');if($month>$end)continue;foreach([['Aluguel','fixo',250000],['Energia','variavel',78000],['Gás','variavel',56000],['Salário · cozinheiro','fixo',270000],['Salário · atendente','fixo',170000],['Entregadores','variavel',120000],['Sistema','fixo',7900],['Contador','fixo',24000],['Marketing','variavel',35000],['Alvará','fixo',4500]] as [$category,$nature,$amount]){$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,categoria,forma,descricao,chave,natureza) VALUES ("despesa",?,?,?,"manual",?,?,?)')->execute([$amount,$month->format('Y-m-d'),$category,$category.' · demonstração',md5('custo-demo-'.$month->format('Y-m').'-'.$category),$nature]);}}
    foreach([0,1,2] as $offset){$month=$start->modify('+'.$offset.' months');if($month>$end)continue;foreach([['Arroz',200,'kg',600],['Feijão',90,'kg',800],['Embalagens',2800,'un',80],['Proteínas variadas',500,'kg',2200]] as [$item,$quantity,$unit,$unitCost]){$db->prepare('INSERT INTO financeiro_movimentos (tipo,valor_centavos,data,categoria,forma,descricao,chave,natureza,item_estoque,quantidade,unidade) VALUES ("despesa",?,?,"Compra de estoque","manual",?,?,"estoque",?,?,?)')->execute([$quantity*$unitCost,$month->format('Y-m-d'),'Compra de '.$item.' · demonstração',md5('compra-demo-'.$month->format('Y-m').'-'.$item),$item,$quantity,$unit]);}}
    $coverage=stock_coverage($db);uasort($coverage,static fn($a,$b)=>$b['media']<=>$a['media']);$index=0;
    foreach($coverage as $item){$days=$index===0?4.5:($index===1?2.5:($index===2?.8:[6,12,18,24][mt_rand(0,3)]));$balance=$item['media']>0?max($index<3?0:1,(int)floor($item['media']*$days)):mt_rand(1,12);$delta=$balance-$item['saldo'];$db->prepare('UPDATE produtos SET saldo=? WHERE id=?')->execute([$balance,$item['id']]);$db->prepare('INSERT INTO estoque_movimentos (produto_id,operacao,quantidade,saldo_resultante,motivo,criado_em,chave) VALUES (?,"ajuste_demo",?,?,"Estoque fictício para demonstrar cobertura de 1 a 4 semanas e alertas",?,?)')->execute([$item['id'],$delta,$balance,date('Y-m-d H:i:s'),'demo-realista-'.$item['id']]);$index++;}
    $db->prepare('INSERT INTO schema_migrations (version,applied_at) VALUES (?,?)')->execute([$marker,date('Y-m-d H:i:s')]);$db->commit();
    echo json_encode(['dias'=>$daysCount,'pedidos'=>$orderCount,'marmitas'=>$mealCount,'empresas'=>4,'pagamentos'=>count($payments),'pix_credito'=>$majority],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
}catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}

function checked_demo_line(array $product,int $quantity,?array $dish,string $group): array
{
 return ['produto_id'=>$product['id'],'sku'=>$product['sku'],'rotulo'=>$dish?$dish['nome'].' · '.$product['tamanho']:$product['nome'],'categoria'=>$product['categoria'],'tamanho'=>$product['tamanho'],'quantidade'=>$quantity,'preco_centavos'=>$product['preco_centavos'],'prato_id'=>$product['prato_id'],'cardapio_id'=>$dish['menu_id']??null,'cardapio_versao'=>$dish?1:null,'composicao'=>$dish['composicao']??'','personalizacao'=>'','grupo'=>$group,'demo_custo'=>$product['custo_centavos']];
}
