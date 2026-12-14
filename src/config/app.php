<?php
// config/app.php — настройки приложения. Файл возвращает массив.

return [
    'name'         => 'Бронирование рабочих мест',   // название системы
    'debug'        => true,               // true — в ответе 500 показывается текст ошибки (только при разработке!)
    'token_ttl'    => 7200,               // срок жизни токена входа, секунд (2 часа)
    'cors_origins' => [],                 // адреса клиентов с ДРУГОГО origin, которым разрешён доступ к API
                                          // (пример: ['http://localhost:5500']); для клиента с того же адреса не нужно

    // Подключение к PostgreSQL. Значения можно переопределить переменными окружения, например:
    //   DB_PORT=5433 php -S localhost:8000 -t public
    // (в рабочей системе пароль хранится не в коде, а в переменных окружения или в файле .env вне репозитория)
    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('DB_PORT') ?: 5432),
        'name'     => getenv('DB_NAME') ?: 'office_booking14',
        'user'     => getenv('DB_USER') ?: 'postgres',
        'password' => getenv('DB_PASSWORD') ?: 'secret',
    ],

    // Кеш в Redis. CACHE_ENABLED=0 выключает кеш целиком (приложение работает как в лабораторной работе №9).
    'cache' => [
        'enabled' => getenv('CACHE_ENABLED') !== '0',
        'host'    => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port'    => (int) (getenv('REDIS_PORT') ?: 6379),
        'prefix'  => 'office_booking14:',          // все ключи приложения начинаются с этого префикса
        'timeout' => 0.5,                 // секунд на подключение: недоступный Redis не должен «вешать» приложение
    ],

    // Очередь фоновых задач в Redis (лабораторная работа №11). Redis тот же, что и для кеша, но очередь не зависит от кеша:
    // CACHE_ENABLED=0 очередь не выключает. Значения можно переопределить переменными окружения.
    'queue' => [
        'mode'           => getenv('QUEUE_MODE') ?: 'async',            // async — через очередь; sync — выполнить сразу в запросе (для сравнения)
        'host'           => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port'           => (int) (getenv('REDIS_PORT') ?: 6379),
        'prefix'         => 'office_booking14:',                                 // ключи очереди: office_booking14:queue:default и т. д.
        'timeout'        => 0.5,                                        // секунд на подключение
        'read_timeout'   => 10,                                         // секунд ожидания ответа Redis (должно быть больше времени ожидания задачи в reserve)
        'max_attempts'   => (int) (getenv('QUEUE_MAX_ATTEMPTS') ?: 3),  // сколько раз пробовать выполнить задачу, прежде чем отказаться
        'backoff'        => (int) (getenv('QUEUE_BACKOFF') ?: 2),       // пауза перед повтором: 2 с, 4 с, 8 с... (0 — повторять сразу)
        'notify_seconds' => (int) (getenv('NOTIFY_SECONDS') ?: 2),      // «отправка письма» занимает столько секунд (имитация медленной операции)
        'report_seconds' => (int) (getenv('REPORT_SECONDS') ?: 2),      // «построение отчёта» занимает столько секунд
    ],

    // Полнотекстовый поиск в OpenSearch (лабораторная работа №13). SEARCH_ENABLED=0 выключает OpenSearch целиком:
    // поиск продолжит работать через PostgreSQL (упрощённо). Адрес и порт можно переопределить переменными окружения.
    'search' => [
        'enabled'         => getenv('SEARCH_ENABLED') !== '0',
        'url'             => rtrim(getenv('OPENSEARCH_URL') ?: 'http://127.0.0.1:' . (getenv('OPENSEARCH_PORT') ?: '9200'), '/'),
        'index'           => 'bookings',     // имя ПСЕВДОНИМА (alias): приложение всегда обращается к нему, а сами индексы называются bookings_v<время>
        'connect_timeout' => 1,           // секунд на подключение: недоступный OpenSearch не должен «вешать» запрос
        'timeout'         => 10,          // секунд на выполнение запроса
    ],

    // Аналитическое хранилище ClickHouse (лабораторная работа №14). CLICKHOUSE_ENABLED=0 отключает выгрузку событий:
    // приложение работает как раньше, журнал остаётся только в PostgreSQL. Адрес и порт можно переопределить переменными окружения.
    'clickhouse' => [
        'enabled'         => getenv('CLICKHOUSE_ENABLED') !== '0',
        'url'             => rtrim(getenv('CLICKHOUSE_URL') ?: 'http://127.0.0.1:' . (getenv('CLICKHOUSE_PORT') ?: '8123'), '/'),
        'database'        => 'analytics',
        'user'            => getenv('CLICKHOUSE_USER') ?: 'app',
        'password'        => getenv('CLICKHOUSE_PASSWORD') ?: 'secret',
        'connect_timeout' => 1,           // секунд на подключение: недоступный ClickHouse не должен «вешать» запрос
        'timeout'         => 60,          // секунд на выполнение запроса (аналитические запросы бывают долгими)
        'export_batch'    => 5000,        // сколько событий переносится за один раз (одна вставка в ClickHouse)
    ],
];
