<?php
session_start();
require __DIR__ . '/../config/db.php';

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        die('ຄຳຂໍບໍ່ຖືກຕ້ອງ ກະລຸນາຣີເຟຣຊໜ້າແລ້ວລອງໃໝ່');
    }
}

function status_badge($s) {
    $m = [
        'pending'   => ['ລໍຖ້າຢືນຢັນ', 'warning text-dark'],
        'confirmed' => ['ຢືນຢັນແລ້ວ', 'info text-dark'],
        'renting'   => ['ກຳລັງເຊົ່າ', 'primary'],
        'returned'  => ['ຄືນແລ້ວ', 'success'],
        'cancelled' => ['ຍົກເລີກ', 'secondary'],
    ];
    [$t, $c] = $m[$s] ?? [$s, 'light text-dark'];
    return '<span class="badge bg-' . $c . '">' . h($t) . '</span>';
}

if (!defined('PUBLIC_PAGE') && empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}