-- Скрипт запускается в выбранной базе. Сначала создаём родительские таблицы.
SET NAMES utf8mb4;
CREATE TABLE accounts (
    id CHAR(36) PRIMARY KEY DEFAULT (UUID()),
    email VARCHAR(320) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(200) NOT NULL CHECK (TRIM(full_name) <> ''),
    display_name VARCHAR(200) NOT NULL CHECK (TRIM(display_name) <> ''),
    role VARCHAR(16) NOT NULL CHECK (role IN ('USER','OPERATOR','ADMIN')),
    email_confirmed BOOLEAN NOT NULL DEFAULT FALSE,
    is_logged_in BOOLEAN NOT NULL DEFAULT FALSE,
    is_blocked BOOLEAN NOT NULL DEFAULT FALSE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (CAST(email AS BINARY) = CAST(LOWER(email) AS BINARY)),
    CHECK (NOT is_logged_in OR (email_confirmed AND NOT is_blocked))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE link_statuses (
    id CHAR(36) PRIMARY KEY DEFAULT (UUID()),
    code VARCHAR(16) COLLATE utf8mb4_bin NOT NULL UNIQUE,
    title VARCHAR(100) NOT NULL UNIQUE,
    sort_order SMALLINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Удалять владельца, пока у него есть подборки, нельзя.
CREATE TABLE collections (
    id CHAR(36) PRIMARY KEY DEFAULT (UUID()),
    owner_id CHAR(36) NOT NULL,
    title VARCHAR(200) NOT NULL CHECK (TRIM(title) <> ''),
    description VARCHAR(500),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Доли считаем при чтении. После удаления ссылки их не нужно обновлять вручную.
CREATE TABLE short_links (
    id CHAR(36) PRIMARY KEY DEFAULT (UUID()),
    collection_id CHAR(36) NOT NULL,
    code VARCHAR(16) COLLATE utf8mb4_bin NOT NULL UNIQUE,
    original_url TEXT NOT NULL,
    title VARCHAR(200),
    status_code VARCHAR(16) COLLATE utf8mb4_bin NOT NULL DEFAULT 'ACTIVE',
    click_count INT NOT NULL DEFAULT 0 CHECK (click_count >= 0),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (REGEXP_LIKE(code, '^[a-z0-9]{4,16}$', 'c')),
    CHECK (CHAR_LENGTH(original_url) <= 2048 AND original_url REGEXP '^https?://.+'),
    FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE,
    FOREIGN KEY (status_code) REFERENCES link_statuses(code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Время изменения выставляет сама БД, в том числе для обновлений вне Laravel.
CREATE TRIGGER accounts_updated BEFORE UPDATE ON accounts
FOR EACH ROW SET NEW.updated_at = UTC_TIMESTAMP();
CREATE TRIGGER collections_updated BEFORE UPDATE ON collections
FOR EACH ROW SET NEW.updated_at = UTC_TIMESTAMP();
CREATE TRIGGER links_updated BEFORE UPDATE ON short_links
FOR EACH ROW SET NEW.updated_at = UTC_TIMESTAMP();
