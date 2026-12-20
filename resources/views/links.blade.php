<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Коротко — сервис сокращения ссылок</title>
    <link rel="stylesheet" href="/links.css">
    <script src="/links.js" defer></script>
</head>
<body>
<header><nav>
    <a class="brand" href="/"><svg width="36" height="36" viewBox="0 0 36 36" aria-hidden="true">
        <rect width="36" height="36" rx="11" fill="#4345d4"/>
        <path d="M16 12l3-3a6 6 0 0 1 8 8l-4 4M20 24l-3 3a6 6 0 0 1-8-8l4-4M13 23l10-10" stroke="white" stroke-width="2.6" stroke-linecap="round" fill="none"/>
    </svg>Коротко</a>
    <a href="/docs" target="_blank" rel="noopener">Документация API ↗</a>
    <span id="profile"></span>
</nav></header>
<main>
    <p id="notice" role="status" hidden></p>
    {{-- Открыть ссылку может даже гость. Статистика доступна после входа. --}}
    <section id="guest">
        <div class="intro">
            <div class="eyebrow">СЕРВИС СОКРАЩЕНИЯ ССЫЛОК</div>
            <h1>Короткие ссылки.<br><em>Понятные цифры.</em></h1>
            <p>Объединяйте ссылки в подборки и смотрите, какие из них приводят больше посетителей.</p>
            <form id="visit">
                <label for="code">Открыть по короткому коду</label>
                <div class="row"><input id="code" placeholder="Например, spring" required pattern="[a-z0-9]{4,16}"><button>Перейти →</button></div>
            </form>
        </div>
        <section class="panel" id="access"></section>
    </section>
    {{-- Содержимое кабинета зависит от роли. Сервер проверяет права при каждом запросе. --}}
    <section id="office" hidden>
        <div id="tabs" class="row"></div>
        <div id="content"></div>
    </section>
</main>
<dialog id="editor"><form id="editForm">
    <h2 id="editTitle"></h2>
    <div id="fields"></div>
    <p class="error" id="editError"></p>
    <div class="row"><button>Сохранить</button><button type="button" class="light" id="cancel">Отмена</button></div>
</form></dialog>
</body>
</html>
