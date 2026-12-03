<?php require_once __DIR__ . '/../koneksi_db.php';
/**
 * Menu lead > Data AO (2026-12-03, perintah user): CRUD Data AO untuk unit di area lead saja
 * (branch.code_area = kode area lead = user.kode_branch, pola sama dengan lead/listapprove.php).
 * Isi halaman di inc/crud_ao.php (sama dengan menu admin/ao.php, tetapi dibatasi area).
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../inc/cek_login.php';
wajib_level('lead');
require_once __DIR__ . '/../inc/tampilan.php';
require_once __DIR__ . '/../inc/crud_ao.php';

$u = db_satu('SELECT kode_branch FROM user WHERE userid = ?', 's', (string) $_SESSION['userid']);
$area = $u ? (string) $u['kode_branch'] : '';
crud_ao_halaman(array('self' => 'ao.php', 'area' => $area));
