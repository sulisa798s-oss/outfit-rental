<?php
define('PUBLIC_PAGE', true);
require '_auth.php';

if (!empty($_SESSION['admin_id'])) { header('Location: index.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
    $st->execute([trim($_POST['username'] ?? '')]);
    $a = $st->fetch();
    if ($a && password_verify($_POST['password'] ?? '', $a['password'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id']   = $a['admin_id'];
        $_SESSION['admin_name'] = $a['username'];
        header('Location: index.php');
        exit;
    }
    usleep(600000);
    $error = 'ຊື່ຜູ້ໃຊ້ ຫຼື ລະຫັດຜ່ານບໍ່ຖືກຕ້ອງ';
}
?>
<!DOCTYPE html>
<html lang="lo"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ເຂົ້າສູ່ລະບົບ Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@400;600;700&display=swap" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet"></head>
<body style="background:linear-gradient(135deg,#1f2937,#7c2d4f);min-height:100vh">
<div class="container" style="max-width:400px;padding-top:12vh">
  <div class="summary-box p-4">
    <h4 class="fw-bold text-center mb-1">⚙️ ລະບົບຫຼັງບ້ານ</h4>
    <p class="text-center text-muted mb-4">ເຂົ້າສູ່ລະບົບສຳລັບເຈົ້າຂອງຮ້ານ</p>
    <?php if ($error): ?><div class="alert alert-danger py-2"><?= h($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input class="form-control mb-3" name="username" placeholder="ຊື່ຜູ້ໃຊ້" required
             autocomplete="off" readonly onfocus="this.removeAttribute('readonly')">
      <div class="input-group mb-3">
        <input class="form-control" type="password" name="password" id="pw" placeholder="ລະຫັດຜ່ານ" required
               autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')">
        <button class="btn btn-outline-secondary" type="button" id="pwToggle">ສະແດງ</button>
      </div>
      <button class="btn btn-brand w-100">ເຂົ້າສູ່ລະບົບ</button>
    </form>
    <script>
    document.getElementById('pwToggle').addEventListener('click', function () {
      const pw = document.getElementById('pw');
      const show = pw.type === 'password';
      pw.type = show ? 'text' : 'password';
      this.textContent = show ? 'ເຊື່ອງ' : 'ສະແດງ';
    });
    </script>
  </div>
</div>
</body></html>