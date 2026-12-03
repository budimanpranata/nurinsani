<?php require_once __DIR__ . '/koneksi_db.php';
/**
 * Setoran 5 Persen langkah 3: catat simpanan 5% dari plafond untuk anggota yang dipilih di yra_list_lima_persen.php
 * (pokok 50.000 lebih dulu bila belum ada, sisanya ke simpanan wajib) beserta jurnalnya, dalam satu transaksi DB.
 * Logika dan urutan sama dengan versi lama; hanya query (prepared statement) yang berubah.
 * Kekeliruan versi lama yang sengaja dipertahankan dicatat di PEKERJAAN_TERTUNDA.md (bagian Setoran 5 Persen).
 * Perbaikan 2026-11-20 (perintah user, §14): hanya CIF yang ada di daftar (calon_loan MURAB, os > 0, unit user) yang
 * diproses; CIF lain dilewati dan disebut di pesan. Dulu CIF yang tidak ada di calon_loan (POST diubah) tetap dicatat
 * pokok 50.000 + jurnal dengan unit/norek kosong, dan CIF unit lain ikut diproses.
 * 2026-12-03 (perintah user, §114): akad Musyarakah ikut (status_app MURAB atau MUSYAROKAH, sama dengan
 * Cetak Tabungan 5%). Dulu hanya MURAB, sehingga kelompok Musyarakah tidak pernah muncul.
 */
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/inc/notif.php';
session_start();
ob_start();

$userid=isset($_SESSION['userid']) ? $_SESSION['userid'] : null;
$tgl_system=isset($_SESSION['stgl_system']) ? $_SESSION['stgl_system'] : null;
//cek apakah user sudah login
if(!isset($_SESSION['stgl_system'])){
notif_pergi('Maaf, tanggal system belum di setup', 'param_tgl.php', 'warning');

   /* redirect ditangani notif_pergi */
 exit; }
if(!isset($_SESSION['userid'])){
   header("location:index.html");
 exit; }
if($_SESSION['level']!="unit"){
   header("location:index.html");
 exit; }

$con = db_ni();

// Turn autocommit off
mysqli_autocommit($con,FALSE);
include "function.php";

/** Catat satu baris tabel_transaksi; $kolom = 'debet' atau 'kredit' (seperti query versi lama). */
function catat_transaksi_5($unit, $kode_trans, $rekening, $tgl, $ket, $kolom, $nilai, $userid)
{
    $kolom = $kolom === 'debet' ? 'debet' : 'kredit';
    db_jalankan("insert  into tabel_transaksi(unit,kode_transaksi,kode_rekening,tanggal_transaksi, jenis_transaksi, keterangan_transaksi,$kolom,id_admin)
        values(?,?,?,?,'Bukti SYSTEM',?,?,?)", 'sssssss',
        (string) $unit, (string) $kode_trans, (string) $rekening, (string) $tgl, (string) $ket, (string) $nilai, (string) $userid);
}

/**
 * Insert simpanan_pokok (TYPE 04, blok 4) atau simpanan_wajib (TYPE 05, blok 1) seperti versi lama.
 * Perbaikan 2026-11-03 (perintah user): KET = 'Simpanan Pokok AN <nama>' / 'Simpanan Wajib AN <nama>'
 * (dulu tetap 'Simpanan Pokok' / 'PB Simpanan Wajib'). CAO = kode AO pembiayaan (dulu selalu kosong).
 */
function catat_simpanan_5($tabel, $tgl, $norek, $unit, $cif, $code_kel, $kredit, $userid, $kode_trans, $ket, $cao)
{
    $pokok = $tabel === 'simpanan_pokok';
    db_jalankan("Insert into " . ($pokok ? 'simpanan_pokok' : 'simpanan_wajib') . " (BUSS_DATE,NOREK,UNIT,CIF,CODE_KEL,DEBIT,TYPE,KREDIT,USERID,KET,REFF,CAO,blok,kode_transaksi)
        VALUES(?,?,?,?,?,0,?,?,?,?,'',?,?,?)", 'ssssssssssss',
        (string) $tgl, (string) $norek, (string) $unit, (string) $cif, (string) $code_kel, $pokok ? '04' : '05', (string) $kredit,
        (string) $userid, (string) $ket, (string) $cao, $pokok ? '4' : '1', (string) $kode_trans);
}

$cekbox = isset($_POST['cekbox']) ? $_POST['cekbox'] : null;
if ($cekbox) {
	$r_unit = db_satu("select kode_branch from user where userid =?", 's', (string) $userid);
	$unit_user = $r_unit ? (string) $r_unit['kode_branch'] : '';
	$dilewati = array();
       foreach ($cekbox as $value) {
			$value = (string) $value;
			$kode_tr=5;
			$kode_tr=acakangkahuruf($kode_tr);
		     // 2026-11-20: syarat sama dengan daftar yra_list_lima_persen.php (MURAB/MUSYAROKAH sejak 2026-12-03, os > 0, unit user)
		     $row = db_satu("select DATE_ADD(tgl_wakalah,INTERVAL 7 DAY) as tgl_murab,maturity_date,calon_loan.buss_date,calon_loan.code_kel,calon_loan.no_anggota,calon_loan.Cust_Short_name,	calon_loan.Deal_type,suffix,bagi_hasil,Tenor,Plafond,os,angsuran,pokok,ijaroh,bulat,ke,usaha,calon_loan.unit,tgl_wakalah,hari,calon_loan.cao,calon_loan.USERID,calon_loan.status,calon_loan.cif
			 from calon_loan
			 left join anggota on anggota.cif = calon_loan.cif
			 WHERE calon_loan.cif =? AND calon_loan.unit = ? AND os > 0 AND status_app in ('MURAB','MUSYAROKAH')", 'ss', $value, $unit_user);
			if (!$row) { $dilewati[] = $value; continue; }
			$no_anggota=$row ? $row['no_anggota'] : null;
            $nama=$row ? $row['Cust_Short_name'] : null;
            $unit=$row ? $row['unit'] : null;
            $code_kel=$row ? $row['code_kel'] : null;
            $cao=$row ? $row['cao'] : null;
			$Plafond=$row ? $row['Plafond'] : null;
			$nominal = compat_num($Plafond) *5/100;
			$norek="$no_anggota";

$kodetr=8;
$kodetr=acakangkahuruf($kodetr);
$kode_trans="BU/".$unit.$kodetr;
			$ket="Realisasi Simpanan Wajib dan Pokok Unit $unit";

            $cwajib = db_satu("select SUM(KREDIT-DEBIT) as wajib from simpanan_wajib where cif =?", 's', $value);
            $wajib = $cwajib ? $cwajib['wajib'] : null;
            $cpokok = db_satu("select SUM(KREDIT-DEBIT) as pokok from simpanan_pokok where cif =?", 's', $value);
            $pokok = $cpokok ? $cpokok['pokok'] : null;

            if ($pokok == 0 && $wajib >= 0)  {
                $in_pokok=50000;
                $ket="Setoran simpanan Pokok an $nama";
                catat_simpanan_5('simpanan_pokok', $tgl_system, $norek, $unit, $value, $code_kel, $in_pokok, $userid, $kode_trans, "Simpanan Pokok AN $nama $value", $cao);
                catat_transaksi_5($unit, $kode_trans, '1120000', $tgl_system, $ket, 'debet', $in_pokok, $userid);
                catat_transaksi_5($unit, $kode_trans, '3102000', $tgl_system, $ket, 'kredit', $in_pokok, $userid);

                //HITUNG SIA SIMPANAN JIKA SISA > 0 MAKA SIMPAN DI WADIAH
                $sisa = $nominal - $in_pokok;
                if($sisa>0){
                    $ket="Setoran simpanan 5% an $nama";
                    catat_simpanan_5('simpanan_wajib', $tgl_system, $norek, $unit, $value, $code_kel, $sisa, $userid, $kode_trans, "Simpanan Wajib AN $nama $value", $cao);
                    catat_transaksi_5($unit, $kode_trans, '1120000', $tgl_system, $ket, 'debet', $sisa, $userid);
                    catat_transaksi_5($unit, $kode_trans, '3202000', $tgl_system, $ket, 'kredit', $sisa, $userid);
                }
            }
            //JIKA PUNYA POKOK DA BELUM MEMPUNYA WAJIB
            elseif($pokok == 50000 && $wajib >= 0){
                $ket="Setoran simpanan 5% an $nama";
                catat_simpanan_5('simpanan_wajib', $tgl_system, $norek, $unit, $value, $code_kel, $nominal, $userid, $kode_trans, "Simpanan Wajib AN $nama $value", $cao);
                catat_transaksi_5($unit, $kode_trans, '1120000', $tgl_system, $ket, 'debet', $nominal, $userid);
                catat_transaksi_5($unit, $kode_trans, '3202000', $tgl_system, $ket, 'kredit', $nominal, $userid);
            }
            // (cabang "pokok == 0 && wajib == 0" versi lama tidak pernah tercapai karena sudah tertangkap cabang pertama)
            else {
                // Perbaikan 2026-11-03 (perintah user): versi lama memakai $sisa_pokok yang belum diisi sehingga KREDIT
                // simpanan_wajib kosong padahal jurnal sebesar nominal. Kini (sama dengan stor.php jenis 01): bila pokok
                // < 50.000 dan wajib tidak negatif, pokok dilengkapi dulu sampai 50.000, sisanya ke wajib; jurnal mengikuti.
                $ke_pokok = 0;
                if (compat_num($pokok) < 50000 && $wajib >= 0) {
                    $ke_pokok = min($nominal, 50000 - compat_num($pokok));
                }
                $ke_wajib = $nominal - $ke_pokok;
                if ($ke_pokok > 0) {
                    $ket="Setoran simpanan Pokok an $nama";
                    catat_simpanan_5('simpanan_pokok', $tgl_system, $norek, $unit, $value, $code_kel, $ke_pokok, $userid, $kode_trans, "Simpanan Pokok AN $nama $value", $cao);
                    catat_transaksi_5($unit, $kode_trans, '1120000', $tgl_system, $ket, 'debet', $ke_pokok, $userid);
                    catat_transaksi_5($unit, $kode_trans, '3102000', $tgl_system, $ket, 'kredit', $ke_pokok, $userid);
                }
                if ($ke_wajib > 0) {
                    $ket="Setoran simpanan 5% an $nama";
                    catat_simpanan_5('simpanan_wajib', $tgl_system, $norek, $unit, $value, $code_kel, $ke_wajib, $userid, $kode_trans, "Simpanan Wajib AN $nama $value", $cao);
                    catat_transaksi_5($unit, $kode_trans, '1120000', $tgl_system, $ket, 'debet', $ke_wajib, $userid);
                    catat_transaksi_5($unit, $kode_trans, '3202000', $tgl_system, $ket, 'kredit', $ke_wajib, $userid);
                }
            }
		}

        if (!mysqli_commit($con)) {
            echo "Transaksi Gagal commit Silahkan ulangi lagi";
            exit();
          }else{
				notif_pergi('Simpanan wajib dan Pokok sudah direalisasikan.'
					. ($dilewati ? "\n\nTidak diproses (tidak ada di daftar unit Anda):\n" . implode("\n", $dilewati) : ''),
					'simpanan_lima_persen.php', $dilewati ? 'warning' : null);
          }
            }
			else {
					notif_pergi('anda belum memilih data.', 'simpanan_lima_persen.php');
		}

?>
