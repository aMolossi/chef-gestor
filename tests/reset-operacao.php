<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
if (PHP_SAPI!=='cli' || !str_contains(config()['dsn'],'dbname=hld_operacao_test;')) {
    throw new RuntimeException('Use somente o banco isolado hld_operacao_test.');
}
$db=db();
$db->exec('SET FOREIGN_KEY_CHECKS=0');
try {
    foreach (['custos_planejados','financeiro_movimentos','estoque_movimentos','pedido_eventos','pedido_itens','pedidos','produtos','cardapios_dia','cardapios_publicacoes','pratos','preferencias_estoque','clientes','usuarios'] as $table) {
        $db->exec('TRUNCATE TABLE '.$table);
    }
} finally {
    $db->exec('SET FOREIGN_KEY_CHECKS=1');
}
$db->exec('DELETE FROM schema_migrations WHERE version IN ("seed_pratos_v1","seed_chef_realista_v1","seed_custos_revisao_v2","chef-diario-v1")');
echo "Banco de teste limpo.\n";
