<?php $pageTitle = $pageTitle ?? 'Admin'; $cur = basename($_SERVER['PHP_SELF']); ?>
<!DOCTYPE html>
<html lang="lo">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($pageTitle) ?> · Admin</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Lao:wght@400;600;700&display=swap" rel="stylesheet">
  <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <div class="container">
    <a class="navbar-brand fw-bold" href="index.php">⚙️ ລະບົບຫຼັງບ້ານ</a>
    <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#nav"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link <?= $cur === 'index.php' ? 'active' : '' ?>" href="index.php">ພາບລວມ</a></li>
        <li class="nav-item"><a class="nav-link <?= str_starts_with($cur, 'outfit') ? 'active' : '' ?>" href="outfits.php">ຊຸດ</a></li>
        <li class="nav-item"><a class="nav-link <?= str_starts_with($cur, 'rental') ? 'active' : '' ?>" href="rentals.php">ໃບເຊົ່າ</a></li>
        <li class="nav-item"><a class="nav-link" href="../index.php" target="_blank">ເບິ່ງໜ້າເວັບ</a></li>
      </ul>
      <span class="navbar-text me-3"><?= h($_SESSION['admin_name'] ?? '') ?></span>
      <a class="btn btn-sm btn-outline-light" href="logout.php">ອອກຈາກລະບົບ</a>
    </div>
  </div>
</nav>
<div class="container my-4">