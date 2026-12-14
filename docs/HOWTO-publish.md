# Как создать папку /docs и залить файлы (самый лёгкий способ)

Цель: в репозитории `unibix/userCMS` на ветке `main` появилась папка `docs/`, а GitHub Pages показывает её как сайт («Source: main, folder /docs»).

## Вариант A — через GitHub.com в браузере (ничего не устанавливать, 2 минуты)

1. Откройте `https://github.com/unibix/userCMS` → вкладка **Code** → убедитесь, что активна ветка **main**.
2. Нажмите **Add file → Create new file**.
3. В поле имени файла напишите: `docs/README.md` (именно со слешем — GitHub сам создаст папку `docs`).
4. Вставьте содержимое README, внизу страницы кнопка **Commit changes…** → **Commit directly to the `main` branch** → Commit.
5. Повторите для остальных файлов: `docs/modules.md`, `docs/engine.md`, `docs/theming.md`, `docs/database.md`, `docs/modules/index.md`, `docs/modules/publishing.md` — каждый раз «Create new file», имя с префиксом `docs/`.
   - Папка `docs/modules/` создастся сама при первом файле `docs/modules/...`.

> Если «Create new file» с `docs/` не создаёт папку (старый интерфейс): создайте файл `docs` (без расширения) не даст — просто добавьте файл `docs/README.md`, папка появится автоматически.

## Вариант B — локально (git), если у вас есть репозиторий на диске

```bash
cd C:\путь\к\userCMS          # ваша локальная копия main
git checkout main              # убедитесь, что вы на main
mkdir docs                     # создать папку
# положите в docs файлы (README.md, modules.md, engine.md, theming.md, database.md)
mkdir docs\modules             # подпапка для модулей
# положите docs\modules\index.md и docs\modules\publishing.md
git add docs                   # добавить всю папку
git commit -m "docs: раздел документации для GitHub Pages"
git push origin main           # залить на GitHub
```

Если репозитория на диске нет — клонируйте сначала:

```bash
git clone https://github.com/unibix/userCMS.git
cd userCMS
# дальше как выше
```

## Вариант C — GitHub CLI (без браузера, без локального клона)

```bash
gh repo clone unibix/userCMS -- --depth 1
cd userCMS
mkdir docs docs/modules
# ... положить файлы ...
gh release create ...          # не нужно — это для архивов, см. ниже
git add docs && git commit -m "docs: документация" && git push
```

Или залить один файл без клона (если файлов мало):

```bash
gh api repos/unibix/userCMS/contents/docs/README.md -X PUT -f message="docs: README" -F content="$(base64 -w0 README.md)"
```

(на Windows `base64` нет — проще вариант A или B).

## Включить GitHub Pages (один раз, после заливки)

1. Репозиторий → **Settings** → **Pages** (слева).
2. **Build and deployment** → **Source**: выберите **Deploy from a branch**.
3. **Branch**: `main`, **folder**: `/docs` → **Save**.
4. Через 1–3 минуты сайт будет на `https://unibix.github.io/userCMS/` (или на вашем домене, если настроен).
5. Проверить: откройте `https://unibix.github.io/userCMS/` — должен открыться README.

> Если страницы нет — проверьте: ветка `main` (не master), папка именно `/docs` (не `/Docs`), файл `docs/README.md` существует, Pages настроен после коммита (не до).

## Куда девать модули для скачивания (коротко)

- **Не в `/docs`** — там только Markdown-описания и ссылки.
- Архивы `*.zip` — в **GitHub Releases**:
  - самый простой: в том же репозитории `unibix/userCMS`, тег `modules/<имя>-v<версия>`, zip как asset;
  - чище: отдельный репозиторий `userCMS-modules`, по релизу на модуль (см. `docs/modules/publishing.md`).
- Кнопка «Скачать» в `docs/modules/index.md` ведёт на asset релиза, а не на файл в репозитории.

## Минимальный порядок действий (что делать прямо сейчас)

1. Вариант A (браузер) → создать `docs/README.md`, `docs/modules.md`, `docs/engine.md`, `docs/theming.md`, `docs/database.md`, `docs/modules/index.md`, `docs/modules/publishing.md` (7 файлов).
2. Settings → Pages → main / /docs → Save.
3. Открыть `https://unibix.github.io/userCMS/` и убедиться, что открывается README.
4. Релизы движка не трогаем — они уже есть в `unibix/userCMS/releases`.
5. Модули — создать репозиторий `userCMS-modules` (или релизы в текущем) и заливать zip-архивы по одному, описания уже готовы в `docs/modules/`.