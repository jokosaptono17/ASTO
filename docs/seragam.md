# Ukuran seragam (PR #18)

Data ukuran baju & celana tiap karyawan untuk pengadaan seragam kerja. Karyawan mengisi sendiri di
**Profil → Ukuran seragam**; admin memantau, mengoreksi, mengimpor dari file "Data Seragam", dan mengekspor
rekap pesanan di **Panel → Sistem → Ukuran seragam** (`/admin/seragam`).

## Data

Kolom di `users` (migrasi `2026_12_13_000001_add_uniform_sizes_to_users_table`):

| Kolom | Isi |
|---|---|
| `shirt_size` | `XS`, `S`, `M`, `L`, `XL`, `2XL`, `3XL`, `4XL`, `5XL` (null = belum diisi) |
| `pants_size` | angka 26–50 = lingkar pinggang dalam inci (null = belum diisi) |
| `sizes_updated_at` | waktu perubahan terakhir |
| `sizes_source` | `self` (diisi karyawan), `admin` (diubah admin), `import` (impor file) |

Semua perubahan lewat `App\Services\Uniforms\UniformSizes::apply($user, $baju, $celana, $sumber)` agar waktu & sumber
selalu tercatat, plus `ActivityLog` `uniform.self` / `uniform.admin` / `uniform.import`. Mengembalikan `false` bila
tidak ada yang berubah (waktu & sumber tidak disentuh).

Normalisasi (`UniformSizes::shirt()` / `pantsSize()`):
- baju: huruf besar, spasi dibuang; `XXL → 2XL`, `XXXL → 3XL`, `XXXXL → 4XL`, `SMALL/MEDIUM/LARGE → S/M/L`;
- celana: `32`, `32.0`, `32 inch` → 32; di luar 26–50, `0`, `#N/A`, kosong → tidak sah (null).

## Pembaruan oleh karyawan

- `PATCH /profil/seragam` (`profile.sizes`), wajib kedua ukuran, ditolak bila pembaruan ditutup.
- Admin mengatur di panel samping halaman admin (tersimpan di `settings`):
  - `uniform_open` (`1`/`0`, bawaan `1`);
  - `uniform_deadline` (tanggal, opsional — lewat dari hari itu otomatis tertutup);
  - `uniform_note` (catatan singkat yang tampil di kartu Profil).
- Beranda menampilkan pengingat "Lengkapi ukuran seragam" bila ukuran belum lengkap **dan** pembaruan terbuka.
- Mentari: "ukuran baju saya" → jawaban + tombol ke Profil. Kartu karyawan menampilkan "Seragam" hanya untuk
  orangnya sendiri, GL walinya, dan Administrator (aturan `PeopleDesk::canSeeDetail`).

## Halaman admin `/admin/seragam` (gate `manage-uniforms` = Administrator)

- Kotak angka: Lengkap (%), Belum diisi, Sebagian, Diperbarui sendiri — bisa diklik untuk menyaring.
- Sebaran ukuran baju & celana (batang bisa diklik untuk menyaring). Angka mengikuti pencarian & seksi.
- Daftar dengan saringan langsung (`liveFilter`): cari nama/NRP/jabatan, seksi, kelengkapan, baju, celana, sumber.
  Ubah cepat per baris (`uniformRow` di `app.js`, `PATCH /admin/seragam/{user}` JSON) lalu ringkasan dimuat ulang.
- Ekspor daftar (`/admin/seragam/ekspor`, mengikuti saringan) dan **Rekap pesanan** (`/admin/seragam/rekap`):
  jumlah per ukuran baju & celana per seksi + baris SEMUA SEKSI.
- Form Pengguna juga punya field ukuran (sumber `admin`); ekspor Pengguna menyertakan UKURAN BAJU & UKURAN CELANA.

## Impor "Data Seragam"

1. Admin mengunduh file dari SharePoint/Excel Online: **File → Buat salinan → Unduh salinan** (.xlsx).
2. Unggah di kartu "Impor Data Seragam". `UniformImporter::parse()` membaca sheet `Data Seragam` (atau sheet pertama),
   mencari baris judul di 10 baris pertama: `NRP`, `UKURAN BAJU`, `UKURAN CELANA` (judul berawalan UKURAN didahulukan
   agar kolom jumlah seperti "KEMEJA LAPANGAN" tidak terambil). Tanpa judul → posisi baku B (NRP), H (baju), I (celana).
   Baris yang kolom NRP-nya bukan NRP dilewati. File **tidak disimpan**; hasil baca disimpan di sesi.
3. Pratinjau (`/admin/seragam/impor`): akan diperbarui (lama → baru), sudah sama, diisi sendiri (tidak ditimpa bila
   "Lindungi isian karyawan" aktif — bawaan), ukuran tidak terbaca, NRP tidak terdaftar, karyawan aktif yang tidak ada di file.
   Nilai tidak sah tidak menghapus nilai lama (baris "sebagian").
4. **Simpan N perubahan** → `UniformImporter::apply()` (sumber `import`), sesi impor dihapus. NRP ganda: baris terakhir dipakai.

Data karyawan dari file asli tidak pernah di-commit ke repo; tes memakai file tiruan buatan `Spreadsheet::writeXlsx`.
