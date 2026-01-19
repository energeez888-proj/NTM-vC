<?php
// Vercel entrypoint (Serverless Function)
// Routes all requests to this file via vercel.json

require __DIR__ . '/../app/includes/helpers.php';
require __DIR__ . '/../app/includes/holidays.php';

// Basic security headers (optional)
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// Reset flow
if (isset($_GET['reset'])) {
  unset($_SESSION['booking']);
  session_regenerate_id(true);
  header('Location: /');
  exit;
}

// Helper to redirect with step
$go = function(int $step) {
  header('Location: /?step=' . $step);
  exit;
};

// Lazy DB connect (only when needed)
$get_pdo = function(): PDO {
  require __DIR__ . '/../app/includes/db.php';
  /** @var PDO $pdo */
  return $pdo;
};

verify_csrf();

$step = isset($_GET['step']) ? (int)$_GET['step'] : 0;
$error = '';

// Ensure booking container
if (!isset($_SESSION['booking']) || !is_array($_SESSION['booking'])) {
  $_SESSION['booking'] = [];
}

try {
  switch ($step) {
    case 0:
      include __DIR__ . '/../app/views/user/step0.php';
      break;

    case 1:
      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        if ($name === '' || mb_strlen($name) < 2) {
          $error = 'กรุณากรอกชื่อ-นามสกุลให้ถูกต้อง';
        } else {
          $_SESSION['booking']['full_name'] = $name;
          $go(2);
        }
      }
      include __DIR__ . '/../app/views/user/step1.php';
      break;

    case 2:
      if (empty($_SESSION['booking']['full_name'])) {
        $go(1);
      }
      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $cid = preg_replace('/\s+/', '', (string)($_POST['citizen_id'] ?? ''));
        if (!is_valid_thai_id($cid)) {
          $error = 'เลขบัตรประชาชนไม่ถูกต้อง';
        } else {
          $_SESSION['booking']['citizen_id'] = $cid;

          // Try to detect existing phone for this CID (optional)
          // If DB is not configured, we just skip this feature.
          try {
            $pdo = $get_pdo();
            $existing = get_first_phone_for_cid($pdo, $cid);
            $_SESSION['booking']['existing_phone'] = $existing ?: '';
          } catch (Throwable $e) {
            $_SESSION['booking']['existing_phone'] = '';
          }

          $go(3);
        }
      }
      include __DIR__ . '/../app/views/user/step2.php';
      break;

    case 3:
      if (empty($_SESSION['booking']['citizen_id'])) {
        $go(2);
      }

      // Phone confirmation sub-step
      if (isset($_SESSION['booking']['_phone_needs_confirm']) && $_SESSION['booking']['_phone_needs_confirm'] === true) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
          $candidate = (string)($_SESSION['booking']['phone_candidate'] ?? '');
          $existing  = (string)($_SESSION['booking']['existing_phone'] ?? '');

          if (isset($_POST['use_new'])) {
            $_SESSION['booking']['phone'] = $candidate;
          } elseif (isset($_POST['use_old'])) {
            $_SESSION['booking']['phone'] = $existing;
          } else {
            $error = 'กรุณาเลือกตัวเลือก';
          }

          unset($_SESSION['booking']['_phone_needs_confirm']);
          unset($_SESSION['booking']['phone_candidate']);

          if ($error === '') {
            $go(4);
          }
        }

        include __DIR__ . '/../app/views/user/step3_confirm.php';
        break;
      }

      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $phone = preg_replace('/\s+/', '', (string)($_POST['phone'] ?? ''));
        if (!is_valid_phone($phone)) {
          $error = 'เบอร์โทรไม่ถูกต้อง';
        } else {
          $existing = (string)($_SESSION['booking']['existing_phone'] ?? '');
          if ($existing !== '' && $existing !== $phone) {
            $_SESSION['booking']['_phone_needs_confirm'] = true;
            $_SESSION['booking']['phone_candidate'] = $phone;
            $go(3); // reload into confirm view
          }
          $_SESSION['booking']['phone'] = $phone;
          $go(4);
        }
      }
      include __DIR__ . '/../app/views/user/step3.php';
      break;

    case 4:
      if (empty($_SESSION['booking']['phone'])) {
        $go(3);
      }

      // Build allowed Thursday dates (<= 30 days) and exclude public holidays
      $tz = new DateTimeZone('Asia/Bangkok');
      $today = new DateTime('today', $tz);
      $max = (clone $today)->modify('+30 days');
      $dates = [];
      $d = clone $today;
      while ($d <= $max) {
        if ($d->format('N') == 4) {
          $ds = $d->format('Y-m-d');
          if (!in_array($ds, $PUBLIC_HOLIDAYS ?? [], true)) {
            $dates[] = $ds;
          }
        }
        $d->modify('+1 day');
      }

      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $date = (string)($_POST['date'] ?? '');
        if (!in_array($date, $dates, true)) {
          $error = 'วันที่เลือกไม่ถูกต้อง หรือไม่อยู่ในเงื่อนไข';
        } else {
          // Optional: prevent duplicate booking on same date (requires DB)
          try {
            $pdo = $get_pdo();
            if (has_booking_on_date($pdo, $_SESSION['booking']['citizen_id'], $date)) {
              $error = 'คุณมีการจองในวันดังกล่าวแล้ว';
            }
          } catch (Throwable $e) {
            // If DB not available, allow progressing (but confirmation will fail later)
          }

          if ($error === '') {
            $_SESSION['booking']['date'] = $date;
            $go(5);
          }
        }
      }

      include __DIR__ . '/../app/views/user/step4.php';
      break;

    case 5:
      if (empty($_SESSION['booking']['date'])) {
        $go(4);
      }

      // Slots require DB
      try {
        $pdo = $get_pdo();
      } catch (Throwable $e) {
        http_response_code(500);
        echo "DB ยังไม่พร้อมใช้งานบน Vercel (กรุณาตั้งค่า Environment Variables: DB_HOST, DB_NAME, DB_USER, DB_PASS)";
        exit;
      }

      $slots = available_slots($pdo, $_SESSION['booking']['date']);

      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $slot = (string)($_POST['time_slot'] ?? '');
        if (!in_array($slot, $slots['all'], true)) {
          $error = 'กรุณาเลือกช่วงเวลา';
        } elseif (in_array($slot, $slots['busy'], true)) {
          $error = 'ช่วงเวลานี้ถูกจองแล้ว กรุณาเลือกเวลาอื่น';
        } else {
          $_SESSION['booking']['time_slot'] = $slot;
          $go(6);
        }
      }

      include __DIR__ . '/../app/views/user/step5.php';
      break;

    case 6:
      if (empty($_SESSION['booking']['time_slot'])) {
        $go(5);
      }

      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['cancel'])) {
          unset($_SESSION['booking']);
          session_regenerate_id(true);
          $go(0);
        }

        if (isset($_POST['confirm'])) {
          try {
            $pdo = $get_pdo();
          } catch (Throwable $e) {
            $error = 'DB ยังไม่พร้อมใช้งานบน Vercel (กรุณาตั้งค่า Environment Variables)';
            include __DIR__ . '/../app/views/user/step6.php';
            break;
          }

          $data = $_SESSION['booking'];
          $token = random_token(24);

          // Insert booking
          $stmt = $pdo->prepare("INSERT INTO appointments (full_name, citizen_id, phone, date, time_slot, token, created_at, is_deleted) VALUES (:full_name, :citizen_id, :phone, :date, :time_slot, :token, NOW(), 0)");
          $stmt->execute([
            ':full_name'  => $data['full_name'],
            ':citizen_id' => $data['citizen_id'],
            ':phone'      => $data['phone'],
            ':date'       => $data['date'],
            ':time_slot'  => $data['time_slot'],
            ':token'      => $token,
          ]);

          // Success screen
          unset($_SESSION['booking']);
          session_regenerate_id(true);

          echo "<!doctype html><html lang=\"th\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">";
          include __DIR__ . '/../app/includes/head.php';
          echo "<title>สำเร็จ</title></head><body class=\"bg-slate-50\"><div class=\"max-w-xl mx-auto p-6\"><div class=\"bg-white rounded-2xl shadow p-6\">";
          echo "<h2 class=\"text-lg font-semibold mb-2\">จองคิวสำเร็จ</h2>";
          echo "<p class=\"text-slate-700\">รหัสการจอง: <span class=\"font-mono\">" . htmlspecialchars($token) . "</span></p>";
          echo "<div class=\"mt-4\"><a class=\"px-4 py-2 rounded-lg bg-blue-600 text-white\" href=\"/\">กลับหน้าแรก</a></div>";
          echo "</div></div></body></html>";
          exit;
        }
      }

      include __DIR__ . '/../app/views/user/step6.php';
      break;

    default:
      http_response_code(404);
      echo 'Not Found';
  }
} catch (Throwable $e) {
  http_response_code(500);
  echo 'Server error';
}
