<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/app/bootstrap.php';
if (!config()['demo'] || !str_contains(config()['dsn'],'dbname=hld_demo;')) {
    throw new RuntimeException('Execute somente no banco fictício separado hld_demo.');
}
$db=db();
if ($db->query('SELECT COUNT(*) FROM pedidos WHERE lote_demo IS NOT NULL')->fetchColumn()) {
    throw new RuntimeException('A demonstração já foi carregada.');
}
mt_srand(1442);
$base=date('Y-m-d');
$oldDate=(new DateTimeImmutable('-8 days'))->format('Y-m-d');
$db->prepare('UPDATE pedidos SET criado_em=CONCAT(?," 11:00:00"),aceito_em=IF(aceito_em IS NULL,NULL,CONCAT(?," 11:05:00"))')->execute([$oldDate,$oldDate]);
$db->prepare('UPDATE pedido_eventos SET criado_em=CONCAT(?," 11:05:00")')->execute([$oldDate]);
$catalog=json_decode(file_get_contents(__DIR__.'/bebidas.json'),true,512,JSON_THROW_ON_ERROR);
foreach ($catalog as [$sku,$name,$cost,$note]) {
    $query=$db->prepare('INSERT INTO produtos (sku,nome,categoria,custo_centavos,preco_centavos,saldo,referencia_custo) VALUES (?,?,"bebida",?,?,1000,?)');
    $query->execute([$sku,$name,$cost,suggested_price($cost,3000),'Pesquisa 14/11/2026 · '.$note]);
}
$db->exec("UPDATE produtos SET ativo=0 WHERE sku IN ('REFRI','CERVEJA')");
$db->exec("UPDATE produtos SET saldo=1000 WHERE sku IN ('AGUA','SUCO-UVA','OVO')");
$db->exec("UPDATE produtos SET preco_centavos=CEIL(custo_centavos*10000/7000),referencia_custo='Custo ilustrativo de demonstração' WHERE sku IN ('AGUA','SUCO-UVA')");
$areas=$db->query('SELECT * FROM bairros_entrega WHERE distancia_metros IS NOT NULL AND distancia_metros<=16000 ORDER BY nome')->fetchAll();
$groups=[[],[],[]];
foreach($areas as $area) $groups[$area['distancia_metros']<=5000?0:($area['distancia_metros']<=10000?1:2)][]=$area;
$firstNames=['Ana','Bruno','Carla','Diego','Elisa','Fabio','Gabriela','Henrique','Isabela','Joao','Karen','Lucas','Marina'];
$lastNames=['Martins','Almeida','Santos','Lima','Costa'];
$clients=[];
for($i=0;$i<65;$i++){
    $name=$firstNames[$i%13].' '.$lastNames[intdiv($i,13)].' (demo)';
    $area=$areas[mt_rand(0,count($areas)-1)];
    $query=$db->prepare('INSERT INTO clientes (nome,bairro,endereco,observacoes) VALUES (?,?,?,"Cadastro fictício")');
    $query->execute([$name,$area['nome'],'Endereço fictício para avaliação, '.($i+1)]);
    $clients[]=(int)$db->lastInsertId();
}
$products=$db->query('SELECT * FROM produtos WHERE ativo=1')->fetchAll();
$bySku=array_column($products,null,'sku');
$sizes=array_merge(array_fill(0,25,'MARM-P'),array_fill(0,50,'MARM-M'),array_fill(0,25,'MARM-G'));
shuffle($sizes);
$drinkOrders=range(0,74);shuffle($drinkOrders);$drinkOrders=array_slice($drinkOrders,0,30);
$drinks=[];
$otherSkus=['SPRITE-LATA','SPRITE-ZERO-LATA','FANTA-LATA','COCA-2L','COCA-ZERO-2L','GUARANA-2L','ORIGINAL-LATA','HEINEKEN-LATA','SPATEN-LATA','SPRITE-2L'];
foreach($drinkOrders as $index=>$position){
    $drinks[$position]=$index<2?'AGUA':($index<20?($index%2?'COCA-LATA':'COCA-ZERO-LATA'):$otherSkus[($index-20)%count($otherSkus)]);
}
$cursor=0;
for($i=0;$i<75;$i++){
    $quantities=[];
    $units=$i<25?2:1;
    for($j=0;$j<$units;$j++){
        $product=$bySku[$sizes[$cursor++]];
        $quantities[$product['id']]=($quantities[$product['id']]??0)+1;
    }
    if(isset($drinks[$i])) $quantities[$bySku[$drinks[$i]]['id']]=1;
    $group=$groups[$i%3];$area=$group[mt_rand(0,count($group)-1)];
    $data=['cliente_id'=>$clients[$i%65],'atendimento'=>$i%5===0?'retirada':'entrega','bairro'=>$area['nome'],'endereco'=>'Endereço fictício para avaliação, '.($i+1),'pagamento'=>$i<60?'Pix':'fiado','quantidades'=>$quantities,'chave'=>bin2hex(random_bytes(16))];
    $id=save_order($db,$data,'Demonstração');
    transition_order($db,$id,1,'aceitar','Demonstração','');
    transition_order($db,$id,2,'pronto','Demonstração','');
    transition_order($db,$id,3,'entregar','Demonstração','');
    $hour=sprintf('%s %02d:%02d:00',$base,10+intdiv($i,60),$i%60);
    $db->prepare('UPDATE pedidos SET lote_demo="dia100",criado_em=?,aceito_em=? WHERE id=?')->execute([$hour,$hour,$id]);
    $db->prepare('UPDATE pedido_eventos SET criado_em=? WHERE pedido_id=?')->execute([$hour,$id]);
    if($i<60) receive_order($db,$id,$base,'Pix');
}
for($month=1;$month<=12;$month++){
    $date=(new DateTimeImmutable('first day of this month'))->modify("-$month months +9 days")->format('Y-m-d');
    for($i=0;$i<3;$i++){
        $id=save_order($db,['cliente_id'=>$clients[$i],'atendimento'=>'retirada','pagamento'=>'Pix','quantidades'=>[$bySku['MARM-M']['id']=>1],'chave'=>bin2hex(random_bytes(16))],'Amostra histórica');
        transition_order($db,$id,1,'aceitar','Amostra histórica','');
        transition_order($db,$id,2,'pronto','Amostra histórica','');
        transition_order($db,$id,3,'entregar','Amostra histórica','');
        $db->prepare('UPDATE pedidos SET lote_demo="historico",criado_em=CONCAT(?," 11:00:00"),aceito_em=CONCAT(?," 11:05:00") WHERE id=?')->execute([$date,$date,$id]);
        $db->prepare('UPDATE pedido_eventos SET criado_em=CONCAT(?," 11:05:00") WHERE pedido_id=?')->execute([$date,$id]);
        receive_order($db,$id,$date,'Pix');
    }
    record_expense($db,['data'=>$date,'valor'=>'15,00','categoria'=>'Operacional','descricao'=>'Despesa fictícia da amostra histórica','chave'=>bin2hex(random_bytes(16))]);
}
record_expense($db,['data'=>$base,'valor'=>'80,00','categoria'=>'Operacional','descricao'=>'Despesa operacional de demonstração','chave'=>bin2hex(random_bytes(16))]);
record_expense($db,['data'=>$base,'valor'=>'30,00','categoria'=>'Entrega','descricao'=>'Custo de entregas de demonstração','chave'=>bin2hex(random_bytes(16))]);
$report=report_data($db,$base,$base);
echo json_encode($report['totals'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
