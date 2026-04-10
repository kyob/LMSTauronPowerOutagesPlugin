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

