# Bitrix CLI Install

Консольный инструмент для установки и восстановления 1С-Битрикс из дистрибутива или резервной копии.
Запуск веб-сервера не требуется — PHP-скрипты мастера установки выполняются напрямую в процессе CLI.

## Требования

- PHP >= 8.3
- Расширения: `ext-json`, `ext-dom`
- Для `.zip` дистрибутивов: `ext-zip`
- Для `.tar.gz` дистрибутивов: `ext-zlib`, `ext-phar` + системная утилита `tar`
- Для зашифрованных бэкапов: `ext-openssl`

## Установка

```bash
composer require --dev maximaster/bitrix-cli-install
```

## Команды

### `bitrix:install` — установка из дистрибутива

Скачивает или распаковывает дистрибутив Битрикс и прогоняет мастер установки программно.

```
bitrix:install <distributive> [<document-root>] [options]
```

**Аргументы:**

| Аргумент | Описание |
|---|---|
| `distributive` | Путь к дистрибутиву: URL, локальный `.zip`, `.tar.gz`, или уже распакованная директория |
| `document-root` | Директория, в которую производится установка. Можно не указывать, если `distributive` — директория |

**Опции:**

| Опция | По умолчанию | Описание |
|---|---|---|
| `--wizard-config` | `default.yaml` | YAML-файл с конфигурацией мастера установки |
| `--repeat` | `5` | Количество повторных попыток при ошибке на каждом шаге |
| `--db-host` | — | Хост БД (перекрывает env `BITRIX_DB_HOST`) |
| `--db-name` | — | Имя БД (перекрывает env `BITRIX_DB_NAME`) |
| `--db-user` | — | Пользователь БД (перекрывает env `BITRIX_DB_LOGIN`) |
| `--db-password` | — | Пароль БД (перекрывает env `BITRIX_DB_PASSWORD`) |
| `--admin-login` | — | Логин администратора (перекрывает env `BITRIX_ADMIN_LOGIN`) |
| `--admin-password` | — | Пароль администратора (перекрывает env `BITRIX_ADMIN_PASSWORD`) |
| `--admin-email` | — | Email администратора (перекрывает env `BITRIX_ADMIN_EMAIL`) |

**Примеры:**

```bash
# Установка из zip-архива, скачанного вручную
./vendor/bin/bitrix-cli-install bitrix:install bitrixsetup.zip /var/www/html

# Установка по прямой ссылке с автоматическим скачиванием
./vendor/bin/bitrix-cli-install bitrix:install https://www.1c-bitrix.ru/download/start_encode.zip /var/www/html

# Дистрибутив уже распакован в /var/www/html — document-root можно не указывать
./vendor/bin/bitrix-cli-install bitrix:install /var/www/html

# Установка Битрикс24 с собственным wizard-конфигом
./vendor/bin/bitrix-cli-install bitrix:install start_encode.zip /var/www/html --wizard-config=bitrix24.yaml

# Параметры БД и администратора прямо в командной строке
./vendor/bin/bitrix-cli-install bitrix:install start_encode.zip /var/www/html \
  --db-host=127.0.0.1 --db-name=bitrix --db-user=bitrix --db-password=secret \
  --admin-login=admin --admin-password=admin123 --admin-email=admin@example.com
```

---

### `bitrix:restore` — восстановление из резервной копии

Загружает скрипт `restore.php`, копирует или скачивает бэкап и выполняет восстановление файлов и базы данных.

```
bitrix:restore <backup> <document-root> [options]
```

**Аргументы:**

| Аргумент | Описание |
|---|---|
| `backup` | Путь к файлу бэкапа: URL (`https://...`) или локальный путь (`.tar.gz`, `.sql`) |
| `document-root` | Директория сайта, в которую производится восстановление |

**Опции:**

| Опция | Сокращение | По умолчанию | Описание |
|---|---|---|---|
| `--script` | `-s` | URL скрипта с 1c-bitrix.ru | Путь или URL к `restore.php` |
| `--wizard-config` | `-w` | — | YAML-файл с параметрами подключения к БД |
| `--skip` | — | — | Пропустить этап (можно указать несколько раз) |
| `--encrypt-key` | `-k` | — | Пароль для расшифровки зашифрованного архива |
| `--db-host` | — | — | Хост БД (перекрывает env `BITRIX_DB_HOST`) |
| `--db-name` | — | — | Имя БД (перекрывает env `BITRIX_DB_NAME`) |
| `--db-user` | — | — | Пользователь БД (перекрывает env `BITRIX_DB_LOGIN`) |
| `--db-password` | — | — | Пароль БД (перекрывает env `BITRIX_DB_PASSWORD`) |

**Доступные этапы для `--skip`:**

| Значение | Описание |
|---|---|
| `init_restore` | Инициализация скрипта восстановления |
| `download_backup` | Скачивание бэкапа (только для URL-бэкапов) |
| `unpack_backup` | Распаковка архива |
| `restore_database` | Восстановление базы данных |

**Примеры:**

```bash
# Восстановление из локального архива (параметры БД берутся из env или default.yaml)
./vendor/bin/bitrix-cli-install bitrix:restore /backups/site.tar.gz /var/www/html

# Параметры БД прямо в командной строке
./vendor/bin/bitrix-cli-install bitrix:restore /backups/site.tar.gz /var/www/html \
  --db-host=127.0.0.1 --db-name=bitrix --db-user=bitrix --db-password=secret

# Восстановление из архива по URL
./vendor/bin/bitrix-cli-install bitrix:restore https://example.com/backup.tar.gz /var/www/html

# Восстановление зашифрованного архива
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html -k "секретный_пароль"

# Только восстановление базы данных (файлы уже распакованы)
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html \
  --skip=init_restore --skip=download_backup --skip=unpack_backup

# Явный wizard-конфиг с параметрами БД
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html --wizard-config=my-config.yaml

# Использование локального restore.php вместо загрузки с сайта Битрикс
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html --script=/path/to/restore.php
```

---

### `bitrix:uninstall` — удаление

Удаляет файлы дистрибутива и все таблицы Битрикс (`b_*`) из базы данных.

```
bitrix:uninstall <document-root> [options]
```

**Аргументы:**

| Аргумент | Описание |
|---|---|
| `document-root` | Директория с установленным Битрикс |

**Опции:**

| Опция | По умолчанию | Описание |
|---|---|---|
| `--wizard-config` | `default.yaml` | YAML-файл с параметрами подключения к БД |
| `--db-host` | — | Хост БД (перекрывает env `BITRIX_DB_HOST`) |
| `--db-name` | — | Имя БД (перекрывает env `BITRIX_DB_NAME`) |
| `--db-user` | — | Пользователь БД (перекрывает env `BITRIX_DB_LOGIN`) |
| `--db-password` | — | Пароль БД (перекрывает env `BITRIX_DB_PASSWORD`) |

**Пример:**

```bash
./vendor/bin/bitrix-cli-install bitrix:uninstall /var/www/html

# С явным указанием параметров БД
./vendor/bin/bitrix-cli-install bitrix:uninstall /var/www/html \
  --db-host=127.0.0.1 --db-name=bitrix --db-user=bitrix --db-password=secret
```

---

## Конфигурация мастера установки

Порядок установки описывается YAML-файлом, который определяет какие данные отправляются на каждом шаге формы.
В пакете есть два готовых пресета:

| Файл | Описание |
|---|---|
| `config/default.yaml` | Базовая установка Битрикс (по умолчанию) |
| `config/bitrix24.yaml` | Установка Битрикс24 |

### Приоритет параметров

Параметры конфига формируются по следующему приоритету (от высшего к низшему):

1. **Явные значения в YAML-файле** — жёстко заданные строки, не содержащие `%PLACEHOLDER%`. Не перекрываются ничем.
2. **CLI-флаги** — `--db-host`, `--db-password` и т.д. Перекрывают env-переменные, но не явные значения YAML.
3. **Переменные окружения** — `BITRIX_DB_HOST`, `BITRIX_DB_PASSWORD` и т.д. Используются как запасной вариант.

Подстановка работает через синтаксис `%ИМЯ%` в YAML: если значение поля — `%BITRIX_DB_HOST%`, оно заменяется CLI-флагом `--db-host` (если передан) или env-переменной `BITRIX_DB_HOST`. Явное значение `localhost` в YAML не затрагивается никакими флагами и переменными.

### Переменные окружения

| Переменная | CLI-флаг | Описание |
|---|---|---|
| `BITRIX_DB_HOST` | `--db-host` | Хост базы данных |
| `BITRIX_DB_NAME` | `--db-name` | Имя базы данных |
| `BITRIX_DB_LOGIN` | `--db-user` | Пользователь базы данных |
| `BITRIX_DB_PASSWORD` | `--db-password` | Пароль базы данных |
| `BITRIX_ADMIN_LOGIN` | `--admin-login` | Логин администратора (только `bitrix:install`) |
| `BITRIX_ADMIN_PASSWORD` | `--admin-password` | Пароль администратора (только `bitrix:install`) |
| `BITRIX_ADMIN_EMAIL` | `--admin-email` | Email администратора (только `bitrix:install`) |

Экспортировать переменные можно из `.env`-файла:

```bash
set -a && source .env && set +a
```

### Выбор wizard-конфига

Команды ищут конфиг в следующем порядке:
1. Абсолютный путь — если значение начинается с `/`
2. Относительно текущей директории
3. По имени файла в директории `config/` пакета (где лежат `default.yaml`, `bitrix24.yaml`)

```bash
# По имени файла в config/
./vendor/bin/bitrix-cli-install bitrix:install dist.zip /var/www --wizard-config=bitrix24.yaml

# По абсолютному пути
./vendor/bin/bitrix-cli-install bitrix:install dist.zip /var/www --wizard-config=/etc/bitrix/my-install.yaml

# По относительному пути от текущей директории
./vendor/bin/bitrix-cli-install bitrix:install dist.zip /var/www --wizard-config=configs/my-install.yaml
```

### Как `bitrix:restore` определяет параметры БД

Команда перебирает источники параметров подключения по приоритету:

1. **Стартовый конфиг приложения** — явный `--wizard-config` или `default.yaml` (с подстановкой CLI-флагов и env-переменных). Используется если в шаге `create_database` заполнены `__wiz_host`, `__wiz_user`, `__wiz_database`.
2. **Ответ скрипта распаковки** — `restore.php` возвращает параметры БД после распаковки архива, если они были в конфиге сайта.
3. **Авто-определение** — отдельный запрос к `restore.php` для получения параметров из файлов конфигурации сайта.

Это означает, что для восстановления БД достаточно задать env-переменные или CLI-флаги — `--wizard-config` указывать необязательно.

---

## Формат YAML-конфига

### Общая структура

```yaml
steps:
    -   CurrentStepID: <id_шага>
        <поле>: <значение>
        <поле>: <значение>

    -   CurrentStepID: <id_шага>
        ...
```

Верхний уровень содержит единственный ключ `steps` — список шагов. Каждый шаг — это набор полей, которые будут отправлены POST-запросом на форму мастера установки Битрикс.

### Обязательное поле шага

| Поле | Описание |
|---|---|
| `CurrentStepID` | Идентификатор шага мастера установки. Должен совпадать с именем шага в Битрикс |

Все остальные поля передаются напрямую как параметры формы. Допустимые типы значений: строка, число, булево (`Y`/`N` в терминах Битрикс), `null` (пустое значение).

### Подстановка переменных окружения

В любом строковом значении можно использовать `%ИМЯ_ПЕРЕМЕННОЙ%` — при запуске оно заменяется значением одноимённой переменной окружения:

```yaml
-   CurrentStepID: create_database
    __wiz_host: '%BITRIX_DB_HOST%'
    __wiz_user: '%BITRIX_DB_LOGIN%'
    __wiz_password: '%BITRIX_DB_PASSWORD%'
    __wiz_database: '%BITRIX_DB_NAME%'
```

Переменные читаются через `getenv()`, то есть подойдут как экспортированные переменные окружения, так и значения из `$_ENV`.

### Директива `~cartesian_product`

Позволяет из одного описания сгенерировать несколько шагов — декартово произведение указанных наборов значений. Используется когда один и тот же шаг мастера нужно пройти много раз с разными параметрами.

```yaml
-   CurrentStepID: create_modules
    ~cartesian_product:
        __wiz_nextStep:
            - main
            - iblock
            - catalog
        __wiz_nextStepStage:
            - utf8
            - database
            - files
```

Это раскроется в 9 шагов (3 × 3) — по одному для каждой комбинации `__wiz_nextStep` и `__wiz_nextStepStage`. Остальные поля шага (кроме `~cartesian_product`) присутствуют во всех сгенерированных шагах без изменений.

### Шаги мастера установки Битрикс

Ниже перечислены идентификаторы шагов из стандартной установки. Конкретный набор зависит от редакции и дистрибутива.

| `CurrentStepID` | Описание |
|---|---|
| `welcome` | Приветствие |
| `agreement` | Лицензионное соглашение |
| `select_database` | Выбор типа БД и кодировки |
| `create_database` | Настройка подключения к БД |
| `create_modules` | Установка модулей |
| `create_admin` | Создание учётной записи администратора |
| `select_template` | Выбор шаблона (Битрикс24) |
| `site_settings` | Настройки сайта (Битрикс24) |
| `data_install` | Установка демо-данных (Битрикс24) |
| `finish` | Завершение установки |

### Поля шага `create_database`

Шаг `create_database` особенный: его поля также используются командами `bitrix:restore` (с `--wizard-config`) и `bitrix:uninstall` для получения параметров подключения к БД.

| Поле | Описание |
|---|---|
| `__wiz_host` | Хост MySQL |
| `__wiz_user` | Пользователь БД |
| `__wiz_password` | Пароль пользователя БД |
| `__wiz_database` | Имя базы данных |
| `__wiz_create_user` | Создать пользователя БД (`Y`/`N`) |
| `__wiz_create_database` | Создать базу данных (`Y`/`N`) |
| `__wiz_create_database_type` | Тип таблиц (`innodb` / `myisam`) |
| `__wiz_root_user` | Root-пользователь MySQL (если нужно создать БД/пользователя) |
| `__wiz_root_password` | Пароль root-пользователя |
| `__wiz_file_access_perms` | Права на файлы (например, `0644`) |
| `__wiz_folder_access_perms` | Права на директории (например, `0755`) |

### Передача параметров БД в `bitrix:restore`

Три равнозначных способа — выбирайте удобный:

**1. CLI-флаги** (не нужен конфиг-файл):
```bash
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html \
  --db-host=127.0.0.1 --db-name=bitrix --db-user=bitrix --db-password=secret
```

**2. Переменные окружения** (не нужен конфиг-файл):
```bash
export BITRIX_DB_HOST=127.0.0.1 BITRIX_DB_NAME=bitrix BITRIX_DB_LOGIN=bitrix BITRIX_DB_PASSWORD=secret
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html
```

**3. Минимальный wizard-конфиг** (явные значения, не зависят от env):
```yaml
steps:
    -   CurrentStepID: create_database
        __wiz_host: 127.0.0.1
        __wiz_user: bitrix
        __wiz_password: secret
        __wiz_database: bitrix_db
```
```bash
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html --wizard-config=db.yaml
```

---

## Типичный сценарий: установка в CI/CD

```bash
# Вариант 1: через .env-файл
set -a && source .env && set +a
composer install --no-dev
./vendor/bin/bitrix-cli-install bitrix:install https://www.1c-bitrix.ru/download/start_encode.zip /var/www/html

# Вариант 2: параметры прямо в командной строке (удобно в CI где env задаются через secrets)
composer install --no-dev
./vendor/bin/bitrix-cli-install bitrix:install start_encode.zip /var/www/html \
  --db-host=127.0.0.1 --db-name=bitrix --db-user=bitrix --db-password="$DB_PASSWORD" \
  --admin-login=admin --admin-password="$ADMIN_PASSWORD" --admin-email=admin@example.com
```

## Типичный сценарий: восстановление бэкапа в CI/CD

```bash
# Параметры БД через env-переменные (default.yaml подтянется автоматически)
set -a && source .env && set +a
./vendor/bin/bitrix-cli-install bitrix:restore /backups/production.tar.gz /var/www/html

# Параметры БД через CLI-флаги + зашифрованный архив
./vendor/bin/bitrix-cli-install bitrix:restore /backups/production.tar.gz /var/www/html \
  --db-host=127.0.0.1 --db-name=bitrix --db-user=bitrix --db-password="$DB_PASSWORD" \
  -k "$BACKUP_PASSWORD"
```
