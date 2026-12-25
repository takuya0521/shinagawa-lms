const byId = id => document.getElementById(id);
const filter = byId('tt-filter');
if (filter) {
    const groups = JSON.parse(filter.dataset.groups);
    const room = byId('class_group_id');
    function narrow(change) {
        const y = byId('academic_year').value;
        const g = byId('grade').value;
        const ids = groups.filter(([year, grade]) => (!y || year == y) && (!g || grade == g)).map(row => String(row[2]));
        for (const opt of room.options) {
            opt.hidden = !!opt.value && ids.length > 0 && !ids.includes(opt.value) && (change || !opt.selected);
        }
        if (change && room.selectedOptions[0]?.hidden) room.value = ids[0] || '';
    }
    narrow(false);
    filter.addEventListener('change', event => {
        if (!event.target.matches('select')) return;
        if (event.target !== room) narrow(true);
        filter.requestSubmit();
    });
    byId('tt-more').onclick = event => {
        const box = byId('tt-extra');
        box.hidden = !box.hidden;
        event.currentTarget.setAttribute('aria-expanded', String(!box.hidden));
        if (!box.hidden) byId('keyword').focus();
    };
    const grid = filter.parentElement.querySelector('.tt-grid');
    if (grid) {
        const days = filter.parentElement.querySelector('.tt-days');
        function pick(day) {
            for (const button of days.children) button.setAttribute('aria-pressed', String(button.dataset.pick === day));
            grid.querySelectorAll('[data-day]').forEach(cell => cell.classList.toggle('chosen', cell.dataset.day === day));
        }
        pick('1');
        days.onclick = e => { if (e.target.dataset.pick) pick(e.target.dataset.pick); };
        let source;
        grid.ondragstart = e => {
            source = e.target.closest('.tt-slot');
            if (!source) return;
            e.dataTransfer.setData('text/plain', source.href);
        };
        grid.ondragover = e => {
            if (source && e.target.closest('.tt-empty')) {
                e.preventDefault();
                e.target.closest('.tt-empty').classList.add('over');
            }
        };
        grid.ondragleave = e => e.target.closest('.tt-empty')?.classList.remove('over');
        grid.ondragend = () => { source = null; grid.querySelectorAll('.over').forEach(el => el.classList.remove('over')); };
        grid.ondrop = e => {
            e.preventDefault();
            const dest = e.target.closest('.tt-empty');
            if (!source || !dest) return;
            const pos = new URL(dest.href).searchParams;
            const url = new URL(source.href);
            url.searchParams.set('move_day', pos.get('day_of_week'));
            url.searchParams.set('move_period', pos.get('period_no'));
            location.assign(url);
        };
    }
}

const editor = byId('tt-edit');
if (editor) {
    const form = editor.closest('form');
    const course = byId('course_id');
    const prefix = [...course.querySelectorAll(':scope > button'), course.options[0]];
    const choices = Array.from(course.options).slice(1);
    const limit = byId('tt-match');
    const find = byId('tt-find');
    const period = byId('period_no');
    const start = byId('start_time');
    const end = byId('end_time');
    const label = id => byId(id).selectedOptions[0]?.textContent.trim() || '';
    const group = ['academic_year','grade','class_group_id'].map(key => form.elements.namedItem(key)?.value);
    const times = [
        [['10:00','10:50'],['11:00','11:50'],['12:20','13:10']],
        [['13:30','14:20'],['14:30','15:20'],['15:50','16:40']],
    ];
    const oldIndex = Number(editor.dataset.sourcePeriod) - 1;
    const shift = times.find(row => row[oldIndex]?.[0] === start.value && row[oldIndex]?.[1] === end.value);
    if (shift && shift[period.value-1]) [start.value,end.value] = shift[period.value-1];
    const buttons = editor.querySelectorAll('[data-clock]');
    if (group.every(Boolean)) {
        byId('tt-limit').hidden = false;
        limit.defaultChecked = !course.value || course.selectedOptions[0].dataset.group === group.join('-');
    }
    function preview() {
        const opt = course.selectedOptions[0];
        byId('tt-info').textContent = opt?.dataset.info || '';
        byId('tt-preview').textContent = [opt?.dataset.name || '授業未選択', label('day_of_week'), label('period_no'),
            start.value || end.value ? start.value + '–' + end.value : '時刻未設定', label('status')].join('　');
        buttons.forEach(btn => {
            const pair = times[btn.dataset.clock][period.value-1];
            btn.disabled = !pair;
            btn.setAttribute('aria-pressed', String(!!pair && start.value === pair[0] && end.value === pair[1]));
        });
    }
    function search() {
        const clean = s => s.replace(/\s/g,'').toLowerCase();
        const matches = choices.filter(opt => (!limit.checked || opt.dataset.group === group.join('-')) &&
            clean(opt.textContent).includes(clean(find.value)));
        const current = course.value;
        course.replaceChildren(...prefix, ...matches);
        course.value = matches.some(opt => opt.value === current) ? current : '';
        if (matches.length === 1 && find.value.trim()) course.value = matches[0].value;
        byId('tt-results').textContent = matches.length ? matches.length + '件の授業' : '候補がありません。検索条件を変更するか、授業管理で授業を登録してください。';
        preview();
    }
    find.oninput = limit.onchange = search;
    find.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); course.focus(); } };
    buttons.forEach(btn => btn.onclick = () => {
        [start.value,end.value] = times[btn.dataset.clock][period.value-1];
        preview();
    });
    period.onchange = () => {
        const selected = editor.querySelector('[data-clock][aria-pressed=true]');
        const pair = selected && times[selected.dataset.clock][period.value-1];
        if (pair) [start.value,end.value] = pair;
        preview();
    };
    editor.oninput = e => { if (e.target !== period) preview(); };
    form.onreset = () => {
        course.replaceChildren(...prefix, ...choices);
        setTimeout(() => {
            if (shift && shift[period.value-1]) [start.value,end.value] = shift[period.value-1];
            search();
        });
    };
    search();

    const modal = byId('tt-confirm');
    if (modal) {
        const original = modal.dataset;
        const before = choices.find(opt => opt.value === original.course).dataset;
        const apply = byId('tt-save');
        const trigger = editor.querySelector('[type=submit]');
        let confirmed = false;
        form.addEventListener('submit', event => {
            if (confirmed) return;
            event.preventDefault();
            const after = course.selectedOptions[0].dataset;
            const rows = [
                ['授業', before.name, after.name, original.course !== course.value],
                ['クラス', before.class, after.class],
                ['担当教員', before.teacher, after.teacher],
                ['曜日', original.day, label('day_of_week')],
                ['時限', original.period, label('period_no')],
                ['開始時刻', original.start, start.value],
                ['終了時刻', original.end, end.value],
                ['状態', original.status, label('status')],
            ];
            const body = modal.querySelector('tbody');
            body.replaceChildren();
            let changes = 0;
            for (const [field, oldValue, newValue, changed = oldValue !== newValue] of rows) {
                const row = body.insertRow();
                const header = document.createElement('th');
                header.scope = 'row';
                header.textContent = field;
                row.append(header);
                row.insertCell().textContent = oldValue || '未設定';
                row.insertCell().textContent = newValue || '未設定';
                if (changed) {
                    changes++;
                    row.className = 'changed';
                    header.append(Object.assign(document.createElement('span'), {textContent:'変更'}));
                }
            }
            byId('tt-summary').textContent = changes ? changes + '項目が変わります。変更後の内容をご確認ください。' : '変更された項目はありません。';
            apply.disabled = !changes;
            modal.showModal();
            modal.querySelector('.tt-scroll').scrollTop = 0;
        });
        byId('tt-back').onclick = () => modal.close();
        apply.onclick = () => {
            apply.disabled = true;
            modal.close();
            confirmed = true;
            try { form.requestSubmit(); } finally { confirmed = false; }
        };
        trigger.disabled = false;
    }
}
