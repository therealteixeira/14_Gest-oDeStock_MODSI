-- Dados de exemplo: lojas de material elétrico no Porto

USE stocks;

ALTER TABLE produtos ADD COLUMN IF NOT EXISTS fornecedor_id INT NULL AFTER categoria_id;
UPDATE produtos SET fornecedor_id = NULL WHERE fornecedor_id IS NOT NULL AND fornecedor_id NOT IN (SELECT id FROM empresas);
ALTER TABLE produtos ADD FOREIGN KEY IF NOT EXISTS fk_prod_fornecedor (fornecedor_id) REFERENCES empresas(id) ON DELETE SET NULL;

INSERT IGNORE INTO categorias (nome) VALUES ('Motores e bombas'),('Aquecimento'),('Redes e comunicações'),('Domótica e segurança'),('Tubos e calhas'),('Eletrónica');

INSERT INTO empresas (nome,tipo,contacto,email,telefone,morada,codigo_postal,localidade,observacoes)
SELECT 'Tupael - Material Elétrico','fornecedor',NULL,'geral@tupael.com.pt','222008047','Rua Formosa, 138','4000-246','Porto','Fundada em 1948. Material elétrico, resistências, bombas e motores. Telemóvel 917639587. Horário: seg-sex 9h-12h30 e 14h-19h, sáb 9h-12h30.' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM empresas WHERE nome = 'Tupael - Material Elétrico');

INSERT INTO empresas (nome,tipo,contacto,email,telefone,morada,codigo_postal,localidade,observacoes)
SELECT 'Casa das Lâmpadas','fornecedor',NULL,'marketing@casadaslampadas.com','226098932','Avenida da Boavista, 84','4050-112','Porto','Material elétrico e iluminação (LED, cabos, proteção, domótica, redes). Site: https://www.casadaslampadas.com' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM empresas WHERE nome = 'Casa das Lâmpadas');

INSERT INTO empresas (nome,tipo,contacto,email,telefone,morada,codigo_postal,localidade,observacoes)
SELECT 'OLC - Material Eléctrico, Unipessoal, Lda','fornecedor',NULL,NULL,NULL,'Travessa das Almas, 78','4000-068','Porto','Retalho de material elétrico e iluminação. Telefone e NIF por confirmar.' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM empresas WHERE nome = 'OLC - Material Eléctrico, Unipessoal, Lda');

INSERT INTO empresas (nome,tipo,contacto,email,telefone,morada,codigo_postal,localidade,observacoes)
SELECT 'Portomepor - Comércio de Material Eléctrico, Lda','fornecedor',NULL,NULL,'223710244','Praceta Alferes Pereira, 118 - T - B','4400-009','Vila Nova de Gaia','Comércio de material elétrico (sede em Gaia, junto ao Porto).' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM empresas WHERE nome = 'Portomepor - Comércio de Material Eléctrico, Lda');

INSERT INTO empresas (nome,tipo,contacto,email,telefone,morada,codigo_postal,localidade,observacoes)
SELECT 'Loja Aquário','fornecedor',NULL,NULL,NULL,'Rua da Alegria, 94',NULL,'Porto','Eletrónica, material elétrico e iluminação. Segunda loja: Rua Dr. Júlio de Matos, 65. Contactos por confirmar.' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM empresas WHERE nome = 'Loja Aquário');

INSERT IGNORE INTO produtos (referencia,nome,descricao,categoria_id,fornecedor_id,preco_unit,stock_atual,stock_minimo) VALUES
 ('TUP-001','Resistência de imersão 2000W','Para aquecimento de água',(SELECT id FROM categorias WHERE nome='Aquecimento'),(SELECT id FROM empresas WHERE nome='Tupael - Material Elétrico' LIMIT 1),12.90,18,6),
 ('TUP-002','Resistência para forno elétrico 2200W','Substituição, 230V',(SELECT id FROM categorias WHERE nome='Aquecimento'),(SELECT id FROM empresas WHERE nome='Tupael - Material Elétrico' LIMIT 1),16.50,10,4),
 ('TUP-003','Bomba de água submersível 400W','Drenagem de águas limpas',(SELECT id FROM categorias WHERE nome='Motores e bombas'),(SELECT id FROM empresas WHERE nome='Tupael - Material Elétrico' LIMIT 1),49.90,6,3),
 ('TUP-004','Motor elétrico monofásico 0,75kW','1400 rpm, 230V',(SELECT id FROM categorias WHERE nome='Motores e bombas'),(SELECT id FROM empresas WHERE nome='Tupael - Material Elétrico' LIMIT 1),119.00,4,2),
 ('TUP-005','Termoventilador 2000W','Aquecedor portátil com termóstato',(SELECT id FROM categorias WHERE nome='Aquecimento'),(SELECT id FROM empresas WHERE nome='Tupael - Material Elétrico' LIMIT 1),24.90,9,4),
 ('TUP-006','Ficha elétrica com terra 16A','Ficha Schuko, 230V',(SELECT id FROM categorias WHERE nome='Tomadas e interruptores'),(SELECT id FROM empresas WHERE nome='Tupael - Material Elétrico' LIMIT 1),1.95,80,30),
 ('CDL-001','Lâmpada LED GU10 5W','Luz quente 3000K',(SELECT id FROM categorias WHERE nome='Iluminação'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),2.49,150,50),
 ('CDL-002','Fita LED 12V 5m','Branco quente, 4,8W/m',(SELECT id FROM categorias WHERE nome='Iluminação'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),14.90,30,10),
 ('CDL-003','Painel LED 60x60 40W','Encastrar, 4000K',(SELECT id FROM categorias WHERE nome='Iluminação'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),29.90,20,8),
 ('CDL-004','Cabo H07V-K 1,5mm² (rolo 100m)','Cabo unifilar flexível',(SELECT id FROM categorias WHERE nome='Cabos e fios'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),42.50,14,6),
 ('CDL-005','Disjuntor diferencial 40A 30mA','2P, tipo AC',(SELECT id FROM categorias WHERE nome='Quadros e proteções'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),38.90,7,5),
 ('CDL-006','Descarregador de sobretensões tipo 2','1P+N',(SELECT id FROM categorias WHERE nome='Quadros e proteções'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),59.00,4,3),
 ('CDL-007','Detetor de movimento 180º','Exterior, alcance 12m',(SELECT id FROM categorias WHERE nome='Domótica e segurança'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),17.90,12,5),
 ('CDL-008','Cabo de rede Cat6 UTP (caixa 305m)','Redes estruturadas',(SELECT id FROM categorias WHERE nome='Redes e comunicações'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),119.00,3,2),
 ('CDL-009','Tubo VD 20mm (varão 3m)','Tubagem de instalação',(SELECT id FROM categorias WHERE nome='Tubos e calhas'),(SELECT id FROM empresas WHERE nome='Casa das Lâmpadas' LIMIT 1),0.85,200,80),
 ('OLC-001','Candeeiro de teto LED 24W','Plafon redondo 40cm',(SELECT id FROM categorias WHERE nome='Iluminação'),(SELECT id FROM empresas WHERE nome='OLC - Material Eléctrico, Unipessoal, Lda' LIMIT 1),21.90,12,5),
 ('OLC-002','Interruptor simples de embutir','Branco',(SELECT id FROM categorias WHERE nome='Tomadas e interruptores'),(SELECT id FROM empresas WHERE nome='OLC - Material Eléctrico, Unipessoal, Lda' LIMIT 1),2.10,70,30),
 ('OLC-003','Casquilho E27 de porcelana','Suporte para lâmpada',(SELECT id FROM categorias WHERE nome='Iluminação'),(SELECT id FROM empresas WHERE nome='OLC - Material Eléctrico, Unipessoal, Lda' LIMIT 1),1.35,60,20),
 ('OLC-004','Fita isoladora PVC','19mm x 20m',(SELECT id FROM categorias WHERE nome='Ferramentas'),(SELECT id FROM empresas WHERE nome='OLC - Material Eléctrico, Unipessoal, Lda' LIMIT 1),0.90,100,40),
 ('OLC-005','Extensão elétrica 5 tomadas 3m','Com interruptor',(SELECT id FROM categorias WHERE nome='Tomadas e interruptores'),(SELECT id FROM empresas WHERE nome='OLC - Material Eléctrico, Unipessoal, Lda' LIMIT 1),11.50,25,10),
 ('PMP-001','Cabo H07V-K 6mm² (rolo 100m)','Condutor flexível',(SELECT id FROM categorias WHERE nome='Cabos e fios'),(SELECT id FROM empresas WHERE nome='Portomepor - Comércio de Material Eléctrico, Lda' LIMIT 1),158.00,5,3),
 ('PMP-002','Quadro elétrico de embutir 12 módulos','Porta opaca',(SELECT id FROM categorias WHERE nome='Quadros e proteções'),(SELECT id FROM empresas WHERE nome='Portomepor - Comércio de Material Eléctrico, Lda' LIMIT 1),18.90,10,4),
 ('PMP-003','Disjuntor 25A 1P+N curva C','4,5kA',(SELECT id FROM categorias WHERE nome='Quadros e proteções'),(SELECT id FROM empresas WHERE nome='Portomepor - Comércio de Material Eléctrico, Lda' LIMIT 1),9.60,30,15),
 ('PMP-004','Calha técnica 40x16mm (2m)','PVC branca',(SELECT id FROM categorias WHERE nome='Tubos e calhas'),(SELECT id FROM empresas WHERE nome='Portomepor - Comércio de Material Eléctrico, Lda' LIMIT 1),3.20,80,30),
 ('PMP-005','Contactor modular 25A','2NA, bobina 230V',(SELECT id FROM categorias WHERE nome='Quadros e proteções'),(SELECT id FROM empresas WHERE nome='Portomepor - Comércio de Material Eléctrico, Lda' LIMIT 1),21.00,8,4),
 ('AQU-001','Fonte de alimentação 12V 2A','Para fita LED',(SELECT id FROM categorias WHERE nome='Eletrónica'),(SELECT id FROM empresas WHERE nome='Loja Aquário' LIMIT 1),8.90,20,8),
 ('AQU-002','Multímetro digital','Tensão, corrente e resistência',(SELECT id FROM categorias WHERE nome='Ferramentas'),(SELECT id FROM empresas WHERE nome='Loja Aquário' LIMIT 1),17.90,8,4),
 ('AQU-003','Ferro de soldar 40W','Ponta cerâmica',(SELECT id FROM categorias WHERE nome='Ferramentas'),(SELECT id FROM empresas WHERE nome='Loja Aquário' LIMIT 1),12.50,10,4),
 ('AQU-004','Estanho para soldar 100g','60/40 com resina',(SELECT id FROM categorias WHERE nome='Eletrónica'),(SELECT id FROM empresas WHERE nome='Loja Aquário' LIMIT 1),7.50,15,5),
 ('AQU-005','Pack de LEDs 5mm (100 un.)','Cores sortidas',(SELECT id FROM categorias WHERE nome='Eletrónica'),(SELECT id FROM empresas WHERE nome='Loja Aquário' LIMIT 1),4.90,25,10);

-- Entradas iniciais (uma por produto novo), no Armazém Principal, com o fornecedor associado

INSERT INTO movimentos (produto_id, utilizador_id, armazem_id, zona_id, empresa_id, tipo, quantidade, observacoes)
SELECT p.id, (SELECT id FROM utilizadores WHERE perfil = 'admin' ORDER BY id LIMIT 1), arm.id, z.id, p.fornecedor_id,
       'entrada', p.stock_atual, 'Stock inicial (dados de exemplo)'
FROM produtos p
LEFT JOIN categorias c ON c.id = p.categoria_id
LEFT JOIN armazens arm ON arm.nome = 'Armazém Principal'
LEFT JOIN zonas z ON z.armazem_id = arm.id AND z.nome = CASE c.nome
     WHEN 'Cabos e fios' THEN 'A1' WHEN 'Iluminação' THEN 'A2' WHEN 'Quadros e proteções' THEN 'B1' ELSE 'B2' END
WHERE p.fornecedor_id IS NOT NULL AND p.stock_atual > 0
  AND NOT EXISTS (SELECT 1 FROM movimentos m WHERE m.produto_id = p.id);
