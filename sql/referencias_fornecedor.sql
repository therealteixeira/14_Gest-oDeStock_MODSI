USE stocks;

UPDATE produtos SET referencia = CONCAT('TMP-', id);

DROP TEMPORARY TABLE IF EXISTS tmp_ref;
CREATE TEMPORARY TABLE tmp_ref AS
  SELECT x.id, x.pre, ROW_NUMBER() OVER (PARTITION BY x.pre ORDER BY x.id) AS n
  FROM (SELECT p.id, COALESCE(NULLIF(UPPER(LEFT(REGEXP_REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(SUBSTRING_INDEX(TRIM(REPLACE(f.nome,'-',' ')),' ',1)),'á','a'),'à','a'),'â','a'),'ã','a'),'é','e'),'ê','e'),'í','i'),'ó','o'),'ô','o'),'õ','o'),'ú','u'),'ç','c'),'[^a-z0-9]',''),3)),''),'GEN') AS pre
        FROM produtos p LEFT JOIN empresas f ON f.id = p.fornecedor_id) x;

UPDATE produtos p JOIN tmp_ref r ON r.id = p.id
   SET p.referencia = CONCAT(r.pre, '-', LPAD(r.n, 3, '0'));
DROP TEMPORARY TABLE tmp_ref;

SELECT referencia, nome FROM produtos ORDER BY referencia;
