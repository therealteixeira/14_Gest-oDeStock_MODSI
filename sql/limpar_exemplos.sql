
USE stocks;


DROP TEMPORARY TABLE IF EXISTS tmp_fake;
CREATE TEMPORARY TABLE tmp_fake AS
  SELECT id FROM empresas
  WHERE nome IN ('Eletro Fornecimentos, Lda','Instalações Costa & Filhos') OR nome LIKE '%(exemplo)%';


DELETE FROM empresas WHERE id IN (SELECT id FROM tmp_fake)
  AND id NOT IN (SELECT empresa_id FROM encomendas)
  AND id NOT IN (SELECT empresa_id FROM encomendas_clientes);


UPDATE empresas SET ativo = 0 WHERE id IN (SELECT id FROM tmp_fake);
DROP TEMPORARY TABLE tmp_fake;


UPDATE empresas SET observacoes = REPLACE(observacoes, ' Cliente de exemplo; morada, NIF e contactos por confirmar.', ' Morada, NIF e contactos por confirmar.')
  WHERE observacoes LIKE '%Cliente de exemplo%';

SELECT id, nome, tipo, localidade, ativo FROM empresas ORDER BY tipo, nome;
