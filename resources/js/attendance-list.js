const daily = document.querySelector('#daily-attendance');
if (daily) {
    const body = daily.querySelector('[data-daily-body]');
    const alert = daily.querySelector('[role=alert]');
    const close = daily.querySelector('header button');
    let pending;
    close.onclick = () => daily.close();
    daily.oncancel = event => { if (close.disabled) event.preventDefault(); };
    daily.onclose = () => pending?.abort();

    async function load(url, choose) {
        pending?.abort();
        pending = new AbortController();
        const signal = pending.signal;
        body.textContent = '読み込み中…';
        alert.textContent = '';
        try {
            const response = await fetch(url, {
                signal, cache:'no-store', redirect:'error',
                headers: choose ? {} : {'X-LMS-Panel':'attendance','X-Requested-With':'XMLHttpRequest'},
            });
            if (!response.ok) throw Error();
            const html = await response.text();
            if (signal.aborted) return;
            if (choose) {
                const page = new DOMParser().parseFromString(html,'text/html');
                const picker = page.querySelector('#timetable_slot_id')?.form;
                if (!picker) throw Error();
                body.replaceChildren(picker);
                picker.onsubmit = event => {
                    event.preventDefault();
                    load(picker.action + '?' + new URLSearchParams(new FormData(picker)), false);
                };
                return;
            }
            body.innerHTML = html;
            const form = body.querySelector('form');
            if (!form) return;
            form.querySelector('[data-present]')?.addEventListener('click', () => {
                for (const select of form.querySelectorAll('select')) select.value = 'present';
            });
            const submit = form.querySelector('[type=submit]');
            submit.textContent = '変更内容を確認';
            form.onsubmit = async event => {
                event.preventDefault();
                if (close.disabled) return;
                close.disabled = submit.disabled = true;
                const error = form.querySelector('[role=alert]');
                error.textContent = '';
                try {
                    const result = await fetch(form.action, {
                        method:'POST', body:new FormData(form), redirect:'error',
                        headers:{'X-LMS-Panel':'attendance', Accept:'application/json'},
                    });
                    const data = await result.json();
                    if (result.status === 422) {
                        error.textContent = Object.values(data.errors).flat().join('　');
                        return;
                    }
                    if (!result.ok || !Number.isInteger(data.saved)) throw Error();
                    try { sessionStorage.setItem('attendance-saved',String(data.saved)); } catch {}
                    location.reload();
                } catch {
                    error.textContent = '保存結果を確認できません。再読み込みして登録状況を確認してください。';
                } finally {
                    close.disabled = submit.disabled = false;
                }
            };
        } catch {
            if (signal.aborted) return;
            body.textContent = '授業を表示できません。授業日と時間割をご確認ください。';
            const retry = document.createElement('button');
            if (new URL(url).searchParams.has('record_id')) {
                body.textContent = 'この生徒の出欠を取得できません。画面を再読み込みしてください。';
                return;
            }
            retry.textContent = '授業を選び直す';
            retry.onclick = () => load(document.querySelector('[data-daily]').href,true);
            body.append(retry);
        }
    }
    for (const link of document.querySelectorAll('[data-daily]')) {
        link.onclick = event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey) return;
            event.preventDefault();
            daily.querySelector('h2').textContent = new URL(link.href).searchParams.has('record_id')
                ? '生徒の出欠を修正' : '授業別に一括登録・修正';
            daily.showModal();
            load(link.href,!new URL(link.href).searchParams.has('lesson_session_id'));
        };
    }
    try {
        const saved = sessionStorage.getItem('attendance-saved');
        if (saved) {
            sessionStorage.removeItem('attendance-saved');
            const note = document.createElement('p');
            note.setAttribute('role','status');
            note.textContent = '出欠を' + saved + '件保存しました。';
            document.querySelector('.att').prepend(note);
        }
    } catch {}
}
