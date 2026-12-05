<?php
declare(strict_types=1);

function report_period(array $input): array
{
    $preset=input_string($input,'periodo','dia');
    $reference=input_string($input,'referencia',date('Y-m-d'));
    if (!valid_date($reference)) throw new DomainException('Confira a data de referência.');
    $day=new DateTimeImmutable($reference);
    $start=$day;
    $end=$day;
    switch ($preset) {
        case 'dia': break;
        case 'sete': $start=$day->modify('-6 days'); break;
        case 'semana': $start=$day->modify('monday this week'); $end=$start->modify('+6 days'); break;
        case 'mes': $start=$day->modify('first day of this month'); $end=$day->modify('last day of this month'); break;
        case 'trimestre':
        case 'semestre':
            $months=$preset==='trimestre'?3:6;
            $month=intdiv((int)$day->format('n')-1,$months)*$months+1;
            $start=$day->setDate((int)$day->format('Y'),$month,1);
            $end=$start->modify("+$months months -1 day");
            break;
        case 'ano': $start=$day->setDate((int)$day->format('Y'),1,1); $end=$day->setDate((int)$day->format('Y'),12,31); break;
        case 'personalizado':
            $from=input_string($input,'inicio'); $to=input_string($input,'fim');
            if (!valid_date($from)||!valid_date($to)||$from>$to) throw new DomainException('Confira o início e o fim do intervalo.');
            if((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>3660)throw new DomainException('Consulte intervalos de até dez anos por vez.');
            $start=new DateTimeImmutable($from); $end=new DateTimeImmutable($to);
            break;
        default: throw new DomainException('Escolha um período válido.');
    }
    return [$start->format('Y-m-d'),$end->format('Y-m-d')];
}

function report_filter(string $size, int $productId): array
{
    if ($size!=='' && !in_array($size,['P','M','G'],true)) throw new DomainException('Tamanho inválido.');
    $sql=''; $params=[];
    if ($size!=='') {
        $sql.=' AND EXISTS (SELECT 1 FROM pedido_itens f WHERE f.pedido_id=p.id AND f.categoria="marmita" AND f.tamanho=?)';
        $params[]=$size;
    }
    if ($productId>0) {
        $sql.=' AND EXISTS (SELECT 1 FROM pedido_itens f WHERE f.pedido_id=p.id AND f.produto_id=? AND f.categoria<>"marmita")';
        $params[]=$productId;
    }
    return [$sql,$params];
}

function report_data(PDO $db, string $from, string $to, string $size='', int $productId=0, array $methods=[]): array
{
    [$filter,$parameters]=report_filter($size,$productId);
    foreach($methods as $method)if(!in_array($method,PAYMENT_METHODS,true))throw new DomainException('Meio de pagamento inválido.');
    if($methods){$filter.=' AND COALESCE((SELECT mr.forma FROM financeiro_movimentos mr WHERE mr.pedido_id=p.id AND mr.tipo="recebimento"),p.pagamento_previsto) IN ('.implode(',',array_fill(0,count($methods),'?')).')';array_push($parameters,...$methods);}
    $acceptedSales = 'p.aceito_em>=? AND p.aceito_em<? AND p.estado NOT IN ("cancelado","recusado")'.$filter;
    $afterEnd = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
    $range = [$from.' 00:00:00', $afterEnd.' 00:00:00', ...$parameters];
    $query = $db->prepare('SELECT p.*, COALESCE(c.nome,"Consumidor avulso") cliente_nome
        FROM pedidos p LEFT JOIN clientes c ON c.id=p.cliente_id
        WHERE '.$acceptedSales.' ORDER BY p.aceito_em,p.id');
    $query->execute($range);
    $orders = $query->fetchAll();
    $selectedIds = array_fill_keys(array_column($orders, 'id'), true);
    $totals = [
        'vendas'=>count($orders), 'marmitas'=>0, 'itens'=>0, 'frete'=>0,
        'descontos'=>0, 'custos'=>0, 'recebido'=>0, 'devolvido'=>0, 'despesas'=>0,
        'a_receber'=>0, 'a_receber_periodo'=>0, 'linhas_receita'=>0,
        'linhas_custo'=>0, 'linhas_unidades'=>0,
    ];
    $categories = ['marmita'=>0, 'bebida'=>0, 'adicional'=>0];
    foreach ($orders as $order) {
        $totals['frete'] += $order['taxa_centavos'] - $order['desconto_frete_centavos'];
        $totals['descontos'] += $order['desconto_centavos'];
    }

    $lineQuery = $db->prepare('SELECT i.* FROM pedido_itens i
        JOIN pedidos p ON p.id=i.pedido_id WHERE '.$acceptedSales);
    $lineQuery->execute($range);
    foreach ($lineQuery as $line) {
        if (!isset($selectedIds[$line['pedido_id']])) continue;
        $quantity = $line['quantidade'];
        $revenue = $quantity * $line['preco_centavos'] - $line['desconto_centavos'];
        $cost = $quantity * ($line['custo_centavos'] ?? 0);
        $totals['itens'] += $revenue;
        $totals['custos'] += $cost;
        $categories[$line['categoria']] += $revenue;
        $isMeal = $line['categoria'] === 'marmita';
        if ($isMeal) $totals['marmitas'] += $quantity;

        $matches = ($size === '' && $productId === 0)
            || ($isMeal && $size !== '' && $line['tamanho'] === $size)
            || ($productId > 0 && $line['produto_id'] === $productId);
        if ($matches) {
            $totals['linhas_receita'] += $revenue;
            $totals['linhas_custo'] += $cost;
            $totals['linhas_unidades'] += $quantity;
        }
    }


    $query=$db->prepare('SELECT m.* FROM financeiro_movimentos m LEFT JOIN pedidos p ON p.id=m.pedido_id WHERE m.data BETWEEN ? AND ? AND (m.tipo="despesa" OR (1=1'.$filter.')) ORDER BY m.data,m.id');
    $query->execute([$from,$to,...$parameters]);
    $movements=$query->fetchAll();
    foreach ($movements as $movement) {
        $key=['recebimento'=>'recebido','devolucao'=>'devolvido','despesa'=>'despesas'][$movement['tipo']];
        $totals[$key]+=$movement['valor_centavos'];
    }
    $query=$db->prepare('SELECT p.*,COALESCE(c.nome,"Consumidor avulso") cliente_nome FROM pedidos p LEFT JOIN clientes c ON c.id=p.cliente_id WHERE p.aceito_em IS NOT NULL AND p.total_centavos>0 AND p.estado NOT IN ("cancelado","recusado") AND NOT EXISTS (SELECT 1 FROM financeiro_movimentos m WHERE m.pedido_id=p.id AND m.tipo="recebimento")'.$filter.' ORDER BY p.aceito_em,p.id');
    $query->execute($parameters);
    $pending=$query->fetchAll();
    foreach ($pending as $order) {
        $totals['a_receber']+=$order['total_centavos'];
        if (isset($selectedIds[$order['id']])) $totals['a_receber_periodo']+=$order['total_centavos'];
    }
    $totals['faturamento']=$totals['itens']+$totals['frete'];
    $totals['caixa']=$totals['recebido']-$totals['devolvido']-$totals['despesas'];
    return compact('totals','orders','movements','pending','categories');
}
