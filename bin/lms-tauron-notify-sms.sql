-- =============================================================================
-- UWAGA: TEN SKRYPT JEST DESTRUKCYJNY
-- Wykonuje DROP TABLE / DROP SEQUENCE — usuwa WSZYSTKIE dane w alfa_plugin_tauron.
-- Używaj wyłącznie przy pierwszej instalacji na pustej bazie, w dev/resetcie,
-- albo gdy świadomie akceptujesz utratę danych.
-- Na produkcji z istniejącymi danymi użyj zamiast tego: schema-alfa_plugin_tauron.sql
-- (idempotentny, bez DROP) oraz ewentualnie lms-tauron-notify-telegram.sql (ALTER).
-- =============================================================================

DROP TABLE IF EXISTS "alfa_plugin_tauron";
DROP SEQUENCE IF EXISTS alfa_plugin_tauron_id_seq;
CREATE SEQUENCE alfa_plugin_tauron_id_seq INCREMENT 1 MINVALUE 1 MAXVALUE 2147483647 CACHE 1;

CREATE TABLE "public"."alfa_plugin_tauron" (
    "id" integer DEFAULT nextval('alfa_plugin_tauron_id_seq') NOT NULL,
    "start_date" TIMESTAMP,
    "end_date" TIMESTAMP,
    "message" TEXT,
    "sms_notify" boolean DEFAULT false,
    "outageid" UUID UNIQUE,
    CONSTRAINT "alfa_plugin_tauron_hash" UNIQUE ("outageid"),
    CONSTRAINT "alfa_plugin_tauron_pkey" PRIMARY KEY ("id")
) WITH (oids = false);

