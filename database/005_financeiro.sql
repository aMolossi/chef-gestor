ALTER TABLE produtos ADD margem_bp SMALLINT UNSIGNED NOT NULL DEFAULT 3000, ADD referencia_custo VARCHAR(1000) NOT NULL DEFAULT 'Valor ilustrativo';
ALTER TABLE pedidos ADD lote_demo VARCHAR(40) NULL;
CREATE TABLE financeiro_movimentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('recebimento','devolucao','despesa') NOT NULL,
    valor_centavos INT UNSIGNED NOT NULL,
    data DATE NOT NULL,
    pedido_id INT UNSIGNED NULL,
    origem_id INT UNSIGNED NULL,
    categoria VARCHAR(80) NOT NULL DEFAULT '',
    forma VARCHAR(30) NOT NULL,
    descricao VARCHAR(500) NOT NULL,
    chave VARCHAR(64) NOT NULL UNIQUE,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id),
    FOREIGN KEY (origem_id) REFERENCES financeiro_movimentos(id),
    UNIQUE KEY pedido_tipo (pedido_id,tipo),
    INDEX idx_movimentos_data (data),
    CHECK (valor_centavos > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE pedido_itens ADD tamanho VARCHAR(30) NOT NULL DEFAULT '';
UPDATE pedido_itens i JOIN produtos p ON p.id=i.produto_id SET i.tamanho=p.tamanho;
ALTER TABLE estoque_movimentos ADD chave VARCHAR(64) NULL UNIQUE;
