<?php
/**
 * CRUD Data AO (tabel `ao`): daftar, tambah, ubah, hapus. Dipakai dua menu (2026-12-03, perintah user):
 *   admin/ao.php : level admin, semua unit (isi & aturan sama dengan admin/ao.php sebelumnya)
 *   lead/ao.php  : level lead, hanya AO/unit di area lead (branch.code_area = kode area lead, pola sama dengan
 *                  Buka Blokir / Approval lead). AO unit lain tidak tampil, tidak bisa diubah/dihapus, dan AO tidak bisa
 *                  dipindah ke unit di luar area.
 * cao dipakai sebagai kunci di loan, calon_loan, simpanan, dll., jadi tidak bisa diubah dan AO yang masih dipakai
 * tidak bisa dihapus. Halaman pemanggil wajib sudah memeriksa login & level sebelum memanggil crud_ao_halaman().
 */

/**
 * $opsi:
 *   'self' => nama file halaman pemanggil (tujuan form & redirect), mis. 'ao.php'
 *   'area' => null = semua unit (admin); string = hanya unit dengan branch.code_area itu (lead)
 */
function crud_ao_halaman(array $opsi)
{
    $self = $opsi['self'];
    $area = isset($opsi['area']) ? $opsi['area'] : null;
    $db = db_ni();
    $per_halaman = 20;
    // tabel yang menyimpan cao; AO yang masih tercatat di sini tidak boleh dihapus
    $tabel_pemakai = array('loan', 'calon_loan', 'simpanan', 'anggota', 'kelompok', 'tagihan_cs', 'tunggakan');

    if (empty($_SESSION['csrf_ao'])) {
        $_SESSION['csrf_ao'] = bin2hex(random_bytes(16));
    }

    $ke_daftar = function ($pesan, $jenis = 'success') use ($self) {
        $_SESSION['pesan_ao'] = array($jenis, $pesan);
        header('location:' . $self);
        exit;
    };

    // daftar unit untuk pilihan (lead: hanya unit di areanya)
    $unit = array();
    if ($area === null) {
        $r = $db->query('SELECT kode_branch, unit FROM branch ORDER BY kode_branch');
        while ($r && ($row = $r->fetch_assoc())) {
            $unit[$row['kode_branch']] = $row['unit'];
        }
    } else {
        $st = $db->prepare('SELECT kode_branch, unit FROM branch WHERE code_area = ? ORDER BY kode_branch');
        $st->bind_param('s', $area);
        $st->execute();
        foreach ($st->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $unit[$row['kode_branch']] = $row['unit'];
        }
    }

    // AO yang boleh disentuh halaman ini (lead: unit AO harus di areanya)
    $ambil_ao = function ($cao) use ($db, $area, $unit) {
        $st = $db->prepare('SELECT cao, nama_ao, no_tlp, kode_unit, atasan, nik_ao FROM ao WHERE cao = ?');
        $st->bind_param('s', $cao);
        $st->execute();
        $ao = $st->get_result()->fetch_assoc();
        if ($ao && $area !== null && !isset($unit[$ao['kode_unit']])) {
            return null;
        }
        return $ao;
    };
    // kode AO sudah dipakai di mana pun (semua unit), untuk tambah
    $kode_ada = function ($cao) use ($db) {
        $st = $db->prepare('SELECT 1 FROM ao WHERE cao = ?');
        $st->bind_param('s', $cao);
        $st->execute();
        return (bool) $st->get_result()->fetch_row();
    };

    $form = array('cao' => '', 'nama_ao' => '', 'no_tlp' => '', 'kode_unit' => '', 'atasan' => '', 'nik_ao' => '');
    $mode = 'tambah';
    $error = array();

    /* ---------------- aksi (POST) ---------------- */
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf_ao'], (string) $_POST['csrf'])) {
            $ke_daftar('Sesi formulir sudah tidak berlaku, silakan ulangi.', 'danger');
        }
        $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

        if ($aksi === 'hapus') {
            $cao = trim((string) $_POST['cao']);
            if (!$ambil_ao($cao)) {
                $ke_daftar('AO tidak ditemukan.', 'danger');
            }
            $dipakai = array();
            foreach ($tabel_pemakai as $t) {
                $st = $db->prepare("SELECT COUNT(*) FROM `$t` WHERE cao = ?");
                if (!$st) continue;
                $st->bind_param('s', $cao);
                $st->execute();
                $n = (int) $st->get_result()->fetch_row()[0];
                if ($n > 0) $dipakai[] = "$t ($n)";
            }
            if ($dipakai) {
                $ke_daftar("AO $cao tidak bisa dihapus karena masih dipakai di: " . implode(', ', $dipakai) . '.', 'danger');
            }
            $st = $db->prepare('DELETE FROM ao WHERE cao = ?');
            $ok = $st && $st->bind_param('s', $cao) && $st->execute();
            $ok ? $ke_daftar("AO $cao sudah dihapus.") : $ke_daftar('Gagal menghapus: ' . $db->error, 'danger');
        }

        if ($aksi === 'tambah' || $aksi === 'ubah') {
            foreach ($form as $k => $v) {
                $form[$k] = isset($_POST[$k]) ? trim((string) $_POST[$k]) : '';
            }
            $mode = $aksi;

            if ($form['cao'] === '' || !preg_match('/^[A-Za-z0-9]{1,8}$/', $form['cao'])) {
                $error[] = 'Kode AO wajib diisi, huruf/angka, maksimal 8 karakter.';
            }
            if ($form['nama_ao'] === '' || strlen($form['nama_ao']) > 50) {
                $error[] = 'Nama AO wajib diisi, maksimal 50 karakter.';
            }
            if ($form['no_tlp'] !== '' && !preg_match('/^[0-9+\- ]{1,14}$/', $form['no_tlp'])) {
                $error[] = 'No. telepon hanya angka, +, - atau spasi, maksimal 14 karakter.';
            }
            // admin dengan tabel branch kosong boleh mengetik kode unit (sama dengan versi admin sebelumnya);
            // lead wajib memilih unit di areanya
            if ($form['kode_unit'] === '' || strlen($form['kode_unit']) > 4
                || (($unit || $area !== null) && !isset($unit[$form['kode_unit']]))) {
                $error[] = 'Unit wajib dipilih.';
            }
            if (strlen($form['atasan']) > 16) {
                $error[] = 'NIK atasan maksimal 16 karakter.';
            }
            if (strlen($form['nik_ao']) > 30) {
                $error[] = 'NIK AO maksimal 30 karakter.';
            }
            if ($aksi === 'tambah' && !$error && $kode_ada($form['cao'])) {
                $error[] = 'Kode AO ' . $form['cao'] . ' sudah dipakai.';
            }
            if ($aksi === 'ubah' && !$ambil_ao($form['cao'])) {
                $ke_daftar('AO tidak ditemukan.', 'danger');
            }

            if (!$error) {
                if ($aksi === 'tambah') {
                    $st = $db->prepare('INSERT INTO ao (cao, nama_ao, no_tlp, kode_unit, atasan, nik_ao) VALUES (?, ?, ?, ?, ?, ?)');
                    $ok = $st && $st->bind_param('ssssss', $form['cao'], $form['nama_ao'], $form['no_tlp'], $form['kode_unit'], $form['atasan'], $form['nik_ao']) && $st->execute();
                } else {
                    $st = $db->prepare('UPDATE ao SET nama_ao = ?, no_tlp = ?, kode_unit = ?, atasan = ?, nik_ao = ? WHERE cao = ?');
                    $ok = $st && $st->bind_param('ssssss', $form['nama_ao'], $form['no_tlp'], $form['kode_unit'], $form['atasan'], $form['nik_ao'], $form['cao']) && $st->execute();
                }
                if ($ok) {
                    $ke_daftar('AO ' . $form['cao'] . ($aksi === 'tambah' ? ' sudah ditambahkan.' : ' sudah diperbarui.'));
                }
                $error[] = 'Gagal menyimpan: ' . $db->error;
            }
        }
    }

    /* ---------------- form ubah (GET ?ubah=cao) ---------------- */
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ubah'])) {
        $data = $ambil_ao((string) $_GET['ubah']);
        if (!$data) {
            $ke_daftar('AO tidak ditemukan.', 'danger');
        }
        $form = $data;
        $mode = 'ubah';
    }

    /* ---------------- daftar ---------------- */
    $cari = isset($_GET['cari']) ? trim((string) $_GET['cari']) : '';
    $hal = max(1, (int) (isset($_GET['hal']) ? $_GET['hal'] : 1));
    $syarat = array();
    $tipe = '';
    $param = array();
    if ($area !== null) {
        $syarat[] = 'branch.code_area = ?';
        $tipe .= 's';
        $param[] = $area;
    }
    if ($cari !== '') {
        $like = '%' . $cari . '%';
        $syarat[] = '(ao.cao LIKE ? OR ao.nama_ao LIKE ? OR ao.nik_ao LIKE ? OR ao.kode_unit LIKE ? OR branch.unit LIKE ?)';
        $tipe .= 'sssss';
        array_push($param, $like, $like, $like, $like, $like);
    }
    $where = $syarat ? 'WHERE ' . implode(' AND ', $syarat) : '';
    $st = $db->prepare("SELECT COUNT(*) FROM ao LEFT JOIN branch ON branch.kode_branch = ao.kode_unit $where");
    if ($tipe !== '') $st->bind_param($tipe, ...$param);
    $st->execute();
    $total = (int) $st->get_result()->fetch_row()[0];
    $jml_hal = max(1, (int) ceil($total / $per_halaman));
    $hal = min($hal, $jml_hal);
    $mulai = ($hal - 1) * $per_halaman;

    $st = $db->prepare("SELECT ao.*, branch.unit AS nama_unit FROM ao LEFT JOIN branch ON branch.kode_branch = ao.kode_unit
        $where ORDER BY ao.kode_unit, ao.cao LIMIT $mulai, $per_halaman");
    if ($tipe !== '') $st->bind_param($tipe, ...$param);
    $st->execute();
    $daftar = $st->get_result()->fetch_all(MYSQLI_ASSOC);

    // NIK atasan yang tersedia (tabel person) sebagai saran isian
    $atasan = array();
    $r = $db->query('SELECT NIK, Nama FROM person ORDER BY Nama');
    while ($r && ($row = $r->fetch_assoc())) {
        $atasan[$row['NIK']] = $row['Nama'];
    }

    $pesan = isset($_SESSION['pesan_ao']) ? $_SESSION['pesan_ao'] : null;
    unset($_SESSION['pesan_ao']);
    $url_cari = $self . '?cari=' . urlencode($cari);
    halaman_awal('Data AO');
?>
<?php if ($pesan): ?>
  <div class="alert alert-<?php echo h($pesan[0]); ?> py-2"><?php echo h($pesan[1]); ?></div>
<?php endif; ?>
<?php if ($area !== null && !$unit): ?>
  <div class="alert alert-warning py-2">Belum ada unit di area Anda (kode area <?php echo h($area); ?>), jadi AO belum bisa ditambahkan.</div>
<?php endif; ?>

<div class="card card-ni mb-3">
  <div class="card-header"><?php echo $mode === 'ubah' ? 'Ubah AO ' . h($form['cao']) : 'Tambah AO'; ?></div>
  <div class="card-body">
    <?php if ($error): ?>
      <div class="alert alert-danger py-2"><?php echo implode('<br>', array_map('h', $error)); ?></div>
    <?php endif; ?>
    <form method="post" action="<?php echo h($self); ?>" class="form-ni" autocomplete="off">
      <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf_ao']); ?>">
      <input type="hidden" name="aksi" value="<?php echo h($mode); ?>">
      <div class="row g-2 mb-2">
        <label class="col-sm-3 col-form-label" for="cao">Kode AO <span class="text-danger">*</span></label>
        <div class="col-sm-4">
          <input type="text" name="cao" id="cao" class="form-control form-control-sm" maxlength="8" required pattern="[A-Za-z0-9]{1,8}"
                 value="<?php echo h($form['cao']); ?>" <?php echo $mode === 'ubah' ? 'readonly' : ''; ?>>
          <?php if ($mode === 'ubah'): ?><div class="form-text">Kode AO tidak bisa diubah.</div><?php endif; ?>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <label class="col-sm-3 col-form-label" for="nama_ao">Nama AO <span class="text-danger">*</span></label>
        <div class="col-sm-7"><input type="text" name="nama_ao" id="nama_ao" class="form-control form-control-sm" maxlength="50" required value="<?php echo h($form['nama_ao']); ?>"></div>
      </div>
      <div class="row g-2 mb-2">
        <label class="col-sm-3 col-form-label" for="nik_ao">NIK AO</label>
        <div class="col-sm-5"><input type="text" name="nik_ao" id="nik_ao" class="form-control form-control-sm" maxlength="30" value="<?php echo h($form['nik_ao']); ?>"></div>
      </div>
      <div class="row g-2 mb-2">
        <label class="col-sm-3 col-form-label" for="no_tlp">No. Telepon</label>
        <div class="col-sm-4"><input type="text" name="no_tlp" id="no_tlp" class="form-control form-control-sm" maxlength="14" value="<?php echo h($form['no_tlp']); ?>"></div>
      </div>
      <div class="row g-2 mb-2">
        <label class="col-sm-3 col-form-label" for="kode_unit">Unit <span class="text-danger">*</span></label>
        <div class="col-sm-7">
          <?php if ($unit || $area !== null): ?>
            <select name="kode_unit" id="kode_unit" class="form-select form-select-sm" required>
              <option value="">- pilih unit -</option>
              <?php foreach ($unit as $kode => $nama): ?>
                <option value="<?php echo h($kode); ?>" <?php echo $form['kode_unit'] === (string) $kode ? 'selected' : ''; ?>><?php echo h($kode . ' - ' . $nama); ?></option>
              <?php endforeach; ?>
            </select>
          <?php else: ?>
            <input type="text" name="kode_unit" id="kode_unit" class="form-control form-control-sm" maxlength="4" required value="<?php echo h($form['kode_unit']); ?>">
            <div class="form-text">Tabel branch masih kosong; isi kode unit (4 karakter).</div>
          <?php endif; ?>
        </div>
      </div>
      <div class="row g-2 mb-3">
        <label class="col-sm-3 col-form-label" for="atasan">NIK Atasan</label>
        <div class="col-sm-5">
          <input type="text" name="atasan" id="atasan" class="form-control form-control-sm" maxlength="16" list="daftar_atasan" value="<?php echo h($form['atasan']); ?>">
          <datalist id="daftar_atasan">
            <?php foreach ($atasan as $nik => $nama): ?><option value="<?php echo h($nik); ?>"><?php echo h($nama); ?></option><?php endforeach; ?>
          </datalist>
        </div>
      </div>
      <div class="text-end">
        <?php if ($mode === 'ubah' || $error): ?><a href="<?php echo h($self); ?>" class="btn btn-outline-secondary btn-sm">Batal</a><?php endif; ?>
        <button type="submit" class="btn btn-ni btn-sm px-4"><?php echo $mode === 'ubah' ? 'Simpan Perubahan' : 'Tambah'; ?></button>
      </div>
    </form>
  </div>
</div>

<div class="card card-ni mw-100">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <span>Daftar AO</span>
    <span class="ms-auto small"><?php echo $total; ?> AO</span>
  </div>
  <div class="card-body">
    <form method="get" action="<?php echo h($self); ?>" class="d-flex flex-wrap gap-2 align-items-center mb-2">
      <input type="search" name="cari" class="form-control form-control-sm" style="max-width:20rem" placeholder="kode / nama / NIK / unit" value="<?php echo h($cari); ?>">
      <button type="submit" class="btn btn-outline-secondary btn-sm">Cari</button>
      <?php if ($cari !== ''): ?><a href="<?php echo h($self); ?>" class="btn btn-link btn-sm">Tampilkan semua</a><?php endif; ?>
    </form>
    <div class="table-responsive">
      <table class="table table-sm table-bordered table-hover table-ni align-middle mb-0">
        <thead>
          <tr><th>Kode AO</th><th>Nama AO</th><th>NIK AO</th><th>No. Telepon</th><th>Unit</th><th>NIK Atasan</th><th style="width:120px">Aksi</th></tr>
        </thead>
        <tbody>
        <?php if (!$daftar): ?>
          <tr><td colspan="7" class="text-center text-muted"><?php echo $cari !== '' ? 'Tidak ada AO yang cocok.' : 'Belum ada data AO.'; ?></td></tr>
        <?php endif; ?>
        <?php foreach ($daftar as $row): ?>
          <tr>
            <td><?php echo h($row['cao']); ?></td>
            <td><?php echo h($row['nama_ao']); ?></td>
            <td><?php echo h($row['nik_ao']); ?></td>
            <td><?php echo h($row['no_tlp']); ?></td>
            <td><?php echo h($row['kode_unit'] . ($row['nama_unit'] !== null ? ' - ' . $row['nama_unit'] : '')); ?></td>
            <td><?php echo h($row['atasan'] . (isset($atasan[$row['atasan']]) ? ' - ' . $atasan[$row['atasan']] : '')); ?></td>
            <td class="text-nowrap">
              <a href="<?php echo h($self . '?ubah=' . urlencode($row['cao'])); ?>" class="btn btn-outline-primary btn-sm py-0">Ubah</a>
              <form method="post" action="<?php echo h($self); ?>" class="d-inline">
                <input type="hidden" name="csrf" value="<?php echo h($_SESSION['csrf_ao']); ?>">
                <input type="hidden" name="aksi" value="hapus">
                <input type="hidden" name="cao" value="<?php echo h($row['cao']); ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm py-0" data-konfirmasi="<?php echo h('Hapus AO ' . $row['cao'] . ' - ' . $row['nama_ao'] . '?'); ?>">Hapus</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($jml_hal > 1): ?>
    <nav class="mt-2">
      <ul class="pagination pagination-sm flex-wrap mb-0">
        <?php for ($i = 1; $i <= $jml_hal; $i++): ?>
          <li class="page-item<?php echo $i === $hal ? ' active' : ''; ?>"><a class="page-link" href="<?php echo h($url_cari . '&hal=' . $i); ?>"><?php echo $i; ?></a></li>
        <?php endfor; ?>
      </ul>
    </nav>
    <?php endif; ?>
  </div>
</div>
<?php
    halaman_akhir();
}
