ALTER TABLE "pages" ADD COLUMN "price" text NOT NULL DEFAULT '';

INSERT INTO "installed_modules" ("name", "type", "dir", "version", "date_add", "description")
SELECT 'Прайс', 'plugin', 'price', '1.0', CAST(strftime('%s','now') AS INTEGER), 'Вывод цен и прайс-таблицы по шорткоду {plugin:price=...}'
WHERE NOT EXISTS (SELECT 1 FROM "installed_modules" WHERE "dir" = 'price' AND "type" = 'plugin');

INSERT INTO "activated_modules" ("name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit")
SELECT 'Прайс', 'plugin', 'price', '0', 20, m.id, 'price', '', '', CAST(strftime('%s','now') AS INTEGER)
FROM "installed_modules" m
WHERE m."dir" = 'price' AND m."type" = 'plugin'
  AND NOT EXISTS (SELECT 1 FROM "activated_modules" a WHERE a."module_dir" = 'price' AND a."type" = 'plugin');
