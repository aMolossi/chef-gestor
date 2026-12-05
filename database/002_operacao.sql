UPDATE produtos SET controla_estoque = 0, saldo = 0 WHERE categoria = 'marmita';
ALTER TABLE pedidos ADD bairro VARCHAR(100) NOT NULL DEFAULT '',
    ADD distancia_metros INT UNSIGNED NULL,
    ADD taxa_centavos INT UNSIGNED NOT NULL DEFAULT 0,
    ADD original_json LONGTEXT NULL,
    ADD alteracao_confirmada BOOLEAN NOT NULL DEFAULT 1,
    ADD chave_criacao VARCHAR(64) NULL UNIQUE;
CREATE TABLE bairros_entrega (
    nome VARCHAR(100) PRIMARY KEY,
    distancia_metros INT UNSIGNED NULL,
    referencia VARCHAR(250) NOT NULL DEFAULT '',
    fonte VARCHAR(1000) NOT NULL DEFAULT '',
    consultado_em DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE estoque_movimentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produto_id INT UNSIGNED NOT NULL,
    pedido_item_id INT UNSIGNED NULL,
    operacao VARCHAR(30) NOT NULL,
    quantidade INT NOT NULL,
    saldo_resultante INT UNSIGNED NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    criado_em DATETIME NOT NULL,
    FOREIGN KEY (produto_id) REFERENCES produtos(id),
    FOREIGN KEY (pedido_item_id) REFERENCES pedido_itens(id),
    UNIQUE KEY movimento_linha (pedido_item_id, operacao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
UPDATE pedidos p LEFT JOIN clientes c ON c.id=p.cliente_id SET p.bairro=COALESCE(c.bairro,'');
