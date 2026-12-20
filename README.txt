WBM.NET - MODUL NOTIFIKASI GANGGUAN (PHP)

ISI PAKET
- index.php             Halaman modul admin
- install.sql           Struktur tabel tambahan
- config.example.php    Contoh konfigurasi
- README.txt            Petunjuk pemasangan

KOMPATIBILITAS
- PHP 8.1+ (direkomendasikan)
- MySQL/MariaDB
- Ekstensi PDO MySQL, DOM, cURL, mbstring
- Akses HTTPS keluar ke api.fonnte.com

PENTING SEBELUM DIPASANG
1. Backup database dan file website.
2. Buat folder khusus, misalnya /admin/notifikasi-gangguan/.
3. Upload semua file paket.
4. Salin config.example.php menjadi config.php.
5. Isi kredensial database yang benar.
6. Isi token Fonnte di config.php.
7. Sesuaikan admin_session_key dengan nama session admin yang benar pada aplikasi WBM.NET. Modul menolak akses jika session tersebut tidak ada.
8. Pastikan file config.php tidak dapat diunduh publik (server harus menjalankan PHP; idealnya lindungi config melalui aturan .htaccess).
9. Buka index.php saat sudah login sebagai admin. Tabel tambahan dibuat otomatis saat halaman dibuka; install.sql juga disediakan untuk instalasi manual.

IMPORT FILE EBILLING
Modul menerima file .bin yang kontennya berupa tabel HTML seperti ekspor yang diperiksa. Import hanya mengambil:
ID Pelanggan, Nama Pelanggan, Tlp, Tlp2, Alamat, Nama Lokasi, Status Langganan,
Nama OLT, Nama ODC, Nama ODP, Titik Koordinat Lokasi.
Password login APK, nomor identitas, MAC/IP, secret, foto KTP dan tautan pembayaran tidak disimpan.

PEMETAAN
- Buat wilayah dengan nama dan kata kunci alamat.
- Tombol pemetaan otomatis mencocokkan kata kunci pada Alamat/Nama Lokasi.
- Periksa hasil dan tetapkan wilayah pelanggan secara manual jika perlu.
- File ekspor yang diperiksa belum mengisi sebagian besar kolom ODP/ODC, jadi pemetaan ODP belum bisa dijadikan dasar otomatis sebelum data sumber dilengkapi.

MODE UJI WAJIB
- Default test_mode = true.
- Isi test_number dengan nomor WhatsApp admin yang benar.
- Dalam mode uji, sistem mengirimkan setiap pesan uji ke nomor tersebut, bukan ke pelanggan. Jangan ubah ke false sebelum:
  a) semua penerima dan wilayah diverifikasi,
  b) token Fonnte diuji,
  c) jumlah penerima dicek,
  d) pengiriman uji disetujui.
- Setelah lolos uji, ubah test_mode menjadi false.
- Kirim hanya ke pelanggan yang menyetujui pemberitahuan WhatsApp.
- Periksa kebijakan dan batas pengiriman Fonnte. Modul mengirim berurutan dengan jeda singkat, tetapi proses besar mungkin melampaui batas waktu hosting.

INTEGRASI LOGIN
Nama session admin WBM.NET belum diverifikasi dari file yang tersedia. Jangan menebak. Cari di file login/admin yang aktif, misalnya session key yang di-set setelah login, lalu isi admin_session_key dengan nama key tersebut. Jangan menghapus autentikasi yang sudah ada.

KETERBATASAN VERSI AWAL
- Modul belum membaca database internal e-Billing secara langsung; data diperbarui melalui file ekspor.
- Pemetaan otomatis berbasis kata kunci sederhana, bukan geocoding.
- Pengiriman dilakukan saat form diproses. Untuk ratusan penerima, hosting shared dapat timeout; versi produksi idealnya memakai antrean dan cron.
- Status sukses berdasarkan respons API Fonnte, bukan bukti pesan sudah dibaca.
- Modul ini belum terpasang ke website Anda. Konfigurasi database, session login, token Fonnte, dan pengujian harus dilakukan terlebih dahulu.
