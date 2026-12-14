
USE stocks;

SET @n := COALESCE((SELECT MAX(CAST(SUBSTRING(referencia, 5) AS UNSIGNED)) FROM produtos
                    WHERE referencia REGEXP '^VTX-[0-9]+$'), 0);
UPDATE produtos
   SET referencia = CONCAT('VTX-', LPAD(@n := @n + 1, 4, '0'))
 WHERE referencia IS NULL OR TRIM(referencia) = ''
 ORDER BY id;

SELECT COUNT(*) AS produtos_sem_referencia FROM produtos WHERE referencia IS NULL OR TRIM(referencia) = '';
SELECT referencia, nome FROM produtos ORDER BY referencia;


