# Panduan Admin CELMS

Panduan pengelolaan identitas, konten publik, koleksi buku, impor Excel, dan pembaruan aplikasi. Disusun berdasarkan kode aplikasi lokal pada 6 November 2026. Fitur di hosting mengikuti paket kode yang sudah berhasil dipasang. Menu yang terlihat juga bergantung pada hak akses akun.

## 1. Mengenal lingkungan kerja

| Lokasi | Fungsi |
| --- | --- |
| `D:\Project\celms-prod` | Kode aplikasi CELMS yang dijalankan secara lokal dan menjadi sumber patch kode. |
| `D:\Project\celms-prod-private` | Data MySQL lokal, backup, log, dan skrip pengelolaan; bukan folder aplikasi publik. |
| CELMS di hosting | Aplikasi yang digunakan pengunjung dan petugas sekolah. |
| CELMS Dev Center | Alat pengembangan untuk perbandingan kode, validasi, dan pembuatan paket pembaruan. |

Perubahan di lokal tidak otomatis mengubah hosting. Kode, isi database, dan lampiran harus dipindahkan melalui alur masing-masing.

## 2. Mengubah logo dan nama pada navbar

Masuk sebagai admin, kemudian buka **System Management → Pengaturan Sistem**. Halaman pengaturan berjudul **System Settings & Content Management**.

| Bagian tampilan | Tab | Isian |
| --- | --- | --- |
| Nama utama, misalnya CELMS | Perpustakaan | Nama Perpustakaan |
| Nama sekolah di bawah nama utama | Identitas Sekolah | Nama Sekolah |
| Logo di sebelah kiri | Identitas Sekolah | Logo Perpustakaan |
| Logo sekolah | Identitas Sekolah | Logo Sekolah |
| Ikon tab browser | Identitas Sekolah | Favicon |
| Nama aplikasi sebagai cadangan nama perpustakaan | Aplikasi | Nama Aplikasi |

1. Pilih tab yang sesuai.
2. Ubah teks atau unggah logo.
3. Simpan perubahan pada formulir tersebut.
4. Muat ulang beranda dan OPAC untuk memeriksa hasilnya.

Navbar mengutamakan Nama Perpustakaan. Jika kosong, aplikasi menggunakan Nama Aplikasi. Logo Perpustakaan menjadi pilihan utama; Logo Sekolah menjadi cadangan apabila pengaturan logo perpustakaan tidak tersedia. Jika tidak ada gambar logo, tampilan dapat menggunakan ikon buku.

## 3. Mengelola konten beranda

Pada Pengaturan Sistem, gunakan tab berikut:

| Tab | Konten |
| --- | --- |
| Landing Page | Judul dan subjudul utama, tombol, gambar hero, profil, visi, misi, serta pengumuman berjalan. |
| Perpustakaan | Nama perpustakaan, hari layanan, jam operasional, dan keterangan hari libur. |
| Kontak | Alamat, telepon, email, WhatsApp, media sosial, dan URL embed Google Maps. |
| Footer | Deskripsi, copyright, tautan cepat, dan media sosial footer. |
| SEO | Judul dan deskripsi pencarian serta gambar pratinjau tautan. |

Gunakan **Kelola berita dan konten / Landing Content** untuk layanan, literasi, banner, slider, pengumuman, berita, galeri, dan FAQ. Gunakan **Atur navigasi / Menu Manager** untuk tautan menu dan urutannya. **Media Manager** mengelola berkas media.

Setelah menyimpan, periksa tampilan pada layar komputer dan ponsel. Pastikan tombol menuju halaman yang benar dan gambar dapat dimuat.

## 4. Mengelola koleksi buku

Buka **Koleksi → Buku**. Periksa judul, pengarang, penerbit, tahun, kategori, lokasi rak, cover, dan eksemplar.

**Buku** adalah catatan judul atau edisi. **Eksemplar** adalah salinan fisik yang memiliki barcode. Satu judul dengan lima salinan sebaiknya memiliki satu catatan buku dan lima eksemplar.

- Gunakan judul yang rapi dan konsisten. Periksa edisi, pengarang, dan penerbit sebelum menyimpulkan dua catatan adalah buku yang sama.
- Biarkan ISBN kosong jika sumber asli tidak memilikinya. Jangan membuat ISBN pengganti.
- Metadata pengarang, penerbit, dan tahun yang belum diketahui dapat dibiarkan kosong.
- Pertahankan `kode_koleksi` saat memperbarui atau memindahkan buku.
- Pastikan kategori dan rak tujuan tersedia sebelum impor.
- Unggah cover pada data buku, lalu periksa hasilnya melalui OPAC.

## 5. Impor buku dari Excel

1. Buat backup database tujuan sebelum impor besar.
2. Buka **Koleksi → Buku → Import**.
3. Unduh **Template Excel**, atau gunakan hasil ekspor CELMS untuk memindahkan koleksi.
4. Isi data sesuai kolom template. Satu baris buku mewakili satu judul.
5. Untuk pemindahan koleksi, pertahankan lembar `buku` dan `eksemplar`, kode koleksi, serta barcode asli. Sertakan ZIP lampiran hasil ekspor jika tersedia.
6. Unggah berkas dan buat preview.
7. Periksa jumlah **Baru**, **Diperbarui**, **Dilewati**, jumlah eksemplar, peringatan, dan error.
8. Perbaiki error, unggah ulang, lalu buat preview baru.
9. Konfirmasikan hanya setelah preview sesuai.
10. Setelah selesai, periksa beberapa judul, barcode, cover, kategori, dan jumlah eksemplar di admin serta OPAC.

### Aturan pengisian penting

| Kolom | Aturan |
| --- | --- |
| Judul | Wajib diisi. |
| `kode_koleksi` | Gunakan kode hasil ekspor untuk memperbarui buku yang sama. Buku baru dapat memperoleh kode otomatis. |
| ISBN | Boleh kosong; simpan sebagai teks jika diisi. |
| `kode_ddc` | Harus cocok dengan tepat satu kategori aktif. Pisahkan beberapa kategori dengan titik koma. |
| `kode_rak` | Harus cocok dengan master rak aktif. |
| `jumlah_eksemplar` | Default 0, maksimal 1.000 per judul pada alur impor ini. |
| `barcode_eksemplar` | Pisahkan dengan titik koma dan sesuaikan jumlahnya. Kosongkan untuk barcode otomatis pada buku baru. |

Simpan DDC, ISBN, kode rak, dan barcode sebagai **teks** di Excel agar angka nol di depan tidak hilang. Gunakan template terbaru untuk kolom tambahan.

### Mencegah duplikat

Untuk memperbarui koleksi yang sudah ada, mulai dari hasil ekspor terbaru dan pertahankan `kode_koleksi` serta barcode. Jangan mengganti kode agar buku lama dianggap sebagai buku baru. Impor menolak identitas bibliografi yang sama tanpa kode dalam kondisi tertentu; tetap tinjau preview sebelum konfirmasi.

Eksemplar yang sudah dikenali dari hasil ekspor tidak dibuat ulang; status sirkulasinya mengikuti data server tujuan. Menghapus seluruh koleksi bukan langkah rutin sebelum impor pembaruan.

### Arti pesan DDC dan peringatan metadata

Pesan **“kode_ddc tidak ditemukan atau ambigu: 600”** berarti kategori aktif dengan kode tepat `600` belum ada atau ada lebih dari satu. Kode `600.1` berbeda dari `600`.

Periksa master kategori, pastikan kode tujuan tersedia dan unik, kemudian unggah ulang Excel untuk membuat preview baru. Preview lama dapat tetap menampilkan error hasil pemeriksaan sebelumnya.

**Catatan kelengkapan data** menunjukkan metadata yang belum lengkap. Catatan tersebut berbeda dari error merah yang menghalangi konfirmasi. Isi hanya data yang diketahui dari sumber yang dapat dipercaya.

## 6. Memeriksa OPAC dan permohonan pinjam

OPAC adalah halaman pencarian koleksi untuk pengunjung. Katalog peminjaman menyediakan alur permohonan sesuai akun dan hak akses.

Setelah mengubah koleksi:

1. Cari judul di OPAC.
2. Buka detail buku dan cocokkan judul, pengarang, cover, kategori, serta ketersediaan.
3. Periksa bahwa jumlah eksemplar masuk akal.
4. Periksa tombol **Pinjam** menggunakan akun anggota yang sesuai. Pengunjung dapat diminta login.
5. Bedakan permohonan pinjam dengan transaksi sirkulasi yang sudah dicatat petugas; menekan tombol permohonan bukan bukti buku fisik telah diserahkan.

## 7. Memindahkan koleksi lokal ke hosting

1. Rapikan dan verifikasi koleksi di lokal.
2. Buat backup database hosting.
3. Ekspor koleksi lokal beserta lembar eksemplar dan ZIP lampiran.
4. Cocokkan master kategori DDC dan rak di hosting.
5. Impor hasil ekspor tersebut ke hosting dan tinjau preview.
6. Konfirmasikan, kemudian cocokkan jumlah judul dan eksemplar serta beberapa barcode dan cover.

Impor koleksi memindahkan data koleksi sesuai berkas. Impor ini tidak menyamakan seluruh database, akun, pengaturan, atau transaksi secara otomatis.

## 8. Memilih jenis pembaruan

| Kebutuhan | Alur |
| --- | --- |
| Memperbaiki fitur atau tampilan aplikasi | Patch kode ZIP dari Dev Center, dipasang melalui System Update. |
| Mengubah struktur tabel | Migration yang disertakan dan dijalankan oleh paket kode sesuai manifest. |
| Memindahkan buku dan eksemplar | Ekspor/impor Excel dan ZIP lampiran koleksi. |
| Mengubah logo, nama, atau teks beranda langsung di hosting | Pengaturan Sistem dan pengelolaan konten pada hosting. |
| Memindahkan konten beranda dari lokal | Paket konten beranda, setelah kode importer tersedia di hosting. |

**Migration mengubah struktur database atau menjalankan perubahan yang didefinisikan pengembang; bukan salinan otomatis seluruh isi database lokal.** Nomor versi aplikasi yang sama juga belum membuktikan isi database kedua lingkungan sama.

### Patch kode melalui Dev Center

1. Perbarui informasi hosting yang digunakan sebagai pembanding.
2. Periksa perubahan kode dan versi dasar paket.
3. Jalankan validasi kandidat dan tangani kegagalannya.
4. Buat ZIP patch untuk versi tujuan.
5. Siapkan backup database hosting terbaru, terutama jika paket menjalankan migration.
6. Unggah ZIP melalui **System Update**, periksa preview, lalu pasang sesuai alur aplikasi.
7. Pastikan status pemasangan berhasil dan versi aktual berubah.
8. Periksa fungsi yang terkena perubahan di hosting.

Jika muncul `previous_version tidak cocok`, periksa versi aktual hosting dan buat paket dengan versi dasar yang benar. Jangan sekadar mengganti angka tampilan versi untuk melewati pemeriksaan. Jika status update gagal, baca rincian kegagalan sebelum mencoba ulang.

### Paket konten beranda

Fitur paket konten di Dev Center mengekspor konten publik, menu, pengaturan publik yang diizinkan, dan media terkait. Paket ini terpisah dari patch kode dan tidak berisi akun, buku, atau transaksi.

Hosting harus memiliki kode fitur importer terlebih dahulu. Setelah itu, unggah paket pada halaman paket konten beranda, tinjau perubahan, lalu konfirmasikan. Data tujuan yang tidak disertakan sumber tidak otomatis dihapus. Nomor versi kode tidak berubah hanya karena konten diperbarui.

## 9. Mengatasi kendala umum

| Gejala | Pemeriksaan awal |
| --- | --- |
| Logo atau nama belum berubah | Pastikan menyimpan tab yang benar dan mengubah lingkungan yang sedang dibuka. Muat ulang halaman. |
| Cover tidak tampil setelah pemindahan | Periksa lampiran ZIP, berkas media, dan akses gambar pada tujuan. |
| Judul tampak berulang | Bandingkan kode koleksi, edisi, pengarang, penerbit, dan eksemplar sebelum menggabungkan. |
| Impor DDC gagal | Cocokkan kode persis dengan satu kategori aktif; buat preview baru setelah perbaikan. |
| Buku tetap 0 setelah unggah | Pastikan sudah melewati preview dan konfirmasi berhasil; unggah saja belum menyimpan koleksi. |
| Validasi Dev Center gagal pada database tes | Baca log preflight; pastikan layanan database tes dan konfigurasi tes terisolasi dari database utama. |
| Halaman lokal kembali ke instalasi | Periksa layanan MySQL, koneksi database, dan status instalasi; jangan langsung menginstal ulang. |
| Menu tidak terlihat | Periksa role dan izin akun admin. |

## 10. Pemeriksaan selesai kerja

- Perubahan tersimpan pada lingkungan yang dimaksud.
- Beranda, OPAC, dan halaman detail buku dapat dibuka.
- Logo, teks, cover, kategori, serta ketersediaan sesuai.
- Jumlah judul dan eksemplar cocok dengan hasil impor.
- Backup sebelum pembaruan tersedia.
- Update kode berstatus berhasil; konten dan koleksi diverifikasi secara terpisah.
