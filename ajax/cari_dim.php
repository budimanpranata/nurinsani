<?php require_once __DIR__ . '/../koneksi_db.php';
/**
 * Saran anggota untuk Pemeliharaan CIM (dim.php), pengganti autosuggesst_dim.php (query sama).
 * GET q = awalan CIF, nama, atau nomor KTP. Hasil: JSON berisi label + nilai tiap isian form (kunci = id isian).
 * Kode AO: CAO calon_loan, bila kosong/tidak ada calon_loan diambil dari anggota.CAO (perbaikan 2026-11-01 atas laporan
 *   user: versi lama hanya dari calon_loan sehingga kosong untuk anggota tanpa calon_loan), lalu loan.cao, lalu AO sesi (§2j 2026-11-16).
 * Bidang usaha: calon_loan.usaha, bila kosong loan.usaha (§2j 2026-11-16). Jenis kelamin 'P'/'L' -> Perempuan/Laki-laki.
 * Sama dengan versi lama: no_anggota diambil dari calon_loan (menimpa NOREK).
 * Barang/harga ke-8 kini ikut di-SELECT (perbaikan §2j 2026-11-16; versi lama selalu kosong sehingga tertimpa kosong saat simpan).
 */
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['userid'])) {
    http_response_code(401);
    echo '[]';
    exit;
}

$q = isset($_GET['q']) ? (string) $_GET['q'] : '';
if (strlen($q) == 0) {
    echo '[]';
    exit;
}

// enkripsi (PEKERJAAN_TERTUNDA.md bagian 87): NIK/alamat terenkripsi didekripsi untuk isi form, NIK di label tersamar,
// NIK lengkap juga dicocokkan lewat ID_NUMBER_IDX (NIK terenkripsi tidak bisa dicari dengan LIKE)
require_once __DIR__ . '/../inc/enkripsi.php';
$user = db_satu('SELECT kode_branch FROM user WHERE userid = ?', 's', (string) $_SESSION['userid']);
$unit = $user ? (string) $user['kode_branch'] : '';
$awalan = $q . '%';

// urutan AND/OR sama dengan versi lama
$baris = db_semua("SELECT nama_kel,calon_loan.no_anggota,tgl_wakalah, anggota.CIF,anggota.CUST_SHORT_NAME,anggota.CODE_KEL,anggota.NOREK,anggota.UNIT,calon_loan.DEAL_TYPE,HADDRESS1,HADDRESS2,HADDRESS3,HADDRESS4,HADDRESS5,HPOST_CODE,MOBILE_PHONE,HOME_PHONE,GENDER,BIRTH_DATE,
    ID_NUMBER,CITIZENSHIP,TEMPAT_LAHIR,MARITAL_STATUS,RELIGION,MOTHER_NAME,NPWP,SOURCE_INCOME,EDUCATION,ID_EXPIRED,WARIS,
    COALESCE(NULLIF(calon_loan.CAO,''),NULLIF(anggota.CAO,''),(SELECT NULLIF(l.cao,'') FROM loan l WHERE l.cif=anggota.CIF LIMIT 1)) as CAO,
    anggota.USERID,tgl_wakalah,Plafond,
    COALESCE(NULLIF(calon_loan.usaha,''),(SELECT NULLIF(l.usaha,'') FROM loan l WHERE l.cif=anggota.CIF LIMIT 1)) as usaha,
    barang_satu,barang_dua,barang_tiga,barang_empat,barang_lima, barang_enam, barang_tujuh, barang_delapan, barang_sembilan, barang_sepuluh,Plafond,
    harga_satu,harga_dua,harga_tiga,harga_empat,harga_lima,harga_enam,harga_tujuh, harga_delapan, harga_sembilan,harga_sepuluh,nama_usaha,tgl_akad,tenor,pekerjaan_pasangan,suffix,
    (SELECT l.suffix FROM loan l WHERE l.cif=anggota.CIF LIMIT 1) as suffix_loan,
    (SELECT l.no_anggota FROM loan l WHERE l.cif=anggota.CIF LIMIT 1) as norek_loan
    FROM anggota
    left join calon_loan on anggota.CIF=calon_loan.cif
    left join barang on barang.id_barang=calon_loan.no_anggota
    left join kelompok on calon_loan.code_kel = kelompok.code_kel
    WHERE anggota.CIF LIKE ? and anggota.UNIT=? or anggota.CUST_SHORT_NAME LIKE ? and anggota.UNIT =? or ID_NUMBER LIKE ? and anggota.UNIT=?
       or ID_NUMBER_IDX = ? and anggota.UNIT=?",
    'ssssssss', $awalan, $unit, $awalan, $unit, $awalan, $unit, indeks_nik($q), $unit);

$teks = function ($v) {
    return $v === null ? '' : (string) $v;
};
// tanggal ke bentuk YYYY-MM-DD untuk isian tanggal (nilai tersimpan tetap sama)
$tanggal = function ($v) {
    return ($v && substr((string) $v, 0, 4) !== '0000') ? substr((string) $v, 0, 10) : '';
};
$urutan = array('satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh');
// §2j (2026-11-16, perintah user): data lama GENDER 'P'/'L' tidak cocok dengan pilihan form (Perempuan/Laki-laki) sehingga
// isian kosong dan GENDER tersimpan kosong saat Simpan. Diterjemahkan ke nilai form (format sama dengan input baru).
$gender = function ($v) {
    $g = strtoupper(trim((string) $v));
    if ($g === 'P' || $g === 'PEREMPUAN') {
        return 'Perempuan';
    }
    if ($g === 'L' || $g === 'LAKI-LAKI') {
        return 'Laki-laki';
    }
    return $v === null ? '' : (string) $v;
};
// Kode AO kosong di semua tabel: pakai AO user login (isian awal dim.php), bukan dikosongkan
$cao_sesi = isset($_SESSION['cao']) ? (string) $_SESSION['cao'] : '';

$hasil = array();
foreach ($baris as $r) {
    // 2026-12-03 (perintah user): Sufix di form = sufix pembiayaan terakhir (loan.suffix) + 1, mis. loan 2 -> 3 (sama dengan
    // menu Pengajuan engine_update.php "suffix = suffix + 1"); tetap sama walau form dibuka/disimpan berulang. Anggota tanpa
    // loan: sufix calon_loan seperti dulu. No Rek: calon_loan, bila tidak ada dari loan; 2 digit terakhirnya disesuaikan
    // dengan Sufix oleh assets/app/pemeliharaan_cim.js dan update_log.php.
    $sufix_loan = trim($teks($r['suffix_loan']));
    $sufix = ctype_digit($sufix_loan) ? (string) ((int) $sufix_loan + 1) : $teks($r['suffix']);
    $norek = $teks($r['no_anggota']) !== '' ? $teks($r['no_anggota']) : $teks($r['norek_loan']);
    $data = array(
        'label' => trim($teks($r['nama_kel']) . '  ' . $r['CIF'] . '  ' . $r['CUST_SHORT_NAME'] . '  ' . tampil_nik($teks($r['ID_NUMBER']))),
        'nama' => $teks($r['CUST_SHORT_NAME']), 'cif' => $teks($r['CIF']),
        'no_anggota' => $norek, // versi lama: fill3(NOREK) lalu ditimpa fill50(no_anggota)
        'branch' => $teks($r['UNIT']), 'ibu' => $teks($r['MOTHER_NAME']), 'alamat' => $teks(dekripsi_data($r['HADDRESS1'])),
        'lurah' => $teks($r['HADDRESS2']), 'kec' => $teks($r['HADDRESS3']), 'kota' => $teks($r['HADDRESS4']),
        'wali' => $teks($r['WARIS']), 'no_tlp' => $teks($r['MOBILE_PHONE']), 'tgl_lahir' => $tanggal($r['BIRTH_DATE']),
        'tempat_lahir' => $teks($r['TEMPAT_LAHIR']), 'code_kel' => $teks($r['CODE_KEL']), 'pendidikan' => $teks($r['EDUCATION']),
        'npwp' => $teks($r['NPWP']), 'kd_pos' => $teks($r['HPOST_CODE']), 'status_kawin' => $teks($r['MARITAL_STATUS']),
        'id_expire' => $teks($r['ID_EXPIRED']), 'id' => $teks(dekripsi_data($r['ID_NUMBER'])), 'sumber' => $teks($r['SOURCE_INCOME']),
        'jenis_kel' => $gender($r['GENDER']), 'code_ao' => $teks($r['CAO']) !== '' ? $teks($r['CAO']) : $cao_sesi,
        'tgl_skep' => $tanggal($r['tgl_wakalah']),
        'rt' => $teks($r['HADDRESS5']), 'pla' => $teks($r['Plafond']), 'usaha' => $teks($r['usaha']),
        'nama_usaha' => $teks($r['nama_usaha']), 'tgl_akad' => $tanggal($r['tgl_akad']), 'tenor' => $teks($r['tenor']),
        'pekerjaan' => $teks($r['pekerjaan_pasangan']), 'suffix' => $sufix, 'tlp_penjamin' => $teks($r['HOME_PHONE']),
    );
    foreach ($urutan as $u) {
        $data['barang_' . $u] = $teks($r['barang_' . $u]);
        $data['harga_' . $u] = $teks($r['harga_' . $u]);
    }
    $hasil[] = $data;
}
echo json_encode($hasil);
