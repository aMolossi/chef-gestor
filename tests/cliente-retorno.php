<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
foreach(['index.php?r=financeiro'=>'index.php?r=financeiro','index.php?r=pedido&id=12'=>'index.php?r=pedido&id=12','https://example.com/index.php?r=clientes'=>null,'//example.com/index.php?r=clientes'=>null,'index.php?r=logout'=>null,'index.php?r[]=clientes'=>null,'index.php?r=clientes%0D%0ALocation%3Aevil'=>null] as $input=>$expected)if(customer_return_url($input)!==$expected)throw new RuntimeException('Destino inválido: '.$input);
echo "Destinos após salvamento validados.\n";
