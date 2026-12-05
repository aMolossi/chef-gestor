<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$hldDemoPassword = getenv('HLD_DEMO_PASSWORD');
if (strlen((string) $hldDemoPassword) < 12) {
    throw new RuntimeException('Defina HLD_DEMO_PASSWORD com pelo menos 12 caracteres.');
}
$db = db();
if (!config()['demo']) {
    throw new RuntimeException('A carga exige modo de demonstração.');
}
$db->beginTransaction();
try {
    if ($db->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0
        || $db->query('SELECT COUNT(*) FROM pedidos')->fetchColumn() > 0) {
        throw new RuntimeException('Base já preenchida. Carga de demonstração não altera registros existentes.');
    }
    $query = $db->prepare('INSERT INTO usuarios (login, nome, senha_hash) VALUES (?, ?, ?)');
    $query->execute(['admin', 'Administrador', password_hash($hldDemoPassword, PASSWORD_DEFAULT)]);
    $query = $db->prepare('INSERT INTO clientes (nome, telefone, bairro, endereco) VALUES (?, ?, ?, ?)');
    foreach ([
        ['Ana Martins', null, 'Centro', 'Rua de demonstração, 10'],
        ['Bruno Almeida', null, 'Jardim Primavera', 'Rua de demonstração, 20'],
        ['Carla Santos', null, 'Jardim Botânico', 'Rua de demonstração, 30'],
        ['Diego Lima', null, 'Centro', 'Rua de demonstração, 40'],
    ] as $client) {
        $query->execute($client);
    }
    $products = [
        ['MARM-P', 'Marmita P', 'marmita', 'P', 1100, 1600, 24],
        ['MARM-M', 'Marmita M', 'marmita', 'M', 1400, 2000, 32],
        ['MARM-G', 'Marmita G', 'marmita', 'G', 1750, 2500, 18],
        ['AGUA', 'Água mineral 500 ml', 'bebida', '', 180, 400, 20],
        ['SUCO-UVA', 'Suco de uva 300 ml', 'bebida', '', 300, 600, 2],
        ['REFRI', 'Refrigerante lata', 'bebida', '', 320, 650, 16],
        ['CERVEJA', 'Cerveja lata', 'bebida', '', 400, 800, 12],
        ['OVO', 'Ovo extra', 'adicional', '', 100, 250, 15],
    ];
    $query = $db->prepare('INSERT INTO produtos (sku,nome,categoria,tamanho,custo_centavos,preco_centavos,saldo,controla_estoque) VALUES (?,?,?,?,?,?,?,?)');
    foreach ($products as $product) {
        $product[] = $product[2] === 'marmita' ? 0 : 1;
        $query->execute($product);
    }
    $catalog = $db->query('SELECT * FROM produtos ORDER BY id')->fetchAll();
    $today = new DateTimeImmutable('today');
    $now = new DateTimeImmutable();
    $samples = [
        [1,'WhatsApp · simulação','recebido','retirada','fiado',[[2,2],[5,3]],'Sem cebola em uma marmita.',-12],
        [2,'Balcão','aguardando_cliente','entrega','Pix',[[3,1],[6,1]],'Confirmar horário de entrega.',-24],
        [3,'Balcão','em_producao','retirada','dinheiro',[[1,2],[4,2]],'Uma marmita sem feijão.',-35],
        [4,'WhatsApp · simulação','pronto','entrega','Pix',[[2,1],[4,1]],'Entregar na portaria.',-45],
    ];
    foreach ($samples as [$client,$origin,$state,$delivery,$payment,$lines,$note,$minutes]) {
        $created = $now->modify("$minutes minutes")->format('Y-m-d H:i:s');
        $total = 0;
        foreach ($lines as [$productId,$quantity]) {
            $total += $catalog[$productId-1]['preco_centavos'] * $quantity;
        }
        $query = $db->prepare('INSERT INTO pedidos (cliente_id,origem,estado,atendimento,endereco,pagamento_previsto,total_centavos,observacao,criado_em,aceito_em) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $accepted = in_array($state, ['em_producao','pronto'], true);
        $query->execute([$client,$origin,$state,$delivery,$delivery === 'entrega' ? "Rua de demonstração, $client" : '',$payment,$total,$note,$created,$accepted ? $created : null]);
        $orderId = (int) $db->lastInsertId();
        foreach ($lines as [$productId,$quantity]) {
            $product = $catalog[$productId-1];
            $query = $db->prepare('INSERT INTO pedido_itens (pedido_id,produto_id,sku,rotulo,categoria,quantidade,preco_centavos,custo_centavos,tamanho) VALUES (?,?,?,?,?,?,?,?,?)');
            $query->execute([$orderId,$productId,$product['sku'],$product['nome'],$product['categoria'],$quantity,$product['preco_centavos'],$accepted ? $product['custo_centavos'] : null,$product['tamanho']]);
        }
        $query = $db->prepare('INSERT INTO pedido_eventos (pedido_id,criado_em,estado,autor,descricao) VALUES (?,?,?,?,?)');
        $query->execute([$orderId,$created,$state,'Carga de demonstração','Pedido fictício para revisão da operação. Os saldos do catálogo representam a disponibilidade atual.']);
    }
    $db->commit();
    echo "Demonstração criada. Acesso admin com a senha escolhida na instalação. Data: " . $today->format('d/m/Y') . "
";
} catch (Throwable $error) {
    $db->rollBack();
    throw $error;
}
