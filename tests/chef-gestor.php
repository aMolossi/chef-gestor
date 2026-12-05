<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if (PHP_SAPI!=='cli' || !str_contains(config()['dsn'],'dbname=hld_operacao_test;')) throw new RuntimeException('Use o banco isolado hld_operacao_test.');
function chef_check(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message);echo "OK · $message\n"; }
function chef_reject(callable $call,string $message): void {try{$call();}catch(DomainException){echo "OK · $message\n";return;}throw new RuntimeException('Não rejeitou: '.$message);}
foreach([[10,2.0,'branco'],[6,2.0,'amarelo'],[2,2.0,'vermelho'],[0,0.0,'vermelho'],[20,0.0,'sem_historico'],[11,2.0,'normal']] as [$stock,$average,$level]) {
    chef_check(stock_signal($stock,$average)['nivel']===$level,'Cobertura '.$stock.' / '.$average.' → '.$level);
}
$db=db();
chef_check(str_contains(line_chart(['Teste'=>['2026-11-01'=>0,'2026-11-02'=>2000]]),'polyline'),'Gráfico aceita séries nomeadas e dias zerados');
$dishA=save_dish($db,['nome'=>'Frango de teste','composicao'=>'Arroz, feijão e salada.']);
$dishB=save_dish($db,['nome'=>'Carne de teste','composicao'=>'Arroz, feijão e batata.']);
$today=date('Y-m-d');$tomorrow=(new DateTimeImmutable('+1 day'))->format('Y-m-d');
publish_menu($db,['data'=>$today,'versao'=>0,'pratos'=>[$dishA,$dishB]]);
$query=$db->prepare('SELECT * FROM produtos WHERE prato_id=? AND tamanho="M"');$query->execute([$dishA]);$product=$query->fetch();
chef_check(count(array_filter(sale_catalog($db),fn($p)=>$p['categoria']==='marmita'))===6,'Dois pratos com P/M/G, sem marmita genérica no catálogo');
chef_check(menu_snapshot($db,$product,$tomorrow)===null,'Dia seguinte começa sem repetir o cardápio');
$input=['cliente_id'=>1,'atendimento'=>'retirada','pagamento'=>'crédito','quantidades'=>[$product['id']=>2],
 'personalizacoes'=>[$product['id']=>'1 sem arroz; 1 sem ovo <script>teste</script>'],'chave'=>bin2hex(random_bytes(16))];
$first=save_order($db,$input,'Teste Chef');transition_order($db,$first,1,'aceitar','Teste Chef','');
$old=order_detail($db,$first)['itens'][0];
chef_check($old['prato_id']===$dishA && $old['tamanho']==='M','Prato e tamanho preservados na linha');
chef_check($old['personalizacao']===$input['personalizacoes'][$product['id']],'Alteração por unidade salva sem alterar o texto');
chef_check($old['custo_centavos']===$product['custo_centavos'],'Custo histórico do prato no aceite');
receive_order($db,$first,$today,'crédito');
$input['chave']=bin2hex(random_bytes(16));$second=save_order($db,$input,'Teste Chef');
save_dish($db,['id'=>$dishA,'versao'=>1,'nome'=>'Frango de teste revisado','composicao'=>'Arroz, feijão e farofa de banana.']);
chef_check(menu_snapshot($db,$product)['composicao']==='Arroz, feijão e salada.','Editar frequente não altera o cardápio publicado silenciosamente');
publish_menu($db,['data'=>$today,'versao'=>1,'pratos'=>[$dishA,$dishB]]);
chef_reject(fn()=>transition_order($db,$second,1,'aceitar','Teste Chef',''),'Republicação exige revisar pedido pendente');
chef_check(order_detail($db,$first)['itens'][0]['composicao']===$old['composicao'],'Venda aceita mantém composição anterior');
$edit=$input+['id'=>$second,'versao'=>1,'confirmado'=>'on'];
save_order($db,$edit,'Teste Chef');transition_order($db,$second,2,'aceitar','Teste Chef','');receive_order($db,$second,$today,'débito');
chef_check(order_detail($db,$second)['itens'][0]['composicao']==='Arroz, feijão e farofa de banana.','Revisão usa composição nova confirmada');
chef_reject(fn()=>save_dish($db,['id'=>$dishA,'versao'=>1,'nome'=>'Nome antigo','composicao'=>'Teste']),'Conflito de edição de prato detectado');
chef_reject(fn()=>publish_menu($db,['data'=>$today,'versao'=>1,'pratos'=>[$dishB]]),'Publicação antiga não sobrescreve a atual');
chef_reject(fn()=>checked_lines($db,[$product['id']=>1],[$product['id']=>str_repeat('x',501)]),'Alteração longa rejeitada');
$query=$db->prepare('SELECT versao FROM cardapios_publicacoes WHERE data=?');$query->execute([$today]);
chef_check((int)$query->fetchColumn()===2,'Falha da publicação preserva versão e seleção');
$externalPayload=['pedido_externo'=>'chef-notes-'.bin2hex(random_bytes(8)),'cliente'=>['nome'=>'Cliente personalizado','telefone'=>'5565000000011'],
    'atendimento'=>['tipo'=>'retirada'],'itens'=>[['sku'=>$product['sku'],'quantidade'=>1,'personalizacao'=>'Sem arroz.']]];
$external=receive_external_order($db,$externalPayload,'teste-chef');
chef_check(order_detail($db,$external['pedido_id'])['itens'][0]['personalizacao']==='Sem arroz.','API guarda a alteração por item');
chef_check(receive_external_order($db,$externalPayload,'teste-chef')['pedido_id']===$external['pedido_id'],'API reenvia personalização sem duplicar pedido');
$externalPayload['itens'][0]['personalizacao']='Sem feijão.';
try {receive_external_order($db,$externalPayload,'teste-chef');throw new RuntimeException('Personalização alterada sem conflito');}
catch(DomainException $error){chef_check($error->getCode()===409,'Personalização diferente no mesmo identificador retorna conflito');}
$pendingInput=$input;$pendingInput['chave']=bin2hex(random_bytes(16));$pending=save_order($db,$pendingInput,'Teste Chef');transition_order($db,$pending,1,'aceitar','Teste Chef','');
$dashboard=dashboard_data($db,$today);
chef_check(array_sum($dashboard['payments'])===(int)$dashboard['totals']['faturamento'],'Meios de pagamento e a receber conciliam com faturamento');
chef_check($dashboard['payments']['crédito']>0 && $dashboard['payments']['débito']>0 && $dashboard['payments']['a_receber']>0,'Painel distingue crédito, débito e pendente');
chef_check(array_sum($dashboard['daily'])===(int)$dashboard['totals']['faturamento'],'Gráfico diário concilia com vendas do mês');
chef_check(dashboard_data($db,(new DateTimeImmutable('first day of next month'))->format('Y-m-d'))['daily']===[],'Mês futuro não inventa dias já realizados');
$_SESSION=[];stock_reminder($db,1,'nunca');chef_check(!stock_popup_allowed($db,1),'Preferência de não mostrar persiste por usuário');
stock_reminder($db,1,'depois');chef_check(!stock_popup_allowed($db,1),'Lembrete adiado por quatro horas');
stock_reminder($db,1,'sessao');chef_check(stock_popup_allowed($db,1),'Aviso pode ser reativado no Cardápio');

$db->exec('UPDATE produtos SET saldo=1000 WHERE id=4');
$baseDays=stock_coverage($db)[4]['dias_base'];
$water=save_order($db,['atendimento'=>'retirada','pagamento'=>'Pix','quantidades'=>[4=>$baseDays],'chave'=>bin2hex(random_bytes(16))],'Teste Chef');transition_order($db,$water,1,'aceitar','Teste Chef','');
$saturday=(new DateTimeImmutable($today))->modify('last saturday')->format('Y-m-d').' 12:00:00';
$db->prepare('UPDATE pedidos SET aceito_em=? WHERE id=?')->execute([$saturday,$water]);
foreach([5=>'branco',3=>'amarelo',1=>'vermelho'] as $balance=>$level){$db->exec('UPDATE produtos SET saldo='.$balance.' WHERE id=4');$coverage=stock_coverage($db)[4];chef_check($coverage['nivel']===$level,'Estoque real calculado: '.$balance.' unidades → '.$level);}
chef_check(stock_coverage($db)[4]['dias_base']===$baseDays && abs(stock_coverage($db)[4]['media']-1)<0.00001,'Média nos dias de atendimento, incluindo dias sem venda');
echo "Chef Gestor: cardápio, estoque e painel aprovados.\n";
