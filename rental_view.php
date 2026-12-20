<?php
require '_auth.php';

$id = (int)($_GET['id'] ?? 0);
$STATUSES = ['pending'=>'ລໍຖ້າຢືນຢັນ','confirmed'=>'ຢືນຢັນແລ້ວ','renting'=>'ກຳລັງເຊົ່າ','returned'=>'ຄືນແລ້ວ','cancelled'=>'ຍົກເລີກ'];
$PTYPES   = ['rental'=>'ຄ່າເຊົ່າ','deposit'=>'ມັດຈຳ','refund'=>'ຄືນມັດຈຳ','fine'=>'ຄ່າປັບ'];
$METHODS  = ['cash'=>'ເງິນສົດ','transfer'=>'ໂອນ','qr'=>'QR (BCEL OnePay ແລະອື່ນໆ)'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'status') {
        $new = $_POST['status'] ?? '';
        if (isset($STATUSES[$new])) {
            $pdo->prepare("UPDATE rentals SET status=? WHERE rental_id=?")->execute([$new, $id]);
            if ($new === 'returned') {
                $cond = ($_POST['condition'] ?? 'normal') === 'damaged' ? 'damaged' : 'normal';
                $pdo->prepare("UPDATE rental_items SET return_condition=? WHERE rental_id=?")->execute([$cond, $id]);
            }
            $_SESSION['flash'] = 'ອັບເດດສະຖານະແລ້ວ';
        }
    } elseif ($action === 'payment') {
        $amount = $_POST['amount'] ?? '';
        $type   = $_POST['payment_type'] ?? '';
        $method = $_POST['method'] ?? '';
        if (is_numeric($amount) && $amount > 0 && isset($PTYPES[$type]) && isset($METHODS[$method])) {
            $pdo->prepare("INSERT INTO payments (rental_id, amount, payment_type, method) VALUES (?,?,?,?)")
                ->execute([$id, $amount, $type, $method]);
            $_SESSION['flash'] = 'ບັນທຶກການຊຳລະແລ້ວ';
        } else {
            $_SESSION['flash_err'] = 'ຂໍ້ມູນການຊຳລະບໍ່ຖືກຕ້ອງ';
        }
    }
    header('Location: rental_view.php?id=' . $id);
    exit;
}

$flash = $_SESSION['flash'] ?? ''; $flashErr = $_SESSION['flash_err'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_err']);

$st = $pdo->prepare("SELECT r.*, c.full_name, c.phone, c.email, c.address
    FROM rentals r JOIN customers c ON c.customer_id = r.customer_id WHERE r.rental_id = ?");
$st->execute([$id]);
$r = $st->fetch();
if (!$r) die('ບໍ່ພົບໃບເຊົ່າ');

$it = $pdo->prepare("SELECT ri.*, v.size, v.color, v.color_hex, o.name
    FROM rental_items ri
    JOIN outfit_variants v ON v.variant_id = ri.variant_id
    JOIN outfits o ON o.outfit_id = v.outfit_id WHERE ri.rental_id = ?");
$it->execute([$id]);
$items = $it->fetchAll();

$pm = $pdo->prepare("SELECT * FROM payments WHERE rental_id = ? ORDER BY paid_at DESC, payment_id DESC");
$pm->execute([$id]);
$pays = $pm->fetchAll();

$sum = ['rental'=>0, 'deposit'=>0, 'refund'=>0, 'fine'=>0];
foreach ($pays as $p) $sum[$p['payment_type']] += $p['amount'];
$paid = $sum['rental'] + $sum['deposit'];
$due  = max(0, $r['total_amount'] - $paid);

$pageTitle = 'ໃບເຊົ່າ #' . str_pad($id, 5, '0', STR_PAD_LEFT);
require '_header.php';
?>
<a href="rentals.php" class="text-decoration-none">← ກັບຄືນລາຍການ</a>
<div class="d-flex align-items-center gap-3 my-3">
  <h3 class="fw-bold mb-0">ໃບເຊົ່າ #<?= str_pad($id, 5, '0', STR_PAD_LEFT) ?></h3>
  <?= status_badge($r['status']) ?>
</div>

<?php if ($flash): ?><div class="alert alert-success py-2"><?= h($flash) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-danger py-2"><?= h($flashErr) ?></div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="summary-box p-4 mb-4">
      <h5 class="fw-bold mb-3">ລູກຄ້າ ແລະ ການຮັບຊຸດ</h5>
      <p class="mb-1"><b>ຊື່:</b> <?= h($r['full_name']) ?></p>
      <p class="mb-1"><b>ເບີໂທ:</b> <?= h($r['phone']) ?>
        <a class="small ms-2" href="https://wa.me/<?= preg_replace('/\D/', '', $r['phone']) ?>" target="_blank">ເປີດ WhatsApp</a></p>
      <?php if ($r['email']): ?><p class="mb-1"><b>ອີເມລ:</b> <?= h($r['email']) ?></p><?php endif; ?>
      <p class="mb-1"><b>ວັນສັ່ງ:</b> <?= h($r['order_date']) ?></p>
      <p class="mb-1"><b>ວັນຮັບ:</b> <?= h($r['pickup_date']) ?> &nbsp; <b>ວັນຄືນ:</b> <?= h($r['return_date']) ?></p>
      <p class="mb-0"><b>ວິທີຮັບ:</b> <?= $r['delivery_method'] === 'delivery' ? 'ຈັດສົ່ງເຖິງບ້ານ' : 'ມາຮັບເອງທີ່ຮ້ານ' ?></p>
      <?php if ($r['delivery_method'] === 'delivery' && $r['address']): ?>
        <p class="mt-1 mb-0"><b>ທີ່ຢູ່ຈັດສົ່ງ:</b> <?= nl2br(h($r['address'])) ?></p>
      <?php endif; ?>
    </div>

    <div class="summary-box p-4">
      <h5 class="fw-bold mb-3">ລາຍການຊຸດ</h5>
      <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead><tr><th>ຊຸດ</th><th>ສີ/ໄຊສ໌</th><th>ຈຳນວນ</th><th>ມື້</th><th>ລາຄາ/ມື້</th><th>ມັດຈຳ</th><th>ສະພາບຕອນຄືນ</th></tr></thead>
        <tbody>
        <?php foreach ($items as $i): ?>
          <tr>
            <td><?= h($i['name']) ?></td>
            <td><span class="dot" style="background:<?= h($i['color_hex']) ?>"></span><?= h($i['color']) ?> / <?= h($i['size']) ?></td>
            <td><?= (int)$i['quantity'] ?></td>
            <td><?= (int)$i['days'] ?></td>
            <td><?= number_format($i['unit_price']) ?></td>
            <td><?= number_format($i['deposit']) ?></td>
            <td><?= $i['return_condition'] === 'damaged' ? '<span class="badge bg-danger">ເສຍຫາຍ</span>'
                  : ($i['return_condition'] === 'normal' ? '<span class="badge bg-success">ປົກກະຕິ</span>' : '-') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="summary-box p-4 mb-4">
      <h5 class="fw-bold mb-3">ປ່ຽນສະຖານະ</h5>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="status">
        <select name="status" id="statusSel" class="form-select mb-2">
          <?php foreach ($STATUSES as $k => $lab): ?>
            <option value="<?= $k ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= $lab ?></option>
          <?php endforeach; ?>
        </select>
        <div id="condBox" class="mb-2" style="display:none">
          <label class="form-label small mb-1">ສະພາບຊຸດຕອນຄືນ</label>
          <select name="condition" class="form-select">
            <option value="normal">ປົກກະຕິ</option>
            <option value="damaged">ເສຍຫາຍ</option>
          </select>
        </div>
        <button class="btn btn-brand w-100">ບັນທຶກສະຖານະ</button>
      </form>
      <div class="form-text mt-2">ເມື່ອເປັນ "ຄືນແລ້ວ" ຫຼື "ຍົກເລີກ" ຊຸດຈະກັບມາວ່າງສຳລັບການຈອງຄັ້ງຕໍ່ໄປອັດຕະໂນມັດ.</div>
    </div>

    <div class="summary-box p-4 mb-4">
      <h5 class="fw-bold mb-3">ການເງິນ</h5>
      <div class="d-flex justify-content-between"><span>ຍອດລວມ (ເຊົ່າ + ມັດຈຳ)</span><b><?= number_format($r['total_amount']) ?></b></div>
      <div class="d-flex justify-content-between"><span>ຊຳລະແລ້ວ</span><b class="text-success"><?= number_format($paid) ?></b></div>
      <div class="d-flex justify-content-between"><span>ຍັງຄ້າງ</span><b class="<?= $due > 0 ? 'text-danger' : '' ?>"><?= number_format($due) ?></b></div>
      <hr class="my-2">
      <div class="d-flex justify-content-between"><span>ຄືນມັດຈຳແລ້ວ</span><b><?= number_format($sum['refund']) ?></b></div>
      <div class="d-flex justify-content-between"><span>ຄ່າປັບ</span><b><?= number_format($sum['fine']) ?></b></div>
    </div>

    <div class="summary-box p-4">
      <h5 class="fw-bold mb-3">ບັນທຶກການຊຳລະ</h5>
      <form method="post" class="row g-2 mb-3">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="payment">
        <div class="col-12"><input type="number" name="amount" min="1" step="1" class="form-control" placeholder="ຈຳນວນເງິນ (ກີບ)" required></div>
        <div class="col-6">
          <select name="payment_type" class="form-select">
            <?php foreach ($PTYPES as $k => $lab): ?><option value="<?= $k ?>"><?= $lab ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-6">
          <select name="method" class="form-select">
            <?php foreach ($METHODS as $k => $lab): ?><option value="<?= $k ?>"><?= $lab ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-12"><button class="btn btn-brand w-100">ບັນທຶກ</button></div>
      </form>

      <table class="table table-sm mb-0">
        <tbody>
        <?php foreach ($pays as $p): ?>
          <tr>
            <td><?= h($PTYPES[$p['payment_type']] ?? $p['payment_type']) ?><br>
                <small class="text-muted"><?= h($METHODS[$p['method']] ?? $p['method']) ?> · <?= h($p['paid_at']) ?></small></td>
            <td class="text-end <?= $p['payment_type'] === 'refund' ? 'text-danger' : '' ?>">
              <?= $p['payment_type'] === 'refund' ? '-' : '' ?><?= number_format($p['amount']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pays): ?><tr><td class="text-muted">ຍັງບໍ່ມີການຊຳລະ</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
const sel = document.getElementById('statusSel');
const box = document.getElementById('condBox');
const toggle = () => box.style.display = sel.value === 'returned' ? '' : 'none';
sel.addEventListener('change', toggle); toggle();
</script>
<?php require '_footer.php'; ?>