CREATE TABLE pratos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nome VARCHAR(100) NOT NULL,
 composicao VARCHAR(1200) NOT NULL,
 ativo BOOLEAN NOT NULL DEFAULT 1,
 versao INT UNSIGNED NOT NULL DEFAULT 1,
 criado_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE produtos ADD prato_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_produto_prato FOREIGN KEY (prato_id) REFERENCES pratos(id),
 ADD UNIQUE KEY prato_tamanho (prato_id,tamanho);

CREATE TABLE cardapios_publicacoes (
 data DATE PRIMARY KEY,
 versao INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE cardapios_dia (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 data DATE NOT NULL,
 prato_id INT UNSIGNED NOT NULL,
 nome VARCHAR(100) NOT NULL,
 composicao VARCHAR(1200) NOT NULL,
 ativo BOOLEAN NOT NULL DEFAULT 1,
 versao INT UNSIGNED NOT NULL DEFAULT 1,
 UNIQUE KEY data_prato (data,prato_id),
 FOREIGN KEY (prato_id) REFERENCES pratos(id),
 INDEX idx_menu_data (data,ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE pedido_itens ADD prato_id INT UNSIGNED NULL,
 ADD cardapio_id INT UNSIGNED NULL,
 ADD cardapio_versao INT UNSIGNED NULL,
 ADD composicao VARCHAR(1200) NOT NULL DEFAULT '',
 ADD personalizacao VARCHAR(500) NOT NULL DEFAULT '',
 ADD CONSTRAINT fk_item_prato FOREIGN KEY (prato_id) REFERENCES pratos(id),
 ADD CONSTRAINT fk_item_cardapio FOREIGN KEY (cardapio_id) REFERENCES cardapios_dia(id);

CREATE TABLE preferencias_estoque (
 usuario_id INT UNSIGNED PRIMARY KEY,
 modo ENUM('normal','nunca') NOT NULL DEFAULT 'normal',
 adiado_ate DATETIME NULL,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
