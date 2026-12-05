<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if(PHP_SAPI!=='cli'||!str_contains(config()['dsn'],'dbname=hld_operacao_test;'))throw new RuntimeException('Use o banco isolado.');
function company_check(bool $ok,string $message): void{if(!$ok)throw new RuntimeException($message);echo "OK · $message\n";}
$db=db();$client=create_customer($db,['nome'=>'Empresa lote teste '.bin2hex(random_bytes(4)),'tipo'=>'PJ']);$other=create_customer($db,['nome'=>'Consumidor de teste empresa']);
$meal=null;foreach(sale_catalog($db) as $entry)if($entry['categoria']==='marmita'){$meal=$entry;break;}
$orders=[];foreach([$client,$client,$other] as $customer){$id=save_order($db,['cliente_id'=>$customer,'itens_json'=>json_encode([['produto_id'=>$meal['id'],'quantidade'=>2]]),'atendimento'=>'retirada','pagamento'=>'fiado','chave'=>bin2hex(random_bytes(16))],'Teste empresa');transition_order($db,$id,1,'aceitar','Teste empresa','');$orders[]=$id;}
$input=['cliente_id'=>$client,'data'=>date('Y-m-d'),'forma'=>'Pix','pedidos'=>$orders];$rejected=false;try{receive_company_orders($db,$input);}catch(DomainException){$rejected=true;}company_check($rejected,'Lote com pedido de outro cliente é rejeitado');
$q=$db->prepare('SELECT COUNT(*) FROM financeiro_movimentos WHERE pedido_id IN (?,?,?) AND tipo="recebimento"');$q->execute($orders);company_check((int)$q->fetchColumn()===0,'Falha de lote não registra recebimentos parciais');
$input['pedidos']=array_slice($orders,0,2);receive_company_orders($db,$input);receive_company_orders($db,$input);$q->execute($orders);company_check((int)$q->fetchColumn()===2,'Lote recebe dois pedidos uma única vez');
$pending=save_order($db,['cliente_id'=>$client,'itens_json'=>json_encode([['produto_id'=>$meal['id'],'quantidade'=>3]]),'atendimento'=>'retirada','pagamento'=>'fiado','chave'=>bin2hex(random_bytes(16))],'Teste empresa');transition_order($db,$pending,1,'aceitar','Teste empresa','');
if (!is_dir(__DIR__.'/artifacts')) mkdir(__DIR__.'/artifacts', 0777, true);
file_put_contents(__DIR__.'/artifacts/empresa-fixture.json',json_encode(['cliente'=>$client,'pedido'=>$pending]));
echo "Recebimento semanal agrupado validado.\n";
