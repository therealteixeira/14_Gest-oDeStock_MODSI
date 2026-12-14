-- Página Contactos: telefone por colaborador + chat interno
USE stocks;

ALTER TABLE utilizadores ADD COLUMN IF NOT EXISTS telefone VARCHAR(30) NULL;

CREATE TABLE IF NOT EXISTS mensagens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  de_id INT NOT NULL,
  para_id INT NULL,                 -- NULL = canal Geral (todos)
  texto VARCHAR(1000) NOT NULL,
  lida TINYINT(1) NOT NULL DEFAULT 0,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (de_id) REFERENCES utilizadores(id) ON DELETE CASCADE,
  FOREIGN KEY (para_id) REFERENCES utilizadores(id) ON DELETE CASCADE,
  INDEX idx_msg_par (de_id, para_id, id),
  INDEX idx_msg_para (para_id, lida)
) ENGINE=InnoDB;

-- ---------- Telefones por localização do armazém + extensão por colaborador ----------
-- O número fixo é do armazém (todos os que lá trabalham partilham-no); cada pessoa tem a sua extensão.
ALTER TABLE utilizadores ADD COLUMN IF NOT EXISTS extensao VARCHAR(8) NULL;
ALTER TABLE armazens ADD COLUMN IF NOT EXISTS telefone VARCHAR(30) NULL;

-- Indicativo pela localização (pelo nome do armazém): 21 Lisboa, 22 Porto, 239 Coimbra, 253 Braga, 289 Faro, 291 Funchal, 296 Ponta Delgada
-- Números gerados ao acaso, só para demonstração (9 dígitos, formato +351 2XX XXX XXX).
DROP TEMPORARY TABLE IF EXISTS tmp_fixo;
CREATE TEMPORARY TABLE tmp_fixo AS
  SELECT id, CONCAT(ind, LPAD(FLOOR(RAND() * POW(10, 9 - CHAR_LENGTH(ind))), 9 - CHAR_LENGTH(ind), '0')) AS n
  FROM (SELECT id, CASE
          WHEN nome LIKE '%Lisboa%' THEN '21'
          WHEN nome LIKE '%Coimbra%' THEN '239'
          WHEN nome LIKE '%Braga%' THEN '253'
          WHEN nome LIKE '%Faro%' OR nome LIKE '%Algarve%' THEN '289'
          WHEN nome LIKE '%Funchal%' OR nome LIKE '%Madeira%' THEN '291'
          WHEN nome LIKE '%Ponta Delgada%' OR nome LIKE '%Açores%' THEN '296'
          ELSE '22' END AS ind
        FROM armazens WHERE telefone IS NULL OR telefone = '') x;
UPDATE armazens a JOIN tmp_fixo t ON t.id = a.id
   SET a.telefone = CONCAT('+351 ', SUBSTRING(t.n, 1, 3), ' ', SUBSTRING(t.n, 4, 3), ' ', SUBSTRING(t.n, 7, 3));
DROP TEMPORARY TABLE tmp_fixo;

-- todos os fixos com indicativo do país (+351), no mesmo formato
UPDATE armazens SET telefone = CONCAT('+351 ', TRIM(telefone)) WHERE telefone REGEXP '^[0-9]';

-- Extensões: 101, 102… por armazém; quem não tem armazém (gestão/admin, no escritório) 201, 202…
DROP TEMPORARY TABLE IF EXISTS tmp_ext;
CREATE TEMPORARY TABLE tmp_ext AS
  SELECT id, COALESCE(armazem_id, 0) AS arm,
         ROW_NUMBER() OVER (PARTITION BY COALESCE(armazem_id, 0) ORDER BY id) AS rn
  FROM utilizadores WHERE ativo = 1;
UPDATE utilizadores u JOIN tmp_ext x ON x.id = u.id
   SET u.extensao = (CASE WHEN x.arm = 0 THEN 200 ELSE 100 END) + x.rn
 WHERE u.extensao IS NULL OR u.extensao = '';
DROP TEMPORARY TABLE tmp_ext;

SELECT u.nome, u.perfil, a.nome AS armazem, a.telefone AS fixo, u.extensao FROM utilizadores u LEFT JOIN armazens a ON a.id = u.armazem_id ORDER BY a.nome, u.extensao;
