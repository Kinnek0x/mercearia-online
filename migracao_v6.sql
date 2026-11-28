-- Migração v6 — idioma do cliente em cada encomenda (para os emails em PT ou EN)
-- (não é preciso correr isto se importar o database.sql novo do zero)

USE mercearia_online;

ALTER TABLE orders ADD COLUMN lang CHAR(2) NOT NULL DEFAULT 'pt' AFTER notes;
