<?php
require '_auth.php';
$pageTitle = 'ພາບລວມ';

$cnt = $pdo->query("SELECT status, COUNT(*) FROM rentals GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$income = $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments
    WHERE payment_type IN ('rental','fine') AND paid_at >= DATE_FORMAT(CURDATE(),'%Y-%m-01')")->fetchColumn();
$held = $pdo->query("SELECT COALESCE(SUM(CASE WHEN payment_type='deposit' THEN amount
    WHEN payment_type='refund' THEN -amount ELSE 0 END),0) FROM payments")->fetchColumn();
$overdue = (int)$pdo->query("SELECT COUNT(*) FROM rentals WHERE status='renting' AND return_date < CURDATE()")->fetchColumn();
$recent = $pdo->query("SELECT r.*, c.full_name, c.phone FROM rentals r
    JOIN customers c ON c.customer_id = r.customer_id ORDER BY r.rental_id DESC LIMIT 8")->fetchAll();

require '_header.php';
?>
<h3 class="fw-bold mb-4">ພາບລວມ</h3>

<?php if ($overdue): ?>
  <div class="alert alert-danger">⚠️ ມີ <b><?= $overdue ?></b> ໃບເຊົ່າທີ່ເກີນກຳນົດຄືນຊຸດ
    <a href="rentals.php?status=renting" class="alert-link">ເບິ່ງລາຍການ</a></div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3"><div class="summary-box p-3 h-100">
    <div class="text-muted small">ລໍຖ້າຢືນຢັນ</div>
    <div class="fs-2 fw-bold"><?= (int)($cnt['pending'] ?? 0) ?></div>
    <a href="rentals.php?status=pending" class="small">ເບິ່ງ</a></div></div>
  <div class="col-6 col-lg-3"><div class="summary-box p-3 h-100">
    <div class="text-muted small">ກຳລັງເຊົ່າ</div>
    <div class="fs-2 fw-bold"><?= (int)($cnt['renting'] ?? 0) ?></div>
    <a href="rentals.php?status=renting" class="small">ເບິ່ງ</a></div></div>
  <div class="col-6 col-lg-3"><div class="summary-box p-3 h-100">
    <div class="text-muted small">ລາຍຮັບເດືອນນີ້</div>
    <div class="fs-4 fw-bold price"><?= number_format($income) ?> ກີບ</div>
    <div class="small text-muted">ຄ່າເຊົ່າ + ຄ່າປັບ</div></div></div>
  <div class="col-6 col-lg-3"><div class="summary-box p-3 h-100">
    <div class="text-muted small">ເງິນມັດຈຳທີ່ຖືຢູ່</div>
    <div class="fs-4 fw-bold"><?= number_format($held) ?> ກີບ</div>
    <div class="small text-muted">ຕ້ອງຄືນລູກຄ້າ</div></div></div>
</div>

<div class="summary-box p-3">
  <h5 class="fw-bold mb-3">ໃບເຊົ່າຫຼ້າສຸດ</h5>
  <div class="table-responsive">
  <table class="table align-middle mb-0">
    <thead><tr><th>#</th><th>ລູກຄ້າ</th><th>ວັນຮັບ - ວັນຄືນ</th><th>ຍອດລວມ</th><th>ສະຖານະ</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($recent as $r): ?>
      <tr>
        <td>#<?= str_pad($r['rental_id'], 5, '0', STR_PAD_LEFT) ?></td>
        <td><?= h($r['full_name']) ?><br><small class="text-muted"><?= h($r['phone']) ?></small></td>
        <td><?= h($r['pickup_date']) ?> → <?= h($r['return_date']) ?></td>
        <td><?= number_format($r['total_amount']) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><a class="btn btn-sm btn-outline-secondary" href="rental_view.php?id=<?= $r['rental_id'] ?>">ເປີດ</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="6" class="text-muted text-center">ຍັງບໍ່ມີໃບເຊົ່າ</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
</div>
<?php require '_footer.php'; ?>