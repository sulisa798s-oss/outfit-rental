<?php $pageTitle = $pageTitle ?? 'ຮ້ານເຊົ່າຊຸດອອກງານ'; ?>
<!DOCTYPE html>
<html lang="lo">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@400;600;700&display=swap" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand fw-bold" href="index.php">👗 ຮ້ານເຊົ່າຊຸດອອກງານ</a>
    <div class="d-flex gap-2">
      <a class="btn btn-sm btn-outline-light" href="index.php">ຊຸດທັງໝົດ</a>
      <a class="btn btn-sm btn-warning" href="admin/logout.php">⚙️ ຜູ້ດູແລ</a>
    </div>
  </div>
</nav>