<?php
declare(strict_types=1);

function operating_days(string $from, string $to): int
{
    $days=0;
    foreach(new DatePeriod(new DateTimeImmutable($from),new DateInterval('P1D'),(new DateTimeImmutable($to))->modify('+1 day')) as $day)if($day->format('N')!=='7')$days++;
    return $days;
}

function planned_amount(array $entry, string $from, string $to, int $revenue): int
{
    if($entry['ciclo']==='percentual')return intdiv($revenue*(int)$entry['aliquota_bp']+5000,10000);
    if($entry['ciclo']==='dia_operacao')return operating_days($from,$to)*(int)$entry['valor_centavos'];
    $total=0.;

    foreach(new DatePeriod(new DateTimeImmutable($from),new DateInterval('P1D'),(new DateTimeImmutable($to))->modify('+1 day')) as $day) {
        $total+=(int)$entry['valor_centavos']/($entry['ciclo']==='ano'?12:1)/(int)$day->format('t');
    }
    return (int)round($total);
}

function planned_costs(PDO $db, string $from, string $to, int $revenue): array
{
    $entries=$db->query('SELECT * FROM custos_planejados ORDER BY id')->fetchAll();$total=0;
    foreach($entries as &$entry){$entry['previsto']=$entry['ativo']?planned_amount($entry,$from,$to,$revenue):0;$total+=$entry['previsto'];}unset($entry);
    return compact('entries','total');
}

function save_planned_cost(PDO $db, array $input): void
{
    $name=input_string($input,'nome');$source=input_string($input,'fonte');$cycle=input_string($input,'ciclo');$nature=input_string($input,'natureza');
    $value=decimal_cents(input_string($input,'valor','0'));$rate=decimal_cents(input_string($input,'aliquota','0'));
    if($name===''||strlen($name)>100||strlen($source)>500||!in_array($cycle,['mes','ano','dia_operacao','percentual'],true)||!in_array($nature,['fixo','variavel'],true)||$rate>10000||$value>2147483647)throw new DomainException('Confira nome, periodicidade, classificação e valores da previsão.');
    $id=(int)($input['id']??0);
    try {
        if($id) {
            $query=$db->prepare('UPDATE custos_planejados SET nome=?,natureza=?,ciclo=?,valor_centavos=?,aliquota_bp=?,fonte=?,ativo=?,versao=versao+1 WHERE id=? AND versao=?');
            $query->execute([$name,$nature,$cycle,$value,$rate,$source,isset($input['ativo'])?1:0,$id,(int)($input['versao']??0)]);
            if(!$query->rowCount())throw new DomainException('Esta previsão mudou. Atualize a página e confira os valores.');
        } else {
            $db->prepare('INSERT INTO custos_planejados (nome,natureza,ciclo,valor_centavos,aliquota_bp,fonte) VALUES (?,?,?,?,?,?)')->execute([$name,$nature,$cycle,$value,$rate,$source]);
        }
    }catch(PDOException $error){if(($error->errorInfo[1]??0)===1062)throw new DomainException('Já existe uma previsão com este nome.');throw $error;}
}


function simples_rate_bp(int $rbt12): int
{
    foreach([[18000000,400,0],[36000000,730,594000],[72000000,950,1386000],[180000000,1070,2250000],[360000000,1430,8730000],[480000000,1900,37800000]] as [$ceiling,$rate,$deduction]) {
        if($rbt12<=$ceiling)return $rbt12>0?max(0,(int)round($rate-$deduction*10000/$rbt12)):400;
    }
    throw new DomainException('Receita anual fora do cenário do Simples Nacional.');
}
