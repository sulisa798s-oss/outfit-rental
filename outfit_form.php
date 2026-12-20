<?php
require '_auth.php';

$id = (int)($_GET['id'] ?? 0);
$o = ['name'=>'','category'=>'','description'=>'','price_per_day'=>'','deposit'=>'0','status'=>'active','image_url'=>''];
$variants = [];

if ($id) {
    $st = $pdo->prepare("SELECT * FROM outfits WHERE outfit_id = ?");
    $st->execute([$id]);
    $o = $st->fetch();
    if (!$o) die('ບໍ່ພົບຊຸດນີ້');

    $vs = $pdo->prepare("SELECT variant_id AS id, size, color, color_hex AS hex, image_url, stock
        FROM outfit_variants WHERE outfit_id = ? ORDER BY FIELD(size,'S','M','L','XL','XXL','Free'), color");
    $vs->execute([$id]);
    $variants = $vs->fetchAll();
}

$cats = $pdo->query("SELECT DISTINCT category FROM outfits WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$errors = [];

// ຟັງຊັນຊ່ວຍກວດ ແລະ ອັບໂຫຼດຮູບ
function upload_outfit_img(array $file, string $prefix, ?string &$err): ?string {
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $err = 'ອັບໂຫຼດຮູບບໍ່ສຳເລັດ';
        return null;
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        $err = 'ຮູບໃຫຍ່ເກີນ 3 MB';
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) {
        $err = 'ຮອງຮັບສະເພາະຮູບ JPG, PNG, WEBP';
        return null;
    }
    $dir = __DIR__ . '/../assets/img/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
        $err = 'ບັນທຶກຮູບລົງເຄື່ອງບໍ່ໄດ້';
        return null;
    }
    return 'assets/img/' . $name;
}

$uploadedFiles = []; // ເກັບ path ຮູບໃໝ່ທີ່ອັບໂຫຼດໃນຮອບນີ້

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $o['name']          = trim($_POST['name'] ?? '');
    $o['category']      = trim($_POST['category'] ?? '');
    $o['description']   = trim($_POST['description'] ?? '');
    $o['price_per_day'] = $_POST['price_per_day'] ?? '';
    $o['deposit']       = $_POST['deposit'] ?? '0';
    $o['status']        = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if ($o['name'] === '') $errors[] = 'ກະລຸນາໃສ່ຊື່ຊຸດ';
    if (!is_numeric($o['price_per_day']) || $o['price_per_day'] < 0) $errors[] = 'ລາຄາຕໍ່ມື້ບໍ່ຖືກຕ້ອງ';
    if (!is_numeric($o['deposit']) || $o['deposit'] < 0) $errors[] = 'ເງິນມັດຈຳບໍ່ຖືກຕ້ອງ';

    $rows = [];
    foreach (($_POST['v'] ?? []) as $idx => $v) {
        $vid      = (int)($v['id'] ?? 0);
        $size     = trim($v['size'] ?? '');
        $color    = trim($v['color'] ?? '');
        $hex      = preg_match('/^#[0-9a-fA-F]{6}$/', $v['hex'] ?? '') ? $v['hex'] : '#cccccc';
        $stock    = max(0, (int)($v['stock'] ?? 0));
        $del      = ($v['del'] ?? '0') === '1';
        $oldVImg  = trim($v['old_img'] ?? '');

        if (!$vid && $del) continue;
        if (!$del && ($size === '' || $color === '')) {
            $errors[] = 'ທຸກແຖວຂອງສີ/ໄຊສ໌ຕ້ອງໃສ່ຊື່ສີ';
            break;
        }

        $newVImg = null;
        if (!$del && isset($_FILES['v_img']['name'][$idx])) {
            $f = [
                'name'     => $_FILES['v_img']['name'][$idx],
                'type'     => $_FILES['v_img']['type'][$idx] ?? '',
                'tmp_name' => $_FILES['v_img']['tmp_name'][$idx],
                'error'    => $_FILES['v_img']['error'][$idx],
                'size'     => $_FILES['v_img']['size'][$idx],
            ];
            $uErr = null;
            $newVImg = upload_outfit_img($f, 'var', $uErr);
            if ($uErr) {
                $errors[] = $uErr;
                break;
            }
            if ($newVImg) $uploadedFiles[] = $newVImg;
        }

        $rows[] = [
            'idx'      => $idx,
            'vid'      => $vid,
            'size'     => $size,
            'color'    => $color,
            'hex'      => $hex,
            'stock'    => $stock,
            'del'      => $del,
            'old_img'  => $oldVImg,
            'new_img'  => $newVImg,
            'final_img'=> $newVImg ?? ($oldVImg !== '' ? $oldVImg : null),
        ];
    }

    $newImage = null;
    if (!$errors) {
        $uErr = null;
        $newImage = upload_outfit_img($_FILES['image'] ?? [], 'outfit', $uErr);
        if ($uErr) $errors[] = $uErr;
        if ($newImage) $uploadedFiles[] = $newImage;
    }

    if (!$errors) {
        $oldImage = $o['image_url'];
        $toDeleteFiles = [];
        try {
            $pdo->beginTransaction();
            $img = $newImage ?? $oldImage;
            if ($id) {
                $pdo->prepare("UPDATE outfits SET name=?, category=?, description=?, price_per_day=?, deposit=?, status=?, image_url=? WHERE outfit_id=?")
                    ->execute([$o['name'], $o['category'], $o['description'], $o['price_per_day'], $o['deposit'], $o['status'], $img, $id]);
            } else {
                $pdo->prepare("INSERT INTO outfits (name, category, description, price_per_day, deposit, status, image_url) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$o['name'], $o['category'], $o['description'], $o['price_per_day'], $o['deposit'], $o['status'], $img]);
                $id = (int)$pdo->lastInsertId();
            }

            foreach ($rows as $r) {
                if ($r['vid'] && $r['del']) {
                    try {
                        $pdo->prepare("DELETE FROM outfit_variants WHERE variant_id=? AND outfit_id=?")->execute([$r['vid'], $id]);
                        if ($r['old_img']) $toDeleteFiles[] = $r['old_img'];
                    } catch (PDOException $e) {
                        $pdo->prepare("UPDATE outfit_variants SET stock=0 WHERE variant_id=? AND outfit_id=?")->execute([$r['vid'], $id]);
                    }
                } elseif ($r['vid']) {
                    $pdo->prepare("UPDATE outfit_variants SET size=?, color=?, color_hex=?, image_url=?, stock=? WHERE variant_id=? AND outfit_id=?")
                        ->execute([$r['size'], $r['color'], $r['hex'], $r['final_img'], $r['stock'], $r['vid'], $id]);
                    if ($r['new_img'] && $r['old_img']) $toDeleteFiles[] = $r['old_img'];
                } else {
                    $pdo->prepare("INSERT INTO outfit_variants (outfit_id, size, color, color_hex, image_url, stock) VALUES (?,?,?,?,?,?)")
                        ->execute([$id, $r['size'], $r['color'], $r['hex'], $r['final_img'], $r['stock']]);
                }
            }

            $pdo->commit();

            if ($newImage && $oldImage) $toDeleteFiles[] = $oldImage;
            foreach (array_unique($toDeleteFiles) as $relPath) {
                if (str_starts_with($relPath, 'assets/img/') && is_file(__DIR__ . '/../' . $relPath)) {
                    @unlink(__DIR__ . '/../' . $relPath);
                }
            }

            $_SESSION['flash'] = 'ບັນທຶກຊຸດແລ້ວ';
            header('Location: outfits.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach (array_unique($uploadedFiles) as $relPath) {
                if (str_starts_with($relPath, 'assets/img/') && is_file(__DIR__ . '/../' . $relPath)) {
                    @unlink(__DIR__ . '/../' . $relPath);
                }
            }
            $errors[] = (str_contains($e->getMessage(), 'Duplicate'))
                ? 'ມີສີ ແລະ ໄຊສ໌ຊ້ຳກັນ ກະລຸນາກວດແຖວສີ/ໄຊສ໌'
                : 'ເກີດຂໍ້ຜິດພາດ: ' . $e->getMessage();
        }
    } else {
        foreach (array_unique($uploadedFiles) as $relPath) {
            if (str_starts_with($relPath, 'assets/img/') && is_file(__DIR__ . '/../' . $relPath)) {
                @unlink(__DIR__ . '/../' . $relPath);
            }
        }
        $variants = array_map(fn($r) => [
            'id'        => $r['vid'] ?: '',
            'size'      => $r['size'],
            'color'     => $r['color'],
            'hex'       => $r['hex'],
            'image_url' => $r['old_img'],
            'stock'     => $r['stock'],
        ], array_filter($rows, fn($r) => !$r['del']));
        $variants = array_values($variants);
    }
}

$pageTitle = $id ? 'ແກ້ໄຂຊຸດ' : 'ເພີ່ມຊຸດໃໝ່';
require '_header.php';
?>
<a href="outfits.php" class="text-decoration-none">← ກັບຄືນລາຍການຊຸດ</a>
<h3 class="fw-bold my-3"><?= h($pageTitle) ?></h3>

<?php foreach ($errors as $e): ?><div class="alert alert-danger py-2"><?= h($e) ?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data" class="row g-4">
  <?= csrf_field() ?>

  <div class="col-lg-7">
    <div class="summary-box p-4">
      <h5 class="fw-bold mb-3">ຂໍ້ມູນຊຸດ</h5>
      <div class="mb-3">
        <label class="form-label">ຊື່ຊຸດ *</label>
        <input name="name" class="form-control" value="<?= h($o['name']) ?>" required>
      </div>
      <div class="mb-3">
        <label class="form-label">ໝວດ</label>
        <input name="category" list="catlist" class="form-control" value="<?= h($o['category']) ?>" placeholder="ເລືອກ ຫຼື ພິມໃໝ່">
        <datalist id="catlist"><?php foreach ($cats as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
      </div>
      <div class="mb-3">
        <label class="form-label">ຄຳອະທິບາຍ</label>
        <textarea name="description" class="form-control" rows="3"><?= h($o['description']) ?></textarea>
      </div>
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">ລາຄາ/ມື້ (ກີບ) *</label>
          <input type="number" min="0" step="1000" name="price_per_day" class="form-control" value="<?= h($o['price_per_day']) ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">ເງິນມັດຈຳ (ກີບ)</label>
          <input type="number" min="0" step="1000" name="deposit" class="form-control" value="<?= h($o['deposit']) ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">ສະຖານະ</label>
          <select name="status" class="form-select">
            <option value="active" <?= $o['status'] === 'active' ? 'selected' : '' ?>>ສະແດງໃນເວັບ</option>
            <option value="inactive" <?= $o['status'] === 'inactive' ? 'selected' : '' ?>>ປິດການສະແດງ</option>
          </select>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="summary-box p-4">
      <h5 class="fw-bold mb-3">ຮູບຫຼັກຂອງຊຸດ</h5>
      <div class="thumb mb-3" style="height:240px;border-radius:12px;overflow:hidden">
        <img id="preview" src="<?= $o['image_url'] ? '../' . h($o['image_url']) : '' ?>" alt=""
             style="<?= $o['image_url'] ? '' : 'display:none' ?>">
        <span id="noimg" style="<?= $o['image_url'] ? 'display:none' : '' ?>">👗</span>
      </div>
      <input type="file" name="image" id="image" accept="image/jpeg,image/png,image/webp" class="form-control">
      <div class="form-text">JPG, PNG ຫຼື WEBP ບໍ່ເກີນ 3 MB. ແນະນຳຮູບແນວຕັ້ງ.</div>
    </div>
  </div>

  <div class="col-12">
    <div class="summary-box p-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="fw-bold mb-0">ສີ / ໄຊສ໌ / ຮູບຕາມສີ / ສະຕັອກ</h5>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addRow()">+ ເພີ່ມແຖວ</button>
      </div>
      <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th style="width:120px">ໄຊສ໌</th>
            <th>ຊື່ສີ</th>
            <th style="width:85px">ໂຕສີ</th>
            <th style="width:230px">ຮູບຂອງສີນີ້</th>
            <th style="width:120px">ຈຳນວນ</th>
            <th style="width:75px"></th>
          </tr>
        </thead>
        <tbody id="vrows"></tbody>
      </table>
      </div>
      <div class="form-text">ຖ້າບໍ່ເລືອກຮູບແຍກຂອງສີ ລະບົບຈະໃຊ້ຮູບຫຼັກຂອງຊຸດແທນ. ແຖວທີ່ເຄີຍຖືກເຊົ່າແລ້ວ ຖ້າລຶບ ຈະຕັ້ງສະຕັອກເປັນ 0 ແທນ.</div>
    </div>
  </div>

  <div class="col-12 d-flex gap-2">
    <button class="btn btn-brand btn-lg px-5">ບັນທຶກ</button>
    <a href="outfits.php" class="btn btn-outline-secondary btn-lg">ຍົກເລີກ</a>
  </div>
</form>

<script>
const SIZES = ['S','M','L','XL','XXL','Free'];
const existing = <?= json_encode($variants, JSON_UNESCAPED_UNICODE) ?>;
let n = 0;
const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');

function addRow(d) {
  d = Object.assign({id:'', size:'M', color:'', hex:'#cccccc', image_url:'', stock:1}, d || {});
  const sizes = SIZES.includes(d.size) ? SIZES : SIZES.concat([d.size]);
  const i = n++;
  const previewSrc = d.image_url ? ('../' + d.image_url) : '';
  const tr = document.createElement('tr');
  tr.innerHTML = `
    <td>
      <input type="hidden" name="v[${i}][id]" value="${esc(d.id)}">
      <input type="hidden" name="v[${i}][del]" value="0" class="del">
      <input type="hidden" name="v[${i}][old_img]" value="${esc(d.image_url)}">
      <select name="v[${i}][size]" class="form-select form-select-sm">
        ${sizes.map(s => `<option value="${esc(s)}" ${s === d.size ? 'selected' : ''}>${esc(s)}</option>`).join('')}
      </select>
    </td>
    <td><input name="v[${i}][color]" class="form-control form-control-sm" value="${esc(d.color)}" placeholder="ເຊັ່ນ ແດງ"></td>
    <td><input type="color" name="v[${i}][hex]" class="form-control form-control-color" value="${esc(d.hex)}"></td>
    <td>
      <div class="d-flex align-items-center gap-2">
        <img class="v-thumb" src="${esc(previewSrc)}" alt="" style="width:42px;height:42px;object-fit:cover;border-radius:6px;${previewSrc ? '' : 'display:none'}">
        <input type="file" name="v_img[${i}]" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm v-file">
      </div>
    </td>
    <td><input type="number" min="0" name="v[${i}][stock]" class="form-control form-control-sm" value="${esc(d.stock)}"></td>
    <td><button type="button" class="btn btn-sm btn-outline-danger del-btn">ລຶບ</button></td>`;

  const fileInput = tr.querySelector('.v-file');
  const thumbImg  = tr.querySelector('.v-thumb');
  fileInput.addEventListener('change', e => {
    const f = e.target.files[0];
    if (!f) return;
    thumbImg.src = URL.createObjectURL(f);
    thumbImg.style.display = '';
  });

  tr.querySelector('.del-btn').addEventListener('click', () => {
    if (tr.querySelector('input[name$="[id]"]').value) {
      tr.querySelector('.del').value = '1';
      tr.style.display = 'none';
    } else {
      tr.remove();
    }
  });

  document.getElementById('vrows').appendChild(tr);
}

existing.forEach(addRow);
if (!existing.length) addRow();

document.getElementById('image').addEventListener('change', e => {
  const f = e.target.files[0];
  if (!f) return;
  const img = document.getElementById('preview');
  img.src = URL.createObjectURL(f);
  img.style.display = '';
  document.getElementById('noimg').style.display = 'none';
});
</script>
<?php require '_footer.php'; ?>