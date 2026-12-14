USE stocks;

SET @aid := COALESCE((SELECT id FROM armazens WHERE nome = 'Armazém Principal' AND ativo = 1 LIMIT 1),
                     (SELECT id FROM armazens WHERE ativo = 1 ORDER BY id LIMIT 1));
SET @zid := (SELECT id FROM zonas WHERE armazem_id = @aid AND ativo = 1 ORDER BY id LIMIT 1);

DROP TEMPORARY TABLE IF EXISTS tmp_falta;
CREATE TEMPORARY TABLE tmp_falta AS
  SELECT p.id AS produto_id, p.stock_atual - COALESCE(s.total, 0) AS falta
  FROM produtos p
  LEFT JOIN (SELECT produto_id, SUM(quantidade) AS total FROM stock_local GROUP BY produto_id) s ON s.produto_id = p.id
  WHERE p.stock_atual - COALESCE(s.total, 0) > 0;

INSERT INTO stock_local (produto_id, zona_id, armazem_id, quantidade)
SELECT produto_id, @zid, @aid, falta FROM tmp_falta WHERE @zid IS NOT NULL
ON DUPLICATE KEY UPDATE quantidade = stock_local.quantidade + VALUES(quantidade);
DROP TEMPORARY TABLE tmp_falta;

-- Verificação: produtos cujo stock total não bate com a soma das zonas (deve ficar vazio)
SELECT p.referencia, p.nome, p.stock_atual, COALESCE(SUM(s.quantidade), 0) AS soma_zonas
FROM produtos p LEFT JOIN stock_local s ON s.produto_id = p.id
GROUP BY p.id HAVING p.stock_atual <> COALESCE(SUM(s.quantidade), 0);
