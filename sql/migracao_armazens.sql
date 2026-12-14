USE stocks;

CREATE TABLE IF NOT EXISTS armazens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL UNIQUE,
  morada VARCHAR(200) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS zonas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  armazem_id INT NOT NULL,
  nome VARCHAR(80) NOT NULL,
  descricao VARCHAR(200) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_zona (armazem_id, nome),
  FOREIGN KEY (armazem_id) REFERENCES armazens(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS empresas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  nif VARCHAR(20) NULL UNIQUE,
  tipo ENUM('fornecedor','cliente','ambos') NOT NULL DEFAULT 'fornecedor',
  contacto VARCHAR(100) NULL,
  email VARCHAR(120) NULL,
  telefone VARCHAR(30) NULL,
  morada VARCHAR(200) NULL,
  codigo_postal VARCHAR(12) NULL,
  localidade VARCHAR(80) NULL,
  observacoes VARCHAR(255) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

ALTER TABLE movimentos
  ADD COLUMN IF NOT EXISTS armazem_id INT NULL AFTER utilizador_id,
  ADD COLUMN IF NOT EXISTS zona_id INT NULL AFTER armazem_id,
  ADD COLUMN IF NOT EXISTS empresa_id INT NULL AFTER zona_id;

-- Limpa referências inválidas antes de criar as ligações (evita o erro 1452)
UPDATE movimentos SET armazem_id = NULL WHERE armazem_id IS NOT NULL AND armazem_id NOT IN (SELECT id FROM armazens);
UPDATE movimentos SET zona_id    = NULL WHERE zona_id    IS NOT NULL AND zona_id    NOT IN (SELECT id FROM zonas);
UPDATE movimentos SET empresa_id = NULL WHERE empresa_id IS NOT NULL AND empresa_id NOT IN (SELECT id FROM empresas);

ALTER TABLE movimentos
  ADD FOREIGN KEY IF NOT EXISTS fk_mov_armazem (armazem_id) REFERENCES armazens(id) ON DELETE SET NULL,
  ADD FOREIGN KEY IF NOT EXISTS fk_mov_zona (zona_id) REFERENCES zonas(id)    ON DELETE SET NULL,
  ADD FOREIGN KEY IF NOT EXISTS fk_mov_empresa (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL;

-- Dados de exemplo
INSERT IGNORE INTO armazens (nome, morada) VALUES ('Armazém Principal', 'Zona Industrial, Porto');
INSERT IGNORE INTO zonas (armazem_id, nome, descricao)
  SELECT a.id, z.nome, z.descricao FROM armazens a
  JOIN (SELECT 'A1' AS nome, 'Cabos e fios' AS descricao UNION ALL SELECT 'A2','Iluminação'
        UNION ALL SELECT 'B1','Quadros e proteções' UNION ALL SELECT 'B2','Tomadas e ferramentas') z
  WHERE a.nome = 'Armazém Principal';

