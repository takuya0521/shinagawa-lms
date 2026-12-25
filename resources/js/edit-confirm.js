// Capture before page-specific handlers (including the dashboard's asynchronous attendance form).
const clean = text => (text || '').replace(/\s+/g, ' ').trim();
const approved = new WeakSet();
const fields = form => Array.from(form.elements).filter(el =>
    el.name && ['INPUT','TEXTAREA','SELECT'].includes(el.tagName) && el.type !== 'hidden');
const fieldNames = {
    target_values: '公開対象', teacher_id: '担当教員', correction_reason: '修正理由',
    text: 'メッセージ', starred: 'スター', all_day: '終日', create_meet: 'Meet を作成',
    is_important: '重要なお知らせ', send_updates: '通知', parent_id: '移動先',
};
function formHasAccountFields(form) {
    return form.elements.namedItem('student_status') || form.elements.namedItem('teacher_status');
}
function fieldLabel(el) {
    if (el.ariaLabel) return el.ariaLabel;
    if (el.name === 'status' && formHasAccountFields(el.form)) return 'アカウント利用状態';
    const label = el.labels?.[0]?.cloneNode(true);
    label?.querySelectorAll('select,textarea,input,button,svg').forEach(child => child.remove());
    return clean(label?.textContent).replace(/\s*[*＊]$/, '') || fieldNames[el.name] || el.placeholder || el.name;
}
function display(el, initial) {
    if (initial && el.hasAttribute('data-original')) return el.dataset.original;
    if (el.tagName === 'SELECT') {
        const options = Array.from(el.options);
        const selected = initial ? options.findLast(opt => opt.defaultSelected) || options.find(opt => !opt.disabled)
            : el.selectedOptions[0];
        return selected?.value ? clean(selected.textContent) : '';
    }
    if (el.type === 'checkbox') return (initial ? el.defaultChecked : el.checked) ? 'あり' : 'なし';
    return initial ? el.defaultValue : el.value;
}
function compare(form, original) {
    const rows = [];
    const add = (name, before, after) => rows.push({name,before,after,changed:before !== after});
    const status = form.querySelector('input[data-person]');
    if (status) {
        const stop = status.value === 'suspended';
        add(status.dataset.person + 'の利用状態', stop ? '利用中' : '利用停止', stop ? '利用停止' : '利用中');
    }
    const publish = form.querySelector('input[name=published]');
    if (publish) add('公開設定', publish.value === '1' ? '非公開' : '公開', publish.value === '1' ? '公開' : '非公開');
    const targets = f => Array.from(f.querySelectorAll('[name="target_values[]"]'));
    if (targets(form).length) {
        add('公開対象', targets(original).filter(el => el.defaultChecked).map(fieldLabel).join('、'),
            targets(form).filter(el => el.checked).map(fieldLabel).join('、'));
    }
    const evaluations = form.querySelectorAll('[data-student][data-result]');
    const originals = new Map(fields(original).map(el => [el.name,el]));
    for (const el of fields(form)) {
        if (el.disabled || el.closest('[hidden]') || el.name === 'target_values[]') continue;
        if (/password/i.test(el.name) || el.type === 'password') {
            if (el.name === 'password' && el.value) add('パスワード','設定済み','変更する');
            continue;
        }
        if (el.name === 'status' && evaluations.length) {
            for (const row of evaluations) add(row.dataset.student + 'さんの評価状態',row.dataset.result,display(el,false));
            continue;
        }
        const originalField = originals.get(el.name) || el;
        const before = display(originalField,true);
        const after = display(el,false);
        if (el.tagName === 'SELECT' && before === after && !el.hasAttribute('data-original')) {
            const options = Array.from(originalField.options);
            const first = options.findLast(opt => opt.defaultSelected) || options.find(opt => !opt.disabled);
            if (first && first.value !== el.value) {
                add(fieldLabel(el), before + '（' + first.value + '）', after + '（' + el.value + '）');
                continue;
            }
        }
        add(fieldLabel(el),before,after);
    }
    return rows;
}

// A validation redirect may prefill rejected input. Compare against a fresh copy of the edit form.
async function baseline(form) {
    if (!document.body.hasAttribute('data-retry-edit') || form.querySelector('[data-original]') ||
        form.querySelector('[name=current_password]') || !form.closest('main')) return form;
    const response = await fetch(location.href, {cache:'no-store',redirect:'error'});
    if (!response.ok) throw Error();
    const template = document.createElement('template');
    template.innerHTML = await response.text();
    const match = Array.from(template.content.querySelectorAll('form')).find(f =>
        f.getAttribute('action') === form.getAttribute('action') && f.elements._method?.value === form.elements._method.value);
    if (!match) throw Error();
    return match;
}

function registrationRows(form) {
    const rows = [];
    const add = (name, after) => rows.push({name, after});
    const scope = form.elements.namedItem('scope_type')?.value;
    for (const el of fields(form)) {
        if (el.matches(':disabled') || el.closest('[hidden]')) continue;
        if (/password/i.test(el.name) || el.type === 'password') {
            if (el.name === 'password') add('パスワード', el.value ? '入力済み' : '未入力');
            continue;
        }
        if (el.name.endsWith('_scope_id') && el.name !== scope + '_scope_id') continue;
        if (el.name === 'target_values[]') continue;
        if (el.name === 'is_important') {
            add('重要なお知らせ', el.checked ? '表示する' : '表示しない');
            continue;
        }
        if (el.name === 'course_id' && el.selectedOptions?.[0]?.dataset.info) {
            const course = el.selectedOptions[0].dataset;
            add('授業', course.name);
            add('クラス', course.class);
            add('担当教員', course.teacher);
            continue;
        }
        const value = display(el, false);
        add(fieldLabel(el), el.type === 'datetime-local' ? value.replace('T', ' ') : value);
    }
    const targets = Array.from(form.querySelectorAll('[name="target_values[]"]:enabled'));
    if (targets.length) add('公開対象', targets.filter(el => el.checked).map(fieldLabel).join('、'));
    return rows;
}

function review(form, submitter, original) {
    const deleting = form.hasAttribute('data-delete-review');
    const creating = form.hasAttribute('data-registration-review');
    const readRows = () => deleting
        ? Object.entries(JSON.parse(form.dataset.deleteReview)).map(([name, after]) => ({name, after}))
        : creating ? registrationRows(form) : compare(form, original);
    const rows = readRows();
    const dialog = document.createElement('dialog');
    dialog.id = 'edit-confirm';
    dialog.setAttribute('aria-labelledby','edit-confirm-title');
    dialog.setAttribute('aria-describedby','edit-summary');
    dialog.innerHTML = `<header><h2 id="edit-confirm-title">変更内容の確認</h2><p id="edit-summary"></p></header>
        <div class="tt-scroll"><table aria-label="変更内容の比較">
        <thead><tr><th scope="col">項目</th><th scope="col">変更前</th><th scope="col">変更後</th></tr></thead>
        <tbody></tbody></table></div>
        <footer><button type="button" autofocus>編集に戻る</button><button type="button">この内容で更新</button></footer>`;
    const changes = rows.filter(row => row.changed);
    const summary = dialog.querySelector('p');
    summary.textContent = changes.length ? changes.length + '項目が変わります。変更後の内容をご確認ください。' : '変更された項目はありません。';
    if (creating || deleting) {
        dialog.className = 'registration-review';
        dialog.querySelector('h2').textContent = '登録内容の確認';
        summary.textContent = '内容をご確認のうえ、「この内容で登録」を押してください。';
        dialog.querySelector('table').setAttribute('aria-label', '登録内容');
        dialog.querySelector('thead tr').deleteCell(1);
        dialog.querySelector('thead th:last-child').textContent = '登録内容';
    }
    if (deleting) {
        dialog.classList.add('delete-review');
        dialog.querySelector('h2').textContent = '削除対象の確認';
        summary.textContent = form.dataset.deleteWarning || '以下の対象を削除しますか？';
        dialog.querySelector('table').setAttribute('aria-label', '削除対象');
        dialog.querySelector('thead th:last-child').textContent = '削除対象';
    }
    const body = dialog.querySelector('tbody');
    const bulk = form.querySelector('[name^="records["],[name^="evaluations["]');
    const visible = bulk && changes.length ? changes : rows;
    for (const item of visible) {
        const row = body.insertRow();
        const th = document.createElement('th');
        th.scope = 'row';
        th.textContent = item.name;
        row.append(th);
        if (!creating && !deleting) row.insertCell().textContent = item.before || '未設定';
        row.insertCell().textContent = item.after || '未設定';
        if (item.changed) {
            row.className = 'changed';
            th.append(Object.assign(document.createElement('span'),{textContent:'変更'}));
        }
    }
    const [back, save] = dialog.querySelectorAll('button');
    back.onclick = () => dialog.close();
    if (creating || deleting) {
        back.textContent = deleting ? 'キャンセル' : '入力に戻る';
        save.textContent = deleting ? '削除する' : 'この内容で登録';
    }
    save.disabled = !creating && !deleting && !changes.length;
    save.onclick = () => {
        save.disabled = true;
        dialog.close();
        // Autofill or a background refresh can change values while the dialog is open.
        if (JSON.stringify(rows) !== JSON.stringify(readRows())) {
            dialog.remove();
            review(form, submitter, original);
            return;
        }
        approved.add(form);
        try { form.requestSubmit(submitter || undefined); } finally { approved.delete(form); }
    };
    dialog.onclose = () => dialog.remove();
    document.body.append(dialog);
    dialog.showModal();
}

let loading = false;
document.addEventListener('submit', async event => {
    const form = event.target;
    const deleting = form.hasAttribute('data-delete-review');
    const creating = form.hasAttribute('data-registration-review');
    const editing = ['PUT','PATCH'].includes(form.elements?._method?.value) && !form.querySelector('#tt-edit');
    if ((!creating && !deleting && !editing) || approved.has(form)) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (loading || document.getElementById('edit-confirm')) return;
    loading = true;
    try {
        const original = creating || deleting ? form : await baseline(form);
        if (form.isConnected) review(form,event.submitter,original);
    } catch {
        window.alert(deleting ? '削除対象を確認できません。画面を再読み込みしてください。' : creating ? '登録内容を表示できません。入力内容を確認してください。' : '変更前の情報を確認できません。入力内容を控えてから画面を再読み込みしてください。');
    } finally {
        loading = false;
    }
}, true);
