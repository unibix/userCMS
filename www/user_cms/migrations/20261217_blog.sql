CREATE TABLE IF NOT EXISTS "blog_authors" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "slug" text NOT NULL UNIQUE,
  "name" text NOT NULL,
  "position" text NOT NULL DEFAULT '',
  "bio" text NOT NULL DEFAULT '',
  "photo" text NOT NULL DEFAULT '',
  "same_as" text NOT NULL DEFAULT '[]',
  "meta_title" text NOT NULL DEFAULT '',
  "meta_description" text NOT NULL DEFAULT '',
  "created_at" integer NOT NULL DEFAULT 0,
  "updated_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "blog_categories" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "parent_id" integer NOT NULL DEFAULT 0,
  "slug" text NOT NULL UNIQUE,
  "name" text NOT NULL,
  "description" text NOT NULL DEFAULT '',
  "meta_title" text NOT NULL DEFAULT '',
  "meta_description" text NOT NULL DEFAULT '',
  "sort" integer NOT NULL DEFAULT 100,
  "created_at" integer NOT NULL DEFAULT 0,
  "updated_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "blog_tags" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "slug" text NOT NULL UNIQUE,
  "name" text NOT NULL,
  "created_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "blog_series" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "slug" text NOT NULL UNIQUE,
  "title" text NOT NULL,
  "description" text NOT NULL DEFAULT '',
  "created_at" integer NOT NULL DEFAULT 0,
  "updated_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "blog_posts" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "slug" text NOT NULL UNIQUE,
  "title" text NOT NULL,
  "excerpt" text NOT NULL DEFAULT '',
  "content" text NOT NULL DEFAULT '',
  "cover" text NOT NULL DEFAULT '',
  "status" text NOT NULL DEFAULT 'draft',
  "published_at" integer NOT NULL DEFAULT 0,
  "created_at" integer NOT NULL DEFAULT 0,
  "updated_at" integer NOT NULL DEFAULT 0,
  "author_id" integer NOT NULL DEFAULT 0,
  "category_id" integer NOT NULL DEFAULT 0,
  "series_id" integer NOT NULL DEFAULT 0,
  "series_position" integer NOT NULL DEFAULT 0,
  "meta_title" text NOT NULL DEFAULT '',
  "meta_description" text NOT NULL DEFAULT '',
  "meta_keywords" text NOT NULL DEFAULT '',
  "canonical" text NOT NULL DEFAULT '',
  "robots" text NOT NULL DEFAULT 'index,follow',
  "og_title" text NOT NULL DEFAULT '',
  "og_description" text NOT NULL DEFAULT '',
  "og_image" text NOT NULL DEFAULT '',
  "views" integer NOT NULL DEFAULT 0,
  "reading_time" integer NOT NULL DEFAULT 0,
  "version" integer NOT NULL DEFAULT 1,
  "is_featured" integer NOT NULL DEFAULT 0,
  "created_by" integer NOT NULL DEFAULT 0,
  "updated_by" integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "blog_post_tags" (
  "post_id" integer NOT NULL,
  "tag_id" integer NOT NULL,
  PRIMARY KEY ("post_id", "tag_id")
);

CREATE TABLE IF NOT EXISTS "blog_revisions" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "post_id" integer NOT NULL,
  "title" text NOT NULL DEFAULT '',
  "snapshot" text NOT NULL DEFAULT '{}',
  "note" text NOT NULL DEFAULT '',
  "changed_by" integer NOT NULL DEFAULT 0,
  "created_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS "blog_related" (
  "post_id" integer NOT NULL,
  "related_id" integer NOT NULL,
  "sort" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("post_id", "related_id")
);

CREATE INDEX IF NOT EXISTS "blog_posts_status_idx" ON "blog_posts" ("status", "published_at");
CREATE INDEX IF NOT EXISTS "blog_posts_category_idx" ON "blog_posts" ("category_id", "status", "published_at");
CREATE INDEX IF NOT EXISTS "blog_posts_author_idx" ON "blog_posts" ("author_id", "status");
CREATE INDEX IF NOT EXISTS "blog_posts_series_idx" ON "blog_posts" ("series_id", "series_position");
CREATE INDEX IF NOT EXISTS "blog_posts_tags_idx" ON "blog_post_tags" ("tag_id", "post_id");
CREATE INDEX IF NOT EXISTS "blog_revisions_post_idx" ON "blog_revisions" ("post_id", "created_at");
CREATE INDEX IF NOT EXISTS "news_list_idx" ON "news" ("is_category", "date_publish", "parent_id");

INSERT INTO "blog_authors" ("slug", "name", "position", "bio", "created_at", "updated_at")
SELECT 'redaktsiya', 'Редакция', 'Редакция сайта', 'Материалы подготовлены редакцией сайта.', CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER)
WHERE NOT EXISTS (SELECT 1 FROM "blog_authors" WHERE "slug" = 'redaktsiya');

INSERT INTO "blog_categories" ("parent_id", "slug", "name", "description", "sort", "created_at", "updated_at")
SELECT 0, 'stati', 'Статьи', 'Полезные материалы, инструкции и обзоры.', 100, CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER)
WHERE NOT EXISTS (SELECT 1 FROM "blog_categories" WHERE "slug" = 'stati');

INSERT INTO "main" ("parent_id", "name", "title", "keywords", "description", "component", "url", "view", "theme_view", "date_add", "date_edit")
SELECT '0', 'Блог', 'Блог', 'блог, статьи, инструкции', 'Статьи, инструкции и обзоры сайта.', 'blog', 'blog', NULL, NULL, CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER)
WHERE NOT EXISTS (SELECT 1 FROM "main" WHERE "component" = 'blog');

INSERT INTO "menus_items" ("parent_id", "menu_id", "name", "url", "sort")
SELECT '0', 7, 'Блог', '/blog', '2'
WHERE EXISTS (SELECT 1 FROM "menus" WHERE "id" = 7)
  AND NOT EXISTS (SELECT 1 FROM "menus_items" WHERE "url" = '/blog');

INSERT INTO "activated_modules" ("name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit")
SELECT 'Анонс новостей', 'block', 'home_news', '0', 10, 30, 'news_announce',
       'a:5:{s:10:"count_news";i:3;s:11:"category_id";i:-1;s:13:"show_overview";b:1;s:10:"show_photo";b:1;s:18:"show_all_news_link";b:1;}',
       'a:2:{s:4:"type";s:7:"choosed";s:6:"values";a:1:{i:0;i:1;}}',
       CAST(strftime('%s','now') AS INTEGER)
WHERE NOT EXISTS (
  SELECT 1 FROM "activated_modules"
  WHERE "module_dir" = 'news_announce' AND "position" = 'home_news'
)
AND EXISTS (SELECT 1 FROM "installed_modules" WHERE "id" = 30);
