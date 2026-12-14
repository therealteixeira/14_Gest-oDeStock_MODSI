USE stocks;

ALTER TABLE armazens ADD COLUMN IF NOT EXISTS telefone VARCHAR(30) NULL;

INSERT INTO armazens (nome, morada, telefone)
SELECT 'Escritório Principal', 'Rua Dr. António Bernardino de Almeida, 431, 4249-015 Porto', '+351 228 340 500' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM armazens WHERE nome = 'Escritório Principal');

INSERT IGNORE INTO zonas (armazem_id, nome, descricao)
SELECT id, 'Escritório', 'Escritório principal' FROM armazens WHERE nome = 'Escritório Principal';

SELECT a.nome, a.morada, a.telefone, z.nome AS zona FROM armazens a LEFT JOIN zonas z ON z.armazem_id = a.id WHERE a.nome = 'Escritório Principal';
