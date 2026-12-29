@if(session('success'))<div class="alert success" role="status">✓ {{ session('success') }}</div>@endif
@if($errors->any())<div class="alert error" role="alert"><strong>กรุณาตรวจสอบข้อมูล</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@if(session('issued_token'))
    <div class="issued-token" role="status"><span class="badge gold">TOKEN ที่ออกใหม่</span><h3>{{ session('issued_for') }}</h3><p>แสดงรหัสเต็มเฉพาะครั้งนี้ คัดลอกไว้เพื่อส่งให้เจ้าของบัญชี</p><div class="copy-row"><code id="issued-token">{{ session('issued_token') }}</code><button type="button" class="button gold" data-copy="issued-token">คัดลอก Token</button></div></div>
@endif
