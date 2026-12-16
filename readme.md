# UserCMS

Небольшая CMS на **PHP + SQLite**: без MySQL, весь сайт — в одном файле `db.sqlite`, установка — копированием файлов.

**Русский** · [English](#english)

---

## Русский

### Ссылки

| Что | Где |
| --- | --- |
| Официальный сайт | **https://unibix.github.io/userCMS/** |
| Документация | **https://unibix.github.io/userCMS/** (исходники — в папке [`docs`](docs)) |
| Форум и сообщество | **https://vk.ru/usercms** |
| Релизы движка | [github.com/unibix/userCMS/releases](https://github.com/unibix/userCMS/releases) |
| Архивы модулей | там же, в релизах — см. [как публиковать модули](docs/modules/publishing.md) |
| Баги и предложения | [Issues](https://github.com/unibix/userCMS/issues) |
| MCP-сервер для AI-агентов | [docs/mcp.md](docs/mcp.md) |

Форум на `usercms.ru` больше не работает — все обсуждения теперь в группе ВКонтакте: **https://vk.ru/usercms**.

### Документация

| Раздел | Сайт | Исходник |
| --- | --- | --- |
| Написание модулей | [modules.html](https://unibix.github.io/userCMS/modules.html) | [docs/modules.md](docs/modules.md) |
| Работа с движком | [engine.html](https://unibix.github.io/userCMS/engine.html) | [docs/engine.md](docs/engine.md) |
| Натягивание вёрстки | [theming.html](https://unibix.github.io/userCMS/theming.html) | [docs/theming.md](docs/theming.md) |
| Структура базы данных | [database.html](https://unibix.github.io/userCMS/database.html) | [docs/database.md](docs/database.md) |
| Работа с меню | [menus.html](https://unibix.github.io/userCMS/menus.html) | [docs/menus.md](docs/menus.md) |
| MCP-сервер | [mcp.html](https://unibix.github.io/userCMS/mcp.html) | [docs/mcp.md](docs/mcp.md) |
| Sitemap | [sitemap.html](https://unibix.github.io/userCMS/sitemap.html) | [docs/sitemap.md](docs/sitemap.md) |
| Модули: описания и архивы | — | [docs/modules/index.md](docs/modules/index.md) |

### Требования

- **PHP 7.4+**, PHP 8.x поддерживается
- расширения: `pdo_sqlite`, `sqlite3`, `SimpleXML`, `curl`, `zip`, `gd`, `mbstring`
- Apache с `mod_rewrite` (или соответствующие правила для Nginx)
- права на запись: `uploads/`, `modules/`, `themes/`, `temp/`, `config.ini`, `.htaccess`, `install.php`

### Установка

1. Скачайте архив из [Releases](https://github.com/unibix/userCMS/releases) и распакуйте в корень сайта.
2. Откройте сайт в браузере — запустится `install.php` (установщик проверит требования и права на файлы).
3. Укажите название сайта, адрес, логин и пароль администратора.

Админка — `/admin`. Демо-данные — `install_demo.sql`.

### Возможности

- плоский движок: PHP + SQLite, без MySQL и без сборки зависимостей;
- расширения четырёх видов: компоненты, плагины, блоки, аддоны (управляемое ядро — `modules/core.php`);
- темы в `/themes/<имя>/` с единым `index.tpl` — вёрстка меняется без правки ядра;
- визуальный редактор Jodit, встроенный adminer, резервное копирование и восстановление БД;
- SEO: ЧПУ, meta-теги, `sitemap.xml` на лету;
- `mcp.php` — управление сайтом из AI-агента (страницы, компоненты, файлы, бэкапы, sitemap, 301-редиректы).

### Структура репозитория

```
readme.md        этот файл
docs/            документация (GitHub Pages → https://unibix.github.io/userCMS/)
www/             содержимое сайта: index.php, install.php, config.ini,
                 user_cms/ (ядро), modules/, themes/, uploads/, temp/
```

### Лицензия

Файла `LICENSE` в репозитории пока нет. Если планируете использовать UserCMS в закрытом проекте или распространять её — уточните условия в [Issues](https://github.com/unibix/userCMS/issues) или в [группе ВКонтакте](https://vk.ru/usercms).

---

## English

Small CMS written in **PHP** on top of **SQLite** — no MySQL, the whole site lives in a single `db.sqlite` file, and installation is just copying files.

| What | Where |
| --- | --- |
| Official website | **https://unibix.github.io/userCMS/** |
| Documentation | **https://unibix.github.io/userCMS/** (sources in [`docs`](docs)) |
| Forum / community | **https://vk.ru/usercms** (VK, in Russian) |
| Releases | [github.com/unibix/userCMS/releases](https://github.com/unibix/userCMS/releases) |
| Bugs / feature requests | [Issues](https://github.com/unibix/userCMS/issues) |
| MCP server for AI agents | [docs/mcp.md](docs/mcp.md) |

The old forum at `usercms.ru` is gone — the community moved to VK: **https://vk.ru/usercms**.

### Requirements

- **PHP 7.4+** (PHP 8.x is supported)
- extensions: `pdo_sqlite`, `sqlite3`, `SimpleXML`, `curl`, `zip`, `gd`, `mbstring`
- Apache with `mod_rewrite` (or equivalent Nginx rules)
- write access to `uploads/`, `modules/`, `themes/`, `temp/`, `config.ini`, `.htaccess`, `install.php`

### Install

1. Download a build from [Releases](https://github.com/unibix/userCMS/releases) and unpack it into the site root.
2. Open the site — the installer (`install.php`) checks requirements and file permissions.
3. Fill in site name, URL, admin login and password.

The admin panel is at `/admin`. Demo content ships as `install_demo.sql`.

### Features

- flat PHP + SQLite stack: no MySQL, no dependency build step;
- four kinds of extensions: components, plugins, blocks, addons (`modules/core.php` as the editable core);
- themes in `/themes/<name>/` driven by a single `index.tpl`;
- Jodit visual editor, bundled adminer, database backup and restore;
- SEO: clean URLs, meta tags, on-the-fly `sitemap.xml`;
- `mcp.php` — drive the site from an AI agent (pages, components, files, backups, sitemap, 301 redirects).

### License

There is no `LICENSE` file in the repository yet. If you intend to use UserCMS in a closed-source project or redistribute it, please ask about the terms in [Issues](https://github.com/unibix/userCMS/issues) or in the [VK group](https://vk.ru/usercms).
