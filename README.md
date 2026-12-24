# UP Van Booking: คู่มือติดตั้งสำหรับพี่เลี้ยง Server

**สรุป:** ชุดนี้เป็น Source Code สำหรับวางบน IIS + PHP 8.4 + MySQL 8.4 โดยให้ Web Root ชี้ที่โฟลเดอร์ `public/` เท่านั้น ระบบ Microsoft 365, CAMS และ UP-DMS ปิดไว้ทั้งหมด

## 1. โครงสร้าง

```text
car-booking-deploy/
  public/          ← IIS Physical Path (Web Root) ชี้ที่นี่เท่านั้น
    index.php
    web.config
    assets/
  app/             ← ห้ามเปิดให้เว็บเข้าถึง
  bootstrap/
  config/
  routes/
  resources/
  database/        ← migrations 001, 002 และ seed 003 เท่านั้น
  storage/         ← logs, sessions, cache (ต้องให้ IIS เขียนได้)
  vendor/          ← dependency (firebase/php-jwt)
  composer.json
  composer.lock
  .env.example     ← คัดลอกเป็น .env แล้วกรอกค่า
```

## 2. สิ่งที่ต้องมีบน Server

- Windows Server + IIS พร้อม URL Rewrite
- PHP 8.4 (NTS, FastCGI handler) พร้อม extension PDO และ pdo_mysql
- MySQL 8.4 (ฐานข้อมูลใหม่ที่ยังว่าง)

## 3. ขั้นตอนติดตั้ง

1. วางโฟลเดอร์ทั้งหมดไว้นอก Web Root เช่น `D:\apps\car-booking\`
2. ตั้ง IIS: Application/Virtual Directory `/car_booking` ให้ Physical Path เป็น `D:\apps\car-booking\public`
3. คัดลอก `.env.example` เป็น `.env` (วางที่ราก `car-booking\` ไม่ใช่ใน `public\`) แล้วกรอก:
   - `DB_USERNAME`, `DB_PASSWORD` (บัญชี Application ที่มีสิทธิ์เฉพาะฐานข้อมูลนี้)
   - `APP_BASE_PATH=/car_booking` (มีอยู่แล้วในไฟล์ตัวอย่าง ห้ามลบ; ถ้าติดตั้งที่ราก localhost ให้ว่างไว้)
   - `AUTH_RATE_LIMIT_HMAC_KEY` ด้วยค่าสุ่มอย่างน้อย 32 bytes เช่น `php -r "echo bin2hex(random_bytes(32));"`
4. ให้สิทธิ์เขียน (Modify) แก่ IIS AppPool user ที่โฟลเดอร์ `storage\`
5. สร้างฐานข้อมูลว่าง `up_van_booking` แล้วรัน `database/migrations/001_identity.sql`, `002_booking_design.sql` และ `database/seeds/003_roles.sql` **หลังได้รับอนุมัติจากเจ้าของระบบเท่านั้น**
6. ตรวจว่า `https://appupili.up.ac.th/car_booking/` ตอบกลับ

## 4. สถานะฟีเจอร์ในชุดนี้

| ฟีเจอร์ | สถานะ | เหตุผล |
|---|---|---|
| Microsoft 365 Login | ปิด | ยังไม่พร้อมทดสอบจริง |
| CAMS SSO | ปิด | ยังไม่มีรหัสระดับสิทธิ์ที่ยืนยันแล้ว |
| UP-DMS | ปิด | ยังไม่มี adapter |
| Test Authentication | ปิด | `APP_ENV=production` และ `TEST_*_APPROVED=false` |
| Migration 005–011 | ไม่รวม | ต้องได้รับอนุมัติก่อน |

**ผลที่ตามมา:** หน้าที่ต้องเข้าสู่ระบบจะแสดงข้อความ "ยังไม่เปิดใช้ Authentication" ตามการออกแบบ

## 5. สิ่งที่ไม่อยู่ในชุดนี้

ไม่มี `.env` จริง, Credential, Backup, ข้อมูลทดสอบ, Lost & Found, โฟลเดอร์ `tests/`, `bin/`, `scripts/`, `docs/`, `.git/`, ไฟล์ SQL ติดตั้งที่ยังไม่อนุมัติ และ Log

## 6. ข้อควรทราบ

- ห้ามวางไฟล์ `.env` หรือ Credential ใน `public\`
- ห้ามเปิด directory browsing
- Callback Microsoft (`/car_booking/auth/callback.php`) จะใช้งานได้หลังเปิด Microsoft Login ในอนาคตเท่านั้น
