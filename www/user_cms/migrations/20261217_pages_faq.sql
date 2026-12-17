ALTER TABLE "pages" ADD COLUMN "faq" text NOT NULL DEFAULT '[]';

INSERT INTO "installed_modules" ("name", "type", "dir", "version", "date_add", "description")
SELECT 'FAQ', 'plugin', 'faq', '1.0', CAST(strftime('%s','now') AS INTEGER), 'Вывод вопросов и ответов по шорткоду {plugin:faq=...}'
WHERE NOT EXISTS (SELECT 1 FROM "installed_modules" WHERE "dir" = 'faq' AND "type" = 'plugin');

INSERT INTO "activated_modules" ("name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit")
SELECT 'FAQ', 'plugin', 'faq', '0', 21, m.id, 'faq', '', '', CAST(strftime('%s','now') AS INTEGER)
FROM "installed_modules" m
WHERE m."dir" = 'faq' AND m."type" = 'plugin'
  AND NOT EXISTS (SELECT 1 FROM "activated_modules" a WHERE a."module_dir" = 'faq' AND a."type" = 'plugin');
