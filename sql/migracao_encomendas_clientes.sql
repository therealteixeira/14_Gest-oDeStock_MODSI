USE stocks;

CREATE TABLE IF NOT EXISTS encomendas_clientes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  estado ENUM('rascunho','expedida','entregue','cancelada') NOT NULL DEFAULT 'rascunho',
  notas VARCHAR(255) NULL,
  criado_por INT NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expedida_em DATETIME NULL,
  entregue_em DATETIME NULL,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id),
  FOREIGN KEY (criado_por) REFERENCES utilizadores(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS encomenda_cliente_linhas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  encomenda_id INT NOT NULL,
  produto_id INT NOT NULL,
  quantidade INT NOT NULL,
  preco_venda DECIMAL(10,2) NOT NULL DEFAULT 0,
  quantidade_expedida INT NULL,
  FOREIGN KEY (encomenda_id) REFERENCES encomendas_clientes(id) ON DELETE CASCADE,
  FOREIGN KEY (produto_id) REFERENCES produtos(id)
) ENGINE=InnoDB;

ALTER TABLE movimentos ADD COLUMN IF NOT EXISTS encomenda_cliente_id INT NULL;
ALTER TABLE movimentos
  ADD FOREIGN KEY IF NOT EXISTS fk_mov_enc_cliente (encomenda_cliente_id) REFERENCES encomendas_clientes(id) ON DELETE SET NULL;
