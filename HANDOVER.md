# Handover SAF Capital

Panduan untuk tim konten, marketing, dan developer. Acuan kode saat panduan dibuat adalah [0225d41](https://github.com/Albertesli/saf-capital/commit/0225d41), termasuk tab Fundamental dan editor bersama untuk tiga versi Market Outlook.

## Halaman dan tujuan

| Halaman | Fungsi | Sumber |
| --- | --- | --- |
| [Homepage](https://safcapital.id/) | Pilihan program SAF | `index.html` |
| [SAF Exclusive](https://safcapital.id/exclusive.html) | Grup Telegram, cuplikan diskusi dan paket via WhatsApp | `exclusive.html` |
| [Market Outlook V1](https://safcapital.id/market-outlook.html#contoh) | Trading di sela kesibukan kerja | `market-outlook.html` |
| [Market Outlook V2](https://safcapital.id/market-outlook-v2.html#contoh) | Kampanye target profit dan hasil member | `market-outlook-v2.html` |
| [Market Outlook V3](https://safcapital.id/market-outlook-v3.html#contoh) | Memahami pilihan saham dan trading plan dalam 5 menit | `market-outlook-v3.html` |
| [SAF HQ](https://hq.safcapital.id/) | Laporan, editor konten dan pengaturan | `hq/` |

`homepage.html` mengarahkan pengunjung ke halaman utama sambil mempertahankan parameter URL dan fragmen. Gunakan `#contoh` untuk menuju preview dan `#paket` untuk menuju pilihan paket Market Outlook.

## Rutinitas mingguan tim konten

1. Masuk ke [Sneak peek di SAF HQ](https://hq.safcapital.id/?p=editor) sebagai editor atau admin. Simpan salinan materi edisi sebelumnya untuk berjaga-jaga.
2. Isi tanggal terbit dan pengantar. Perbarui judul, pembahasan dan gambar di setiap tab. Gambar yang tidak diganti tetap dipakai. Pembahasan Broker Summary boleh kosong.
3. Gunakan PNG, JPG atau WebP dengan batas 4 MB dan 12 megapiksel per gambar. Pastikan tanggal, ticker dan angka pada gambar sesuai dengan teks. Hindari informasi pribadi member.
4. Klik **Simpan draf**, lalu **Pratinjau**. Jika ada peringatan draf berubah, salin dulu teks yang sedang dikerjakan, muat ulang dan cocokkan perubahan tim.
5. Klik **Terbitkan edisi** sekali. V1, V2 dan V3 menggunakan edisi yang sama. Homepage dan Exclusive dikelola terpisah. Penerbitan mingguan tidak memerlukan push Git.
6. Buka ketiga tautan Market Outlook di atas. Periksa tanggal, lima tab dan gambar yang diperbesar di ponsel serta desktop. Jika salah terbit, masukkan kembali materi yang benar dan terbitkan ulang.

| Tab di halaman | Nama di editor | Kunci data |
| --- | --- | --- |
| IHSG View | IHSG View | `market` |
| Fundamental | Fundamental | `fundamental` |
| Teknikal | Teknikal | `technical` |
| Broker Flow | Broker Summary | `flow` |
| Trading Plan | Trading Plan | `plan` |

**Perhatian untuk edisi pertama setelah penambahan Fundamental.** Edisi lama yang belum memiliki kolom Fundamental menampilkan contoh BUMI tanggal 21 Desember 2026. Empat panel lain tetap mengikuti edisi yang sudah terbit. Ganti gambar dan teks contoh sekaligus saat materi baru siap.

## Marketing dan pengukuran

- Contoh URL iklan untuk V3 adalah `https://safcapital.id/market-outlook-v3.html?utm_source=meta&utm_medium=paid_social&utm_campaign=outlook&utm_content=v3`. Letakkan parameter sebelum fragmen seperti `#paket`.
- Ketiga halaman membawa `utm_source`, `utm_medium`, `utm_campaign`, `utm_content` dan `utm_term` ke tautan checkout Mayar. Periksa alamat tujuan paket melalui salin tautan setelah halaman dimuat.
- Meta Pixel mengirim `PageView` saat halaman dimuat. Tombol **Pilih paket** yang menuju `#paket` hanya menggulir halaman. Klik tautan paket menuju Mayar (`a[data-checkout]`) memicu `AddToCart` dengan harga dalam IDR dan event internal `checkout`. Konfirmasi transaksi dibayar melalui Mayar.
- Uji dengan Meta Test Events dan periksa event sekali per aksi. Respons HTTP 200 saja belum membuktikan atribusi iklan. Periksa juga agar GTM tidak menggandakan event Pixel.
- **Pengunjung** memakai pelacakan internal lewat `hq/visit.js` dan `hq/collect.php`. GA4 bersifat opsional. **Meta Ads** menampilkan metrik iklan. **Funnel** menggabungkan sumber sesuai koneksi yang tersedia. Untuk menilai ROAS, periksa periode, UTM, pemetaan produk dan status pembayaran. Periksa juga tanggal pembaruan data akses member sebelum membaca angka yang segera kedaluwarsa.
- Admin mengelola koneksi di **Pengaturan**. Ketersediaan kode integrasi tidak menjamin token aktif atau data terbaru.

## Panduan developer

- Repo [Albertesli/saf-capital](https://github.com/Albertesli/saf-capital) menggunakan branch `main` untuk deployment Hostinger. Ketiga HTML Market Outlook berdiri sendiri. Terapkan perubahan struktur bersama di ketiganya dan pertahankan pesan kampanye masing-masing.
- `hq/core.php` mendefinisikan slot. `hq/seed.json` memasok nilai awal. `hq/editor.php` mengisi slot yang belum ada dalam draf lama serta menyimpan draf dan edisi terbit. `hq/index.php` dan `hq/hq.js` menangani antarmuka.
- `hq/edition.js` membaca [feed publik](https://safcapital.id/hq/feed.php) dan memuat unggahan melalui `hq/asset.php`. Jika feed gagal atau belum ada edisi, halaman tetap menampilkan contoh statis. Saat mengganti contoh, sinkronkan HTML, seed, daftar gambar di JS dan versi URL skrip di ketiga halaman.
- `hq/report.php`, `hq/visitors.php`, `hq/integrations.php` dan `hq/funnel.php` menangani laporan. Gunakan PHP 8.1+ dengan PDO SQLite, GD dengan WebP, mbstring, cURL dan OpenSSL. Pertahankan aturan `hq/.htaccess` serta HTTPS.
- Pastikan HQ dan endpoint pada domain utama memakai penyimpanan privat yang sama di luar web root. Konfigurasi melalui `SAF_HQ_DATA_DIR`. Cadangkan SQLite secara konsisten sebelum migrasi. Draf, edisi terbit, unggahan, akun dan konfigurasi produksi harus dipulihkan dari cadangan privat. Git hanya menyimpan kode dan aset statis. Jangan commit token, kunci, database, ekspor member atau berkas akses.

### Checklist rilis

Jalankan dari root repo dengan data lokal terpisah dari produksi.

```sh
git status -sb
git fetch origin
git log --oneline --left-right origin/main...HEAD
git diff --check
for file in hq/*.php; do php -l "$file" || exit 1; done
node --check hq/edition.js
node --check hq/hq.js
node --check hq/visit.js
php -S 127.0.0.1:8080
```

1. Uji V1–V3 di lebar 320, 390 dan 1280 piksel. Periksa lima tab, tombol panah keyboard, perbesar gambar, Escape, CTA dan UTM. Gunakan data uji dan blokir pelacak produksi saat tes lokal.
2. Tinjau file yang akan di-commit dengan `git diff --cached`. Setelah commit, jalankan `git push origin main`. Cocokkan `git rev-parse HEAD` dengan `git ls-remote origin refs/heads/main`.
3. Verifikasi halaman live dan aset yang berubah. Jika GitHub sudah baru tetapi halaman masih lama, periksa log deployment Hostinger dan cache. Jika hanya konten mingguan yang lama, cocokkan feed publik dengan tanggal terbit di HQ.
4. Untuk membatalkan rilis kode, gunakan `git revert <commit>`, uji ulang, lalu push ke main. Untuk memperbaiki konten mingguan, terbitkan ulang dari HQ. Revert Git tidak memulihkan isi database.
