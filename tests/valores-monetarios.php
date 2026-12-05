<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$valid=['10000'=>1000000,'10000,00'=>1000000,'10.000,00'=>1000000,'7.600,00'=>760000,'10.000'=>1000000,'1.234.567,89'=>123456789,'9.999.999,99'=>999999999,'14,05'=>1405,'14.05'=>1405,'0'=>0,'0,01'=>1,' 10.000,00 '=>1000000];
foreach($valid as $input=>$expected){if(decimal_cents((string)$input)!==$expected)throw new RuntimeException('Conversão incorreta: '.$input);echo 'OK · '.$input."\n";}
foreach(['','-10','1.234,567','10.00,00','1,234.56','1.234.56','0.100','10000000','10.000.000,00','1e4','NaN','1 000,00'] as $input){$rejected=false;try{decimal_cents($input);}catch(DomainException){$rejected=true;}if(!$rejected)throw new RuntimeException('Valor inválido aceito: '.$input);}
if(break_even(decimal_cents('10.000,00'),suggested_price(1400,3000),1400)!==1667)throw new RuntimeException('Ponto de equilíbrio incorreto.');
echo "Valores em formato brasileiro e limites validados.\n";
