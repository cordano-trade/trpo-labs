-- Скрипт запускается в выбранной базе. Сначала создаём родительские таблицы.

CREATE TABLE accounts (
    id CHAR(36) PRIMARY KEY,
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
    CHECK (email = lower(email)),
    CHECK (NOT is_logged_in OR (email_confirmed AND NOT is_blocked))
);

CREATE TABLE link_statuses (
    id CHAR(36) PRIMARY KEY,
    code VARCHAR(16) NOT NULL UNIQUE,
    title VARCHAR(100) NOT NULL UNIQUE,
    sort_order SMALLINT NOT NULL
);

-- Удалять владельца, пока у него есть подборки, нельзя.
CREATE TABLE collections (
    id CHAR(36) PRIMARY KEY,
    owner_id CHAR(36) NOT NULL,
    title VARCHAR(200) NOT NULL CHECK (TRIM(title) <> ''),
    description VARCHAR(500),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES accounts(id) ON DELETE RESTRICT
);

-- Доли считаем при чтении. После удаления ссылки их не нужно обновлять вручную.
CREATE TABLE short_links (
    id CHAR(36) PRIMARY KEY,
    collection_id CHAR(36) NOT NULL,
    code VARCHAR(16) NOT NULL UNIQUE,
    original_url TEXT NOT NULL,
    title VARCHAR(200),
    status_code VARCHAR(16) NOT NULL DEFAULT 'ACTIVE',
    click_count INT NOT NULL DEFAULT 0 CHECK (click_count >= 0),
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHECK (length(code) BETWEEN 4 AND 16 AND code NOT GLOB '*[^a-z0-9]*'),
    CHECK (length(original_url) <= 2048 AND (original_url LIKE 'http://_%' OR original_url LIKE 'https://_%')),
    FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE,
    FOREIGN KEY (status_code) REFERENCES link_statuses(code)
);

CREATE TRIGGER accounts_time AFTER UPDATE ON accounts
BEGIN UPDATE accounts SET updated_at=CURRENT_TIMESTAMP WHERE id=NEW.id; END;
CREATE TRIGGER collections_time AFTER UPDATE ON collections
BEGIN UPDATE collections SET updated_at=CURRENT_TIMESTAMP WHERE id=NEW.id; END;
CREATE TRIGGER short_links_time AFTER UPDATE ON short_links
BEGIN UPDATE short_links SET updated_at=CURRENT_TIMESTAMP WHERE id=NEW.id; END;
