# WIZARD SKILL — Plesk Shared Hosting readiness (Phase 0–1)
**ยังไม่ deploy และไม่ยืนยันว่า provider รองรับ**. ใช้ Laravel/PHP และ MySQL 8; Node ใช้เฉพาะ build ภายนอก ไม่ต้องมี Python runtime/Redis/worker daemon สำหรับ Phase 1. AI, SMTP, payment จริงยังไม่เปิด.

## Deployment gates
- [ ] ได้รับสิทธิ์ในภาพ/copy/catalog/Skill/ZIP และ owner attest manifest; ตรวจสอบปลายทาง Messenger, contact, external media.
- [ ] CI frontend + SQLite + MySQL + dependency scan ผ่านบน commit ที่จะใช้; release gate ผ่าน.
- [ ] Phase 2 security blockers จาก audit เสร็จ (public AI corpus, per-product entitlement, MFA และ authorization); Phase 3 payment controls ก่อนรับเงิน.
- [ ] Plesk staging domain + database/user แยกจาก production; ไม่มีข้อมูลลูกค้าจริง.
- [ ] PHP 8.3 CLI/handler ตรงกัน; extensions PDO MySQL, mbstring, curl, openssl, fileinfo, DOM/XML, GD, ZIP; provider ยืนยัน versions/quotas.
- [ ] Document root ต้องเป็น `<app>/public`; ตรวจว่า /.env, /composer.lock, /storage/app/private, /database, /docs ไม่เข้าถึงได้. ห้ามนำ private packages ไว้ public/storage.
- [ ] HTTPS valid, APP_DEBUG=false, APP_ENV=production, secure session cookie; APP_KEY สร้างครั้งแรกเท่านั้นและสำรองโดยเข้ารหัส; ไม่ regenerate บนระบบที่มีข้อมูล.
- [ ] ตรวจ writable storage/ และ bootstrap/cache/ ด้วย least privilege; uploads ไม่อยู่ใต้ webroot.
- [ ] PHP memory/time/upload limit และ disk quota เพียงพอ; logs rotation; no world-writable.
- [ ] Managed MySQL 8 strict UTF8MB4; ตรวจ schema, FK, index migration และ backup/restore. ห้าม migrate:fresh บน production.
- [ ] Plesk Scheduled Tasks สามารถรัน PHP CLI ทุกนาที: `cd <app> && <php-cli> artisan schedule:run`; ตรวจ heartbeat, analytics prune และ email retry ใน sandbox.
- [ ] Outbound provider/SMTP ถูกปิดก่อน UAT; ไม่ใช้ credentials จริงหรือรับชำระเงินจริง.
- [ ] สำรอง DB + private files + APP_KEY; restore ใน isolated staging พร้อมตรวจ checksum และ recovery time.

## Build and release (future, approval required)
บน isolated build machine: composer install --no-dev --prefer-dist --no-interaction; npm ci; npm run build; จัด vendor + public/build + application files และ checksum. อย่าแนบ .env, auth.json, database.sqlite, node_modules, tests fixtures, private manifest หรือ private packages ใน public artifact. ส่ง private bundles ผ่านช่องทางจำกัดสิทธิ์ตาม manifest เท่านั้น. Shared Plesk แบบ SFTP-only ต้องให้ผู้ให้บริการยืนยัน migration CLI/Scheduled Task ก่อน; ไม่ใช้ web endpoint สำหรับ migration.

นำ `plesk.env.example` เป็นเพียง baseline; ระบุ host/DB/key แยก (ไม่ commit). ก่อน future deploy staging: php artisan config:clear; php artisan migrate --force **เฉพาะ database staging ที่ยืนยันแล้วหลัง backup**; php artisan config:cache; php artisan route:cache; php artisan view:cache. /up เป็น liveness เท่านั้น ไม่ใช่ business health. UAT owner login, product checkout mock, download authorized fixture, negative private URLs, scheduler, mobile. rollback ด้วย prior release และ backup ที่ verified; migration rollback ต้องประเมินข้อมูล ไม่ truncate.

## Content release check
`node scripts/content-readiness.mjs` ตรวจ catalog และ assets และรายงาน private payload ที่ขาด ไม่ตรวจสิทธิ์จริง; CI ใช้ fixture.
`node scripts/content-readiness.mjs --release` ต้องพบ 1,046 private files และ manifest ที่ owner อนุมัติ (1,010 MD + 30 categories + 5 ebooks + 1 full pack).
Manifest อยู่ `storage/app/private/content-rights-manifest.json` (ignored); ห้าม commit private data. รูปแบบ:
```json
{"approved_by":"<authorized owner>","approved_at":"YYYY-MM-DD","files":{"public/images/logo/wizard-icon.png":{"approved":true,"rights_basis":"<license or ownership evidence reference>","sha256":"<64 lowercase hex>"}}}
```
กรอกทุก path ที่ script ตรวจจริง; ตรวจเนื้อหา/ZIP integrity, provenance และเอกสารสิทธิ์ด้วยคนที่ได้รับมอบหมาย; manifest/hash ไม่ใช่ legal certification. ห้ามดาวน์โหลด/ซิงก์จากเว็บไซต์อ้างอิงจนยืนยันสิทธิ์. ไม่สร้าง manifest อนุมัติแทนเจ้าของ.
