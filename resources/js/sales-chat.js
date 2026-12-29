const widget = document.querySelector('[data-sales-chat]');
if (widget) {
    const panel = widget.querySelector('#sales-chat-panel');
    const toggle = widget.querySelector('[data-chat-toggle]');
    const form = widget.querySelector('[data-chat-form]');
    const input = form.elements.message;
    const messages = widget.querySelector('[data-chat-messages]');
    let busy = false;
    let controller;
    const show = open => {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) input.focus(); else toggle.focus();
    };
    toggle.addEventListener('click', () => show(panel.hidden));
    widget.querySelector('[data-chat-close]').addEventListener('click', () => show(false));
    widget.addEventListener('keydown', event => { if (event.key === 'Escape') show(false); });
    function bubble(text, type = '') {
        const element = document.createElement('div');
        element.className = `sales-chat-bubble ${type}`;
        element.textContent = text;
        messages.append(element);
        messages.scrollTop = messages.scrollHeight;
        return element;
    }
    function link(parent, text, target, source = false) {
        const url = new URL(target, location.href);
        if (url.origin !== location.origin) return;
        const a = document.createElement('a');
        a.href = url.href;
        a.textContent = text;
        if (source) a.className = 'sales-chat-source';
        parent.append(a);
    }
    async function send() {
        const message = input.value.trim();
        if (!message || busy) return;
        busy = true;
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        widget.querySelector('[data-chat-reset]').disabled = true;
        bubble(message, 'customer');
        input.value = '';
        const pending = bubble('กำลังค้นข้อมูลและเตรียมคำตอบ…', 'pending');
        controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 50000);
        try {
            const response = await fetch(widget.dataset.endpoint, {
                method: 'POST', signal: controller.signal,
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                body: JSON.stringify({ message }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(response.status === 429 ? 'กรุณารอสักครู่ก่อนส่งคำถามอีกครั้งครับ' : 'ส่งคำถามไม่สำเร็จ กรุณารีเฟรชหน้าแล้วลองใหม่ครับ');
            pending.remove();
            bubble(data.answer);
            const links = document.createElement('div');
            links.className = 'sales-chat-links';
            (data.products ?? []).forEach(product => link(links, `สั่งซื้อ ${product.name} · ฿${product.price_thb} →`, product.cart_url));
            link(links, 'ดูสินค้าทั้งหมด →', data.shop_url);
            link(links, 'ติดต่อผู้ดูแล', data.contact_url);
            (data.sources ?? []).forEach(source => link(links, `ข้อมูลอ้างอิง: ${source.title}`, source.url, true));
            messages.append(links);
            messages.scrollTop = messages.scrollHeight;
            while (messages.children.length > 40) messages.firstElementChild.remove();
        } catch (error) {
            pending.textContent = error.name === 'AbortError' ? 'ใช้เวลาตอบนานกว่าปกติ กรุณาลองใหม่ หรือติดต่อผู้ดูแลครับ' : error.message;
            pending.classList.remove('pending');
        } finally {
            clearTimeout(timeout);
            busy = false;
            submit.disabled = false;
            widget.querySelector('[data-chat-reset]').disabled = false;
        }
    }
    form.addEventListener('submit', event => { event.preventDefault(); send(); });
    input.addEventListener('keydown', event => { if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) { event.preventDefault(); send(); } });
    widget.querySelectorAll('[data-chat-question]').forEach(button => button.addEventListener('click', () => {
        if (busy) return;
        input.value = button.dataset.chatQuestion;
        send();
    }));
    widget.querySelector('[data-chat-reset]').addEventListener('click', async () => {
        if (busy) return;
        try {
            const response = await fetch(widget.dataset.resetEndpoint, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value } });
            if (!response.ok) throw new Error();
            messages.replaceChildren();
            bubble('เริ่มสนทนาใหม่แล้วครับ อยากให้ AI ช่วยงานด้านไหน?');
            input.focus();
        } catch { bubble('เริ่มใหม่ไม่สำเร็จ กรุณารีเฟรชหน้าแล้วลองอีกครั้ง'); }
    });
}
