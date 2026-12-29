<aside class="sales-chat" data-sales-chat data-endpoint="{{ route('chat.store') }}" data-reset-endpoint="{{ route('chat.reset') }}" aria-label="ผู้ช่วย Wizard Skill">
    <button class="sales-chat-launcher" type="button" data-chat-toggle aria-controls="sales-chat-panel" aria-expanded="false"><span aria-hidden="true">✦</span> ถาม AI ก่อนซื้อ</button>
    <section class="sales-chat-panel" id="sales-chat-panel" aria-label="สนทนากับผู้ช่วย AI" hidden>
        <header class="sales-chat-header"><div><strong>✦ Wizard Skill AI</strong><small>ผู้ช่วยเลือก Skill ให้ตรงงานคุณ</small></div><button type="button" data-chat-close aria-label="ปิดแชต">×</button></header>
        <div class="sales-chat-messages" data-chat-messages role="log" aria-live="polite" aria-relevant="additions"><div class="sales-chat-bubble">สวัสดีครับ สนใจใช้ AI ช่วยงานด้านไหน? ถามเรื่อง Skills วิธีใช้ ราคา หรือการสั่งซื้อได้เลยครับ</div></div>
        <div class="sales-chat-suggestions"><button type="button" data-chat-question="มี Skill สำหรับทำคอนเทนต์อะไรบ้าง">ช่วยงานคอนเทนต์</button><button type="button" data-chat-question="ราคาเท่าไร สั่งซื้ออย่างไร">ราคา / วิธีสั่งซื้อ</button></div>
        <form data-chat-form class="sales-chat-form">@csrf<label for="sales-chat-input" class="sales-chat-label">คำถามของคุณ</label><textarea id="sales-chat-input" name="message" maxlength="1200" rows="2" required placeholder="พิมพ์คำถามเกี่ยวกับ Wizard Skill…"></textarea><button type="submit" aria-label="ส่งคำถาม">ส่ง ↗</button></form>
        <div class="sales-chat-footer"><span>AI อาจตอบคลาดเคลื่อน · คำถามส่งไปยังผู้ให้บริการ AI</span><button type="button" data-chat-reset>เริ่มใหม่</button></div>
    </section>
</aside>
@vite(['resources/css/sales-chat.css','resources/js/sales-chat.js'])
