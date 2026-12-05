<?php
declare(strict_types=1);

function dashboard_data(PDO $db, string $reference): array
{
    if (!valid_date($reference)) throw new DomainException('Escolha uma data válida para o painel.');
    $day=new DateTimeImmutable($reference);
    $from=$day->modify('first day of this month')->format('Y-m-d');
    $to=$day->modify('last day of this month')->format('Y-m-d');
    $until=$day->modify('first day of next month')->format('Y-m-d').' 00:00:00';
    $range=[$from.' 00:00:00',$until];
    $query=$db->prepare('SELECT COUNT(*) pedidos,COALESCE(SUM(total_centavos),0) faturamento,COALESCE(SUM(taxa_centavos-desconto_frete_centavos),0) entrega,COALESCE(SUM(desconto_centavos),0) descontos FROM pedidos WHERE aceito_em>=? AND aceito_em<? AND estado NOT IN ("cancelado","recusado")');
    $query->execute($range);$totals=$query->fetch();
    $query=$db->prepare('SELECT i.categoria,COALESCE(SUM(i.quantidade),0) unidades,COALESCE(SUM(i.quantidade*i.preco_centavos-i.desconto_centavos),0) receita,COALESCE(SUM(i.quantidade*i.custo_centavos),0) custo FROM pedido_itens i JOIN pedidos p ON p.id=i.pedido_id WHERE p.aceito_em>=? AND p.aceito_em<? AND p.estado NOT IN ("cancelado","recusado") GROUP BY i.categoria');
    $query->execute($range);$categories=array_column($query->fetchAll(),null,'categoria');
    $query=$db->prepare('SELECT DATE(aceito_em) dia,SUM(total_centavos) valor FROM pedidos WHERE aceito_em>=? AND aceito_em<? AND estado NOT IN ("cancelado","recusado") GROUP BY DATE(aceito_em) ORDER BY dia');
    $query->execute($range);$byDay=array_column($query->fetchAll(),'valor','dia');
    $daily=[];$last=min($to,date('Y-m-d'));
    for($date=new DateTimeImmutable($from);$date->format('Y-m-d')<=$last;$date=$date->modify('+1 day')) {
        $iso=$date->format('Y-m-d');$daily[$iso]=(int)($byDay[$iso]??0);
    }

    $query=$db->prepare('SELECT m.forma,SUM(p.total_centavos) valor FROM pedidos p LEFT JOIN financeiro_movimentos m ON m.pedido_id=p.id AND m.tipo="recebimento" WHERE p.aceito_em>=? AND p.aceito_em<? AND p.estado NOT IN ("cancelado","recusado") GROUP BY m.forma');
    $query->execute($range);$payments=['Pix'=>0,'crédito'=>0,'débito'=>0,'dinheiro'=>0,'a_receber'=>0];
    foreach($query->fetchAll() as $entry) {
        $method=$entry['forma']??'a_receber';$payments[$method]=($payments[$method]??0)+(int)$entry['valor'];
    }
    return compact('from','to','totals','categories','daily','payments');
}
