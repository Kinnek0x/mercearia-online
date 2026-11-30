-- Migração v7 — pagamento online (simulado): método e estado do pagamento de cada encomenda
-- (não é preciso correr isto se importar o database.sql novo do zero)
-- As encomendas que já existem ficam como "pagamento na entrega".

USE mercearia_online;

ALTER TABLE orders
    ADD COLUMN payment_method ENUM('entrega','mbway','multibanco','cartao') NULL DEFAULT 'entrega' AFTER total,
    ADD COLUMN payment_status ENUM('na_entrega','pendente','pago','falhado') NOT NULL DEFAULT 'na_entrega' AFTER payment_method,
    ADD COLUMN payment_ref VARCHAR(40) NULL AFTER payment_status,
    ADD COLUMN paid_at DATETIME NULL AFTER payment_ref;
