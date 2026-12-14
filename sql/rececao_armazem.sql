USE stocks;
ALTER TABLE encomendas ADD COLUMN IF NOT EXISTS armazem_entrega_id INT NULL;
ALTER TABLE encomendas ADD FOREIGN KEY IF NOT EXISTS fk_enc_armazem_entrega (armazem_entrega_id) REFERENCES armazens(id) ON DELETE SET NULL;
