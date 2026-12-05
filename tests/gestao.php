<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if (!str_contains(config()['dsn'],'dbname=hld_operacao_test;')) throw new RuntimeException('Use o banco de teste isolado.');
function check_g(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "OK · $message\n";
}
check_g(suggested_price(1400,3000)===2000,'Margem de 30% sobre venda');
check_g(suggested_price(101,3000)===145,'Arredondamento para cima');
check_g(decimal_cents('14,05')===1405,'Conversão de centavos');
check_g(break_even(100000,2000,1400)===167,'Ponto de equilíbrio');
check_g(break_even(100000,1400,1400)===null,'Contribuição insuficiente');
check_g(report_period(['periodo'=>'trimestre','referencia'=>'2026-11-14'])===['2026-10-01','2026-12-31'],'Trimestre civil');
check_g(report_period(['periodo'=>'semestre','referencia'=>'2026-11-14'])===['2026-07-01','2026-12-31'],'Semestre civil');
check_g(report_period(['periodo'=>'semana','referencia'=>'2026-11-14'])===['2026-11-09','2026-11-15'],'Semana civil');
$db=db();
$id=save_order($db,['cliente_id'=>'1','atendimento'=>'retirada','pagamento'=>'fiado','quantidades'=>[2=>'1'],'chave'=>bin2hex(random_bytes(16))],'Teste');
transition_order($db,$id,1,'aceitar','Teste','');
$today=date('Y-m-d');$tomorrow=(new DateTimeImmutable('+1 day'))->format('Y-m-d');
receive_order($db,$id,$tomorrow,'Pix');
receive_order($db,$id,$tomorrow,'Pix');
$report=report_data($db,$tomorrow,$tomorrow);
check_g($report['totals']['recebido']===2000,'Pagamento segue a data efetiva e evita duplicidade');
$data=['data'=>$tomorrow,'valor'=>'10,00','categoria'=>'Operacional','descricao'=>'Despesa teste','chave'=>bin2hex(random_bytes(16))];
record_expense($db,$data);record_expense($db,$data);
check_g(report_data($db,$tomorrow,$tomorrow)['totals']['caixa']===1000,'Recebimento menos despesa, sem duplicar');
cancel_order($db,$id,2,[],'Cliente cancelou','Teste');
cancel_order($db,$id,2,[],'Cliente cancelou','Teste');
refund_order($db,$id,$tomorrow);refund_order($db,$id,$tomorrow);
$report=report_data($db,$tomorrow,$tomorrow);
check_g($report['totals']['devolvido']===2000,'Devolução integral única');
check_g(!in_array($id,array_column(report_data($db,$today,$today)['orders'],'id'),true),'Cancelamento sai do balanço de vendas');
$order=order_detail($db,$id);
check_g($order['itens'][0]['custo_centavos']===1400,'Custo histórico preservado');
echo "Gestão aprovada.\n";
