CREATE DATABASE IF NOT EXISTS stocks CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stocks;

CREATE TABLE IF NOT EXISTS utilizadores (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(100) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  perfil ENUM('armazem','gestor','admin') NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categorias (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS produtos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  referencia VARCHAR(40) NOT NULL UNIQUE,
  nome VARCHAR(120) NOT NULL,
  descricao VARCHAR(255) NULL,
  categoria_id INT NULL,
  preco_unit DECIMAL(10,2) NOT NULL DEFAULT 0,
  stock_atual INT NOT NULL DEFAULT 0,
  stock_minimo INT NOT NULL DEFAULT 0,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE SET NULL
) ENGINE=InnoDB;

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

CREATE TABLE IF NOT EXISTS movimentos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  produto_id INT NOT NULL,
  utilizador_id INT NOT NULL,
  armazem_id INT NULL,
  zona_id INT NULL,
  empresa_id INT NULL,
  tipo ENUM('entrada','saida') NOT NULL,
  quantidade INT NOT NULL,
  observacoes VARCHAR(255) NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (produto_id) REFERENCES produtos(id),
  FOREIGN KEY (utilizador_id) REFERENCES utilizadores(id),
  FOREIGN KEY (armazem_id) REFERENCES armazens(id) ON DELETE SET NULL,
  FOREIGN KEY (zona_id) REFERENCES zonas(id) ON DELETE SET NULL,
  FOREIGN KEY (empresa_id) REFERENCES empresas(id) ON DELETE SET NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO categorias (nome) VALUES
 ('Cabos e fios'),('Iluminação'),('Quadros e proteções'),('Tomadas e interruptores'),('Ferramentas');

INSERT IGNORE INTO produtos (referencia,nome,descricao,categoria_id,preco_unit,stock_atual,stock_minimo) VALUES
 ('CAB-001','Cabo H07V-K 2,5mm² (rolo 100m)','Cabo unifilar flexível',(SELECT id FROM categorias WHERE nome='Cabos e fios'),64.90,25,10),
 ('ILU-010','Lâmpada LED E27 10W','Luz quente 2700K',(SELECT id FROM categorias WHERE nome='Iluminação'),3.49,120,40),
 ('QUA-020','Disjuntor 16A 1P+N','Curva C, 4,5kA',(SELECT id FROM categorias WHERE nome='Quadros e proteções'),8.90,8,15),
 ('TOM-030','Tomada Schuko embutir','Branca, 16A',(SELECT id FROM categorias WHERE nome='Tomadas e interruptores'),2.75,60,25),
 ('FER-040','Alicate de corte diagonal','Isolado 1000V',(SELECT id FROM categorias WHERE nome='Ferramentas'),14.50,5,5);

-- Dados de exemplo
INSERT IGNORE INTO armazens (nome, morada) VALUES ('Armazém Principal', 'Zona Industrial, Porto');
INSERT IGNORE INTO zonas (armazem_id, nome, descricao)
  SELECT a.id, z.nome, z.descricao FROM armazens a
  JOIN (SELECT 'A1' AS nome, 'Cabos e fios' AS descricao UNION ALL SELECT 'A2','Iluminação'
        UNION ALL SELECT 'B1','Quadros e proteções' UNION ALL SELECT 'B2','Tomadas e ferramentas') z
  WHERE a.nome = 'Armazém Principal';
-- (sem empresas de exemplo inventadas: ver sql/dados_pais.sql e sql/dados_lojas_porto.sql)
