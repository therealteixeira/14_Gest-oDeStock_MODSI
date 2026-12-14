USE stocks;
ALTER TABLE encomendas ADD COLUMN IF NOT EXISTS data_entrega DATE NULL;
ALTER TABLE encomendas_clientes ADD COLUMN IF NOT EXISTS data_entrega DATE NULL;
