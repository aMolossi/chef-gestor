ALTER TABLE clientes
 ADD tipo ENUM('PF','PJ') NOT NULL DEFAULT 'PF',
 ADD documento VARCHAR(14) NULL UNIQUE,
 ADD cep VARCHAR(8) NOT NULL DEFAULT '',
 ADD logradouro VARCHAR(180) NOT NULL DEFAULT '',
 ADD numero VARCHAR(20) NOT NULL DEFAULT '',
 ADD complemento VARCHAR(100) NOT NULL DEFAULT '',
 ADD cidade VARCHAR(100) NOT NULL DEFAULT 'Sinop',
 ADD uf CHAR(2) NOT NULL DEFAULT 'MT',
 ADD email VARCHAR(150) NOT NULL DEFAULT '',
 ADD razao_social VARCHAR(150) NOT NULL DEFAULT '',
 ADD inscricao_estadual VARCHAR(30) NOT NULL DEFAULT '';

ALTER TABLE pedidos ADD desconto_centavos INT UNSIGNED NOT NULL DEFAULT 0,
 ADD desconto_frete_centavos INT UNSIGNED NOT NULL DEFAULT 0,
 ADD desconto_motivo VARCHAR(120) NOT NULL DEFAULT '',
 ADD taxa_ativa BOOLEAN NOT NULL DEFAULT 1;
ALTER TABLE pedido_itens ADD desconto_centavos INT UNSIGNED NOT NULL DEFAULT 0,
 ADD grupo VARCHAR(36) NOT NULL DEFAULT '';

CREATE TABLE motivos_desconto (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nome VARCHAR(120) NOT NULL UNIQUE,
 ativo BOOLEAN NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO motivos_desconto (nome) VALUES ('Cliente especial'),('Funcionário'),('Campanha de marketing'),('Pagamento em dinheiro');

ALTER TABLE financeiro_movimentos
 ADD natureza ENUM('fixo','variavel','estoque') NOT NULL DEFAULT 'variavel',
 ADD item_estoque VARCHAR(100) NOT NULL DEFAULT '',
 ADD quantidade DECIMAL(12,3) NULL,
 ADD unidade VARCHAR(12) NOT NULL DEFAULT '',
 ADD produto_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_custo_produto FOREIGN KEY (produto_id) REFERENCES produtos(id);
UPDATE financeiro_movimentos SET natureza='estoque' WHERE tipo='despesa' AND categoria='Compra de estoque';
UPDATE financeiro_movimentos SET natureza='fixo' WHERE tipo='despesa' AND categoria IN ('Aluguel','Pessoal');
