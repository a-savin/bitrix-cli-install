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

**Доступные этапы для `--skip`:**

| Значение | Описание |
|---|---|
| `init_restore` | Инициализация скрипта восстановления |
| `download_backup` | Скачивание бэкапа (только для URL-бэкапов) |
| `unpack_backup` | Распаковка архива |
| `restore_database` | Восстановление базы данных |

**Примеры:**

```bash
# Восстановление из локального архива
./vendor/bin/bitrix-cli-install bitrix:restore /backups/site.tar.gz /var/www/html

# Восстановление из архива по URL
./vendor/bin/bitrix-cli-install bitrix:restore https://example.com/backup.tar.gz /var/www/html

# Восстановление зашифрованного архива
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html --encrypt-key="секретный_пароль"
# или
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html -k "секретный_пароль"

# Только восстановление базы данных (файлы уже распакованы)
./vendor/bin/bitrix-cli-install bitrix:restore backup.tar.gz /var/www/html \
  --skip=init_restore \
  --skip=download_backup \
  --skip=unpack_backup

# С явным указанием параметров БД через wizard-конфиг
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
| `--wizard-config` | `default` | YAML-файл с параметрами подключения к БД для удаления таблиц |

**Пример:**

```bash
./vendor/bin/bitrix-cli-install bitrix:uninstall /var/www/html
```

---

## Конфигурация мастера установки

Порядок установки описывается YAML-файлом, который определяет какие данные отправляются на каждом шаге формы.
В пакете есть два готовых пресета:

| Файл | Описание |
|---|---|
| `config/default.yaml` | Базовая установка Битрикс (по умолчанию) |
| `config/bitrix24.yaml` | Установка Битрикс24 |

### Переменные окружения

При использовании стандартного конфига `default.yaml` параметры подставляются из переменных окружения:

| Переменная | Описание |
|---|---|
| `BITRIX_DB_HOST` | Хост базы данных |
| `BITRIX_DB_NAME` | Имя базы данных |
| `BITRIX_DB_LOGIN` | Пользователь базы данных |
| `BITRIX_DB_PASSWORD` | Пароль базы данных |
| `BITRIX_ADMIN_LOGIN` | Логин администратора сайта |
| `BITRIX_ADMIN_PASSWORD` | Пароль администратора сайта |
| `BITRIX_ADMIN_EMAIL` | Email администратора сайта |

Экспортировать переменные можно из `.env`-файла:

```bash
set -a && source .env && set +a
```

### Собственный wizard-конфиг

Можно указать путь к своему YAML-файлу — абсолютный, относительный от текущей директории, или по имени файла (тогда поиск ведётся в `config/`):

```bash
# По имени файла в config/
./vendor/bin/bitrix-cli-install bitrix:install dist.zip /var/www --wizard-config=bitrix24.yaml

# По абсолютному пути
./vendor/bin/bitrix-cli-install bitrix:install dist.zip /var/www --wizard-config=/etc/bitrix/my-install.yaml

# По относительному пути от текущей директории
./vendor/bin/bitrix-cli-install bitrix:install dist.zip /var/www --wizard-config=configs/my-install.yaml
```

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

### Пример минимального конфига для `bitrix:restore`

Если нужно передать параметры БД в команду восстановления через `--wizard-config`, достаточно только шага `create_database`:

```yaml
steps:
    -   CurrentStepID: create_database
        __wiz_host: 127.0.0.1
        __wiz_user: bitrix
        __wiz_password: secret
        __wiz_database: bitrix_db
```

---

## Типичный сценарий: установка в CI/CD

```bash
# .env
BITRIX_DB_HOST=127.0.0.1
BITRIX_DB_NAME=bitrix
BITRIX_DB_LOGIN=bitrix
BITRIX_DB_PASSWORD=secret
BITRIX_ADMIN_LOGIN=admin
BITRIX_ADMIN_PASSWORD=admin123
BITRIX_ADMIN_EMAIL=admin@example.com

# Запуск
set -a && source .env && set +a
composer install --no-dev
./vendor/bin/bitrix-cli-install bitrix:install https://www.1c-bitrix.ru/download/start_encode.zip /var/www/html
```

## Типичный сценарий: восстановление бэкапа в CI/CD

```bash
set -a && source .env && set +a

# Бэкап хранится локально, параметры БД — из wizard-конфига
./vendor/bin/bitrix-cli-install bitrix:restore \
  /backups/production-2024-01-15.tar.gz \
  /var/www/html \
  --wizard-config=config/default.yaml

# Зашифрованный бэкап
./vendor/bin/bitrix-cli-install bitrix:restore \
  /backups/production-encrypted.tar.gz \
  /var/www/html \
  -k "$BACKUP_PASSWORD"
```
