<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "OK · $message
";
}

check(money(5800) === 'R$ 58,00', 'Moeda em centavos');
check(valid_date('2028-02-29') && !valid_date('2026-02-29'), 'Validação de datas reais');
check(!valid_date('2026-1-1'), 'Formato de data estrito');
check(e('<script>') === '&lt;script&gt;', 'Escape de texto');
check(input_string(['q' => ['array']], 'q') === '', 'Parâmetro malformado tratado');
check(str_contains(url('pedido', ['q' => '<x>']), '%3Cx%3E'), 'URL codifica os filtros');
$rows = [
    ['id'=>1,'cliente_nome'=>'Ana','itens_resumo'=>'Suco','estado'=>'recebido'],
    ['id'=>2,'cliente_nome'=>'Bruno','itens_resumo'=>'Água','estado'=>'pronto'],
];
check(count(filter_orders($rows, 'recebido', 'ana')) === 1, 'Busca combinada com estado');
check(count(filter_orders($rows, 'pronto', 'ana')) === 0, 'Busca sem correspondência');

if (in_array('--database', $argv, true)) {
    $db = db();
    $account = $db->query("SELECT senha_hash FROM usuarios WHERE login='admin'")->fetchColumn();
    check(password_verify('admin', $account), 'Hash da credencial de demonstração');
    $orders = day_orders($db, date('Y-m-d'));
    check(count($orders) >= 4, 'Quatro pedidos de demonstração na data local');
    $received = filter_orders($orders, 'recebido', '');
    $detail = order_detail($db, (int) $received[0]['id']);
    check($detail['total_centavos'] === 5800, 'Total da demonstração');
    check(count($detail['itens']) === 2 && count($detail['eventos']) === 1, 'Itens e histórico persistidos');
    check((int) $detail['itens'][1]['saldo'] >= 0 && (int) $detail['itens'][1]['saldo'] < (int) $detail['itens'][1]['quantidade'] && (int) $detail['itens'][1]['quantidade'] === 3, 'Saldo físico e quantidade solicitada disponíveis');
    check(order_detail($db, 99999999) === null, 'Pedido inexistente');
    $db->beginTransaction();
    try {
        $clientId = $detail['cliente_id'];
        $db->exec("UPDATE clientes SET nome='<script>alert(1)</script>' WHERE id=" . (int) $clientId);
        check(order_detail($db, (int) $detail['id'])['cliente_nome'] === '<script>alert(1)</script>', 'Banco preserva texto para escape na saída');
    } finally {
        $db->rollBack();
    }
    $oldDate = (new DateTimeImmutable('-2 days'))->format('Y-m-d');
    check(day_orders($db, $oldDate) === [], 'Filtro exclui outros dias');
}
echo "Base aprovada.
";
