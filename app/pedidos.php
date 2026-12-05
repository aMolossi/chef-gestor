<?php
declare(strict_types=1);

function lock_order(PDO $db, int $id): array|false
{
    $query = $db->prepare('SELECT * FROM pedidos WHERE id=? FOR UPDATE');
    $query->execute([$id]);
    return $query->fetch();
}

function day_orders(PDO $db, string $date): array
{
    $start = $date . ' 00:00:00';
    $end = (new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    $query = $db->prepare('SELECT p.*, COALESCE(c.nome, "Consumidor avulso") AS cliente_nome,
        c.telefone, (SELECT GROUP_CONCAT(CONCAT(i.quantidade, " × ", i.rotulo) ORDER BY i.id SEPARATOR " · ")
        FROM pedido_itens i WHERE i.pedido_id = p.id) AS itens_resumo
        FROM pedidos p LEFT JOIN clientes c ON c.id = p.cliente_id
        WHERE p.criado_em >= ? AND p.criado_em < ? ORDER BY p.criado_em, p.id');
    $query->execute([$start, $end]);
    return $query->fetchAll();
}

function filter_orders(array $orders, string $state, string $search): array
{
    return array_values(array_filter($orders, function ($order) use ($state, $search) {
        $text = $order['id'] . ' ' . $order['cliente_nome'] . ' ' . $order['itens_resumo'];
        return ($state === 'todos' || $order['estado'] === $state)
            && ($search === '' || stripos($text, $search) !== false);
    }));
}

function order_detail(PDO $db, int $id): ?array
{
    $query = $db->prepare('SELECT p.*, COALESCE(c.nome, "Consumidor avulso") AS cliente_nome,
        c.telefone, c.bairro AS cliente_bairro FROM pedidos p LEFT JOIN clientes c ON c.id = p.cliente_id WHERE p.id = ?');
    $query->execute([$id]);
    $order = $query->fetch();
    if (!$order) {
        return null;
    }
    $query = $db->prepare('SELECT i.*, pr.saldo, pr.controla_estoque, pr.disponivel_hoje, pr.ativo
        FROM pedido_itens i LEFT JOIN produtos pr ON pr.id = i.produto_id
        WHERE i.pedido_id = ? ORDER BY i.id');
    $query->execute([$id]);
    $order['itens'] = $query->fetchAll();
    $query = $db->prepare('SELECT * FROM pedido_eventos WHERE pedido_id = ? ORDER BY id');
    $query->execute([$id]);
    $order['eventos'] = $query->fetchAll();
    return $order;
}
