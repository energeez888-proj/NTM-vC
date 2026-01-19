# Deploy บน Vercel (สำหรับชุด app v0.7)

โปรเจกต์นี้เป็น PHP แบบ multi-step และถูกปรับให้รันบน Vercel ด้วย `vercel-community/php` runtime แล้ว

## โครงสร้างที่เพิ่ม/แก้
- `api/index.php` : entrypoint (router)
- `vercel.json` : ชี้ runtime และ route ทุก path มาที่ `api/index.php`
- `app/includes/config.php` : อ่านค่า DB/BASE_URL จาก Environment Variables

## 1) สร้างฐานข้อมูล MySQL และตาราง
> Vercel ไม่มี MySQL ในตัว ต้องใช้ MySQL ภายนอก (เช่น PlanetScale, Aiven, DigitalOcean, AWS RDS ฯลฯ)

SQL แนะนำ (ขั้นต่ำให้โค้ดชุดนี้ทำงาน):

```sql
CREATE DATABASE IF NOT EXISTS dental_clinic CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE dental_clinic;

CREATE TABLE IF NOT EXISTS appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(200) NOT NULL,
  citizen_id CHAR(13) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  date DATE NOT NULL,
  time_slot VARCHAR(20) NOT NULL,
  token VARCHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  is_deleted TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_date (date),
  KEY idx_citizen_date (citizen_id, date),
  UNIQUE KEY uniq_token (token)
);
```

## 2) ตั้งค่า Environment Variables บน Vercel
ไปที่ Project → Settings → Environment Variables แล้วใส่:

- `DB_HOST`
- `DB_PORT` (ถ้าไม่ใส่จะใช้ 3306)
- `DB_NAME`
- `DB_USER`
- `DB_PASS`
- (optional) `APP_BASE_URL`  
  - แนะนำให้ปล่อยว่าง (`""`) เพื่อให้ลิงก์เป็น relative ทำงานได้ทั้ง preview/prod

## 3) Deploy
### แบบเชื่อม GitHub (แนะนำ)
1. อัปโหลดโฟลเดอร์นี้ขึ้น GitHub
2. Import Project ใน Vercel
3. ตั้ง Environment Variables ตามข้อ 2
4. Deploy

### แบบใช้ Vercel CLI
```bash
npm i -g vercel
vercel login
vercel
```

## หมายเหตุสำคัญ
- โปรเจกต์ใช้ PHP session (serverless อาจไม่รับประกัน 100% ในเคสที่มีการกระจาย instance) แต่สำหรับ flow สั้นๆ ส่วนใหญ่ใช้งานได้
- ใน zip นี้ไม่มีหน้า `admin/login.php` และ `user/login.php` (ลิงก์จะ 404) — ถ้าคุณมีไฟล์ส่วนนี้อยู่ ให้ใส่เพิ่มใน `app/` แล้วระบบจะ route ผ่าน `api/index.php` ได้เหมือนเดิม (หรือปรับ router ให้รองรับ path นั้น)
