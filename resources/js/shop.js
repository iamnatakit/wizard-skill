import QRCode from 'qrcode';
import generatePayload from 'promptpay-qr';
const canvas = document.querySelector('[data-promptpay]');
if (canvas) {
    const status = document.querySelector('[data-qr-status]');
    try {
        const amount = Number(canvas.dataset.satang) / 100;
        const payload = generatePayload(canvas.dataset.promptpay, {amount});
        await QRCode.toCanvas(canvas, payload, {width:320, margin:4, errorCorrectionLevel:'M', color:{dark:'#000000',light:'#ffffff'}});
        status.textContent = 'PromptPay · THB';
        const save = document.querySelector('[data-qr-save]');
        save.href = canvas.toDataURL('image/png');
        save.download = 'wizard-skill-payment-qr.png';
        save.hidden = false;
    } catch {
        canvas.hidden = true;
        status.textContent = 'สร้าง QR ไม่สำเร็จ กรุณาติดต่อผู้ดูแลก่อนโอนเงิน';
    }
}
