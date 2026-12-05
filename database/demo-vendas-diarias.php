<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/app/bootstrap.php';
if (!config()['demo']) throw new RuntimeException('Carga exclusiva da demonstração.');


$db = db();
$batch = 'chef-diario-v1';
$db->beginTransaction();
try {
    $marker = $db->prepare('INSERT IGNORE INTO schema_migrations (version, applied_at) VALUES (?, NOW())');
    $marker->execute([$batch]);
    if (!$marker->rowCount()) {
        $db->commit();
        echo "Vendas diárias já incluídas.\n";
        exit;
    }
    $source = $db->query('SELECT p.id, DATE(p.aceito_em) dia,
            MAX(i.categoria="bebida") bebida, MAX(i.sku="AGUA") agua
        FROM pedidos p JOIN clientes c ON c.id=p.cliente_id JOIN pedido_itens i ON i.pedido_id=p.id
        WHERE p.lote_demo="chef-realista-v1" AND p.estado="entregue" AND c.tipo="PF"
        GROUP BY p.id, DATE(p.aceito_em) ORDER BY dia, p.id');
    $templates = [];
    foreach ($source as $row) {
        $kind = $row['agua'] ? 'agua' : ($row['bebida'] ? 'bebida' : 'refeicao');
        $templates[$row['dia']][$kind][] = $row['id'];
    }
    if (!$templates) throw new RuntimeException('Execute demo-realista.php antes.');
    $start = (new DateTimeImmutable(array_key_first($templates)))->modify('first day of this month');
    $end = $start->modify('+2 months');
    $order = $db->prepare('INSERT INTO pedidos
        (cliente_id, origem, estado, atendimento, endereco, bairro, distancia_metros, pagamento_previsto,
         total_centavos, taxa_centavos, desconto_centavos, desconto_frete_centavos, desconto_motivo,
         taxa_ativa, observacao, criado_em, aceito_em, original_json, lote_demo, chave_criacao)
        SELECT cliente_id, "Demonstração", "entregue", atendimento, endereco, bairro, distancia_metros, ?,
         total_centavos, taxa_centavos, desconto_centavos, desconto_frete_centavos, desconto_motivo,
         taxa_ativa, "Venda fictícia complementar", ?, ?, original_json, ?, ?
        FROM pedidos WHERE id=?');
    $items = $db->prepare('INSERT INTO pedido_itens
        (pedido_id, produto_id, sku, rotulo, categoria, quantidade, preco_centavos, custo_centavos,
         tamanho, prato_id, cardapio_id, cardapio_versao, composicao, personalizacao, desconto_centavos, grupo)
        SELECT ?, produto_id, sku, rotulo, categoria, quantidade, preco_centavos, custo_centavos,
         tamanho, prato_id, cardapio_id, cardapio_versao, composicao, personalizacao, desconto_centavos, grupo
        FROM pedido_itens WHERE pedido_id=? ORDER BY id');
    $payment = $db->prepare('INSERT INTO financeiro_movimentos
        (tipo, valor_centavos, data, pedido_id, forma, descricao, chave)
        SELECT "recebimento", total_centavos, ?, id, pagamento_previsto,
            "Recebimento fictício complementar", CONCAT("receber-",id) FROM pedidos WHERE id=?');
    $event = $db->prepare('INSERT INTO pedido_eventos (pedido_id, criado_em, estado, autor, descricao)
        VALUES (?, ?, "entregue", "Demonstração", "Venda fictícia concluída.")');

    $count = $days = $drinkCount = 0;
    for ($day = $start; $day < $end; $day = $day->modify('+1 day')) {
        if ($day->format('N') === '7') continue;
        $date = $day->format('Y-m-d');
        $dailyCount = $day->format('Y-m') === $start->format('Y-m') ? 5 : 10;
        $days++;
        for ($slot = 0; $slot < $dailyCount; $slot++) {
            $kind = 'refeicao';
            if ($slot % 5 < 2) {

                $water = intdiv(($drinkCount+1)*3, 40) > intdiv($drinkCount*3, 40);
                $kind = $water ? 'agua' : 'bebida';
                $drinkCount++;
            }
            $choices = $templates[$date][$kind] ?? [];
            if (!$choices) throw new RuntimeException("Falta venda-modelo de $kind em $date.");
            $template = $choices[($days*7+$slot) % count($choices)];
            $method = match (($count+$days) % 5) {
                0, 2 => 'Pix', 1, 3 => 'crédito',
                default => $count % 2 ? 'dinheiro' : 'débito',
            };
            $time = $date.sprintf(' 12:%02d:00', 3+$slot*5);
            $order->execute([$method, $time, $time, $batch, md5("$batch-$date-$slot"), $template]);
            $id = (int)$db->lastInsertId();
            $items->execute([$id, $template]);
            $payment->execute([$date, $id]);
            $event->execute([$id, $time]);
            $count++;
        }
    }
    $db->commit();
    echo "$count vendas fictícias incluídas em $days dias.\n";
} catch (Throwable $error) {
    if ($db->inTransaction()) $db->rollBack();
    throw $error;
}
