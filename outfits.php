<?php
require '_auth.php';
$pageTitle = 'ຈັດການຊຸດ';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $used = $pdo->prepare("SELECT COUNT(*) FROM rental_items ri
        JOIN outfit_variants v ON v.variant_id = ri.variant_id WHERE v.outfit_id = ?");
    $used->execute([$id]);
    if ((int)$used->fetchColumn() > 0) {
        $pdo->prepare("UPDATE outfits SET status='inactive' WHERE outfit_id=?")->execute([$id]);
        $_SESSION['flash'] = 'ຊຸດນີ້ເຄີຍຖືກເຊົ່າ ຈຶ່ງບໍ່ລຶບອອກ ແຕ່ປິດການສະແດງໃນໜ້າເວັບແທນ';
    } else {
        $img = $pdo->prepare("SELECT image_url FROM outfits WHERE outfit_id=?");
        $img->execute([$id]);
        $mainPath = $img->fetchColumn();

        $vImgs = $pdo->prepare("SELECT image_url FROM outfit_variants WHERE outfit_id=? AND image_url IS NOT NULL");
        $vImgs->execute([$id]);
        $variantPaths = $vImgs->fetchAll(PDO::FETCH_COLUMN);

        $pdo->prepare("DELETE FROM outfits WHERE outfit_id=?")->execute([$id]);

        $pathsToDelete = array_filter(array_merge([$mainPath], $variantPaths));
        foreach (array_unique($pathsToDelete) as $path) {
            if (str_starts_with($path, 'assets/img/') && is_file(__DIR__ . '/../' . $path)) {
                @unlink(__DIR__ . '/../' . $path);
            }
        }
        $_SESSION['flash'] = 'ລຶບຊຸດແລ້ວ';
    }
    header('Location: outfits.php');
    exit;
}

$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);

$rows = $pdo->query("SELECT o.*, COALESCE(SUM(v.stock),0) AS total_stock, COUNT(v.variant_id) AS n_variants
    FROM outfits o LEFT JOIN outfit_variants v ON v.outfit_id = o.outfit_id
    GROUP BY o.outfit_id ORDER BY o.outfit_id DESC")->fetchAll();

require '_header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="fw-bold mb-0">ຈັດການຊຸດ</h3>
  <a href="outfit_form.php" class="btn btn-brand">+ ເພີ່ມຊຸດໃໝ່</a>
</div>
<?php if ($flash): ?><div class="alert alert-success"><?= h($flash) ?></div><?php endif; ?>

<div class="summary-box p-3">
<div class="table-responsive">
<table class="table align-middle mb-0">
  <thead><tr><th style="width:80px">ຮູບ</th><th>ຊື່ຊຸດ</th><th>ໝວດ</th><th>ລາຄາ/ມື້</th><th>ມັດຈຳ</th><th>ສີ/ໄຊສ໌</th><th>ສະຕັອກ</th><th>ສະຖານະ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $o): ?>
    <tr>
      <td>
        <?php if ($o['image_url']): ?>
          <img src="../<?= h($o['image_url']) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:8px">
        <?php else: ?><div class="thumb" style="width:60px;height:60px;font-size:28px;border-radius:8px">👗</div><?php endif; ?>
      </td>
      <td class="fw-semibold"><?= h($o['name']) ?></td>
      <td><?= h($o['category']) ?></td>
      <td><?= number_format($o['price_per_day']) ?></td>
      <td><?= number_format($o['deposit']) ?></td>
      <td><?= (int)$o['n_variants'] ?> ແບບ</td>
      <td><?= (int)$o['total_stock'] ?></td>
      <td><?= $o['status'] === 'active' ? '<span class="badge bg-success">ສະແດງ</span>' : '<span class="badge bg-secondary">ປິດ</span>' ?></td>
      <td class="text-nowrap">
        <a class="btn btn-sm btn-outline-secondary" href="outfit_form.php?id=<?= $o['outfit_id'] ?>">ແກ້ໄຂ</a>
        <form method="post" class="d-inline" onsubmit="return confirm('ຢືນຢັນການລຶບຊຸດນີ້?')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= $o['outfit_id'] ?>">
          <button class="btn btn-sm btn-outline-danger">ລຶບ</button>
        </form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="9" class="text-center text-muted">ຍັງບໍ່ມີຊຸດ</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
</div>
<?php require '_footer.php'; ?>