<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if(PHP_SAPI!=='cli'||!str_contains(config()['dsn'],'dbname=hld_operacao_test;'))throw new RuntimeException('Use hld_operacao_test.');
function balc_check(bool $ok,string $text): void {if(!$ok)throw new RuntimeException($text);echo "OK · $text\n";}
function balc_reject(callable $fn,string $text): void {try{$fn();}catch(DomainException){echo "OK · $text\n";return;}throw new RuntimeException('Não rejeitou: '.$text);}
$db=db();$today=date('Y-m-d');
foreach([[1,2,3],[101,202,303],[0,0,1]] as $gross)foreach([0,1,array_sum($gross)] as $discount){$a=allocate_discount($gross,$discount);balc_check(array_sum($a)===$discount,'Rateio exato de '.$discount.' centavos');foreach($gross as $i=>$value)balc_check($a[$i]<=$value,'Rateio não ultrapassa a linha');}
$catalog=checkout_catalog($db);balc_check(count($catalog['addons'])===4,'Quatro adicionais fixos');
$meal=null;foreach($catalog['products'] as $p)if($p['categoria']==='marmita'&&$p['tamanho']==='M'){$meal=$p;break;}
if(!$meal)throw new RuntimeException('Publique um prato no banco isolado.');
$protein=$db->query('SELECT * FROM produtos WHERE sku="EXTRA-PROTEINA"')->fetch();$db->prepare('UPDATE produtos SET saldo=50 WHERE id=?')->execute([$protein['id']]);
$cart=[['produto_id'=>$meal['id'],'quantidade'=>2,'personalizacao'=>'Sem arroz.','grupo'=>'grupo-a'],['produto_id'=>$protein['id'],'quantidade'=>2,'grupo'=>'grupo-a'],['produto_id'=>$meal['id'],'quantidade'=>1,'personalizacao'=>'Sem feijão.','grupo'=>'grupo-b']];
$input=['itens_json'=>json_encode($cart),'atendimento'=>'retirada','pagamento'=>'Pix','desconto'=>'5,01','desconto_motivo'=>'Cliente especial','chave'=>bin2hex(random_bytes(16))];
$id=save_order($db,$input,'Teste balcão');$order=order_detail($db,$id);$gross=$meal['preco_centavos']*3+$protein['preco_centavos']*2;
balc_check($order['total_centavos']===$gross-501,'Desconto reduz o valor do pedido');
balc_check(count($order['itens'])===3&&$order['itens'][0]['personalizacao']!==$order['itens'][2]['personalizacao'],'Mesmo prato e tamanho aceita alterações diferentes');
balc_check(array_sum(array_column($order['itens'],'desconto_centavos'))+$order['desconto_frete_centavos']===501,'Desconto do pedido fecha por linhas');
balc_check(save_order($db,$input,'Teste balcão')===$id,'Reenvio do balcão não duplica');
transition_order($db,$id,1,'aceitar','Teste balcão','');$accepted=order_detail($db,$id);
balc_check($accepted['itens'][0]['custo_centavos']===$meal['custo_centavos'],'Desconto não muda custo de produção');
receive_order($db,$id,$today,'dinheiro');
$input['chave']=bin2hex(random_bytes(16));$input['desconto_motivo']='';balc_reject(fn()=>save_order($db,$input,'Teste'),'Desconto exige motivo');
$input['desconto_motivo']='novo';$input['desconto_personalizado']='Campanha teste '.bin2hex(random_bytes(3));$custom=save_order($db,$input,'Teste');
$q=$db->prepare('SELECT COUNT(*) FROM motivos_desconto WHERE nome=?');$q->execute([$input['desconto_personalizado']]);balc_check((int)$q->fetchColumn()===1,'Motivo personalizado fica disponível para próximos pedidos');
$input['desconto']='9999999';$input['chave']=bin2hex(random_bytes(16));balc_reject(fn()=>save_order($db,$input,'Teste'),'Desconto maior que total é recusado');
balc_reject(fn()=>checked_cart($db,json_encode([['produto_id'=>null,'quantidade'=>1]])),'Sem tamanho/produto não adiciona');
balc_reject(fn()=>checked_cart($db,json_encode([['produto_id'=>$meal['id'],'quantidade'=>0]])),'Quantidade mínima de um');
$simple=['itens_json'=>json_encode([['produto_id'=>$meal['id'],'quantidade'=>1]]),'pagamento'=>'Pix','atendimento'=>'retirada','chave'=>bin2hex(random_bytes(16))];
$simpleId=save_order($db,$simple,'Teste');balc_check(count(order_detail($db,$simpleId)['itens'])===1,'Sem adicional e sem alteração não bloqueia pedido');
$area=$db->query('SELECT * FROM bairros_entrega WHERE distancia_metros>5000 AND distancia_metros<=16000 LIMIT 1')->fetch();
$simple['chave']=bin2hex(random_bytes(16));$simple['atendimento']='entrega';$simple['bairro']=$area['nome'];$simple['endereco']='Rua de teste, 10';$simple['taxa_ativa']='0';$free=save_order($db,$simple,'Teste');transition_order($db,$free,1,'aceitar','Teste','');balc_check(order_detail($db,$free)['taxa_centavos']===0,'Atendente pode dispensar taxa de entrega');
$simple['chave']=bin2hex(random_bytes(16));$simple['taxa_ativa']='1';$paid=save_order($db,$simple,'Teste');balc_check(order_detail($db,$paid)['taxa_centavos']===delivery_fee($area['distancia_metros']),'Taxa pode ser aplicada pelo bairro');
$fakePhone='66'.mt_rand(900000000,999999999);$simple['chave']=bin2hex(random_bytes(16));$simple['novo_cliente']='Cliente rápido teste';$simple['telefone']=$fakePhone;$simple['endereco_cliente']='Rua cadastro rápido, 20';$quick=save_order($db,$simple,'Teste');$quickOrder=order_detail($db,$quick);$q=$db->prepare('SELECT * FROM clientes WHERE id=?');$q->execute([$quickOrder['cliente_id']]);$client=$q->fetch();balc_check($client['telefone']==='55'.$fakePhone&&$client['endereco']==='Rua cadastro rápido, 20','Cadastro rápido guarda telefone normalizado e endereço');
$fakeCpf='00'.mt_rand(100000000,999999999);edit_customer($db,['id'=>$client['id'],'versao'=>$client['versao'],'nome'=>$client['nome'],'documento'=>$fakeCpf,'tipo'=>'PF','cep'=>'78559998']);$q->execute([$client['id']]);$updated=$q->fetch();balc_check($updated['documento']===$fakeCpf&&$updated['cep']==='78559998','CPF e CEP opcionais ficam disponíveis para busca');
$zero=save_order($db,['itens_json'=>json_encode([['produto_id'=>$meal['id'],'quantidade'=>1]]),'atendimento'=>'retirada','pagamento'=>'Pix','desconto'=>number_format($meal['preco_centavos']/100,2,'.',''),'desconto_motivo'=>'Funcionário','chave'=>bin2hex(random_bytes(16))],'Teste');transition_order($db,$zero,1,'aceitar','Teste','');
balc_check(order_detail($db,$zero)['total_centavos']===0,'Desconto integral gera pedido sem saldo');balc_reject(fn()=>receive_order($db,$zero,$today,'Pix'),'Pedido gratuito não cria recebimento de zero');balc_check(!in_array($zero,array_column(report_data($db,$today,$today)['pending'],'id'),true),'Pedido gratuito não fica em contas a receber');
$before=cost_report($db,$today,$today);$stockBefore=(int)$db->query('SELECT saldo FROM produtos WHERE id='.$protein['id'])->fetchColumn();
$fixed=['data'=>$today,'valor'=>'1200,00','categoria'=>'Aluguel','natureza'=>'fixo','descricao'=>'Custo fixo de teste','chave'=>bin2hex(random_bytes(16))];record_expense($db,$fixed);record_expense($db,$fixed);
record_operational_cost($db,['data'=>$today,'valor'=>'50,00','categoria'=>'Gás','natureza'=>'variavel','descricao'=>'Custo variável de teste','chave'=>bin2hex(random_bytes(16))]);
$purchase=['data'=>$today,'categoria'=>'Compra de estoque','natureza'=>'estoque','item_estoque'=>$protein['nome'],'produto_id'=>$protein['id'],'quantidade'=>'2','unidade'=>'un','custo_unitario'=>'3,50','descricao'=>'Compra de teste','chave'=>bin2hex(random_bytes(16))];record_operational_cost($db,$purchase);record_operational_cost($db,$purchase);
$after=cost_report($db,$today,$today);balc_check($after['expenses']['fixo']-$before['expenses']['fixo']===120000&&$after['expenses']['variavel']-$before['expenses']['variavel']===5000,'Custos fixos e variáveis separados e sem duplicar');
balc_check($after['expenses']['estoque']-$before['expenses']['estoque']===700,'Compra calculada por quantidade × custo unitário');
balc_check((int)$db->query('SELECT saldo FROM produtos WHERE id='.$protein['id'])->fetchColumn()===$stockBefore+2,'Compra repõe estoque uma única vez');
balc_check($after['result']-$before['result']===-125000,'Compra de estoque não é descontada novamente do lucro');
balc_check($after['report']['totals']['caixa']-$before['report']['totals']['caixa']===-125700,'Compra participa normalmente da saída de caixa');
$r=report_data($db,$today,$today);$sum=(int)$db->query('SELECT COALESCE(SUM(total_centavos),0) FROM pedidos WHERE DATE(aceito_em)="'.$today.'" AND estado NOT IN ("cancelado","recusado")')->fetchColumn();balc_check($r['totals']['faturamento']===$sum,'Relatório líquido reconcilia com total dos pedidos');
echo "Balcão compacto, descontos, cadastro e custos aprovados.\n";
