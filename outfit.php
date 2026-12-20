<?php
require 'config/db.php';

function availableQty(PDO $pdo, array $variant, string $start, string $end): int {
    $endX = max($end, date('Y-m-d', strtotime($start . ' +1 day')));
    $q = $pdo->prepare("SELECT COALESCE(SUM(ri.quantity),0)
        FROM rental_items ri JOIN rentals r ON r.rental_id = ri.rental_id
        WHERE ri.variant_id = ? AND r.status IN ('pending','confirmed','renting')
          AND r.pickup_date < ?
          AND GREATEST(r.return_date, DATE_ADD(r.pickup_date, INTERVAL 1 DAY)) > ?");
    $q->execute([$variant['variant_id'], $endX, $start]);
    return (int)$variant['stock'] - (int)$q->fetchColumn();
}

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT * FROM outfits WHERE outfit_id = ? AND status = 'active'");
$st->execute([$id]);
$outfit = $st->fetch();
if (!$outfit) { http_response_code(404); die('ບໍ່ພົບຊຸດນີ້'); }

$vs = $pdo->prepare("SELECT * FROM outfit_variants WHERE outfit_id = ?
                     ORDER BY FIELD(size,'S','M','L','XL','XXL'), color");
$vs->execute([$id]);
$variants = $vs->fetchAll();

$colors = [];  $sizes = [];
foreach ($variants as $v) { $colors[$v['color']] = $v['color_hex']; $sizes[$v['size']] = true; }
$sizes = array_keys($sizes);

$f = ['name'=>'','phone'=>'','email'=>'','address'=>'','color'=>'','size'=>'',
      'pickup_date'=>'','return_date'=>'','delivery'=>'pickup','qty'=>'1'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');

    if ($f['name'] === '')  $errors[] = 'ກະລຸນາໃສ່ຊື່';
    if ($f['phone'] === '') $errors[] = 'ກະລຸນາໃສ່ເບີໂທ';
    if (!in_array($f['delivery'], ['pickup','delivery'], true)) $f['delivery'] = 'pickup';
    if ($f['delivery'] === 'delivery' && $f['address'] === '') $errors[] = 'ກະລຸນາໃສ່ທີ່ຢູ່ຈັດສົ່ງ';

    $qty = max(1, min(5, (int)$f['qty']));

    $chosen = null;
    foreach ($variants as $v) {
        if ($v['color'] === $f['color'] && $v['size'] === $f['size']) { $chosen = $v; break; }
    }
    if (!$chosen) $errors[] = 'ກະລຸນາເລືອກສີ ແລະ ໄຊສ໌';

    $p = DateTime::createFromFormat('Y-m-d', $f['pickup_date']);
    $r = DateTime::createFromFormat('Y-m-d', $f['return_date']);
    $today = new DateTime('today');
    if (!$p || !$r)       $errors[] = 'ກະລຸນາເລືອກວັນຮັບ ແລະ ວັນຄືນ';
    elseif ($p < $today)  $errors[] = 'ວັນຮັບຊຸດຕ້ອງບໍ່ແມ່ນມື້ທີ່ຜ່ານມາ';
    elseif ($r < $p)      $errors[] = 'ວັນຄືນຕ້ອງຫຼັງວັນຮັບ';

    if (!$errors) {
        $days = max(1, (int)$p->diff($r)->days);
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare("SELECT * FROM outfit_variants WHERE variant_id = ? FOR UPDATE");
            $lock->execute([$chosen['variant_id']]);
            $chosen = $lock->fetch();

            if (availableQty($pdo, $chosen, $f['pickup_date'], $f['return_date']) < $qty) {
                $pdo->rollBack();
                $errors[] = 'ຂໍອະໄພ ຊຸດສີ/ໄຊສ໌ນີ້ບໍ່ວ່າງໃນວັນທີ່ເລືອກ ກະລຸນາເລືອກວັນ ຫຼື ສີ/ໄຊສ໌ອື່ນ';
            } else {
                $c = $pdo->prepare("SELECT customer_id FROM customers WHERE phone = ? LIMIT 1");
                $c->execute([$f['phone']]);
                $cid = $c->fetchColumn();
                if ($cid) {
                    $pdo->prepare("UPDATE customers SET full_name=?, email=?, address=? WHERE customer_id=?")
                        ->execute([$f['name'], $f['email'], $f['address'], $cid]);
                } else {
                    $pdo->prepare("INSERT INTO customers (full_name, phone, email, address) VALUES (?,?,?,?)")
                        ->execute([$f['name'], $f['phone'], $f['email'], $f['address']]);
                    $cid = $pdo->lastInsertId();
                }

                $rent    = $outfit['price_per_day'] * $days * $qty;
                $deposit = $outfit['deposit'] * $qty;

                $pdo->prepare("INSERT INTO rentals (customer_id, pickup_date, return_date, delivery_method, status, total_amount)
                               VALUES (?,?,?,?, 'pending', ?)")
                    ->execute([$cid, $f['pickup_date'], $f['return_date'], $f['delivery'], $rent + $deposit]);
                $rid = $pdo->lastInsertId();

                $pdo->prepare("INSERT INTO rental_items (rental_id, variant_id, quantity, days, unit_price, deposit)
                               VALUES (?,?,?,?,?,?)")
                    ->execute([$rid, $chosen['variant_id'], $qty, $days, $outfit['price_per_day'], $deposit]);

                $pdo->commit();
                header("Location: booking_success.php?id=" . $rid);
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'ເກີດຂໍ້ຜິດພາດ: ' . $e->getMessage();
        }
    }
}

$pageTitle = $outfit['name'];
require 'includes/header.php';
?>

<main class="container my-5">
  <a href="index.php" class="text-decoration-none">← ກັບຄືນ</a>

  <div class="row g-4 mt-1">
    <div class="col-lg-5">
      <div class="card card-outfit">
        <div class="thumb" style="height:340px;font-size:110px">
          <?php if ($outfit['image_url']): ?>
            <img id="outfitMainImg" src="<?= htmlspecialchars($outfit['image_url']) ?>" alt="">
          <?php else: ?>
            <img id="outfitMainImg" src="" alt="" style="display:none">
            <span id="outfitNoImg">👗</span>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <small class="text-muted"><?= htmlspecialchars($outfit['category']) ?></small>
          <h3 class="fw-bold"><?= htmlspecialchars($outfit['name']) ?></h3>
          <p><?= nl2br(htmlspecialchars($outfit['description'] ?? '')) ?></p>
          <p class="price fs-4 mb-1"><?= number_format($outfit['price_per_day']) ?> ກີບ/ມື້</p>
          <p class="text-muted mb-0">ເງິນມັດຈຳ: <?= number_format($outfit['deposit']) ?> ກີບ (ຄືນເມື່ອສົ່ງຊຸດ)</p>
        </div>
      </div>
    </div>

    <div class="col-lg-7">
      <form method="post" class="summary-box p-4" id="bookForm">
        <h4 class="fw-bold mb-3">ຈອງຊຸດນີ້</h4>

        <?php foreach ($errors as $e): ?>
          <div class="alert alert-danger py-2"><?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>

        <label class="fw-semibold mb-2">1. ເລືອກສີ <span id="colorName" class="text-muted fw-normal"></span></label>
        <div class="mb-3">
          <?php foreach ($colors as $name => $hex): ?>
            <label class="swatch" title="<?= htmlspecialchars($name) ?>">
              <input type="radio" name="color" value="<?= htmlspecialchars($name) ?>"
                     <?= $f['color'] === $name ? 'checked' : '' ?> required>
              <span style="background:<?= htmlspecialchars($hex) ?>"></span>
            </label>
          <?php endforeach; ?>
        </div>

        <label class="fw-semibold mb-2">2. ເລືອກໄຊສ໌</label>
        <div class="mb-3 d-flex flex-wrap gap-2">
          <?php foreach ($sizes as $s): ?>
            <input type="radio" class="btn-check" name="size" id="size_<?= $s ?>" value="<?= $s ?>"
                   <?= $f['size'] === $s ? 'checked' : '' ?> required>
            <label class="btn btn-outline-secondary btn-size" for="size_<?= $s ?>"><?= $s ?></label>
          <?php endforeach; ?>
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-5">
            <label class="fw-semibold mb-1">3. ວັນຮັບຊຸດ</label>
            <input type="date" name="pickup_date" id="pickup" class="form-control"
                   min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($f['pickup_date']) ?>" required>
          </div>
          <div class="col-md-5">
            <label class="fw-semibold mb-1">ວັນຄືນຊຸດ</label>
            <input type="date" name="return_date" id="ret" class="form-control"
                   min="<?= date('Y-m-d') ?>" value="<?= htmlspecialchars($f['return_date']) ?>" required>
          </div>
          <div class="col-md-2">
            <label class="fw-semibold mb-1">ຈຳນວນ</label>
            <input type="number" name="qty" id="qty" class="form-control" min="1" max="5"
                   value="<?= (int)$f['qty'] ?: 1 ?>">
          </div>
        </div> class="form-text mb-3">ຄິດຄ່າເຊົ່າຕາມຈຳນວນຄືນທີ່ເກັບຊຸດໄວ້ ວັນຄືນຊຸດບໍ່ຄິດຄ່າເຊົ່າ</div>

        <hr>
        <label class="fw-semibold mb-2">4. ຂໍ້ມູນຜູ້ເຊົ່າ</label>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <input type="text" name="name" class="form-control" placeholder="ຊື່-ນາມສະກຸນ *"
                   value="<?= htmlspecialchars($f['name']) ?>" required>
          </div>
          <div class="col-md-6">
            <input type="text" name="phone" class="form-control" placeholder="ເບີໂທ / WhatsApp *"
                   value="<?= htmlspecialchars($f['phone']) ?>" required>
          </div>
          <div class="col-12">
            <input type="email" name="email" class="form-control" placeholder="ອີເມລ (ບໍ່ບັງຄັບ)"
                   value="<?= htmlspecialchars($f['email']) ?>">
          </div>
        </div>

        <label class="fw-semibold mb-2">5. ວິທີຮັບຊຸດ</label>
        <div class="mb-3">
          <div class="form-check">
            <input class="form-check-input" type="radio" name="delivery" id="d1" value="pickup"
                   <?= $f['delivery'] !== 'delivery' ? 'checked' : '' ?>>
            <label class="form-check-label" for="d1">ມາຮັບເອງທີ່ຮ້ານ</label>
          </div>
          <div class="form-check">
            <input class="form-check-input" type="radio" name="delivery" id="d2" value="delivery"
                   <?= $f['delivery'] === 'delivery' ? 'checked' : '' ?>>
            <label class="form-check-label" for="d2">ຈັດສົ່ງເຖິງບ້ານ</label>
          </div>
          <textarea name="address" id="addr" class="form-control mt-2" rows="2"
                    placeholder="ທີ່ຢູ່ຈັດສົ່ງ (ຖ້າເລືອກຈັດສົ່ງ)"><?= htmlspecialchars($f['address']) ?></textarea>
        </div>

        <div class="bg-light rounded-3 p-3 mb-3">
          <div class="d-flex justify-content-between"><span>ຈຳນວນມື້</span><b id="sDays">-</b></div>
          <div class="d-flex justify-content-between"><span>ຄ່າເຊົ່າ</span><b id="sRent">-</b></div>
          <div class="d-flex justify-content-between"><span>ເງິນມັດຈຳ</span><b id="sDep">-</b></div>
          <hr class="my-2">
          <div class="d-flex justify-content-between fs-5"><span>ລວມທີ່ຕ້ອງຊຳລະ</span><b class="price" id="sTotal">-</b></div>
        </div>

        <button class="btn btn-brand btn-lg w-100">ຢືນຢັນການຈອງ</button>
      </form>
    </div>
  </div>
</main>

<script>
const variants = <?= json_encode($variants, JSON_UNESCAPED_UNICODE) ?>;
const defaultImg = <?= json_encode($outfit['image_url'] ?? '', JSON_UNESCAPED_UNICODE) ?>;
const price = <?= (float)$outfit['price_per_day'] ?>;
const deposit = <?= (float)$outfit['deposit'] ?>;
const fmt = n => Math.round(n).toLocaleString('en-US') + ' ກີບ';

function updateColorImage(colorVal) {
  const mainImg = document.getElementById('outfitMainImg');
  const noImg = document.getElementById('outfitNoImg');
  if (!mainImg) return;

  let matchedImg = '';
  if (colorVal) {
    const found = variants.find(v => v.color === colorVal && v.image_url);
    if (found) matchedImg = found.image_url;
  }
  const targetSrc = matchedImg || defaultImg;

  if (targetSrc) {
    mainImg.src = targetSrc;
    mainImg.style.display = '';
    if (noImg) noImg.style.display = 'none';
  } else {
    mainImg.removeAttribute('src');
    mainImg.style.display = 'none';
    if (noImg) noImg.style.display = '';
  }
}

function updateSizes() {
  const c = document.querySelector('input[name=color]:checked');
  document.getElementById('colorName').textContent = c ? '· ' + c.value : '';
  updateColorImage(c ? c.value : '');

  document.querySelectorAll('input[name=size]').forEach(s => {
    const ok = !c || variants.some(v => v.color === c.value && v.size === s.value && +v.stock > 0);
    s.disabled = !ok;
    if (!ok && s.checked) s.checked = false;
  });
}

function updateSummary() {
  const p = document.getElementById('pickup').value;
  const r = document.getElementById('ret').value;
  const q = Math.max(1, Math.min(5, +document.getElementById('qty').value || 1));
  if (p) document.getElementById('ret').min = p;
  if (!p || !r || r < p) {
    ['sDays','sRent','sDep','sTotal'].forEach(i => document.getElementById(i).textContent = '-');
    return;
  }
  const days = Math.max(1, Math.round((new Date(r) - new Date(p)) / 86400000));
  const rent = price * days * q, dep = deposit * q;
  document.getElementById('sDays').textContent = days + ' ມື້';
  document.getElementById('sRent').textContent = fmt(rent);
  document.getElementById('sDep').textContent = fmt(dep);
  document.getElementById('sTotal').textContent = fmt(rent + dep);
}

document.querySelectorAll('input[name=color]').forEach(e => e.addEventListener('change', updateSizes));
['pickup','ret','qty'].forEach(i => document.getElementById(i).addEventListener('input', updateSummary));
updateSizes(); updateSummary();
</script>

<?php require 'includes/footer.php'; ?>