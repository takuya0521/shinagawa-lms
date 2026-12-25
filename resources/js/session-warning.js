const panel = document.querySelector('#lms-idle');
if (panel) {
    const lifetime = Number(panel.dataset.seconds) * 1000;
    const warning = Math.min(300000, lifetime / 2);
    const button = panel.querySelector('button');
    const message = panel.querySelector('span');
    const link = panel.querySelector('a');
    const channel = typeof BroadcastChannel === 'function' ? new BroadcastChannel('lms-session') : null;
    let last = Date.now() - performance.now();
    let timer;

    function expired() {
        clearTimeout(timer);
        message.textContent = '有効期限を確認できません。入力内容を控えてから再ログインしてください。';
        button.hidden = true;
        link.hidden = false;
        panel.hidden = false;
    }

    function schedule() {
        clearTimeout(timer);
        const remaining = last + lifetime - Date.now();
        if (remaining <= 0) return expired();
        panel.hidden = remaining > warning;
        button.hidden = false;
        link.hidden = true;
        message.textContent = 'まもなくログインの有効期限が切れます。入力中の内容は未保存です。';
        timer = setTimeout(schedule, panel.hidden ? remaining - warning : remaining);
    }

    // 延長は明示操作に限定し、他タブには時刻だけを伝える。
    button.addEventListener('click', async () => {
        button.disabled = true;
        const start = Date.now();
        try {
            const response = await fetch(panel.dataset.extend, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': panel.dataset.token, Accept: 'application/json' },
                redirect: 'error',
            });
            if (response.status !== 204) return expired();
            last = start;
            channel?.postMessage(last);
            schedule();
        } catch {
            message.textContent = '通信を確認し、入力内容を控えてから再試行してください。';
        } finally {
            button.disabled = false;
        }
    });
    if (channel) {
        channel.onmessage = ({ data }) => {
            if (Number.isFinite(data) && data > last && data <= Date.now()) {
                last = data;
                schedule();
            }
        };
        channel.postMessage(last);
    }
    document.addEventListener('visibilitychange', schedule);
    schedule();
}
