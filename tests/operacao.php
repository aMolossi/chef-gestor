<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if (!str_contains(config()['dsn'],'dbname=hld_operacao_test;')) {
    throw new RuntimeException('Configure um banco separado hld_operacao_test para este teste.');
}
function verify(bool $ok,string $text): void {
    if (!$ok) throw new RuntimeException($text);
    echo "OK · $text\n";
}
function rejected(callable $call,string $text): void {
    try {$call();} catch (DomainException $e) {echo "OK · $text\n";return;}
    throw new RuntimeException('Deveria rejeitar: '.$text);
}
foreach ([[5000,0],[5001,500],[10000,500],[10001,1000],[16000,1000],[16001,null],[null,null]] as [$meters,$expected]) {
    verify(delivery_fee($meters)===$expected,'Limite de entrega '.($meters??'desconhecido'));
}
$db=db();
$data=['cliente_id'=>'1','pagamento'=>'fiado','atendimento'=>'retirada','quantidades'=>[2=>'2',5=>'3'],'chave'=>bin2hex(random_bytes(16))];
$id=save_order($db,$data,'Teste');
verify(save_order($db,$data,'Teste')===$id,'Reenvio cria um único pedido');
$before=(int)$db->query('SELECT saldo FROM produtos WHERE id=5')->fetchColumn();
rejected(fn()=>transition_order($db,$id,1,'aceitar','Teste',''),'Saldo insuficiente bloqueia aceite');
verify((int)$db->query('SELECT saldo FROM produtos WHERE id=5')->fetchColumn()===$before,'Rollback preserva estoque');
$edit=$data;
$edit['id']=$id;$edit['versao']=1;$edit['quantidades']=[2=>'2',5=>'2',4=>'1'];$edit['confirmado']='on';
save_order($db,$edit,'Teste');
verify(order_detail($db,$id)['total_centavos']===5600,'Troca de bebida recalcula R$ 56');
rejected(fn()=>save_order($db,$edit,'Teste'),'Versão antiga rejeitada');
transition_order($db,$id,2,'aceitar','Teste','');
transition_order($db,$id,2,'aceitar','Teste','');
verify((int)$db->query('SELECT saldo FROM produtos WHERE id=5')->fetchColumn()===0,'Aceite repetido baixa suco uma vez');
verify((int)$db->query("SELECT COUNT(*) FROM estoque_movimentos m JOIN produtos p ON p.id=m.produto_id WHERE p.categoria='marmita'")->fetchColumn()===0,'Marmitas sem movimento físico');
$detail=order_detail($db,$id);
verify($detail['itens'][0]['custo_centavos']!==null,'Aceite grava custo histórico');
transition_order($db,$id,3,'pronto','Teste','');
transition_order($db,$id,4,'entregar','Teste','');
verify(order_detail($db,$id)['estado']==='entregue','Percurso até entrega');
verify(json_decode(order_detail($db,$id)['original_json'],true)['total']===5800,'Pedido original preservado');
$db->exec("UPDATE bairros_entrega SET distancia_metros=10001 WHERE nome='Jardim Santa Mônica'");
$data['chave']=bin2hex(random_bytes(16));$data['quantidades']=[2=>'1'];$data['atendimento']='entrega';$data['bairro']='Jardim Santa Mônica';$data['endereco']='Endereço fictício';
$delivered=save_order($db,$data,'Teste');
verify(order_detail($db,$delivered)['total_centavos']===3000,'Frete soma uma vez ao pedido');
transition_order($db,$delivered,1,'aceitar','Teste','');
$db->exec("UPDATE bairros_entrega SET distancia_metros=NULL WHERE nome='Outro'");
$data['chave']=bin2hex(random_bytes(16));$data['bairro']='Outro';
$pending=save_order($db,$data,'Teste');
rejected(fn()=>transition_order($db,$pending,1,'aceitar','Teste',''),'Rota desconhecida impede aceite');

$db->exec('UPDATE produtos SET saldo=1 WHERE id=4');
$race=['cliente_id'=>'1','pagamento'=>'Pix','atendimento'=>'retirada','quantidades'=>[2=>'1',4=>'1']];
$race['chave']=bin2hex(random_bytes(16));$a=save_order($db,$race,'Teste');
$race['chave']=bin2hex(random_bytes(16));$b=save_order($db,$race,'Teste');
$processes=[];
foreach ([$a,$b] as $target) {
    $processes[]=proc_open([PHP_BINARY,__DIR__.'/aceitar-worker.php',(string)$target], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
}
$results=array_map('proc_close',$processes);
sort($results);
verify($results===[0,2],'Disputa concorrente pela última água aceita um pedido');
verify((int)$db->query('SELECT saldo FROM produtos WHERE id=4')->fetchColumn()===0,'Concorrência preserva saldo zero');

echo "Operação aprovada.\n";
