<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

$rows = db()->query('SELECT DATE(p.aceito_em) dia, COUNT(*) pedidos,
        SUM(m.forma IN ("Pix","crédito")) principais,
        SUM(m.valor_centavos=p.total_centavos AND m.data=DATE(p.aceito_em)) pagos,
        SUM(p.total_centavos=itens.receita+p.taxa_centavos-p.desconto_frete_centavos) conciliados,
        SUM(itens.bebida) bebidas, SUM(itens.agua) aguas
    FROM pedidos p LEFT JOIN financeiro_movimentos m ON m.pedido_id=p.id AND m.tipo="recebimento"
    LEFT JOIN (SELECT pedido_id, SUM(quantidade*preco_centavos-desconto_centavos) receita,
        MAX(categoria="bebida") bebida, MAX(sku="AGUA") agua FROM pedido_itens GROUP BY pedido_id) itens
        ON itens.pedido_id=p.id
    WHERE p.lote_demo="chef-diario-v1" GROUP BY DATE(p.aceito_em) ORDER BY dia')->fetchAll();
$actual = array_column($rows, null, 'dia');
$first = db()->query('SELECT MIN(aceito_em) FROM pedidos WHERE lote_demo="chef-realista-v1"')->fetchColumn();
if (!$first || !$actual) throw new RuntimeException('Amostra diária ausente.');
$start = (new DateTimeImmutable(substr($first, 0, 10)))->modify('first day of this month');
$end = $start->modify('+2 months');
$count = $days = $water = 0;
for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
    $date = $day->format('Y-m-d');
    if ($day->format('N') === '7') {
        if (isset($actual[$date])) throw new RuntimeException("Venda no domingo $date.");
        continue;
    }
    $expected = $day->format('Y-m') === $start->format('Y-m') ? 5 : 10;
    $row = $actual[$date] ?? [];
    foreach (['pedidos'=>$expected, 'pagos'=>$expected, 'conciliados'=>$expected,
        'principais'=>$expected*4/5, 'bebidas'=>$expected*2/5] as $key=>$value) {
        if ((int)($row[$key] ?? -1) !== (int)$value) throw new RuntimeException("Confira $key em $date.");
    }
    $water += (int)$row['aguas'];
    $count += $expected;
    $days++;
}
if (count($actual) !== $days || $water !== intdiv($count*3,100)) throw new RuntimeException('Cobertura ou proporção de água incorreta.');
echo "OK · $count pedidos conciliados em $days dias de segunda a sábado.\n";
