USE stocks;
CREATE TABLE IF NOT EXISTS pedidos_compra (
  id INT AUTO_INCREMENT PRIMARY KEY,
  produto_id INT NOT NULL,
  quantidade INT NOT NULL,
  empresa_id INT NULL,
  notas VARCHAR(255) NULL,
  estado ENUM('pendente','encomendado','descartado') NOT NULL DEFAULT 'pendente',
  criado_por INT NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  tratado_por INT NULL,
  tratado_em DATETIME NULL,
  encomenda_id INT NULL,
  FOREIGN KEY (produto_id) REFERENCES produtos(id),
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL,
  FOREIGN KEY (criado_por) REFERENCES utilizadores(id),
  FOREIGN KEY (encomenda_id) REFERENCES encomendas(id) ON DELETE SET NULL,
  INDEX idx_pc_estado (estado)
) ENGINE=InnoDB;

-- Nota "entregue no armazém" nas encomendas a fornecedor
ALTER TABLE encomendas
  ADD COLUMN IF NOT EXISTS entregue_armazem_em DATETIME NULL,
  ADD COLUMN IF NOT EXISTS entregue_armazem_por INT NULL;
