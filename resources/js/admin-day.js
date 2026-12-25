const studentView = document.body.classList.contains('lms-role-student');
const panel = document.querySelector('#panel');
const content = document.querySelector('#panel-body');
const rows = [...document.querySelectorAll('#list .row')];
const tabs = document.querySelectorAll('[data-day-filter]');
let request;
let saving = false;
function filter(key) {
    for (const tab of tabs) {
        const active = tab.dataset.dayFilter === key;
        tab.classList.toggle('pink', active);
        tab.classList.toggle('muted', !active);
        tab.setAttribute('aria-pressed', String(active));
    }
    for (const row of rows) row.hidden = key !== 'all' && row.dataset.state !== key;
    document.querySelector('#empty').hidden = rows.some(row => !row.hidden);
    document.querySelector('#list').scrollTop = 0;
}
for (const tab of tabs) tab.onclick = () => filter(tab.dataset.dayFilter);
for (const trigger of document.querySelectorAll('[data-missing],[data-all]')) {
    trigger.onclick = () => {
        filter(trigger.hasAttribute('data-all') ? 'all' : 'missing');
        document.querySelector('#lessons').scrollIntoView({block:'nearest'});
    };
}
function openPanel(title) {
    document.querySelector('#panel-title').textContent = title;
    content.replaceChildren();
    if (!panel.open) panel.showModal();
    panel.scrollTop = 0;
}
panel.querySelector('[data-close]').onclick = () => { if (!saving) panel.close(); };
panel.oncancel = e => { if (saving) e.preventDefault(); };
panel.onclose = () => request?.abort();
function search(term = '') {
    openPanel('授業を検索');
    const field = document.createElement('input');
    field.type = 'search';
    field.placeholder = '科目・教員名・クラス・時限';
    field.setAttribute('aria-label', field.placeholder);
    field.value = term;
    const hits = document.createElement('div');
    content.append(field, hits);
    const normalize = text => text.normalize('NFKC').toLowerCase().replace(/\s/g, '');
    field.oninput = () => {
        hits.replaceChildren();
        for (const row of rows) {
            if (/^\d+時限$/.test(field.value) ? field.value !== row.dataset.period + '時限'
                : !normalize(row.textContent).includes(normalize(field.value))) continue;
            const hit = document.createElement(studentView || row.href ? 'button' : 'p');
            hit.className = 'news';
            hit.textContent = Array.from(row.querySelectorAll('span:not(.mobile-name), small:not(.mobile-name)'))
                .map(el => el.firstChild?.textContent.trim()).filter(Boolean).join('　');
            if (studentView) {
                hit.onclick = () => {
                    panel.close();
                    filter(row.dataset.state);
                    row.focus();
                    row.scrollIntoView({block:'center'});
                };
            } else if (row.href) hit.onclick = () => attendance(row.href);
            hits.append(hit);
        }
        if (!hits.childElementCount) hits.textContent = '該当する授業はありません。';
    };
    field.oninput();
    field.focus();
}
for (const el of document.querySelectorAll('[data-search],[data-find]')) el.onclick = () => search(el.dataset.find);
document.addEventListener('keydown', e => {
    if (!panel.open && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        search();
    }
});
for (const row of rows) {
    if (row.href) row.onclick = e => {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        attendance(row.href);
    };
}
const headers = {'X-LMS-Panel':'attendance','X-Requested-With':'XMLHttpRequest'};
async function attendance(url) {
    openPanel('出欠登録');
    content.textContent = '読み込み中…';
    request = new AbortController();
    const signal = request.signal;
    try {
        const response = await fetch(url, {headers,signal,cache:'no-store',redirect:'error'});
        if (!response.ok) throw new Error();
        const html = await response.text();
        if (signal.aborted) return;
        content.innerHTML = html;
        const form = content.querySelector('form');
        if (!form) return;
        form.querySelector('[data-present]').onclick = () => {
            for (const select of form.querySelectorAll('select')) select.value = 'present';
        };
        form.onsubmit = async event => {
            event.preventDefault();
            if (saving) return;
            saving = true;
            const button = form.querySelector('[type=submit]');
            button.disabled = true;
            button.textContent = '保存中…';
            const alert = form.querySelector('[role=alert]');
            alert.textContent = '';
            try {
                const result = await fetch(form.action, {
                    method:'POST', body:new FormData(form), redirect:'error',
                    headers:{...headers,Accept:'application/json'},
                });
                const data = await result.json();
                if (result.status === 422) {
                    alert.textContent = Object.values(data.errors).flat().join('　');
                    return;
                }
                if (!result.ok || !Number.isInteger(data.saved)) throw new Error();
                try { sessionStorage.setItem('day-saved', String(data.saved)); } catch {}
                location.reload();
            } catch {
                alert.textContent = '保存結果を確認できません。再読み込みして登録状況を確認してください。';
            } finally {
                saving = false;
                button.disabled = false;
                button.textContent = '出欠を保存';
            }
        };
    } catch {
        if (signal.aborted) return;
        content.textContent = '授業を取得できませんでした。';
        const link = document.createElement('a');
        link.href = url;
        link.className = 'link';
        link.textContent = '日別出欠画面を開く';
        content.append(link);
    }
}
try {
    const saved = sessionStorage.getItem('day-saved');
    if (saved && document.querySelector('#saved')) {
        sessionStorage.removeItem('day-saved');
        const message = document.querySelector('#saved');
        message.hidden = false;
        message.textContent = '出欠を' + saved + '件保存しました。';
    }
} catch {}
