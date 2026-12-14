-- Armazém onde cada utilizador trabalha + 6 funcionários de armazém novos (password: teste123)
USE stocks;

ALTER TABLE utilizadores ADD COLUMN IF NOT EXISTS armazem_id INT NULL;
ALTER TABLE utilizadores ADD FOREIGN KEY IF NOT EXISTS fk_util_armazem (armazem_id) REFERENCES armazens(id) ON DELETE SET NULL;

-- quem fez o pedido a fornecedor e de que armazém
ALTER TABLE encomendas ADD COLUMN IF NOT EXISTS armazem_pedido_id INT NULL, ADD COLUMN IF NOT EXISTS pedido_por INT NULL;
ALTER TABLE encomendas ADD FOREIGN KEY IF NOT EXISTS fk_enc_armazem_pedido (armazem_pedido_id) REFERENCES armazens(id) ON DELETE SET NULL;
ALTER TABLE encomendas ADD FOREIGN KEY IF NOT EXISTS fk_enc_pedido_por (pedido_por) REFERENCES utilizadores(id) ON DELETE SET NULL;

-- funcionários novos, repartidos pelos armazéns ativos (1.º no 1.º armazém, 2.º no 2.º, ... e volta ao início)
DROP TEMPORARY TABLE IF EXISTS tmp_arm;
CREATE TEMPORARY TABLE tmp_arm AS SELECT id, ROW_NUMBER() OVER (ORDER BY id) AS rn FROM armazens WHERE ativo = 1;
SET @narm := (SELECT COUNT(*) FROM tmp_arm);

DROP TEMPORARY TABLE IF EXISTS tmp_novos;
CREATE TEMPORARY TABLE tmp_novos (i INT, nome VARCHAR(100), email VARCHAR(120));
INSERT INTO tmp_novos VALUES
 (1,'Rita Moreira','rita.moreira@voltix.pt'),(2,'Diogo Faria','diogo.faria@voltix.pt'),
 (3,'Beatriz Santos','beatriz.santos@voltix.pt'),(4,'Tomás Ribeiro','tomas.ribeiro@voltix.pt'),
 (5,'Inês Carvalho','ines.carvalho@voltix.pt'),(6,'Miguel Antunes','miguel.antunes@voltix.pt');

INSERT IGNORE INTO utilizadores (nome, email, password_hash, perfil, armazem_id)
SELECT n.nome, n.email, '$2y$10$AN/wTbq63NKt16pHEVK97OuxjeImfCnUizaFGAUBU2D4LIxIPdWu.', 'armazem',
       (SELECT a.id FROM tmp_arm a WHERE @narm > 0 AND a.rn = ((n.i - 1) % @narm) + 1)
FROM tmp_novos n;
DROP TEMPORARY TABLE tmp_novos;

-- funcionários de armazém sem armazém (ex.: o Nuno) ficam no 1.º armazém, se ainda não tiverem
UPDATE utilizadores SET armazem_id = (SELECT id FROM tmp_arm WHERE rn = 1)
WHERE perfil = 'armazem' AND armazem_id IS NULL AND @narm > 0;
DROP TEMPORARY TABLE tmp_arm;

SELECT u.nome, u.email, u.perfil, a.nome AS armazem FROM utilizadores u LEFT JOIN armazens a ON a.id = u.armazem_id ORDER BY a.nome, u.nome;
