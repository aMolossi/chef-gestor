<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
try {
    transition_order(db(),(int)$argv[1],1,'aceitar','Teste concorrente','');
    exit(0);
} catch (DomainException $error) {
    exit(2);
}
