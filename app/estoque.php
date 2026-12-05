<?php
declare(strict_types=1);

function stock_signal(int $balance, float $average): array
{
    $days=$average>0 ? $balance/$average : null;
    if ($balance<=0) return ['nivel'=>'vermelho','rotulo'=>'Esgotado','dias'=>0.0];
    if ($days===null) return ['nivel'=>'sem_historico','rotulo'=>'Sem histórico de vendas','dias'=>null];
    $level=$days<=1?'vermelho':($days<=3?'amarelo':($days<=5?'branco':'normal'));
    return ['nivel'=>$level,'rotulo'=>$level==='normal'?'Estoque adequado':'Reposição · '.number_format($days,1,',','.').' dias','dias'=>$days];
}

function stock_coverage(PDO $db, ?string $reference=null): array
{
    $end=new DateTimeImmutable($reference??date('Y-m-d'));
    $start=$end->modify('-30 days');
    $businessDays=0;
    for($day=$start;$day<$end;$day=$day->modify('+1 day')) if ((int)$day->format('N')<=6) $businessDays++;
    $query=$db->prepare('SELECT i.produto_id,SUM(i.quantidade) unidades FROM pedido_itens i JOIN pedidos p ON p.id=i.pedido_id
      WHERE p.aceito_em>=? AND p.aceito_em<? AND p.estado NOT IN ("recusado","cancelado") AND WEEKDAY(p.aceito_em)<6 GROUP BY i.produto_id');
    $query->execute([$start->format('Y-m-d').' 00:00:00',$end->format('Y-m-d').' 00:00:00']);
    $sold=array_column($query->fetchAll(),'unidades','produto_id');
    $result=[];
    foreach($db->query('SELECT * FROM produtos WHERE ativo=1 AND controla_estoque=1 AND categoria<>"marmita" ORDER BY nome')->fetchAll() as $product) {
        $average=(int)($sold[$product['id']]??0)/max(1,$businessDays);
        $result[$product['id']]=$product+stock_signal((int)$product['saldo'],$average)+['media'=>$average,'dias_base'=>$businessDays,'inicio'=>$start->format('Y-m-d'),'fim'=>$end->modify('-1 day')->format('Y-m-d')];
    }
    return $result;
}

function stock_filter(array $items, string $level): array
{
    if (!in_array($level,['todos','alertas','branco','amarelo','vermelho','sem_historico'],true)) throw new DomainException('Escolha um filtro de estoque válido.');
    return array_filter($items,static fn($item)=>$level==='todos' || ($level==='alertas'?in_array($item['nivel'],['branco','amarelo','vermelho'],true):$item['nivel']===$level));
}

function stock_reminder(PDO $db, int $userId, string $choice): void
{
    if (!in_array($choice,['sessao','depois','nunca'],true)) throw new DomainException('Escolha quando lembrar sobre o estoque.');
    $db->prepare('INSERT INTO preferencias_estoque (usuario_id,modo,adiado_ate) VALUES (?,?,?) ON DUPLICATE KEY UPDATE modo=VALUES(modo),adiado_ate=VALUES(adiado_ate)')
        ->execute([$userId,$choice==='nunca'?'nunca':'normal',$choice==='depois'?date('Y-m-d H:i:s',time()+14400):null]);
    unset($_SESSION['estoque_popup_pendente']);
}

function stock_popup_allowed(PDO $db, int $userId): bool
{
    $query=$db->prepare('SELECT * FROM preferencias_estoque WHERE usuario_id=?');
    $query->execute([$userId]);
    $preference=$query->fetch();
    return !$preference || ($preference['modo']!=='nunca' && (!$preference['adiado_ate'] || $preference['adiado_ate']<=date('Y-m-d H:i:s')));
}

function adjust_stock(PDO $db, array $input): void
{
    $id=(int)($input['id']??0);
    $quantity=filter_var($input['quantidade']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50000]]);
    $type=input_string($input,'operacao');
    $reason=input_string($input,'motivo');
    $key=input_string($input,'chave');
    if (!$quantity || !in_array($type,['reposicao','perda'],true) || $reason==='' || strlen($reason)>500 || !preg_match('/^[a-f0-9]{32}$/',$key)) {
        throw new DomainException('Confira a quantidade, operação e motivo do ajuste.');
    }
    $db->beginTransaction();
    try {
        $query=$db->prepare('SELECT * FROM produtos WHERE id=? FOR UPDATE');
        $query->execute([$id]);
        $product=$query->fetch();
        if (!$product || $product['categoria']==='marmita' || !$product['controla_estoque']) {
            throw new DomainException('Escolha uma bebida ou adicional com controle de estoque.');
        }
        $query=$db->prepare('SELECT id FROM estoque_movimentos WHERE chave=?');
        $query->execute([$key]);
        if (!$query->fetch()) {
            $delta=$type==='reposicao'?$quantity:-$quantity;
            $balance=$product['saldo']+$delta;
            if ($balance<0) throw new DomainException('A perda ultrapassa o saldo disponível.');
            $db->prepare('UPDATE produtos SET saldo=? WHERE id=?')->execute([$balance,$id]);
            $db->prepare('INSERT INTO estoque_movimentos (produto_id,operacao,quantidade,saldo_resultante,motivo,criado_em,chave) VALUES (?,?,?,?,?,?,?)')
                ->execute([$id,$type,$delta,$balance,$reason,date('Y-m-d H:i:s'),$key]);
        }
        $db->commit();
    } catch(Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}
