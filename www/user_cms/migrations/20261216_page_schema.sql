CREATE TABLE IF NOT EXISTS "page_schema" (
  "main_id" integer NOT NULL PRIMARY KEY,
  "schema_type" text NOT NULL DEFAULT '',
  "data" text NOT NULL DEFAULT '{}',
  "updated_at" integer NOT NULL DEFAULT 0
);
