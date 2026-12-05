<?php
declare(strict_types=1);

function comparison_periods(array $input, string $reference): array
{
    if (!valid_date($reference)) throw new DomainException('Confira a data de referência.');
    $month=new DateTimeImmutable($reference);
    $ranges=[];
    foreach (['a'=>2,'b'=>1] as $key=>$offset) {
        $values=is_array($input[$key]??null)?$input[$key]:[];
        $values+=['periodo'=>'mes','referencia'=>$month->modify('first day of this month')->modify("-$offset months")->format('Y-m-d')];
        [$from,$to]=report_period($values);
        if ((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days>730) throw new DomainException('Compare intervalos de até dois anos por vez.');
        $ranges[$key]=['from'=>$from,'to'=>$to,'input'=>$values];
    }
    return $ranges;
}

function comparison_filters(array $input): array
{
    $category=input_string($input,'categoria','marmita');
    $groupBy=input_string($input,'agrupar','prato');
    if(!in_array($groupBy,['prato','tamanho'],true))throw new DomainException('Escolha como agrupar os pratos.');
    if (!in_array($category,['todos','marmita','bebida','adicional','entrega'],true)) throw new DomainException('Escolha uma categoria válida.');
    $selected=[];
    foreach (['pratos','tamanhos','produtos'] as $key) {
        $values=$input[$key]??[];
        if (!is_array($values)||count($values)>100) throw new DomainException('Confira os filtros de produtos.');
        foreach($values as $value)if(!is_string($value)&&!is_int($value))throw new DomainException('Confira os filtros de produtos.');
        $selected[$key]=array_values(array_unique(array_map('strval',$values)));
        foreach($selected[$key] as $value) {
            if ($key==='tamanhos'?!in_array($value,['P','M','G'],true):!preg_match('/^[1-9][0-9]{0,8}$/',$value)) throw new DomainException('Confira os filtros de produtos.');
        }
    }
    return ['categoria'=>$category,'agrupar'=>$groupBy]+$selected;
}

function comparison_data(PDO $db, string $from, string $to, array $filters): array
{
    $dates=[];
    foreach(new DatePeriod(new DateTimeImmutable($from),new DateInterval('P1D'),(new DateTimeImmutable($to))->modify('+1 day')) as $date) $dates[$date->format('Y-m-d')]=0;
    $end=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d').' 00:00:00';
    $query=$db->prepare('SELECT DATE(p.aceito_em) dia,COUNT(*) pedidos,SUM(p.total_centavos) total_centavos,SUM(p.taxa_centavos-p.desconto_frete_centavos) entrega FROM pedidos p WHERE p.aceito_em>=? AND p.aceito_em<? AND p.estado NOT IN ("cancelado","recusado") GROUP BY DATE(p.aceito_em)');
    $query->execute([$from.' 00:00:00',$end]);
    $overall=['pedidos'=>0,'receita'=>0,'custo'=>0,'despesas'=>0,'resultado'=>0];
    $categories=array_fill_keys(['marmita','bebida','adicional','entrega'],0);
    $daily=$dates;$sizeDaily=['P'=>$dates,'M'=>$dates,'G'=>$dates];$groups=[];$units=0;$revenue=0;$cost=0;
    foreach($query as $order) {
        $overall['pedidos'] += (int)$order['pedidos'];
        $overall['receita']+=(int)$order['total_centavos'];$categories['entrega']+=(int)$order['entrega'];
        if(in_array($filters['categoria'],['todos','entrega'],true)) {$revenue+=(int)$order['entrega'];$daily[$order['dia']]+=(int)$order['entrega'];}
    }
    $query=$db->prepare('SELECT i.*,DATE(p.aceito_em) dia FROM pedido_itens i JOIN pedidos p ON p.id=i.pedido_id WHERE p.aceito_em>=? AND p.aceito_em<? AND p.estado NOT IN ("cancelado","recusado") ORDER BY i.id');
    $query->execute([$from.' 00:00:00',$end]);
    foreach($query as $line) {
        $net=(int)$line['quantidade']*(int)$line['preco_centavos']-(int)$line['desconto_centavos'];
        $lineCost=(int)$line['quantidade']*(int)($line['custo_centavos']??0);
        $overall['custo']+=$lineCost;$categories[$line['categoria']]+=$net;
        if($filters['categoria']!=='todos' && $line['categoria']!==$filters['categoria'])continue;
        if($line['categoria']==='marmita') {
            if($filters['pratos']&&!in_array((string)$line['prato_id'],$filters['pratos'],true))continue;
            if($filters['tamanhos']&&!in_array($line['tamanho'],$filters['tamanhos'],true))continue;
        } elseif($filters['produtos']&&!in_array((string)$line['produto_id'],$filters['produtos'],true))continue;
        $units+=(int)$line['quantidade'];$revenue+=$net;$cost+=$lineCost;$daily[$line['dia']]+=$net;
        if($line['categoria']==='marmita'&&isset($sizeDaily[$line['tamanho']]))$sizeDaily[$line['tamanho']][$line['dia']]+=(int)$line['quantidade'];
        $key=$line['categoria']==='marmita'?'prato-'.($line['prato_id']?:'base').($filters['agrupar']==='tamanho'?'-'.$line['tamanho']:''):'produto-'.$line['produto_id'];
        $label=$line['rotulo'];
        if($line['categoria']==='marmita'&&$filters['agrupar']==='prato')$label=$line['prato_id']?preg_replace('/ · [PMG]$/u','',$label):'Marmitas · preço-base';
        if(!isset($groups[$key]))$groups[$key]=['nome'=>$label,'unidades'=>0,'receita'=>0,'custo'=>0,'daily'=>$dates];
        $groups[$key]['unidades']+=(int)$line['quantidade'];$groups[$key]['receita']+=$net;$groups[$key]['custo']+=$lineCost;$groups[$key]['daily'][$line['dia']]+=(int)$line['quantidade'];
    }
    if(in_array($filters['categoria'],['todos','entrega'],true))$groups['entrega']=['nome'=>'Taxas de entrega','unidades'=>0,'receita'=>$categories['entrega'],'custo'=>0,'daily'=>$dates];
    $query=$db->prepare('SELECT COALESCE(SUM(valor_centavos),0) FROM financeiro_movimentos WHERE tipo="despesa" AND natureza<>"estoque" AND data BETWEEN ? AND ?');
    $query->execute([$from,$to]);$overall['despesas']=(int)$query->fetchColumn();
    $overall['resultado']=$overall['receita']-$overall['custo']-$overall['despesas'];
    return compact('from','to','overall','categories','daily','sizeDaily','groups','units','revenue','cost');
}

function comparison_change(int $before, int $after): string
{
    if($before===0)return $after===0?'Sem alteração':'Sem base percentual';
    $percent=($after-$before)/abs($before)*100;
    return ($percent>0?'+':'').number_format($percent,1,',','.').'%';
}

function period_label(string $key, array $range): string
{
    $from = new DateTimeImmutable($range['from']);
    $to = new DateTimeImmutable($range['to']);
    $label = strtoupper($key).' · '.$from->format('d/m/Y');
    return $from == $to ? $label : $label.' a '.$to->format('d/m/Y');
}

function chart_selection(array $filters, array $dishes, array $products, bool $includeDelivery): string
{
    $parts = [];
    $category = $filters['categoria'];
    if ($category === 'todos' || $category === 'marmita') {
        $names = array_column(array_filter($dishes, static fn($dish) =>
            in_array((string)$dish['id'], $filters['pratos'], true)), 'nome');
        $meals = !$filters['pratos'] ? 'Todos os pratos' : ($names ? implode(', ', $names) : 'Prato fora do cadastro');
        $parts[] = $meals.' ('.implode(', ', $filters['tamanhos'] ?: ['P','M','G']).')';
    }
    foreach (['bebida'=>'Todas as bebidas', 'adicional'=>'Todos os adicionais'] as $type=>$all) {
        if ($category !== 'todos' && $category !== $type) continue;
        if (!$filters['produtos']) {
            $parts[] = $all;
            continue;
        }
        $names = array_column(array_filter($products, static fn($item) =>
            $item['categoria'] === $type && in_array((string)$item['id'], $filters['produtos'], true)), 'nome');
        if ($names) $parts[] = implode(', ', $names);
    }
    if ($includeDelivery && in_array($category, ['todos', 'entrega'], true)) $parts[] = 'Taxas de entrega';
    return implode(' + ', $parts) ?: 'Nenhum produto desta categoria na seleção';
}
