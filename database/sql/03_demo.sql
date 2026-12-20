-- Учебные записи из ТЗ. Начальное состояние всех сеансов — выход.
SET NAMES utf8mb4;
START TRANSACTION;
INSERT INTO accounts (id, email, password_hash, role, full_name, display_name, email_confirmed, is_blocked) VALUES
    ('11111111-1111-4111-8111-111111111101', 'admin@links.example', '$2b$10$ok7irvFDkgrdDFeB9DHdbeQ6f/uTAIUvoU/fvILW37/gzuO3OP2ay', 'ADMIN', 'Админов Пётр Сергеевич', 'Админов Пётр Сергеевич', TRUE, FALSE),
    ('22222222-2222-4222-8222-222222222201', 'operator@links.example', '$2b$10$XWrJ1mHe2Jyh1/aNBEEkee8Vvr944DvVZH4X7GfLypZYRsUV7gaCm', 'OPERATOR', 'Соколова Мария Игоревна', 'Соколова Мария', TRUE, FALSE),
    ('22222222-2222-4222-8222-222222222202', 'blocked.operator@links.example', '$2b$10$XWrJ1mHe2Jyh1/aNBEEkee8Vvr944DvVZH4X7GfLypZYRsUV7gaCm', 'OPERATOR', 'Орлов Игорь Павлович', 'Орлов Игорь Павлович', TRUE, TRUE),
    ('44444444-4444-4444-8444-444444444403', 'ivanov@links.example', '$2b$10$E77HSaO6SoVmiaFhrjri4.iows7exX/iOhc8hPZl23A15flttLlmi', 'USER', 'Иванов Иван Иванович', 'Иван Иванов', TRUE, FALSE),
    ('44444444-4444-4444-8444-444444444404', 'petrova@links.example', '$2b$10$E77HSaO6SoVmiaFhrjri4.iows7exX/iOhc8hPZl23A15flttLlmi', 'USER', 'Петрова Анна Сергеевна', 'Анна Петрова', TRUE, FALSE),
    ('55555555-5555-4555-8555-555555555501', 'new.user@links.example', '$2b$10$E77HSaO6SoVmiaFhrjri4.iows7exX/iOhc8hPZl23A15flttLlmi', 'USER', 'Новиков Павел Андреевич', 'Новиков Павел Андреевич', FALSE, FALSE);

INSERT INTO link_statuses (id, code, title, sort_order) VALUES
    ('cccccccc-cccc-4ccc-8ccc-ccccccccccc1', 'ACTIVE', 'Активна', '1'),
    ('cccccccc-cccc-4ccc-8ccc-ccccccccccc2', 'DISABLED', 'Отключена', '2'),
    ('cccccccc-cccc-4ccc-8ccc-ccccccccccc3', 'BLOCKED', 'Заблокирована', '3');

INSERT INTO collections (id, owner_id, title, description, created_at) VALUES
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', '44444444-4444-4444-8444-444444444403', 'Весенняя кампания', 'Короткие ссылки для рассылки и баннеров', '2026-03-01 10:00:00'),
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2', '44444444-4444-4444-8444-444444444403', 'Каталог товаров', NULL, '2026-03-10 12:00:00'),
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3', '44444444-4444-4444-8444-444444444404', 'Запуск блога', 'Ссылки из первой статьи', '2026-04-02 09:30:00');

-- old из примера дополнен до old1, чтобы выполнить ограничение в 4–16 символов.
INSERT INTO short_links (id, code, title, collection_id, original_url, status_code, click_count, created_at) VALUES
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb1', 'spring', 'Весенняя подборка', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'https://shop.example/spring', 'ACTIVE', '10', '2026-03-01 10:05:00'),
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb2', 'sale', 'Распродажа', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'https://shop.example/sale', 'ACTIVE', '10', '2026-03-01 10:05:00'),
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb3', 'spam', NULL, 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'https://spam.example/prize', 'BLOCKED', '1', '2026-03-01 10:05:00'),
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb4', 'catalog', 'Каталог', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2', 'https://shop.example/catalog', 'DISABLED', '4', '2026-03-10 10:05:00'),
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb5', 'blog', 'Первая статья', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3', 'https://blog.example/start', 'ACTIVE', '7', '2026-04-02 10:05:00'),
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbb6', 'old1', 'Старый анонс', 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa3', 'https://blog.example/old', 'DISABLED', '0', '2026-04-02 10:05:00');

COMMIT;
