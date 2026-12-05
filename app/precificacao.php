<?php
declare(strict_types=1);

function decimal_cents(string $value): int
{
    $value=trim($value);
    if(preg_match('/^[1-9][0-9]{0,2}(?:\.[0-9]{3})+(?:,[0-9]{1,2})?$/D',$value))$value=str_replace('.','',$value);
    if (!preg_match('/^([0-9]{1,7})(?:[,.]([0-9]{1,2}))?$/', $value, $matches)) {
        throw new DomainException('Confira o valor. Use 10000,00 ou 10.000,00, com até dois dígitos de centavos.');
    }
    return (int)$matches[1]*100+(int)str_pad($matches[2]??'',2,'0');
}

function suggested_price(int $cost, int $marginBp): int
{
    if ($cost<=0 || $marginBp<0 || $marginBp>=10000) {
        throw new DomainException('Informe custo maior que zero e margem entre 0 e 99,99%.');
    }
    return intdiv($cost*10000+9999-$marginBp,10000-$marginBp);
}

function break_even(int $fixedCost, int $price, int $variableCost): ?int
{
    $contribution=$price-$variableCost;
    return $contribution>0 ? (int)ceil($fixedCost/$contribution) : null;
}
