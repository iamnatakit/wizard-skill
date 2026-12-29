<section id="wizard-business" class="wizard-business-section" aria-label="Wizard Skill เปลี่ยน AI ให้เป็นผู้ช่วยธุรกิจของคุณ">
    <div class="container-page">
        <div class="wizard-business-art">
            <img class="wizard-business-image" src="{{ asset('images/banners/wizard-business-intro.png') }}" alt="Wizard Skill เปลี่ยน AI ให้เป็นผู้ช่วยธุรกิจของคุณ เริ่มจากเลือก Skill ให้ตรงงาน ใส่ข้อมูลธุรกิจ แล้วนำผลลัพธ์ไปปรับใช้กับคอนเทนต์ งานขาย บริการลูกค้า และเอกสารธุรกิจ" width="1536" height="1024" loading="lazy" decoding="async">
            <div class="wizard-business-actions">
                <button type="button" class="wizard-business-trial" data-open-skill-trial>✦ ทดลองใช้ Skill ฟรี →</button>
                <a class="wizard-business-library" href="#skills">♧ สำรวจคลัง Skills →</a>
            </div>
        </div>
    </div>
</section>
<dialog id="skill-trial-dialog" class="skill-trial-dialog" aria-labelledby="skill-trial-title">
    <div class="skill-trial-content">
        <form method="dialog"><button class="btn-outline" aria-label="ปิดตัวอย่าง Skill">ปิด ×</button></form>
        <h2 id="skill-trial-title" class="mt-5 text-xl font-bold">ทดลองใช้ Skill ฟรี: เขียนโพสต์ขายสินค้า</h2>
        <p class="mt-3 text-sm text-white/70">คัดลอก Prompt ด้านล่าง แทนข้อมูลในวงเล็บ แล้วนำไปใช้กับ Claude, ChatGPT หรือ AI ที่คุณใช้งานได้ทันที โดยไม่ต้องใส่ Token</p>
        <label for="skill-trial-prompt" class="mt-5 block text-sm">Prompt ตัวอย่างฟรี</label>
        <textarea id="skill-trial-prompt" readonly rows="10">คุณคือผู้ช่วยเขียนคอนเทนต์สำหรับธุรกิจ ช่วยร่างโพสต์ขายสินค้าบน Facebook โดยใช้ข้อมูลต่อไปนี้
สินค้า/บริการ: [ระบุสินค้าและรายละเอียด]
กลุ่มลูกค้า: [ระบุกลุ่มเป้าหมาย]
ปัญหาที่สินค้าช่วยแก้: [ระบุปัญหา]
จุดเด่นที่ยืนยันได้: [ระบุจุดเด่น]
ราคา/โปรโมชั่น: [ระบุข้อมูลจริง]
ช่องทางสั่งซื้อ: [ระบุช่องทาง]

เขียน 3 แบบ: เน้นแก้ปัญหา, เล่าเรื่อง, และเสนอขายแบบกระชับ แต่ละแบบมีประโยคเปิด เนื้อหา และคำชวนให้สั่งซื้อ ใช้ภาษาที่อ่านง่าย ห้ามแต่งข้อมูล รีวิว หรือคำรับรองขึ้นเอง หากข้อมูลไม่พอ ให้ถามก่อนเขียน</textarea>
        <button type="button" class="btn-gold mt-5" data-copy-skill-trial>คัดลอก Prompt ตัวอย่าง</button>
        <p id="skill-trial-status" role="status" aria-live="polite" class="mt-3 text-sm text-white/70"></p>
    </div>
</dialog>
