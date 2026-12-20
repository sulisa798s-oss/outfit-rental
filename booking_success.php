<?php
require 'config/db.php';
$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT r.*, c.full_name, c.phone,
        ri.quantity, ri.days, ri.unit_price, ri.deposit AS item_deposit,
        v.size, v.color, o.name AS outfit_name
    FROM rentals r
    JOIN customers c       ON c.customer_id = r.customer_id
    JOIN rental_items ri   ON ri.rental_id  = r.rental_id
    JOIN outfit_variants v ON v.variant_id  = ri.variant_id
    JOIN outfits o         ON o.outfit_id   = v.outfit_id
    WHERE r.rental_id = ?");
$st->execute([$id]);
$b = $st->fetch();
if (!$b) { http_response_code(404); die('ບໍ່ພົບການຈອງ'); }

$pageTitle = 'ຈອງສຳເລັດ';
require 'includes/header.php';
?>
<main class="container my-5" style="max-width:640px">
  <div class="summary-box p-4 text-center">
    <div style="font-size:56px">✅</div>
    <h3 class="fw-bold">ຈອງສຳເລັດແລ້ວ!</h3>
    <p class="text-muted">ເລກໃບເຊົ່າ: <b>#<?= str_pad($b['rental_id'], 5, '0', STR_PAD_LEFT) ?></b></p>
    <hr>
    <div class="text-start">
      <p class="mb-1"><b>ຊຸດ:</b> <?= htmlspecialchars($b['outfit_name']) ?> (<?= htmlspecialchars($b['color']) ?>, ໄຊສ໌ <?= $b['size'] ?>) × <?= $b['quantity'] ?></p>
      <p class="mb-1"><b>ຜູ້ເຊົ່າ:</b> <?= htmlspecialchars($b['full_name']) ?> · <?= htmlspecialchars($b['phone']) ?></p>
      <p class="mb-1"><b>ວັນຮັບ:</b> <?= $b['pickup_date'] ?> &nbsp; <b>ວັນຄືນ:</b> <?= $b['return_date'] ?> (<?= $b['days'] ?> ມື້)</p>
      <p class="mb-1"><b>ວິທີຮັບ:</b> <?= $b['delivery_method'] === 'delivery' ? 'ຈັດສົ່ງເຖິງບ້ານ' : 'ມາຮັບເອງທີ່ຮ້ານ' ?></p>
      <p class="mb-1"><b>ຄ່າເຊົ່າ:</b> <?= number_format($b['unit_price'] * $b['days'] * $b['quantity']) ?> ກີບ</p>
      <p class="mb-1"><b>ເງິນມັດຈຳ:</b> <?= number_format($b['item_deposit']) ?> ກີບ</p>
      <p class="fs-5 mt-2"><b>ລວມ:</b> <span class="price"><?= number_format($b['total_amount']) ?> ກີບ</span></p>
    </div>
    <div class="alert alert-info text-start mt-3 mb-3 small">
      ສະຖານະ: <b>ລໍຖ້າຢືນຢັນ</b>. ທາງຮ້ານຈະຕິດຕໍ່ກັບທ່ານທາງເບີໂທ / WhatsApp ເພື່ອຢືນຢັນ ແລະ ແຈ້ງວິທີຊຳລະ.
    </div>
    <a href="index.php" class="btn btn-brand">ກັບໜ້າຫຼັກ</a>
  </div>
</main>
<?php require 'includes/footer.php'; ?>