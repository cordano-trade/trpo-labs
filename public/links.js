// Все страницы обращаются к одному API. Заголовок нужен только после входа.
const $ = id => document.getElementById(id);
let actor, collections, accounts, links, statuses, current, editing;
const roles = {USER:'Пользователь', OPERATOR:'Оператор', ADMIN:'Администратор'};
const titles = {login:'Вход', register:'Регистрация', 'confirm-email':'Подтверждение почты', 'password-reset':'Сброс пароля'};

// Экранируем названия и адреса перед подстановкой в HTML.
function safe(value) {
    const node = document.createElement('span');
    node.textContent = value ?? '';
    return node.innerHTML.replaceAll('"', '&quot;');
}

function notice(text = '', error = false) {
    $('notice').hidden = !text;
    $('notice').textContent = text;
    $('notice').className = error ? 'error' : '';
}

async function api(path, method = 'GET', body) {
    const headers = {Accept:'application/json'};
    if (sessionStorage.id) headers['X-User-Id'] = sessionStorage.id;
    if (body) headers['Content-Type'] = 'application/json';
    const response = await fetch('/api/v1/' + path, {method, headers, body:JSON.stringify(body)});
    const result = await response.json();
    if (!response.ok) {
        if (response.status === 401 && sessionStorage.id) exit();
        const field = result.error.details?.[0]?.field;
        throw Error(result.error.message + (field ? ' (' + field + ')' : ''));
    }
    return result.data;
}

function button(action, text, id = '', style = 'light') {
    return `<button type="button" class="${style}" data-action="${action}" data-id="${id}">${text}</button>`;
}
function field(name, label, value = '', type = 'text', required = true) {
    return `<label>${label}<input name="${name}" type="${type}" value="${safe(value)}" ${required ? 'required' : ''}></label>`;
}

// Пользователь подтверждает адрес повторным вводом email, как указано в ТЗ.
function access(mode = 'login', email = '') {
    const password = mode === 'password-reset' ? 'newPassword' : 'password';
    $('access').innerHTML = `<h2>${titles[mode]}</h2><form>
        ${mode === 'register' ? field('fullName','ФИО') : ''}
        ${field('email','Электронная почта',email,'email')}
        ${mode === 'confirm-email' ? '' : field(password,mode === 'login' ? 'Пароль' : 'Пароль · 8–128 символов, буква и цифра','','password')}
        <button>${mode === 'login' ? 'Войти' : 'Продолжить'}</button></form>
        <div class="row">${Object.keys(titles).filter(key => key !== mode)
            .map(key => button(key,titles[key],'','text')).join('')}</div>`;
    $('access').querySelector('form').onsubmit = async e => {
        e.preventDefault();
        const data = Object.fromEntries(new FormData(e.target));
        try {
            const result = await api('auth/' + mode, 'POST', data);
            if (mode === 'login') {
                sessionStorage.id = result.id;
                await openOffice();
            } else if (mode === 'register') {
                access('confirm-email',data.email);
                notice('Для входа подтвердите email. На учебном стенде письмо не отправляется.');
            } else {
                access('login', data.email);
                notice('Готово, теперь можно войти.');
            }
        } catch (error) { notice(error.message,true); }
    };
}

function exit() {
    sessionStorage.removeItem('id');
    // При смене роли убираем карточки предыдущего пользователя.
    $('content').replaceChildren();
    $('tabs').replaceChildren();
    actor = current = null;
    accounts = collections = links = [];
    $('editor').close();
    $('office').hidden = true;
    $('guest').hidden = false;
    $('profile').innerHTML = '';
    access();
}
async function openOffice() {
    actor = await api('account');
    statuses = await api('link-statuses');
    $('profile').innerHTML = safe(actor.displayName) + ' · ' + roles[actor.role] + button('logout','Выйти');
    $('tabs').innerHTML = button('home','Подборки') + (actor.role === 'USER' ? '' : button('people','Учётные записи'));
    $('office').hidden = false;
    $('guest').hidden = true;
    await showCollections();
}

// Статистику вычисляет сервер. После изменений заново запрашиваем актуальные числа.
function render(title, tools, cards) {
    $('content').innerHTML = `<div class="bar"><h2>${safe(title)}</h2>${tools}</div>
        <div class="grid">${cards.join('') || '<p>Здесь пока пусто.</p>'}</div>`;
}
async function showCollections() {
    const userId = actor.id;
    current = null;
    const list = await api('collections');
    if (actor?.id !== userId) return;
    const owners = actor.role === 'USER' ? [] : await api('users');
    if (actor?.id !== userId) return;
    collections = list;
    accounts = owners;
    render('Подборки ссылок', actor.role === 'USER' ? button('collection','+ Создать подборку','','') : '',
        collections.map(c => `<article class="card">
        <h3>${safe(c.title)}</h3><span class="muted">${safe(c.description)}</span>
        ${actor.role === 'USER' ? '' : `<small>Владелец · ${safe(accounts.find(a => a.id === c.ownerId)?.displayName)}</small>`}
        <div><span class="stat">${c.clickSum}</span> переходов</div>
        <div class="row">${button('open','Открыть →',c.id)}
        ${actor.role === 'OPERATOR' ? '' : button('collection','Изменить',c.id,'text') + button('removeSet','Удалить',c.id,'text danger')}</div></article>`));
}
async function showLinks(id) {
    current = collections.find(c => c.id === id);
    const list = await api('links?collectionId=' + id);
    if (current?.id !== id) return;
    links = list;
    render(current.title,actor.role === 'USER' ? button('link','+ Сократить ссылку','','') : '',links.map(l => {
        const blocked = l.statusCode === 'BLOCKED';
        const status = statuses.find(s => s.code === l.statusCode).title;
        const url = location.origin + '/s/' + l.code;
        let tools = button('copy','Копировать',l.id);
        if (actor.role === 'OPERATOR') tools += button('block',blocked ? 'Разблокировать' : 'Заблокировать',l.id,'text');
        else if (!blocked || actor.role === 'ADMIN') tools += button('link','Изменить',l.id,'text') + button('removeLink','Удалить',l.id,'text danger');
        return `<article class="card"><div><span class="tag ${l.statusCode}">${status}</span></div>
            <h3>${safe(l.title || l.code)}</h3><small>${safe(l.originalUrl)}</small>
            <a href="${url}" target="_blank" rel="noopener">${url}</a>
            <p><b class="stat">${l.clickCount}</b> переходов · доля ${l.share === null ? '—' : l.share + '%'}</p>
            <div class="row">${tools}</div></article>`;
    }));
}
async function people() {
    const userId = actor.id;
    const list = await api('users');
    if (actor?.id !== userId) return;
    accounts = list;
    render('Учётные записи', actor.role === 'ADMIN' ? button('operator','+ Добавить оператора','','') : '',accounts.map(u =>
        `<article class="card"><small>${roles[u.role]} ${u.isBlocked ? '· Заблокирован' : ''}</small>
        <h3>${safe(u.displayName)}</h3><span>${safe(u.email)}</span>
        <div class="row">${u.role === 'USER' ? button('name','Изменить имя',u.id) : ''}
        ${u.role === 'OPERATOR' && actor.role === 'ADMIN' ? button('operator','Изменить',u.id) + button('lock',u.isBlocked?'Разблокировать':'Заблокировать',u.id,'text') : ''}</div></article>`));
}

// Одна форма обслуживает создание и редактирование. Для PATCH отправляем изменяемые поля.
function edit(kind,id) {
    editing = {kind,id};
    const title = id ? 'Изменить' : 'Создать';
    let fields;
    if (kind === 'collection') {
        const c = collections.find(item => item.id === id);
        fields = field('title','Название',c?.title) + field('description','Описание',c?.description,'text',false);
    } else if (kind === 'link') {
        const l = links.find(item => item.id === id);
        fields = field('originalUrl','Исходная ссылка',l?.originalUrl,'url') + field('title','Заголовок',l?.title,'text',false);
        if (l) fields += `<label>Статус<select name="statusCode">${statuses
            .filter(s => actor.role === 'ADMIN' || s.code !== 'BLOCKED')
            .map(s => `<option value="${s.code}" ${l.statusCode === s.code ? 'selected' : ''}>${s.title}</option>`).join('')}</select></label>`;
    } else {
        const u = accounts.find(item => item.id === id);
        fields = kind === 'name' ? field('displayName','Отображаемое имя',u.displayName) :
            field('fullName','ФИО',u?.fullName) + field('email','Email',u?.email,'email') +
            field('password',id ? 'Новый пароль (необязательно)' : 'Пароль','','password',!id);
    }
    $('editTitle').textContent = title + ' ' + ({collection:'подборку',link:'ссылку',name:'имя',operator:'оператора'})[kind];
    $('fields').innerHTML = fields;
    $('editError').textContent = '';
    $('editor').showModal();
}
$('editForm').onsubmit = async e => {
    e.preventDefault();
    const {kind,id} = editing;
    const data = Object.fromEntries(new FormData(e.target));
    const path = {collection:'collections',link:'links',name:'users',operator:'users'}[kind];
    if (kind === 'link' && !id) data.collectionId = current.id;
    if (kind === 'operator' && !id) data.role = 'OPERATOR';
    if (data.password === '') delete data.password;
    if (data.description === '') data.description = null;
    if (kind === 'link' && !data.title) data.title = null;
    try {
        await api(path + (id ? '/' + id : ''), id ? 'PATCH' : 'POST',data);
        $('editor').close();
        if (kind === 'link') await showLinks(current.id);
        else if (kind === 'collection') await showCollections();
        else await people();
    } catch (error) {
        if ($('editor').open) $('editError').textContent = error.message;
        else notice(error.message,true);
    }
};

// Кнопки передают действие и идентификатор. Права независимо проверяет сервер.
document.addEventListener('click',async e => {
    const {action,id} = e.target.dataset;
    if (!action) return;
    notice();
    try {
        if (titles[action]) access(action);
        if (action === 'logout') { await api('auth/logout','POST'); exit(); }
        if (action === 'home') await showCollections();
        if (action === 'open') await showLinks(id);
        if (action === 'people') await people();
        if (['link','collection','name','operator'].includes(action)) edit(action,id);
        if (action === 'copy') {
            await navigator.clipboard.writeText(location.origin + '/s/' + links.find(l => l.id === id).code);
            notice('Короткая ссылка скопирована.');
        }
        if (action === 'block') {
            const blocked = links.find(l => l.id === id).statusCode !== 'BLOCKED';
            await api('links/' + id + '/block','POST',{blocked});
            await showLinks(current.id);
        }
        if (action === 'lock') {
            await api('users/' + id,'PATCH',{isBlocked:!accounts.find(u => u.id === id).isBlocked});
            await people();
        }
        if (action === 'removeLink' && confirm('Удалить ссылку?')) {
            await api('links/' + id,'DELETE');
            await showLinks(current.id);
        }
        if (action === 'removeSet' && confirm('Удалить подборку вместе со всеми ссылками?')) {
            await api('collections/' + id,'DELETE');
            await showCollections();
        }
    } catch (error) { notice(error.message,true); }
});
$('cancel').onclick = () => $('editor').close();
$('visit').onsubmit = async e => {
    e.preventDefault();
    try {
        const result = await api('links/by-code/' + $('code').value + '/visit','POST');
        location.assign(result.originalUrl);
    } catch (error) { notice(error.message,true); }
};
access();
if (sessionStorage.id) openOffice().catch(error => notice(error.message,true));
