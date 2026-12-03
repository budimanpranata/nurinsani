<?php require_once __DIR__ . '/../koneksi_db.php';
/**
 * Menu Report > Nominative Pembiayaan.
 *   Cari  : ringkasan NOA dan outstanding unit (CURRENT dari loan, EOM dari data_loan per bulan/tahun).
 *   Rekap : export .xlsx bertahap dengan indikator progres (report/nominatif_export.php, assets/app/export_xlsx.js);
 *           total nominatif + neraca pembanding tampil di jendela progres, baris TOTAL di file.
 *   Neraca pembanding (CURRENT): OS <-> 1411000+1413000, sama dengan Home (permintaan user 2026-10-31).
 *   2026-12-03 (perintah user): + 1472000 Pembiayaan Musyarakah (OS nominatif sudah termasuk pembiayaan musyarakah).
 * Pencarian dan isian sesi sama dengan versi lama; hanya tampilan, query (prepared statement), dan cara export yang berubah.
 * 2026-11-21 (perintah user, §25 A1): Total NOA / Outstanding hanya pembiayaan os > 0 (sama dengan export; dulu termasuk
 * os 0 dan os minus).
 * 2026-11-21 (perintah user, §25): ringkasan EOM hanya unit user (dulu semua unit); tombol Rekap membawa status/bulan/tahun
 * sehingga export EOM berisi snapshot data_loan bulan itu (dulu selalu CURRENT).
 */
require_once __DIR__ . '/../inc/tampilan.php';
session_start();

//cek apakah user sudah login
if (!isset($_SESSION['userid'])) {
    die("Maaf Sesion anda habis,  Anda harus login lembali"); //jika belum login jangan lanjut..
}
//cek level user
if ($_SESSION['level'] != "unit") {
    die("Anda bukan user"); //jika bukan user jangan lanjut
}

$userid = $_SESSION['userid'];
$unit = null;
foreach (db_semua("select kode_branch from user where userid=?", 's', (string) $userid) as $id_user) {
    $unit = $id_user['kode_branch'];
}

$bulan1 = isset($_POST['bulan']) ? (string) $_POST['bulan'] : '';
$tahun1 = isset($_POST['tahun']) ? (string) $_POST['tahun'] : '';
$status = isset($_POST['status']) ? (string) $_POST['status'] : '';

$pesan = array();
$hasil = array();
if (isset($_POST['search'])) {
    if (empty($status)) {
        $pesan[] = "<script>alert('Maaf,Isi Status Terlebih Dahulu  !!!');</script>";
        $pesan[] = "<script language='javascript'>document.location.href='Kr.php'</script>";
    } else {
        $_SESSION['bulan'] = $bulan1;
        $_SESSION['tahun'] = $tahun1;
        $_SESSION['status'] = $status;
        $_SESSION['unt'] = $unit;
    }
    if ($status == 'CURRENT') {
        // 2026-11-21 (perintah user, §25 A1): hanya pembiayaan aktif (os > 0), sama dengan export. Dulu semua loan unit
        // (termasuk os 0 / lunas dan os minus) ikut dihitung: unit 001 NOA 10.150 di layar vs 1.447 di export.
        $hasil = db_semua("Select COUNT(loan.cif) AS NOA,SUM(os) AS os, unit From loan where unit =? and os > 0 Group By unit Order By unit", 's', (string) $unit);
        // neraca pembanding (permintaan user 2026-10-31), pemetaan sama dengan Home: OS <-> 1411000+1413000;
        // 2026-12-03 (perintah user): + 1472000 Pembiayaan Musyarakah
        $nr = db_satu("select sum(saldo_akhir) as n, count(*) as ada from tabel_master where unit=? and kode_rekening in ('1411000','1413000','1472000')", 's', (string) $unit);
        $neraca_os = $nr && $nr['ada'] > 0 ? compat_num($nr['n']) : null;
    } else {
        // 2026-11-21 (perintah user, §25): hanya unit user (dulu semua unit tampil); rentang tanggal sama dengan export
        $awal_eom = sprintf('%04d-%02d-01', (int) $tahun1, (int) $bulan1);
        $hasil = ((int) $bulan1 >= 1 && (int) $bulan1 <= 12 && (int) $tahun1 >= 2000) ? db_semua("Select COUNT(data_loan.cif) AS NOA,SUM(os) AS os, unit From data_loan
            Where data_loan.unit=? AND data_loan.buss_date >= ? AND data_loan.buss_date < ? AND os > 0 Group By unit Order By unit",
            'sss', (string) $unit, $awal_eom, date('Y-m-d', strtotime($awal_eom . ' +1 month'))) : array();
    }
    if (!$hasil) {
        $pesan[] = "<script>alert('Maaf...data tidak ditemukan!!!');</script>";
        $pesan[] = "<script language='javascript'>document.location.href='../report/Kr.php' </script>";
    }
}

$nama_bulan = array(1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Des');
halaman_awal('Nominative Pembiayaan');
?>
<div class="card card-ni">
  <div class="card-header">Kriteria Pencarian</div>
  <div class="card-body">
    <form method="post" action="Kr.php" name="form" class="form-ni" autocomplete="off">
      <div class="row g-2 mb-2">
        <label for="status" class="col-sm-4 col-form-label">Status Nominative</label>
        <div class="col-sm-8">
          <select name="status" id="status" class="form-select form-select-sm">
            <option value="">- Select Status -</option>
            <option value="CURRENT"<?php echo $status === 'CURRENT' ? ' selected' : ''; ?>>CURRENT</option>
            <option value="EOM"<?php echo $status === 'EOM' ? ' selected' : ''; ?>>EOM</option>
          </select>
        </div>
      </div>
      <div class="row g-2 mb-3" id="baris-periode">
        <label for="bulan" class="col-sm-4 col-form-label">Bulan dan Tahun</label>
        <div class="col-sm-4">
          <select name="bulan" id="bulan" class="form-select form-select-sm">
            <option value="">- Select Month -</option>
            <?php foreach ($nama_bulan as $no => $nm): ?>
            <option value="<?php echo $no; ?>"<?php echo $bulan1 === (string) $no ? ' selected' : ''; ?>><?php echo $nm; ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-4">
          <select name="tahun" id="tahun" class="form-select form-select-sm">
            <option>Tahun</option>
            <?php for ($th = (int) date('Y'); $th >= 2020; $th--): ?>
            <option value="<?php echo $th; ?>"<?php echo $tahun1 === (string) $th ? ' selected' : ''; ?>><?php echo $th; ?></option>
            <?php endfor; ?>
          </select>
        </div>
      </div>
      <div class="text-end">
        <button name="search" type="submit" id="submit2" value="Cari Report" class="btn btn-ni btn-sm px-4">Cari Report</button>
      </div>
    </form>
  </div>
</div>

<?php echo implode("\n", $pesan); ?>

<div class="table-responsive mt-3">
  <table class="table table-sm table-bordered table-ni align-middle">
    <thead>
      <tr>
        <th class="text-center">Branch</th>
        <th class="text-end">Total NOA</th>
        <th class="text-end">Total Outstanding</th>
        <th class="text-end">Neraca OS<div class="small fw-normal">1411000+1413000+1472000 (pembanding)</div></th>
        <th class="text-end">Selisih</th>
        <th class="text-center">Export</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($hasil as $data): ?>
      <tr>
        <td class="text-center"><?php echo h($data['unit']); ?></td>
        <td class="text-end"><?php echo h($data['NOA']); ?></td>
        <td class="text-end"><?php echo number_format(compat_num($data['os'])); ?></td>
        <?php $nos = isset($neraca_os) ? $neraca_os : null; $sel_os = $nos === null ? null : compat_num($data['os']) - $nos; ?>
        <td class="text-end"><?php echo $nos === null ? '-' : number_format($nos); ?></td>
        <td class="text-end<?php echo $sel_os ? ' text-danger fw-semibold' : ''; ?>"><?php echo $sel_os === null ? '-' : number_format($sel_os); ?></td>
        <?php // 2026-11-21 (perintah user, §25 D2): tombol Cetak dihapus (dulu ke /cetak_tag.php?type= yang tidak ada, 404) ?>
        <td class="text-center">
          <?php // 2026-11-21 (§25): status/periode hasil Cari ikut tombol (dulu export selalu CURRENT) ?>
          <button type="button" class="btn btn-outline-success btn-sm" data-export-xlsx
                  data-export-url="nominatif_export.php?<?php echo h(http_build_query($status === 'EOM' ? array('status' => 'EOM', 'bulan' => $bulan1, 'tahun' => $tahun1) : array('status' => 'CURRENT'))); ?>"
                  data-export-satuan="baris">Rekap (.xlsx)</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="modal fade" id="modal-export" tabindex="-1" aria-labelledby="judul-export" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title fs-6" id="judul-export">Export Rekap Nominative</h2>
      </div>
      <div class="modal-body">
        <div class="progress" role="progressbar" aria-label="Progres export" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" style="height: 1.25rem;">
          <div class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%">0%</div>
        </div>
        <div class="small text-muted mt-2" data-export-teks aria-live="polite">Menyiapkan data…</div>
        <div data-export-ringkasan></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm d-none" data-bs-dismiss="modal" data-export-tutup>Tutup</button>
      </div>
    </div>
  </div>
</div>

<script>
// Bulan dan Tahun hanya dipakai untuk status EOM (maksud skrip versi lama, yang tidak jalan karena jQuery tidak dimuat)
(function () {
    var status = document.getElementById('status');
    var periode = document.getElementById('baris-periode');
    function atur() { periode.classList.toggle('d-none', status.value !== 'EOM'); }
    status.addEventListener('change', atur);
    atur();
})();
</script>
<?php
halaman_akhir(array('assets/app/export_xlsx.js'));
