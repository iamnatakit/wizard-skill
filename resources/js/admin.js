document.addEventListener('submit', event => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});
document.addEventListener('click', async event => {
    const copy = event.target.closest('[data-copy]');
    if (copy) {
        try { const source = document.getElementById(copy.dataset.copy); await navigator.clipboard.writeText((source.value ?? source.textContent).trim()); copy.textContent = 'คัดลอกแล้ว ✓'; }
        catch { copy.textContent = 'กรุณาเลือกรหัสแล้วคัดลอก'; }
    }
    const toggle = event.target.closest('[data-sidebar]');
    const reveal = event.target.closest('[data-reveal]');
    if (reveal) {
        const input = document.getElementById(reveal.dataset.reveal);
        input.type = input.type === 'password' ? 'text' : 'password';
        reveal.textContent = input.type === 'password' ? 'แสดงรหัส' : 'ซ่อนรหัส';
    }
    if (toggle) {
        document.body.classList.toggle('sidebar-open');
        document.querySelectorAll('[data-sidebar][aria-expanded]').forEach(button => button.setAttribute('aria-expanded', String(document.body.classList.contains('sidebar-open'))));
    }
});

document.querySelector('[data-account-unlock]')?.addEventListener('submit', async event => {
    event.preventDefault();
    const form = event.target;
    const status = form.querySelector('[data-unlock-message]');
    const button = form.querySelector('button');
    button.disabled = true;
    status.textContent = 'กำลังตรวจสอบ…';
    try {
        const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: new FormData(form) });
        const data = await response.json();
        if (!response.ok) throw new Error(data.errors?.token?.[0] ?? data.message ?? 'ไม่สามารถปลดล็อกได้');
        status.textContent = data.message;
        location.reload();
    } catch (error) { status.textContent = error.message; }
    finally { button.disabled = false; }
});
const paymentSelect = document.querySelector('select[name="payment_channel_id"]');
paymentSelect?.addEventListener('change', () => {
    const field = document.querySelector('[data-coupon-channel]');
    if (field) field.value = paymentSelect.value;
});
const channelForm = document.querySelector('[data-payment-channel-form]');
if (channelForm) {
    const type = channelForm.querySelector('select[name="type"]');
    const syncChannelFields = () => {
        channelForm.querySelectorAll('[data-payment-fields]').forEach(group => {
            const selected = group.dataset.paymentFields === type.value;
            group.hidden = !selected;
            group.querySelectorAll('input, select, textarea').forEach(input => { input.disabled = !selected; });
        });
    };
    type.addEventListener('change', syncChannelFields);
    syncChannelFields();
}
for (const discountType of document.querySelectorAll('select[name="discount_type"]')) {
    const amount = discountType.form?.querySelector('input[name="discount_amount"]');
    if (!amount) continue;
    const syncDiscountInput = () => {
        amount.disabled = discountType.value === 'none';
        amount.required = discountType.value !== 'none';
        amount.max = discountType.value === 'percent' ? '100' : '100000';
    };
    discountType.addEventListener('change', syncDiscountInput);
    syncDiscountInput();
}

import "./workflow-editor.js";
