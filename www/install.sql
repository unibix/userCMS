-- Adminer 4.2.5 SQLite 3 dump

CREATE TABLE "activated_modules" (
  "id" integer NULL PRIMARY KEY AUTOINCREMENT,
  "name" text NULL,
  "type" text NULL,
  "position" text NULL,
  "back_end" integer NULL DEFAULT '0',
  "sort" integer NULL DEFAULT '1',
  "module_id" integer NULL,
  "module_dir" text NULL,
  "params" text NULL,
  "sections" text NULL,
  "date_edit" integer NULL
);


INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (9,	'PhotoSwipe',	'addon',	'after',	1,	3,	2,	'photoswipe',	'1,2,3,4,5',	NULL,	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (10,	'PhotoSwipe для frontend''a',	'addon',	'after',	'0',	3,	2,	'photoswipe',	'1,2,3,4,5',	NULL,	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (18,	'Редактор кода Codemirror',	'addon',	'after',	1,	2,	19,	'codemirror',	'',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (19,	'Главное меню админки',	'block',	'main_menu',	1,	4,	14,	'menu',	's:1:"2";',	NULL,	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (29,	'Главное меню сайта',	'block',	'top_menu',	'0',	5,	14,	'menu',	's:1:"4";',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (40,	'301 редирект',	'addon',	'before',	'0',	1,	25,	'redirect_301',	'/test|/kontakty',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (41,	'Текстовый редактор jodit',	'addon',	'after',	1,	6,	28,	'jodit',	'',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (46,	'Боковое меню',	'block',	'aside',	'0',	4,	14,	'menu',	's:1:"7";',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (48,	'Быстрый доступ к админке',	'block',	'after_component',	'0',	1,	35,	'admin_quick',	'',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (49,	'Прайс',	'plugin',	'price',	'0',	20,	36,	'price',	'',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (50,	'FAQ',	'plugin',	'faq',	'0',	21,	37,	'faq',	'',	'',	CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "activated_modules" ("id", "name", "type", "position", "back_end", "sort", "module_id", "module_dir", "params", "sections", "date_edit") VALUES (51,	'Анонс новостей',	'block',	'home_news',	'0',	10,	30,	'news_announce',	'a:5:{s:10:"count_news";i:3;s:11:"category_id";i:-1;s:13:"show_overview";b:1;s:10:"show_photo";b:1;s:18:"show_all_news_link";b:1;}',	'a:2:{s:4:"type";s:7:"choosed";s:6:"values";a:1:{i:0;i:1;}}',	CAST(strftime('%s','now') AS INTEGER));

CREATE TABLE "gallery_categories" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "name" text NOT NULL,
  "text" text NOT NULL,
  "preview" text NOT NULL,
  "image" text NOT NULL,
  "url" text NOT NULL,
  "title" text NOT NULL,
  "keywords" text NOT NULL,
  "description" text NOT NULL,
  "dir" text NOT NULL
, "sub" text NOT NULL DEFAULT '0');


CREATE TABLE "gallery_items" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "category_id" integer NOT NULL,
  "image" text NOT NULL,
  "text" text NOT NULL,
  "sort" integer NULL DEFAULT '1',
  "date_add" integer NOT NULL,
  FOREIGN KEY ("category_id") REFERENCES "gallery_categories" ("id") ON DELETE CASCADE ON UPDATE NO ACTION
);


CREATE TABLE "installed_modules" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "name" text NOT NULL,
  "type" text NOT NULL,
  "dir" text NULL,
  "version" text NOT NULL,
  "date_add" integer NULL
, "description" text NULL);

INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (2,  'PhotoSwipe', 'addon',    'photoswipe', '4.1.3', CAST(strftime('%s','now') AS INTEGER), 'Галерея изображений без зависимостей от jQuery');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (13, 'Блок HTML кода',   'block',    'custom_html',  '1.0',  CAST(strftime('%s','now') AS INTEGER), 'Модуль позволяет добавлять на станицу пользовательский html код');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (14, 'Block menu',   'block',    'menu', '0.1',  CAST(strftime('%s','now') AS INTEGER), NULL);
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (19, 'Codemirror',   'addon',    'codemirror',   '0.9',  CAST(strftime('%s','now') AS INTEGER), 'Codemirror is a versatile text editor implemented in JavaScript for the browser. It is specialized for editing code, and comes with a number of language modes and addons that implement more advanced editing functionaly.');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (24, 'Форма обратной связи', 'plugin',   'feedback', '2.0',  CAST(strftime('%s','now') AS INTEGER), 'Стандартная форма обратной связи');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (25, '301 редирект', 'addon',    'redirect_301', '1.0',  CAST(strftime('%s','now') AS INTEGER), '
Пример: 
/old_url.html|/ne_url.html
/catalog|/katalog
/contacts.html|/kontakty.html');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (28, 'Текстовый редактор jodit',  'addon',    'jodit', '4.22.3',  CAST(strftime('%s','now') AS INTEGER), '');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (30, 'Анонс новостей',   'block',    'news_announce',    '2.0',  CAST(strftime('%s','now') AS INTEGER), 'Анонс новостей');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (31, 'Слайдер CUBE', 'block',    'cube_slider',  '1.4',  CAST(strftime('%s','now') AS INTEGER), 'Слайдер в виде вращающегося куба.');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (32, 'Блок HTML кода',   'plugin',    'custom_html',  '1.0',  CAST(strftime('%s','now') AS INTEGER), 'Модуль позволяет добавлять на станицу пользовательский html код');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (33, 'Блок выполняемого кода',   'plugin',    'custom_script',  '1.0',  CAST(strftime('%s','now') AS INTEGER), 'Модуль позволяет добавлять на станицу пользовательский выполняемый код');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (34, 'Блок выполняемого кода',   'block',    'custom_script',  '1.0',  CAST(strftime('%s','now') AS INTEGER), 'Модуль позволяет добавлять на станицу пользовательский выполняемый код');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (35, 'Быстрый доступ к админке', 'block', 'admin_quick', '1.0.0', CAST(strftime('%s','now') AS INTEGER), 'Панель быстрого редактирования текущей страницы и перехода в админку для авторизованного администратора');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (36, 'Прайс', 'plugin', 'price', '1.0', CAST(strftime('%s','now') AS INTEGER), 'Вывод цен и прайс-таблицы по шорткоду {plugin:price=...}');
INSERT INTO "installed_modules" ("id", "name", "type", "dir", "version", "date_add", "description") VALUES (37, 'FAQ', 'plugin', 'faq', '1.0', CAST(strftime('%s','now') AS INTEGER), 'Вывод вопросов и ответов по шорткоду {plugin:faq=...}');


CREATE TABLE "main" (
  "id" integer NULL PRIMARY KEY AUTOINCREMENT,
  "parent_id" integer NULL DEFAULT '0',
  "name" text NOT NULL,
  "title" text NOT NULL,
  "keywords" text NOT NULL,
  "description" text NOT NULL,
  "component" text NOT NULL,
  "url" text NULL,
  "view" text NULL,
  "theme_view" text NULL,
  "main_image" text NOT NULL DEFAULT '',
  "main_image_alt" text NOT NULL DEFAULT '',
  "preview_image" text NOT NULL DEFAULT '',
  "preview_image_alt" text NOT NULL DEFAULT '',
  "date_add" integer NULL,
  "date_edit" integer NULL
);

INSERT INTO "main" ("id", "parent_id", "name", "title", "keywords", "description", "component", "url", "view", "theme_view", "date_add", "date_edit") VALUES (1,    '0',    'Главная страница', 'Сайт', 'Ключевые слова',   'Описание главной страницы',    'pages',    '/',    'no_breadcrumbs',   'index', CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER));

-- Блог и карта сайта активированы всегда, независимо от установки демоданных
INSERT INTO "main" ("id", "parent_id", "name", "title", "keywords", "description", "component", "url", "view", "theme_view", "date_add", "date_edit") VALUES (49,   '0',    'Карта сайта',  'Карта сайта',  'Карта сайта',  'Карта сайта',  'sitemap',  'map',  NULL,   NULL,   CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER));
INSERT INTO "main" ("id", "parent_id", "name", "title", "keywords", "description", "component", "url", "view", "theme_view", "date_add", "date_edit") VALUES (67,   '0',    'Блог',    'Блог',    'блог, статьи, инструкции',  'Статьи, инструкции и обзоры сайта.',  'blog', 'blog', NULL,   NULL,   CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER));

CREATE TABLE "menus" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "name" text NOT NULL,
  "class" text NULL
);

INSERT INTO "menus" ("id", "name", "class") VALUES (2,  'Главное меню админки', '');

CREATE TABLE "menus_items" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "parent_id" integer NOT NULL,
  "menu_id" integer NOT NULL,
  "name" text NOT NULL,
  "url" text NOT NULL,
  "sort" text NOT NULL,
  "class" text NULL,
  FOREIGN KEY ("menu_id") REFERENCES "menus" ("id") ON DELETE CASCADE
);

INSERT INTO "menus_items" ("id", "parent_id", "menu_id", "name", "url", "sort") VALUES (15, '0',    2,  'Страницы', '/admin/pages', '1');
INSERT INTO "menus_items" ("id", "parent_id", "menu_id", "name", "url", "sort") VALUES (16, '0',    2,  'Менеджер меню',    '/admin/menus_manager', '20');
INSERT INTO "menus_items" ("id", "parent_id", "menu_id", "name", "url", "sort") VALUES (17, '0',    2,  'Компоненты',   '/admin/components_manager',    '30');
INSERT INTO "menus_items" ("id", "parent_id", "menu_id", "name", "url", "sort") VALUES (18, '0',    2,  'Модули',   '/admin/modules_manager',   '40');
INSERT INTO "menus_items" ("id", "parent_id", "menu_id", "name", "url", "sort") VALUES (19, '0',    2,  'Настройки',    '/admin/config',    '50');
INSERT INTO "menus_items" ("id", "parent_id", "menu_id", "name", "url", "sort") VALUES (20, '0',    2,  'Пользователи', '/admin/users', '60');

CREATE TABLE "news" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "url" text NOT NULL,
  "header" text NOT NULL,
  "overview" text NOT NULL,
  "photo" text NOT NULL,
  "text" text NOT NULL,
  "title" text NOT NULL,
  "keywords" text NOT NULL,
  "description" text NOT NULL,
  "date_create" integer NOT NULL,
  "date_edit" integer NOT NULL,
  "date_publish" integer NOT NULL,
  "parent_id" integer NOT NULL,
  "is_category" integer NOT NULL
);

CREATE TABLE "blog_authors" (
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

CREATE TABLE "blog_categories" (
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

CREATE TABLE "blog_tags" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "slug" text NOT NULL UNIQUE,
  "name" text NOT NULL,
  "created_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE "blog_series" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "slug" text NOT NULL UNIQUE,
  "title" text NOT NULL,
  "description" text NOT NULL DEFAULT '',
  "created_at" integer NOT NULL DEFAULT 0,
  "updated_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE "blog_posts" (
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

CREATE TABLE "blog_post_tags" (
  "post_id" integer NOT NULL,
  "tag_id" integer NOT NULL,
  PRIMARY KEY ("post_id", "tag_id")
);

CREATE TABLE "blog_revisions" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "post_id" integer NOT NULL,
  "title" text NOT NULL DEFAULT '',
  "snapshot" text NOT NULL DEFAULT '{}',
  "note" text NOT NULL DEFAULT '',
  "changed_by" integer NOT NULL DEFAULT 0,
  "created_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE "blog_related" (
  "post_id" integer NOT NULL,
  "related_id" integer NOT NULL,
  "sort" integer NOT NULL DEFAULT 0,
  PRIMARY KEY ("post_id", "related_id")
);

CREATE INDEX "blog_posts_status_idx" ON "blog_posts" ("status", "published_at");
CREATE INDEX "blog_posts_category_idx" ON "blog_posts" ("category_id", "status", "published_at");
CREATE INDEX "blog_posts_author_idx" ON "blog_posts" ("author_id", "status");
CREATE INDEX "blog_posts_series_idx" ON "blog_posts" ("series_id", "series_position");
CREATE INDEX "blog_posts_tags_idx" ON "blog_post_tags" ("tag_id", "post_id");
CREATE INDEX "blog_revisions_post_idx" ON "blog_revisions" ("post_id", "created_at");
CREATE INDEX "news_list_idx" ON "news" ("is_category", "date_publish", "parent_id");

INSERT INTO "blog_authors" ("slug", "name", "position", "bio", "created_at", "updated_at")
VALUES ('redaktsiya', 'Редакция', 'Редакция сайта', 'Материалы подготовлены редакцией сайта.', CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER));

INSERT INTO "blog_categories" ("parent_id", "slug", "name", "description", "sort", "created_at", "updated_at")
VALUES (0, 'stati', 'Статьи', 'Полезные материалы, инструкции и обзоры.', 100, CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER));


CREATE TABLE "pages" (
  "id" integer NULL PRIMARY KEY AUTOINCREMENT,
  "main_id" integer NOT NULL,
  "text" text NOT NULL,
  "price" text NOT NULL DEFAULT '',
  "faq" text NOT NULL DEFAULT '[]'
);

INSERT INTO "pages" ("id", "main_id", "text") VALUES (1,    1,  '<p>Далеко-далеко за словесными горами в стране гласных и согласных живут рыбные тексты. Вдали от всех живут они в буквенных домах на берегу Семантика большого языкового океана. Маленький ручеек Даль журчит по всей стране и обеспечивает ее всеми необходимыми правилами. Эта парадигматическая страна, в которой жаренные члены предложения залетают прямо в рот. Даже всемогущая пунктуация не имеет власти над рыбными текстами, ведущими безорфографичный образ жизни.</p><p>Однажды одна маленькая строчка рыбного текста по имени Lorem ipsum решила выйти в большой мир грамматики. Великий Оксмокс предупреждал ее о злых запятых, диких знаках вопроса и коварных точках с запятой, но текст не дал сбить себя с толку. Он собрал семь своих заглавных букв, подпоясал инициал за пояс и пустился в дорогу. Взобравшись на первую вершину курсивных гор, бросил он последний взгляд назад, на силуэт своего родного города Буквоград, на заголовок деревни Алфавит и на подзаголовок своего переулка Строчка. Грустный риторический вопрос скатился по его щеке и он продолжил свой путь.&nbsp;</p><p>По дороге встретил текст рукопись. Она предупредила его: «В моей стране все переписывается по несколько раз. Единственное, что от меня осталось, это приставка «и». Возвращайся ты лучше в свою безопасную страну». Не послушавшись рукописи, наш текст продолжил свой путь. Вскоре ему повстречался коварный составитель.</p>');

CREATE TABLE "site_profile" (
  "id" integer NOT NULL PRIMARY KEY,
  "org_type" text NOT NULL DEFAULT 'Organization',
  "legal_name" text NOT NULL DEFAULT '',
  "name" text NOT NULL DEFAULT '',
  "description" text NOT NULL DEFAULT '',
  "phone" text NOT NULL DEFAULT '',
  "email" text NOT NULL DEFAULT '',
  "postal_code" text NOT NULL DEFAULT '',
  "country" text NOT NULL DEFAULT '',
  "region" text NOT NULL DEFAULT '',
  "locality" text NOT NULL DEFAULT '',
  "street" text NOT NULL DEFAULT '',
  "house" text NOT NULL DEFAULT '',
  "lat" text NOT NULL DEFAULT '',
  "lng" text NOT NULL DEFAULT '',
  "opening_hours" text NOT NULL DEFAULT '',
  "price_range" text NOT NULL DEFAULT '',
  "same_as" text NOT NULL DEFAULT '',
  "logo" text NOT NULL DEFAULT '',
  "default_og_image" text NOT NULL DEFAULT '',
  "language" text NOT NULL DEFAULT 'ru',
  "locale" text NOT NULL DEFAULT '',
  "twitter_site" text NOT NULL DEFAULT '',
  "twitter_creator" text NOT NULL DEFAULT '',
  "google_verification" text NOT NULL DEFAULT '',
  "yandex_verification" text NOT NULL DEFAULT '',
  "tax_id" text NOT NULL DEFAULT '',
  "registration_number" text NOT NULL DEFAULT '',
  "updated_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE "page_schema" (
  "main_id" integer NOT NULL PRIMARY KEY,
  "schema_type" text NOT NULL DEFAULT '',
  "data" text NOT NULL DEFAULT '{}',
  "updated_at" integer NOT NULL DEFAULT 0
);

CREATE TABLE "users" (
  "id" integer NOT NULL PRIMARY KEY AUTOINCREMENT,
  "login" text NOT NULL,
  "password" text NOT NULL,
  "email" text NOT NULL,
  "access_level" integer NOT NULL DEFAULT '0',
  "date_add" integer NOT NULL,
  "date_edit" integer NOT NULL,
  "active" integer NOT NULL
);

INSERT INTO "users" ("id", "login", "password", "email", "access_level", "date_add", "date_edit", "active") VALUES (1,  'admin',    '21232f297a57a5a743894a0e4a801fc3', 'admin@admin.ru',   2,  CAST(strftime('%s','now') AS INTEGER), CAST(strftime('%s','now') AS INTEGER), 1);

DELETE FROM "sqlite_sequence";

INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('pages',  '58');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('installed_modules',  '37');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('users',  '2');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('menus_items',    '43');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('gallery_categories', '12');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('gallery_items',  '105');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('menus',  '7');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('main',   '67');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('activated_modules',  '51');
INSERT INTO "sqlite_sequence" ("name", "seq") VALUES ('news',   '14');
