<?php require_once __DIR__ . '/../koneksi_db.php';
/**
 * Menu admin > Parameter User > Tambah AO: CRUD Data AO semua unit (tabel `ao`).
 * Isi halaman di inc/crud_ao.php (2026-12-03, dipakai bersama menu lead/ao.php); aturan sama dengan sebelumnya:
 * cao tidak bisa diubah, AO yang masih dipakai tidak bisa dihapus. Tampilan Bootstrap 5 sejak 2026-11-05.
 * Hanya level admin (cek_admin.php).
 */
require_once __DIR__ . '/cek_admin.php';
require_once __DIR__ . '/../inc/cek_login.php';
wajib_login();
require_once __DIR__ . '/../inc/tampilan.php';
require_once __DIR__ . '/../inc/crud_ao.php';

crud_ao_halaman(array('self' => 'ao.php', 'area' => null));
