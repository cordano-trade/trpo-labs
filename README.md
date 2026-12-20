# ТРПО · Сервис сокращения ссылок

ЛР №4 продолжает проект Laravel из ЛР №3. Главная страница открывает кабинет, /docs показывает локальный Swagger UI, а [openapi.yaml](openapi.yaml) содержит 24 операции сервиса и метод Фибоначчи.

Это локальный учебный стенд. Вход из ТЗ основан на UUID и флаге в БД. Подтверждение почты и сброс пароля не доказывают владение адресом. Используйте вымышленные данные. Не открывайте стенд в интернет.

## MVC и проверка MySQL

- **Модель.** [Account](app/Models/Account.php), [LinkCollection](app/Models/LinkCollection.php), [ShortLink](app/Models/ShortLink.php) и [LinkStatus](app/Models/LinkStatus.php) работают с четырьмя таблицами MySQL. Например, метод links() возвращает связь подборки с её ссылками.
- **Представление.** [Шаблон Blade](resources/views/links.blade.php) задаёт страницу кабинета. [Клиентский код](public/links.js) получает JSON и отображает подборки, ссылки и статистику.
- **Контроллер.** Для POST /api/v1/links метод [LinkController::store](app/Http/Controllers/LinkController.php) проверяет владельца подборки и вызывает ShortLink::addTo(). После вставки контроллер читает карточку по UUID и возвращает HTTP 201.

После настройки trpo_test по инструкции ниже выполните `php artisan test --filter=test_link_is_saved_read_counted_and_deleted_in_mysql`. Тест сверяет POST с таблицей short_links, меняет заголовок через БД и читает его через GET. Затем проверяет счётчик и каскадное удаление. В конце тестовые изменения откатываются.

Для ручной проверки создайте ссылку в кабинете. В клиенте MySQL подставьте её короткий код и выполните запрос до и после перехода.

```sql
SELECT code, title, click_count FROM short_links WHERE code = 'ваш_код';
```

## Первый запуск

Нужны PHP 8.3 x64 с pdo_mysql, mbstring и расширениями Laravel, Composer 2, MySQL 8.4 и npm. Команды выполняются из корня проекта в терминале Laragon / PowerShell.

```powershell
composer install
npm ci --omit=dev --ignore-scripts
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
```

Запустите MySQL. В локальном .env укажите DB_CONNECTION=mysql, DB_DATABASE=trpo, DB_HOST, DB_PORT, DB_USERNAME и DB_PASSWORD. Для сессий и кэша используйте file. Существующий ключ APP_KEY сохраняйте. Файл .env в Git не входит.

Откройте клиент MySQL из корня проекта командой `mysql -u root -p --default-character-set=utf8mb4`. На пустой базе выполните один раз

```sql
SOURCE database/sql/install.sql
```

Скрипт создаёт схему trpo, четыре таблицы с ключами, три триггера и учебные записи. Скрипты 01, 02, 03 также можно выполнять по порядку. Данные не удаляются. Повторная загрузка в заполненную БД приведёт к конфликту ключей. Штатные миграции Laravel для этого задания не нужны.

## Повторный запуск и защита

При работающем MySQL выполните `php artisan serve --host=127.0.0.1 --port=8003`.

1. Откройте [сайт](http://127.0.0.1:8003). Зарегистрируйтесь и повторите email для подтверждения. Данные учебных ролей есть в отчёте.
2. Создайте подборку и ссылку на https://example.org. Откройте короткий адрес /s/код. Заново откройте подборку, чтобы увидеть обновлённый счётчик. Адреса .example в исходном наборе предназначены для проверки JSON.
3. В [Swagger UI](http://127.0.0.1:8003/docs) выполните POST /api/v1/auth/login. Скопируйте data.id в X-User-Id защищённого запроса. Для гостевых методов оставьте заголовок пустым.
4. Проверьте GET /api/v1/links и POST /api/v1/links/by-code/spring/visit. Просмотр не увеличивает счётчик. Переход возвращает originalUrl. Браузерный адрес /s/код делает перенаправление через ту же функцию.
5. У оператора есть POST /api/v1/links/{linkId}/block. Администратор меняет statusCode через PATCH /api/v1/links/{linkId}. При отключённой или заблокированной ссылке попытка перехода возвращает 409.

Для проверки 429 в .env можно временно задать LINKS_PER_MINUTE=2 и перезапустить сервер. Отправьте три запроса к /api/v1/account за минуту. Третий вернёт Retry-After. По умолчанию лимит равен 60 на один IP, действует для маршрутов ЛР №4, включая /s/код.

## Как читать проект

- [routes/links.php](routes/links.php) связывает HTTP-методы с контроллерами и ролями.
- [CheckAccess](app/Http/Middleware/CheckAccess.php) проверяет вход и роль. [RequestLimit](app/Http/Middleware/RequestLimit.php) считает запросы вручную и защищает обновление счётчика блокировкой кэша.
- [LinkInput](app/Http/LinkInput.php) проверяет параметры и тело. [Api](app/Http/Api.php) формирует JSON и проверяет владельца.
- [Контроллеры](app/Http/Controllers) разделены по предметным задачам. Начните с destination в LinkController. Метод cards вычисляет доли по всем статусам. Если переходов нет, доля равна null.
- [Страница](resources/views/links.blade.php), [действия в браузере](public/links.js) и [стили](public/links.css) не требуют сборки. npm устанавливает Swagger UI.
- В MySQL UUID хранятся как CHAR(36), время в UTC. Код old в демонстрационных записях заменён на old1 для соблюдения минимума в четыре символа. Новые коды состоят из семи символов. При расхождении таблицы прав и описания маршрутов используются правила детального REST-контракта.

## Автоматические тесты

Один раз подготовьте отдельную пустую схему в клиенте MySQL из корня проекта

```sql
CREATE DATABASE trpo_test CHARACTER SET utf8mb4;
USE trpo_test;
SOURCE database/sql/02_tables.sql
SOURCE database/sql/03_demo.sql
```

В отдельном окне PowerShell выполните

```powershell
$env:DB_CONNECTION='mysql'
$env:DB_DATABASE='trpo_test'
php vendor/bin/phpunit
```

Изменения тестов откатываются. Без trpo_test проверки сервиса пропускаются. Подробнее в [LinksTest](tests/Feature/LinksTest.php).

## ЛР №3 · Фибоначчи

GET /api/v1/fibonacci?n=10 возвращает {"n":10,"value":"89"}. Допустимы номера 0–91, F(0) = F(1) = 1. Результат в виде строки сохраняет точность. Некорректный ввод даёт HTTP 422. Запись расчёта попадает в storage/logs/laravel.log. Запуск отдельно через `php artisan test --filter=FibonacciTest`.
