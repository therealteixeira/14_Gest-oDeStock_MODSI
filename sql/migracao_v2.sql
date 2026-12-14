USE stocks;

-- ---------- Produtos ----------
ALTER TABLE produtos
  ADD COLUMN IF NOT EXISTS fornecedor_id INT NULL,
  ADD COLUMN IF NOT EXISTS preco_compra DECIMAL(10,2) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS codigo_barras VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS imagem VARCHAR(120) NULL,
  ADD COLUMN IF NOT EXISTS ficha_tecnica VARCHAR(120) NULL;
CREATE UNIQUE INDEX IF NOT EXISTS uq_produtos_codigo_barras ON produtos (codigo_barras);
UPDATE produtos SET fornecedor_id = NULL WHERE fornecedor_id IS NOT NULL AND fornecedor_id NOT IN (SELECT id FROM empresas);
ALTER TABLE produtos ADD FOREIGN KEY IF NOT EXISTS fk_prod_fornecedor (fornecedor_id) REFERENCES empresas(id) ON DELETE SET NULL;
-- Preço de compra de exemplo (70% do preço de venda) para produtos ainda sem preço de compra
UPDATE produtos SET preco_compra = ROUND(preco_unit * 0.70, 2) WHERE preco_compra = 0;

-- ---------- Movimentos ----------
ALTER TABLE movimentos
  ADD COLUMN IF NOT EXISTS armazem_id INT NULL,
  ADD COLUMN IF NOT EXISTS zona_id INT NULL,
  ADD COLUMN IF NOT EXISTS empresa_id INT NULL,
  ADD COLUMN IF NOT EXISTS armazem_destino_id INT NULL,
  ADD COLUMN IF NOT EXISTS zona_destino_id INT NULL,
  ADD COLUMN IF NOT EXISTS motivo VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS encomenda_id INT NULL;
ALTER TABLE movimentos MODIFY COLUMN tipo ENUM('entrada','saida','transferencia','ajuste') NOT NULL;

-- ---------- Stock por armazém e zona ----------
CREATE TABLE IF NOT EXISTS stock_local (
  produto_id INT NOT NULL,
  zona_id INT NOT NULL,
  armazem_id INT NOT NULL,
  quantidade INT NOT NULL DEFAULT 0,
  PRIMARY KEY (produto_id, zona_id),
  FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE,
  FOREIGN KEY (zona_id) REFERENCES zonas(id) ON DELETE CASCADE,
  FOREIGN KEY (armazem_id) REFERENCES armazens(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Reconstrói o stock por zona a partir dos movimentos já registados
INSERT IGNORE INTO stock_local (produto_id, zona_id, armazem_id, quantidade)
SELECT m.produto_id, m.zona_id, m.armazem_id,
       SUM(CASE WHEN m.tipo = 'entrada' THEN m.quantidade ELSE -m.quantidade END)
FROM movimentos m
WHERE m.zona_id IS NOT NULL AND m.armazem_id IS NOT NULL AND m.tipo IN ('entrada','saida')
GROUP BY m.produto_id, m.zona_id, m.armazem_id
HAVING SUM(CASE WHEN m.tipo = 'entrada' THEN m.quantidade ELSE -m.quantidade END) > 0;

-- O que não tem localização conhecida vai para a primeira zona ativa do primeiro armazém
SET @zid := (SELECT z.id FROM zonas z JOIN armazens a ON a.id = z.armazem_id
             WHERE z.ativo = 1 AND a.ativo = 1 ORDER BY a.id, z.id LIMIT 1);
SET @aid := (SELECT armazem_id FROM zonas WHERE id = @zid);
INSERT INTO stock_local (produto_id, zona_id, armazem_id, quantidade)
SELECT p.id, @zid, @aid,
       p.stock_atual - COALESCE((SELECT SUM(s.quantidade) FROM stock_local s WHERE s.produto_id = p.id), 0)
FROM produtos p
WHERE @zid IS NOT NULL
  AND p.stock_atual - COALESCE((SELECT SUM(s.quantidade) FROM stock_local s WHERE s.produto_id = p.id), 0) > 0
ON DUPLICATE KEY UPDATE quantidade = stock_local.quantidade + VALUES(quantidade);

-- ---------- Auditoria ----------
CREATE TABLE IF NOT EXISTS auditoria (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  utilizador_id INT NULL,
  utilizador_nome VARCHAR(100) NULL,
  acao VARCHAR(40) NOT NULL,
  entidade VARCHAR(40) NOT NULL,
  entidade_id INT NULL,
  detalhes VARCHAR(255) NULL,
  ip VARCHAR(45) NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_aud_data (criado_em),
  INDEX idx_aud_entidade (entidade)
) ENGINE=InnoDB;

-- ---------- Encomendas a fornecedores ----------
CREATE TABLE IF NOT EXISTS encomendas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  empresa_id INT NOT NULL,
  estado ENUM('rascunho','enviada','recebida','cancelada') NOT NULL DEFAULT 'rascunho',
  notas VARCHAR(255) NULL,
  criado_por INT NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  enviada_em DATETIME NULL,
  recebida_em DATETIME NULL,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id),
  FOREIGN KEY (criado_por) REFERENCES utilizadores(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS encomenda_linhas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  encomenda_id INT NOT NULL,
  produto_id INT NOT NULL,
  quantidade INT NOT NULL,
  preco_compra DECIMAL(10,2) NOT NULL DEFAULT 0,
  quantidade_recebida INT NULL,
  FOREIGN KEY (encomenda_id) REFERENCES encomendas(id) ON DELETE CASCADE,
  FOREIGN KEY (produto_id) REFERENCES produtos(id)
) ENGINE=InnoDB;

ALTER TABLE movimentos
  ADD FOREIGN KEY IF NOT EXISTS fk_mov_encomenda (encomenda_id) REFERENCES encomendas(id) ON DELETE SET NULL,
  ADD FOREIGN KEY IF NOT EXISTS fk_mov_armazem_dest (armazem_destino_id) REFERENCES armazens(id) ON DELETE SET NULL,
  ADD FOREIGN KEY IF NOT EXISTS fk_mov_zona_dest (zona_destino_id) REFERENCES zonas(id) ON DELETE SET NULL;

-- ---------- Recuperação de password ----------
CREATE TABLE IF NOT EXISTS reset_passwords (
  id INT AUTO_INCREMENT PRIMARY KEY,
  utilizador_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira_em DATETIME NOT NULL,
  usado TINYINT(1) NOT NULL DEFAULT 0,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_reset_token (token_hash),
  FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Avisos de stock baixo ----------
CREATE TABLE IF NOT EXISTS avisos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  produto_id INT NOT NULL,
  mensagem VARCHAR(255) NOT NULL,
  email_enviado TINYINT(1) NOT NULL DEFAULT 0,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (produto_id) REFERENCES produtos(id) ON DELETE CASCADE
) ENGINE=InnoDB;
