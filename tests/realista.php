<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
function real_check(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);echo "OK · $message\n";}
$db=db();$where='p.lote_demo="chef-realista-v1"';
$orders=(int)$db->query('SELECT COUNT(*) FROM pedidos p WHERE '.$where)->fetchColumn();real_check($orders>2000,'Histórico de vendas ampliado');
real_check((int)$db->query('SELECT COUNT(*) FROM pedidos p WHERE '.$where.' AND WEEKDAY(p.aceito_em)=6')->fetchColumn()===0,'Sem pedidos simulados de domingo');
for($offset=2;$offset>=1;$offset--){$start=(new DateTimeImmutable('first day of this month'))->modify('-'.$offset.' months');$end=$start->modify('last day of this month');$expected=0;for($day=$start;$day<=$end;$day=$day->modify('+1 day'))if((int)$day->format('N')<=6)$expected++;
 $query=$db->prepare('SELECT COUNT(DISTINCT DATE(aceito_em)) FROM pedidos p WHERE '.$where.' AND aceito_em>=? AND aceito_em<?');$query->execute([$start->format('Y-m-d').' 00:00:00',$end->modify('+1 day')->format('Y-m-d').' 00:00:00']);real_check((int)$query->fetchColumn()===$expected,'Mês completo de segunda a sábado: '.$start->format('m/Y'));
}
real_check((int)$db->query('SELECT COUNT(DISTINCT c.id) FROM clientes c JOIN pedidos p ON p.cliente_id=c.id WHERE '.$where.' AND c.tipo="PJ"')->fetchColumn()===4,'Quatro empresas recorrentes');
real_check((int)$db->query('SELECT COUNT(*) FROM pedido_itens i JOIN pedidos p ON p.id=i.pedido_id JOIN clientes c ON c.id=p.cliente_id WHERE '.$where.' AND c.tipo="PJ" AND (i.categoria<>"marmita" OR i.quantidade<5 OR i.quantidade>30)')->fetchColumn()===0,'Empresas pedem apenas marmitas e variam de 5 a 30 na amostra');
$methods=$db->query('SELECT m.forma,COUNT(*) qtd FROM financeiro_movimentos m JOIN pedidos p ON p.id=m.pedido_id WHERE '.$where.' AND m.tipo="recebimento" GROUP BY m.forma')->fetchAll();$payments=array_column($methods,'qtd','forma');$paid=array_sum($payments);$majority=(int)($payments['Pix']??0)+(int)($payments['crédito']??0);real_check($majority===(int)floor($paid*.8),'80% da quantidade de pagamentos em Pix/crédito');
$inconsistent=(int)$db->query('SELECT COUNT(*) FROM pedidos p WHERE '.$where.' AND p.total_centavos<>(SELECT COALESCE(SUM(i.quantidade*i.preco_centavos-i.desconto_centavos),0) FROM pedido_itens i WHERE i.pedido_id=p.id)+p.taxa_centavos-p.desconto_frete_centavos')->fetchColumn();real_check($inconsistent===0,'Receita líquida concilia por pedido, incluindo desconto e frete');
$coverage=stock_coverage($db);$levels=array_count_values(array_column($coverage,'nivel'));
foreach(['branco','amarelo','vermelho'] as $level)real_check(($levels[$level]??0)>0,'Exemplo de alerta '.$level);
foreach($coverage as $item)real_check($item['dias']===null||$item['dias']<=31,'Estoque até aproximadamente um mês: '.$item['nome']);
$water=(int)$db->query('SELECT COUNT(DISTINCT p.id) FROM pedidos p JOIN pedido_itens i ON i.pedido_id=p.id JOIN produtos pr ON pr.id=i.produto_id WHERE '.$where.' AND pr.sku="AGUA"')->fetchColumn();
real_check($water/$orders<.045,'Água continua rara nos pedidos');
echo json_encode(['pedidos'=>$orders,'pagamentos'=>$paid,'pix_credito'=>$majority,'agua_pedidos'=>$water,'agua_percentual'=>round($water/$orders*100,2),'sinais'=>$levels],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
