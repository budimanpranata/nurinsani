/* Form Pemeliharaan CIM (dim.php): validasi, kalkulator, format rupiah, dan cari dokumen — sama dengan versi lama. */
(function () {
    'use strict';

    var form = document.getElementById('form-cim');
    if (!form) return;
    var f = form.elements;

    /* ---------- validasi: urutan & pesan alert sama dengan validateForm() lama ---------- */
    var wajib = [
        ['branch', 'KODE Branch Masih kosong'],
        ['id', 'NOMOR KTP Masih kosong'],
        ['code_kel', 'KODE Kelopok Masih kosong'],
        ['cif', 'CIF Masih kosong'],
        ['nama', 'Nama Masih kosong'],
        ['tempat_lahir', 'TEMPAT LAHIR Masih kosong'],
        ['wali', 'NAMA PENJAMIN masih kosong'],
        ['tgl_lahir', 'TANGGAL LAHIR masih kosong'],
        ['no_tlp', 'NOMOR TLP masih kosong'],
        ['tlp_penjamin', 'NOMOR TLP Penjamin masih kosong'],
        ['alamat', 'ALAMAT masih kosong'],
        ['npwp', 'NPWP masih kosong'],
        ['rt', 'RT/RW masih kosong'],
        ['ibu', 'IBU KANDUNG masih kosong'],
        ['kd_pos', 'KODE POS masih kosong'],
        ['tgl_skep', 'TANGGA WAKALAH masih kosong'],
        ['lurah', 'KELURAHAN masih kosong'], // §2j 2026-11-16: versi lama salah teks "TANGGA WAKALAH masih kosong"
        ['kec', 'KECAMATAN masih kosong'],
        ['kota', 'KOTA masih kosong'],
        ['pekerjaan', 'Pekerjaan masih kosong'],
        ['id_expire', ' id_expire masih kosong'],
        ['pla', ' PEMBIAYAAN masih kosong'],
        ['pendidikan', 'Pendidikan Belum di pilih', 'pilih'],
        ['usaha', 'Usaha Belum di pilih', 'pilih'],
        ['nama_usaha', ' NAMA USAHA masih kosong', '', 'pla'], // versi lama memindahkan fokus ke Harga Beli
        ['suffix', ' PEMBIYAAN KE masih kosong']
    ];

    form.addEventListener('submit', function (e) {
        for (var i = 0; i < wajib.length; i++) {
            var el = f[wajib[i][0]];
            if (!el) continue;
            // select: versi lama memeriksa selectedIndex == "" (pilihan pertama "Pilih Salah satu")
            var kosong = wajib[i][2] === 'pilih' ? el.selectedIndex === 0 : el.value === '';
            if (kosong) {
                e.preventDefault();
                alert(wajib[i][1]);
                (f[wajib[i][3]] || el).focus();
                return;
            }
            // 2026-12-03 (perintah user): Nomor KTP wajib 16 digit angka
            if (wajib[i][0] === 'id' && !/^\d{16}$/.test(el.value)) {
                e.preventDefault();
                alert('NOMOR KTP harus 16 digit angka');
                el.focus();
                return;
            }
        }
        // §2j (2026-11-16): pilihan tanpa opsi terpilih (nilai dari database tidak ada di daftar, mis. Sumber Dana '0')
        // tidak ikut terkirim sehingga tersimpan kosong; wajib dipilih ulang.
        var pilihan = form.querySelectorAll('select');
        for (var j = 0; j < pilihan.length; j++) {
            if (pilihan[j].selectedIndex === -1) {
                e.preventDefault();
                var label = form.querySelector('label[for="' + pilihan[j].id + '"]');
                alert((label ? label.textContent.replace('*', '').trim() : pilihan[j].name) + ' belum dipilih');
                pilihan[j].focus();
                return;
            }
        }
        // §2j (2026-11-16): tenor + plafond tanpa param_biaya ditolak juga oleh update_log.php; ditahan di sini lebih dulu
        if (!dataKalkulator.biaya[Number(f.tenor.value) + '|' + Number(f.pla.value)]) {
            e.preventDefault();
            alert('Parameter Pembiayaan tidak ditemukan');
            f.pla.focus();
        }
    });

    /* ---------- 2026-12-03 (perintah user): 2 digit terakhir No Rekening mengikuti Sufix (Pembiayaan Ke),
       mis. 0031I1GF702 + Sufix 3 -> 0031I1GF703. Juga dijalankan saat anggota dipilih (autocomplete memicu change). ---------- */
    function norekIkutSufix() {
        var sufix = f.suffix.value.trim();
        var norek = f.no_anggota.value;
        if (/^\d{1,2}$/.test(sufix) && norek.length > 2) {
            f.no_anggota.value = norek.slice(0, -2) + ('0' + sufix).slice(-2);
        }
    }
    f.suffix.addEventListener('input', norekIkutSufix);
    f.suffix.addEventListener('change', norekIkutSufix);

    /* ---------- kalkulator: sama dengan perhitungan server di update_log.php (param_biaya) ---------- */
    var dataKalkulator = JSON.parse(document.getElementById('data-kalkulator').textContent);
    var infoParameter = document.getElementById('info-parameter');

    function hitung() {
        var pla = Number(f.pla.value);
        var tenor = Number(f.tenor.value);
        // simpanan khusus 5% tetap seperti sebelumnya
        f.simpanan.value = isFinite(pla) ? Math.round(pla * 5 / 100) : 0;

        var parameter = dataKalkulator.biaya[tenor + '|' + pla];
        if (!f.pla.value || !f.tenor.value || !parameter) {
            f.angsuran.value = '';
            f.tot_margin.value = '';
            f.rate.value = '';
            infoParameter.className = 'small text-end mb-2 text-danger';
            infoParameter.textContent = (f.pla.value && f.tenor.value) ? 'Parameter Pembiayaan tidak ditemukan' : '';
            return;
        }
        var persenMargin = parameter[0];
        var akad = dataKalkulator.akad[f.branch.value];
        var pokok = pla / tenor;
        var marginPerMinggu = (pla * persenMargin / 100) / tenor;
        var angsuran, totalMargin;
        if (akad === 'MURAB') {
            angsuran = pokok + marginPerMinggu;
            totalMargin = pla * persenMargin / 100 + 2500 * tenor;
        } else {
            // akad selain MURAB (musyarakah): angsuran + 2.500, margin 0
            angsuran = pokok + marginPerMinggu + 2500;
            totalMargin = 0;
        }
        f.angsuran.value = Math.round(angsuran);
        f.tot_margin.value = Math.round(totalMargin);
        f.rate.value = persenMargin;
        infoParameter.className = 'small text-end mb-2 text-body-secondary';
        infoParameter.textContent = 'Akad ' + (akad || '-') + ' · margin ' + persenMargin + '% · pokok ' +
            Math.round(pokok).toLocaleString('de-DE') + ' + margin ' + Math.round(marginPerMinggu).toLocaleString('de-DE') + ' per minggu';
    }
    // dihitung ulang saat plafond/tenor/unit berubah, termasuk saat diisi otomatis dari pencarian anggota (event change)
    form.querySelectorAll('[data-hitung]').forEach(function (el) {
        el.addEventListener('focus', hitung);
        el.addEventListener('input', hitung);
        el.addEventListener('change', hitung);
        el.addEventListener('blur', hitung);
    });
    f.branch.addEventListener('input', hitung);
    f.branch.addEventListener('change', hitung);

    /* ---------- format rupiah di bawah Rekomendasi / Harga Beli (formatCurrency lama) ---------- */
    var format = document.getElementById('format');
    function rupiah(nilai) {
        var angka = String(nilai).replace(/[^0-9]/g, '');
        return 'Rp. ' + (angka === '' ? '0' : Number(angka).toLocaleString('de-DE'));
    }
    form.querySelectorAll('[data-format-rupiah]').forEach(function (el) {
        el.addEventListener('keyup', function () { format.textContent = rupiah(el.value); });
    });

    /* ---------- cari dokumen berkas (API yang sama dengan versi lama) ---------- */
    document.getElementById('cari-dokumen').addEventListener('click', function () {
        var nik = f.id.value.trim();
        if (nik === '') {
            alert('Isi NIK dulu!');
            return;
        }
        ['ktp', 'kk', 'penjamin', 'usaha'].forEach(function (type) {
            var wadah = document.getElementById('img' + type);
            fetch('http://rmc.nurinsani.co.id:8474/apimobcol/cek_berkas.php?nik=' + encodeURIComponent(nik) + '&type=' + type)
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    wadah.textContent = '';
                    if (data.valid) {
                        if (data.url) {
                            var a = document.createElement('a');
                            a.href = data.url;
                            a.target = '_blank';
                            var img = document.createElement('img');
                            img.src = data.url;
                            img.width = 120;
                            img.className = 'img-fluid border rounded';
                            a.appendChild(img);
                            wadah.appendChild(a);
                        } else {
                            wadah.innerHTML = '<em>Tidak ada file</em>';
                        }
                    } else {
                        wadah.innerHTML = '<em>NIK tidak terdaftar</em>';
                    }
                })
                .catch(function (err) {
                    wadah.innerHTML = '<em>Gagal load</em>';
                    console.error(err);
                });
        });
    });
})();
