CREATE TABLE IF NOT EXISTS schema_migrations (
    version VARCHAR(100) PRIMARY KEY,
    applied_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    login VARCHAR(60) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    senha_hash VARCHAR(255) NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE clientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    telefone VARCHAR(20) NULL UNIQUE,
    bairro VARCHAR(100) NOT NULL DEFAULT '',
    endereco VARCHAR(250) NOT NULL DEFAULT '',
    observacoes TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE produtos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(40) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    categoria ENUM('marmita','bebida','adicional') NOT NULL,
    tamanho VARCHAR(30) NOT NULL DEFAULT '',
    custo_centavos INT UNSIGNED NOT NULL,
    preco_centavos INT UNSIGNED NOT NULL,
    controla_estoque BOOLEAN NOT NULL DEFAULT 1,
    saldo INT UNSIGNED NOT NULL DEFAULT 0,
    ativo BOOLEAN NOT NULL DEFAULT 1,
    disponivel_hoje BOOLEAN NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pedidos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT UNSIGNED NULL,
    origem VARCHAR(60) NOT NULL,
    estado ENUM('recebido','aguardando_cliente','em_producao','pronto','entregue','recusado','cancelado') NOT NULL,
    atendimento ENUM('retirada','entrega') NOT NULL,
    endereco VARCHAR(250) NOT NULL DEFAULT '',
    pagamento_previsto VARCHAR(20) NOT NULL,
    total_centavos INT UNSIGNED NOT NULL,
    observacao TEXT NULL,
    criado_em DATETIME NOT NULL,
    aceito_em DATETIME NULL,
    versao INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    INDEX idx_pedidos_data_estado (criado_em, estado),
    INDEX idx_pedidos_cliente_data (cliente_id, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pedido_itens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    produto_id INT UNSIGNED NULL,
    sku VARCHAR(40) NOT NULL,
    rotulo VARCHAR(100) NOT NULL,
    categoria VARCHAR(20) NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    preco_centavos INT UNSIGNED NOT NULL,
    custo_centavos INT UNSIGNED NULL,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id),
    FOREIGN KEY (produto_id) REFERENCES produtos(id),
    CHECK (quantidade > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE pedido_eventos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pedido_id INT UNSIGNED NOT NULL,
    criado_em DATETIME NOT NULL,
    estado VARCHAR(30) NOT NULL,
    autor VARCHAR(100) NOT NULL,
    descricao TEXT NOT NULL,
    FOREIGN KEY (pedido_id) REFERENCES pedidos(id),
    INDEX idx_eventos_pedido (pedido_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
