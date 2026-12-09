# Kedai Kopi Senja

Website desktop untuk operasional Kedai Kopi Senja. Kasir membuat dan memproses pesanan, manajer mengelola bahan/resep/stok serta laporan, dan pelanggan dapat memesan lewat portal web. Aplikasi ini tidak menyediakan APK atau tampilan khusus ponsel sesuai cakupan yang diminta.

## Teknologi

- PHP 8.2, Laravel 12, Blade, CSS biasa.
- MySQL pada XAMPP/phpMyAdmin, menggunakan database `db_syahdan`.
- Logika pesanan, stok, biaya layanan, pajak, dan hak akses diproses di server.

## Menjalankan di Windows

1. Pasang XAMPP (Apache/PHP dan MySQL) serta Composer.
2. Dari folder proyek, jalankan `composer install`.
3. Salin `.env.example` menjadi `.env`, lalu jalankan `php artisan key:generate`.
4. Buat database MySQL `db_syahdan` di phpMyAdmin, lalu isi konfigurasi `DB_*` di `.env` sesuai server Anda. Nilai awal proyek memakai `127.0.0.1:3306`, pengguna `root`, tanpa password (konfigurasi XAMPP umum).
5. Isi konfigurasi Supplier di `.env` dari dokumen API yang diberikan. Endpoint diatur ke `https://ukksmkn1katapang.nextit.co.id/kafe`; header API key adalah `X-API-Key`.
6. Jalankan `php artisan config:clear`, `php artisan migrate --seed`, lalu `php artisan cafe:import database/data-awal`.
7. Setelah impor, jalankan `php artisan db:seed --class=CafeDemoSeeder` (aman dijalankan ulang; mengatur Susu UHT ke 300 ml).
8. Jalankan `php artisan serve`, lalu buka alamat yang ditampilkan.

CSV awal tersedia di `database/data-awal`. Impor dapat dijalankan ulang; bahan dan menu diperbarui berdasarkan nama, sementara resep dicocokkan melalui kode menu.

## Akun demo

| Peran | Email | Password |
|---|---|---|
| Manajer | `manager@senja.test` | `manajer123` |
| Kasir | `kasir@senja.test` | `kasir123` |

Akun pelanggan dapat dibuat melalui halaman Daftar. Ganti kredensial demo sebelum dipakai di luar komputer lokal.

## Letak fitur

- Skema: `database/migrations`
- Seeder staf: `database/seeders/StaffSeeder.php`
- Data demo: `database/seeders/CafeDemoSeeder.php`
- Impor data awal: `app/Console/Commands/ImportCafeCsv.php`
- Layanan pesanan dan penghitungan stok: `app/Services/OrderService.php`
- Halaman: `resources/views`

## Keputusan dan aturan yang diterapkan

- Satuan dasar bahan hanya `g`, `ml`, dan `pcs`. Impor `kg` dikalikan 1.000 menjadi `g`; `liter`/`l` dikalikan 1.000 menjadi `ml`. Harga per satuan sumber dibagi dengan faktor konversinya.
- Nomor HP pelanggan wajib 10–15 angka tanpa spasi atau tanda baca, dan unik.
- Harga Supplier diatur melalui `SUPPLIER_URL`, `SUPPLIER_API_KEY`, dan `SUPPLIER_API_KEY_HEADER` pada `.env`. Sistem memanggil `GET /harga-bahan` dengan header `X-API-Key`; respons memakai `diperbarui` dan `data[]` berisi `nama`, `satuan_dasar`, serta `harga_per_satuan`. Harga hanya diperbarui jika nama bahan dan satuan dasar cocok. Jika endpoint/kunci tidak tersedia atau jaringan gagal, sistem memakai harga tersimpan dan memberi pemberitahuan.
- Resep yang tidak cocok persis dicocokkan ke satu nama bahan terdekat hanya bila hasilnya tidak ambigu; bahan tanpa pasangan diabaikan. Baris dengan bahan/satuan tidak dikenal tidak diimpor.
- Biaya layanan 5% dihitung dari subtotal, lalu pajak 10% dihitung dari subtotal + biaya layanan. Harga menu dan rincian struk disimpan saat pesanan dibuat.
- Stok bahan dikunci selama transaksi pesanan. Kebutuhan bahan untuk semua item dijumlah sebelum stok dikurangi; pesanan gagal seluruhnya jika stok gabungan kurang. Pembatalan kasir hanya tersedia pada status Baru dan mengembalikan pemakaian resep yang tersimpan saat pesanan.
- Menu dinyatakan Habis secara otomatis jika resep kosong, menu nonaktif, atau stok resep kurang untuk satu porsi. Batas minimum awal bahan adalah 0.
- Pembayaran Tunai/QRIS hanya dicatat, bukan diproses.

## Lembar self-check

Butir yang mensyaratkan APK dinyatakan **Tidak** karena APK tidak dibuat. Portal pelanggan web desktop tersedia sebagai pengganti alur uji web, tetapi tidak memenuhi syarat APK pada modul.

| No. | Klaim | Langkah uji singkat |
|---:|:---:|---|
| 1 | Ya | Login manajer; tambah bahan, menu, nonaktifkan menu, dan ubah resep multi-bahan. |
| 2 | Ya | Catat stok masuk dan ubah batas minimum; cek daftar bahan menipis. |
| 3 | Ya | Login kasir; pesan beberapa menu, pastikan stok berkurang; uji menu nonaktif/tanpa resep. |
| 4 | Ya | Pesan dua menu yang memakai bahan sama saat stok gabungan tidak cukup; pesanan ditolak tanpa pengurangan stok sebagian. |
| 5 | Ya | Kurangi stok bahan resep di bawah kebutuhan satu porsi; menu tampil Habis. |
| 6 | Ya | Coba loncat status dan membatalkan pesanan Diproses; hanya Baru dapat dibatalkan dan stok kembali. |
| 7 | Ya | Periksa service 5%, pajak 10%, total; ubah harga menu dan buka struk lama. |
| 8 | Ya | Periksa HPP dan margin pada halaman manajer setelah mengisi harga bahan. |
| 9 | Ya | Uji laporan dan akses langsung halaman manajer sebagai kasir; kasir tidak dapat membuka fitur manajer. |
| 10 | Ya | Jalankan impor CSV; cek konversi kg/liter, typo `arabica`, bahan tidak dikenal, dan batas minimum awal. |
| 11 | Tidak | Sinkronisasi memakai endpoint resmi `GET /kafe/harga-bahan`, header `X-API-Key`, dan bentuk JSON pada dokumen. Verifikasi koneksi live secara manual lewat tombol Supplier setelah server berjalan. |
| 12 | Tidak | Alur akun tersedia melalui web; syarat APK belum dikerjakan. |
| 13 | Tidak | Pemesanan pelanggan tersedia melalui web; syarat APK belum dikerjakan. |
| 14 | Tidak | Status dan struk pelanggan dibatasi ke pesanan miliknya melalui web; syarat APK belum dikerjakan. |

## Fitur opsional

Belum dikerjakan.

## Referensi dan bantuan

Laravel 12 digunakan sebagai kerangka aplikasi. Asisten AI digunakan untuk membantu membaca butir modul, merancang implementasi, menulis, dan memeriksa kode; semua alur utama perlu dipahami dan diuji kembali oleh pemilik proyek.

## Belum selesai / keterbatasan

- APK pelanggan Android sengaja tidak dibuat sesuai permintaan.
- Permintaan HTTP Supplier diuji menggunakan respons tiruan sesuai dokumentasi. Koneksi ke layanan eksternal perlu diverifikasi manual lewat tombol Supplier setelah server berjalan.
