-- Idempotentny schemat tabeli powiadomień (PostgreSQL) — BEZ DROP.
-- Użyj tego pliku na środowiskach, gdzie nie wolno kasować istniejących danych.
-- Pełny reset bazy (usuwa tabelę i sekwencję) pozostaje w lms-tauron-notify-sms.sql.

CREATE SEQUENCE IF NOT EXISTS alfa_plugin_tauron_id_seq
    INCREMENT 1 MINVALUE 1 MAXVALUE 2147483647 CACHE 1;

CREATE TABLE IF NOT EXISTS "public"."alfa_plugin_tauron" (
    "id" integer DEFAULT nextval('alfa_plugin_tauron_id_seq') NOT NULL,
    "start_date" TIMESTAMP,
    "end_date" TIMESTAMP,
    "message" TEXT,
    "sms_notify" boolean DEFAULT false,
    "outageid" UUID,
    CONSTRAINT "alfa_plugin_tauron_pkey" PRIMARY KEY ("id"),
    CONSTRAINT "alfa_plugin_tauron_outageid_key" UNIQUE ("outageid")
) WITH (oids = false);
