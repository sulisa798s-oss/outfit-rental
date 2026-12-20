<?php
require '_auth.php';
$pageTitle = 'ໃບເຊົ່າ';

$status = $_GET['status'] ?? '';
$q = trim($_GET['q'] ?? '');
$valid = ['pending','confirmed','renting','returned','cancelled'];

$where = []; $params = [];
if (in_array($status, $valid, true)) { $where[] = 'r.status = ?'; $params[] = $status; } else { $status = ''; }
if ($q !== '') { $where[] = '(c.full_name LIKE ? OR c.phone LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }

$sql = "SELECT r.*, c.full_name, c.phone,
        (SELECT COALESCE(SUM(amount),0) FROM payments p
          WHERE p.rental_id = r.rental_id AND p.payment_type IN ('rental','deposit')) AS paid
        FROM rentals r JOIN customers c ON c.customer_id = r.customer_id "
      . ($where ? 'WHERE ' . implode(' AND ', $where) . ' ' : '')
      . "ORDER BY r.rental_id DESC LIMIT 200";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$tabs = ['' => 'ທັງໝົດ', 'pending' => 'ລໍຖ້າຢືນຢັນ', 'confirmed' => 'ຢືນຢັນແລ້ວ', 'renting' => 'ກຳລັງເຊົ່າ', 'returned' => 'ຄືນແລ້ວ', 'cancelled' => 'ຍົກເລີກ'];

require '_header.php';
?>
<h3 class="fw-bold mb-3">ໃບເຊົ່າ</h3>

<div class="d-flex flex-wrap gap-2 mb-3">
  <?php foreach ($tabs as $k => $label): ?>
    <a href="rentals.php?status=<?= $k ?>&q=<?= urlencode($q) ?>"
       class="btn btn-outline-secondary btn-sm cat-pill <?= $status === $k ? 'active' : '' ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<form class="mb-3" method="get">
  <input type="hidden" name="status" value="<?= h($status) ?>">
  <div class="input-group" style="max-width:420px">
    <input name="q" class="form-control" placeholder="ຄົ້ນຫາຊື່ ຫຼື ເບີໂທ" value="<?= h($q) ?>">
    <button class="btn btn-brand">ຄົ້ນຫາ</button>
  </div>
</form>

<div class="summary-box p-3">
<div class="table-responsive">
<table class="table align-middle mb-0">
  <thead><tr><th>#</th><th>ລູກຄ້າ</th><th>ວັນຮັບ - ວັນຄືນ</th><th>ວິທີຮັບ</th><th>ຍອດລວມ</th><th>ຊຳລະແລ້ວ</th><th>ສະຖານະ</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
      $late = $r['status'] === 'renting' && $r['return_date'] < date('Y-m-d'); ?>
    <tr>
      <td>#<?= str_pad($r['rental_id'], 5, '0', STR_PAD_LEFT) ?></td>
      <td><?= h($r['full_name']) ?><br><small class="text-muted"><?= h($r['phone']) ?></small></td>
      <td><?= h($r['pickup_date']) ?> → <?= h($r['return_date']) ?>
          <?php if ($late): ?><span class="badge bg-danger">ເກີນກຳນົດ</span><?php endif; ?></td>
      <td><?= $r['delivery_method'] === 'delivery' ? 'ຈັດສົ່ງ' : 'ມາຮັບເອງ' ?></td>
      <td><?= number_format($r['total_amount']) ?></td>
      <td class="<?= $r['paid'] >= $r['total_amount'] ? 'text-success' : 'text-danger' ?>"><?= number_format($r['paid']) ?></td>
      <td><?= status_badge($r['status']) ?></td>
      <td><a class="btn btn-sm btn-outline-secondary" href="rental_view.php?id=<?= $r['rental_id'] ?>">ເປີດ</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted">ບໍ່ພົບຂໍ້ມູນ</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
</div>
<?php require '_footer.php'; ?>