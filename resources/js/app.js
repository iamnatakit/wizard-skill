const dialog = document.querySelector('#token-dialog');
const tokenForm = document.querySelector('#token-form');
const tokenMessage = document.querySelector('#token-message');
const baseUrl = document.querySelector('meta[name="app-base-url"]').content.replace(/\/$/, '');
const appUrl = path => `${baseUrl}/${path.replace(/^\//, '')}`;
let unlocked = document.body.dataset.unlocked === 'true';
let lastFocus;
let toastTimer;

function syncAccessButtons() {
    document.body.dataset.unlocked = String(unlocked);
    document.querySelectorAll('[data-unlock][data-skill-id], [data-unlock][data-download-type]').forEach(button => {
        button.dataset.lockedLabel ??= button.textContent.trim();
        const label = button.dataset.lockedLabel;
        button.textContent = unlocked
            ? label.replace(/[🔒🔓]/gu, '').replace('ใส่ Token เพื่อ Copy', 'Copy Prompt').replace('ใส่ Token เพื่อ Download', 'Download').trim()
            : label;
        button.dataset.access = unlocked ? 'unlocked' : 'locked';
        button.setAttribute('aria-label', `${button.textContent.trim()} — ${unlocked ? 'ปลดล็อกแล้ว พร้อมใช้งาน' : 'ต้องใส่ Token ก่อนใช้งาน'}`);
        button.title = unlocked ? 'ปลดล็อกแล้ว พร้อมใช้งาน' : 'ต้องใส่ Token ก่อนใช้งาน';
    });
}

syncAccessButtons();

const skillTrialDialog = document.querySelector('#skill-trial-dialog');
if (skillTrialDialog) {
    let trialTrigger;
    document.querySelector('[data-open-skill-trial]').addEventListener('click', event => {
        trialTrigger = event.currentTarget;
        document.querySelector('#skill-trial-status').textContent = '';
        skillTrialDialog.showModal();
    });
    skillTrialDialog.addEventListener('close', () => trialTrigger?.focus());
    skillTrialDialog.addEventListener('click', event => {
        if (event.target === skillTrialDialog) {
            const bounds = skillTrialDialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) skillTrialDialog.close();
        }
    });
    document.querySelector('[data-copy-skill-trial]').addEventListener('click', async () => {
        const prompt = document.querySelector('#skill-trial-prompt');
        const status = document.querySelector('#skill-trial-status');
        try {
            await navigator.clipboard.writeText(prompt.value);
            status.textContent = 'คัดลอกแล้ว นำไปวางใน AI และเติมข้อมูลธุรกิจของคุณได้เลย';
        } catch {
            prompt.focus();
            prompt.select();
            status.textContent = 'กรุณาคัดลอกข้อความที่เลือกไว้ด้วย Ctrl+C หรือแตะค้างแล้วเลือกคัดลอก';
        }
    });
}

function toast(message) {
    const element = document.querySelector('#toast');
    element.textContent = message;
    element.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { element.hidden = true; }, 5000);
}

function openToken() {
    lastFocus = document.activeElement;
    tokenMessage.textContent = '';
    dialog.showModal();
    document.body.style.overflow = 'hidden';
    document.querySelector('#member-token').focus();
}

dialog.addEventListener('close', () => {
    document.body.style.overflow = '';
    tokenForm.reset();
    lastFocus?.focus();
});
dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });

document.addEventListener('click', async event => {
    if (event.target.closest('[data-close-dialog]')) dialog.close();
    const action = event.target.closest('[data-unlock]');
    if (action) {
        if (!unlocked) return openToken();
        const downloadType = action.dataset.downloadType;
        if (!action.dataset.skillId && !downloadType) return toast('ปลดล็อกแล้ว เลือก Copy Prompt หรือ Download ที่ต้องการได้เลย');
        const url = downloadType
            ? appUrl(`member/download/${encodeURIComponent(downloadType)}${action.dataset.downloadKey ? '/' + encodeURIComponent(action.dataset.downloadKey) : ''}`)
            : appUrl(`member/skill/${encodeURIComponent(action.dataset.skillId)}`);
        const copying = action.dataset.action === 'copy' || action.textContent.includes('Copy');
        if (action.disabled) return;
        action.disabled = true;
        action.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url + (copying ? '?copy=1' : ''), { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                if (response.status === 403 || response.status === 401) { unlocked = false; syncAccessButtons(); return openToken(); }
                throw new Error(response.status === 429 ? 'ดาวน์โหลดถี่เกินไป กรุณารอสักครู่แล้วลองใหม่' : 'ไม่สามารถดาวน์โหลดไฟล์นี้ได้ กรุณาติดต่อผู้ดูแลเว็บไซต์');
            }
            if (copying) {
                const data = await response.json();
                await navigator.clipboard.writeText(data.prompt);
                toast('คัดลอก Prompt แล้ว');
            } else {
                const link = document.createElement('a');
                link.href = URL.createObjectURL(await response.blob());
                link.download = downloadType
                    ? (downloadType === 'pack' ? 'wizard-skill-complete' : action.dataset.downloadKey) + '.zip'
                    : action.dataset.skillId + '.md';
                link.click();
                setTimeout(() => URL.revokeObjectURL(link.href), 1000);
            }
        } catch (error) { toast(error.message); }
        finally { action.disabled = false; action.removeAttribute('aria-busy'); }
    }
    const faq = event.target.closest('[data-faq]');
    if (faq) {
        const expanded = faq.getAttribute('aria-expanded') !== 'true';
        faq.setAttribute('aria-expanded', String(expanded));
        const answer = document.getElementById(faq.getAttribute('aria-controls'));
        answer.style.gridTemplateRows = expanded ? '1fr' : '0fr';
        const icon = faq.querySelector('span span');
        if (icon) icon.style.transform = expanded ? 'rotate(45deg)' : '';
    }
    const toggle = event.target.closest('[data-menu-toggle]');
    if (toggle) {
        const menu = document.querySelector('#mobile-menu');
        menu.hidden = !menu.hidden;
        toggle.setAttribute('aria-expanded', String(!menu.hidden));
    }
    if (event.target.closest('#mobile-menu a')) {
        document.querySelector('#mobile-menu').hidden = true;
        document.querySelector('[data-menu-toggle]').setAttribute('aria-expanded', 'false');
    }
});

tokenForm.addEventListener('submit', async event => {
    event.preventDefault();
    const button = tokenForm.querySelector('[type=submit]');
    button.disabled = true;
    tokenMessage.textContent = 'กำลังตรวจสอบ Token…';
    try {
        const response = await fetch(appUrl('member/unlock'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            body: JSON.stringify({ token: new FormData(tokenForm).get('token') }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.errors?.token?.[0] || data.message || 'ไม่สามารถตรวจสอบ Token ได้ กรุณาลองอีกครั้ง');
        unlocked = true;
        syncAccessButtons();
        dialog.close();
        toast(data.message);
    } catch (error) { tokenMessage.textContent = error.message; }
    finally { button.disabled = false; }
});

const filters = document.querySelector('#skill-filters');
if (filters) {
    const grid = document.querySelector('#skill-grid');
    const status = document.querySelector('#directory-status');
    const more = document.querySelector('#load-more');
    const categorySelect = filters.elements.category;
    let page = 1;
    let request;
    let debounce;

    async function load(append = false) {
        clearTimeout(debounce);
        request?.abort();
        const currentRequest = new AbortController();
        request = currentRequest;
        const nextPage = append ? page + 1 : 1;
        const params = new URLSearchParams(new FormData(filters));
        params.set('page', String(nextPage));
        grid.setAttribute('aria-busy', 'true');
        more.disabled = true;
        status.textContent = 'กำลังค้นหา Skills…';
        document.querySelectorAll('[data-category]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.category === categorySelect.value)));
        try {
            const response = await fetch(appUrl(`skills/results?${params}`), { signal: currentRequest.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('โหลดรายการไม่สำเร็จ กรุณาลองอีกครั้ง');
            const data = await response.json();
            if (append) grid.insertAdjacentHTML('beforeend', data.html);
            else grid.innerHTML = data.html;
            syncAccessButtons();
            page = nextPage;
            document.querySelector('[data-result-count]').textContent = data.total.toLocaleString();
            document.querySelector('[data-remaining]').textContent = data.remaining.toLocaleString();
            more.hidden = data.remaining === 0;
            status.textContent = `พบ ${data.total.toLocaleString()} Skills`;
            params.delete('page');
            history.replaceState(null, '', appUrl(`?${params}#skills`));
        } catch (error) { if (error.name !== 'AbortError') status.textContent = error.message; }
        finally {
            if (request === currentRequest) { more.disabled = false; grid.removeAttribute('aria-busy'); }
        }
    }

    filters.addEventListener('submit', event => { event.preventDefault(); load(); });
    filters.elements.q.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(() => load(), 250); });
    filters.addEventListener('change', event => {
        if (event.target.matches('select')) load();
    });
    more.addEventListener('click', () => load(true));
    document.addEventListener('click', event => {
        const tab = event.target.closest('[data-category]');
        if (tab) {
            event.preventDefault();
            categorySelect.value = tab.dataset.category;
            load();
            if (tab.tagName === 'A') document.querySelector('#skills').scrollIntoView({ behavior: 'smooth' });
        }
        if (event.target.closest('[data-reset-filters]')) {
            filters.elements.q.value = '';
            categorySelect.value = 'all';
            filters.elements.sort.value = 'popular';
            load();
        }
    });
}

if (document.querySelector('[data-countdown]')) {
    const duration = 5 * 60 * 60 * 1000;
    const now = Date.now();
    let deadline = now + duration;
    try {
        const saved = Number(localStorage.getItem('cashflow-launch-deadline'));
        if (Number.isFinite(saved) && saved > now && saved <= deadline) deadline = saved;
        else localStorage.setItem('cashflow-launch-deadline', String(deadline));
    } catch { /* Storage may be unavailable in private browsing. */ }
    const tick = () => {
        const seconds = Math.max(0, Math.floor((deadline - Date.now()) / 1000));
        const values = { hours: Math.floor(seconds / 3600), minutes: Math.floor(seconds / 60) % 60, seconds: seconds % 60 };
        document.querySelectorAll('[data-countdown]').forEach(node => { node.textContent = String(values[node.dataset.countdown]).padStart(2, '0'); });
    };
    tick();
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) tick();
    });
}
