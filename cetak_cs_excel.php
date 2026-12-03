<?php require_once __DIR__ . '/koneksi_db.php';
session_start();
ob_start();
$userid=$_SESSION['userid'];
$tgl_jatuh_tempo=$_SESSION['jatuh'];
$cao=$_SESSION['code_cao'];
//cek apakah user sudah login
if(!isset($_SESSION['userid'])){
   header("location:../index.html");
 exit; }

//cek level user
if($_SESSION['level']!="unit"){
   header("location:../index.html");
 exit; }
function open_connection2(){

	//konfigurasi
	$host="localhost";
	$user="root";
	$pass="";
	$db="nur_insani";
	
	
	//koneksi database
	$koneksi2=db_ni();
	mysqli_select_db($koneksi2, $db);
	
	return $koneksi2;
}
 include "indo_tgl.php";
$koneksi=open_connection2();
header("Content-type: application/vnd-ms-excel");
header("Content-Disposition: attachment; filename=neraca.xls");

$code_kel=$_GET['kode_kel'];

$ca = db_satu("Select nama_ao FROM ao WHERE cao=?", 's', (string) $cao);
$nama_sales=$ca['nama_ao'];


$dsmo = db_satu("Select nama,kode_branch FROM user WHERE userid=?", 's', (string) $userid);
$kode_branch=$dsmo['kode_branch'];

$br = db_satu("Select * FROM branch WHERE kode_branch=?", 's', (string) $kode_branch);
$nama_unit=$br['unit'];
$alamat=$br['alamat'];

$cd = db_satu("Select nama_kel,loan.code_kel,next_schedule  FROM loan 
inner join kelompok on kelompok.code_kel = loan.code_kel WHERE loan.code_kel=?", 's', (string) $code_kel);
$nama_kel=$cd['nama_kel'];
$hari=$cd['next_schedule'];
$hari2=tgl_indo($tgl_jatuh_tempo);
$day = date('D', strtotime($tgl_jatuh_tempo));
$dayList = array(
	'Sun' => 'Minggu',
	'Mon' => 'Senin',
	'Tue' => 'Selasa',
	'Wed' => 'Rabu',
	'Thu' => 'Kamis',
	'Fri' => 'Jumat',
	'Sat' => 'Sabtu'
);
			
// 2026-12-03 (perintah user: "samakan dengan PDF"): query, baris anggota, FT, PB, Angsuran dan baris Jumlah disamakan
// dengan PDF Cetak CS (cetak_cs_hari.php). Dulu: INNER JOIN simpanan (anggota tanpa simpanan hilang), PB = loan.ke,
// FT = tunggakan / angsuran (tanpa 2.500, desimal), angsuran deal 2 tanpa 2.500, baris Jumlah kosong.
$sql = db_semua("select loan.Plafond as tot_pla,sum(bulat)as tot_bulat,loan.unit,ao.nama_ao, loan.cif,ke,run_tenor,nama_kel,loan.cao, loan.cust_Short_name,loan.Plafond,loan.bagi_hasil,sum(loan.bagi_hasil) as baghas,bulat,os,loan.angsuran,sum(loan.angsuran)tot_angsur,loan.bulat,deal_produk
 from loan
LEFT join anggota on anggota.CIF = loan.cif
LEFT join kelompok on kelompok.code_kel=loan.code_kel

LEFT join ao on ao.cao=loan.cao where loan.code_kel=? AND loan.hari=? and loan.cao=? and os > 0 group by loan.cif order by loan.cif", 'sss', (string) $code_kel, (string) $dayList[$day], (string) $cao);

if(count($sql)==0){
$sql = db_semua("select loan.Plafond as tot_pla,sum(bulat)as tot_bulat,loan.unit,ao.nama_ao, loan.cif,ke,run_tenor,sum(KREDIT)-sum(DEBIT) as saldo,nama_kel,loan.cao, loan.cust_Short_name,loan.Plafond,loan.bagi_hasil,sum(loan.bagi_hasil) as baghas,bulat,os,loan.angsuran,sum(loan.angsuran)tot_angsur,loan.bulat
 from loan
LEFT join anggota on anggota.CIF = loan.cif
left join kelompok on kelompok.code_kel=loan.code_kel
left join simpanan on simpanan.cif=loan.cif
LEFT join pinjaman_detail_jatpo on loan.no_anggota=pinjaman_detail_jatpo.id_pinjam
LEFT join ao on ao.cao=loan.cao where loan.code_kel=? AND pinjaman_detail_jatpo.tgl_jatuh_tempo=? and loan.cao=? and os > 0 group by loan.cif order by loan.cif", 'sss', (string) $code_kel, (string) $tgl_jatuh_tempo, (string) $cao);

		 }


echo "<html>
		<head>
			<title>NeracaPercobaan</title>
			<style>
				body {font-family:tahoma, arial}
				table {border-collapse: collapse}
				th, td {font-size: 17px; border: 1px solid #DEDEDE; padding: 5px 7px; color: #303030}
				th {background: #EAEAEA; font-size: 17px; border-color:#B0B0B0}
				.subtotal td{background: #F5F5F5}
				.total td{background: #ECECEC}
				.right{text-align: right}
			</style>
		</head>
		<body>
		<b align='center'>KOPERASI SIMPAN PINJAM PEMBIAYAAN SYARIAH</b><br/>
	<B>DAFTAR TAGIHAN PEMBIAYAAN</b><br/>
	<B>UNIT - ".$nama_unit."</B>  <br/>
	<B>ALAMAT ".$alamat."</B>  <br/><br/>
	
	<B>Nama Kelompok : ".$nama_kel."</B>  <br/>
	<B>Hari Tanggal  : ".$dayList[$day]."</B>  <br/>
	<B>Nama Petugas : ".$nama_sales."</B>  <br/>
	<B>Kode Kelompok : ".$code_kel."</B>  <br/>
	<strong></strong><br/>";
		

echo '<table class="grey">

<br>
		<thead>
			<tr>
				<th>No </th>
				<th>Norek</th>
				<th>Nama Nasabah</th>
				<th>Palfond</th>
				<th>Margin</th>
				<th>Ke</th>
				<th>PB</th>
				<th>Pembiayaan</th>
				<th>Tabungan</th>
				<th>Pokok dan Wajib</th>
				<th>FT</th>
				<th>Tunggakan</th>
				<th>Angsuran</th>
				<th>Setoran</th>
				<th>Nyata</th>
				<th>Tanda Terima</th>
				<th>Prf</th>
				</tr>
		</thead>
		<tbody>';
// isi baris = PDF cetak_cs_hari.php (2026-12-03): Angsuran deal_produk 2 + 2.500; FT = tunggakan / (angsuran + 2.500);
// PB = FT + KE (run_tenor) + 1 (dulu kolom PB berisi loan.ke)
$no = 0;
$angka = function ($v) { return number_format(compat_num($v), 0, ',', '.'); };
foreach ($sql as $result)
{
$no ++;
$cif = $result['cif'];
$cao = $result['cao'];
// query cadangan (jadwal JATPO) tidak mengambil deal_produk (sama dengan PDF)
$del_produk = isset($result['deal_produk']) ? $result['deal_produk'] : null;
if ($del_produk == 2) {
$angsur = compat_num($result['angsuran']) + 2500;
} else {
$angsur = $result['angsuran'];
}
$t = compat_num($result['angsuran']) + 2500;
$cust_Short_name = $result['cust_Short_name'];
$run_tenor = $result['run_tenor'];
$norek = "$cao-$cif";
$cek_pokok = db_satu("select sum(KREDIT)- sum(DEBIT) as pokok from tunggakan WHERE cif=? and type='01'", 's', (string) $cif);
$tunggak_pokok = $cek_pokok['pokok'];
$cek_margin = db_satu("select sum(KREDIT)- sum(DEBIT) as margin from tunggakan WHERE cif=? and type='02'", 's', (string) $cif);
$tunggak_margin = $cek_margin['margin'];
$cek_saldo = db_satu("select sum(KREDIT - DEBIT) as saldo from simpanan WHERE cif=? and type not in ('04','05')", 's', (string) $cif);
$saldo = $cek_saldo['saldo'];
$cek_saldo_p = db_satu("select sum(KREDIT - DEBIT) as saldo from simpanan_pokok WHERE cif=?", 's', (string) $cif);
$saldo_p = $cek_saldo_p['saldo'];
$cek_saldo_w = db_satu("select sum(KREDIT - DEBIT) as saldo from simpanan_wajib WHERE cif=?", 's', (string) $cif);
$saldo_w = $cek_saldo_w['saldo'];
$wp = compat_num($saldo_p) + compat_num($saldo_w);
$tunggak = compat_num($tunggak_pokok) + compat_num($tunggak_margin);
$ftt = compat_bagi($tunggak, $t);
$p = compat_num($ftt) + compat_num($run_tenor) + 1;

	echo
	'<tr>
		<td>' . $no . '</td>
		<td>' . $norek . '</td>
		<td>' . $cust_Short_name . '</td>
		<td>' . $angka($result['Plafond']) . '</td>
		<td>' . $angka($result['bagi_hasil']) . '</td>
		<td>' . $run_tenor . '</td>
		<td>' . $angka($p) . '</td>
		<td>' . $angka($result['os']) . '</td>
		<td>' . $angka($saldo) . '</td>
		<td>' . $angka($wp) . '</td>
		<td>' . $angka($ftt) . '</td>
		<td>' . $angka($tunggak) . '</td>
		<td>' . $angka($angsur) . '</td>
		<td>' . $angka($result['bulat']) . '</td>
		<td></td>
		<td></td>
		<td></td>
		</tr>';
}
// baris Jumlah = PDF: total kelompok per hari tagih (loan os > 1), angsuran + 2.500 x noa
$totpla = $baghas = $biaya = $tot_angsur = $tot_blt = $saldo1 = 0;
foreach (db_semua("select sum(os) as biaya,sum(Plafond) as totpla,sum(loan.bagi_hasil) as baghas,sum(loan.angsuran)tot_angsur,sum(bulat)as tot_bulat, count(cif) as noa
from loan
where code_kel=? and cao=? and os > 1 AND hari=? group by code_kel order by code_kel", 'sss', (string) $code_kel, (string) $cao, (string) $dayList[$day]) as $result1) {
$noa = compat_num($result1['noa']) * 2500;
$tot_angsur = ceil(compat_num($tot_angsur + compat_num($result1['tot_angsur']) + $noa));
$totpla = $totpla + compat_num($result1['totpla']);
$baghas = $result1['baghas'];
$biaya = $result1['biaya'];
$tot_blt += compat_num($result1['tot_bulat']);
}
foreach (db_semua("select sum(KREDIT - DEBIT) as saldo from simpanan
inner join loan on loan.cif = simpanan.cif
where  loan.code_kel =? and os > 1 and type not in ('04','05') AND hari=? ", 'ss', (string) $code_kel, (string) $dayList[$day]) as $result3) {
$saldo1 = $saldo1 + compat_num($result3['saldo']);
}
echo '<tr class="total">
		<td colspan="3"><b>Jumlah</b></td>
		<td><b>' . $angka($totpla) . '</b></td>
		<td><b>' . $angka($baghas) . '</b></td>
		<td></td>
		<td></td>
		<td><b>' . $angka($biaya) . '</b></td>
		<td><b>' . $angka($saldo1) . '</b></td>
		<td></td>
		<td></td>
		<td></td>
		<td><b>' . $angka($tot_angsur) . '</b></td>
		<td><b>' . $angka($tot_blt) . '</b></td>
		<td></td>
		<td></td>
		<td></td>
	 </tr>
</tbody>
</table>
</body>
</html>';