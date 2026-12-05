ALTER TABLE pedidos ADD conector VARCHAR(60) NULL, ADD pedido_externo VARCHAR(100) NULL,
    ADD fingerprint CHAR(64) NULL, ADD UNIQUE KEY pedido_integracao (conector,pedido_externo);
ALTER TABLE clientes ADD versao INT UNSIGNED NOT NULL DEFAULT 1;
