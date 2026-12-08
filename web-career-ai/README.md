# Web Career — First Resources

Situs karier First Resources yang terhubung dengan HRIS. Alurnya mengikuti workflow **HRIS – E Portal Recruitment** dari tim analis.

## Dua bagian dalam satu situs

**Web A — Lowongan (publik)**
Menampilkan lowongan dari PTK yang sudah disetujui di HRIS. Siapa pun bisa melihat lowongan dan melamar **tanpa membuat akun**: cukup mengisi profil singkat dan mengunggah CV. Tombol **Masuk** ada di setiap halaman, tetapi hanya kandidat yang sudah diberi akses portal yang bisa login.

**Web B — Portal kandidat**
Hanya untuk kandidat yang lolos screening recruiter dan sudah dikonfirmasi user (hiring manager). HR membuat akun kandidat di HRIS dan sistem mengirim email berisi password acak; kandidat wajib menggantinya saat masuk pertama kali (ada juga fitur lupa password). Di portal, kandidat hanya melihat lowongan tempat ia terpilih, mengisi form lamaran lengkap dan form kompensasi (C&B), lalu memantau setiap tahap seleksi.

Tidak ada pendaftaran akun publik. Pekerjaan recruiter, interviewer, dan approver dilakukan di HRIS / MSS, bukan di situs ini.

## Alur kandidat

1. **Melamar (Web A)** — isi profil singkat dan CV. Boleh melamar beberapa posisi.
2. **Screening (HRIS)** — recruiter meninjau, lalu user memilih kandidat dan jadwal interview.
3. **Akses portal** — kandidat terpilih menerima email berisi email login dan password sementara (berlaku 14 hari), lalu membuat password sendiri saat masuk pertama kali.
4. **Form lamaran & C&B** — diisi di portal; setelah dikirim tidak bisa diubah.
5. **Interview, psikotest, assignment test** — jadwal dan link tes muncul di portal saat tahapnya berjalan. Assignment test hanya untuk posisi tertentu.
6. **Slip gaji** — diunggah di portal; fresh graduate cukup menandai belum punya slip gaji.
7. **Offering** — kandidat mengunduh offer letter, menandatanganinya, lalu mengunggah kembali (atau menolak).
8. **Medical check-up** — surat dan jadwal MCU tampil di portal; perubahan jadwal melalui recruiter.
9. **Dokumen administrasi** — diunggah di portal. Link berlaku 1 bulan.
10. **Tanggal bergabung** — dikonfirmasi HR dengan kandidat; portal menampilkan tanggalnya.
11. **Bergabung** — data kandidat dipindahkan ke modul karyawan HRIS.

Kandidat hanya melihat empat status: **Dalam proses**, **Proses selesai**, **Dibatalkan**, dan **Diterima**. Kandidat yang tidak lolos melihat "Proses selesai"; kandidat dengan status *keep in view* tetap melihat "Dalam proses".

## Bahasa

Bahasa Indonesia sebagai bahasa utama, dengan pilihan English.

## Status proyek

Tersambung ke API: lowongan dan lamaran tamu (Web A) ke api-portal-recruitment, portal kandidat (Web B) ke api-portal-recruitment `/portal` dan api-recruitment-login. Psikotes belum punya data di API.

## Dokumentasi teknis

- [docs/deployment.md](docs/deployment.md) — environment development & production, cara menjalankan dan build.
- [docs/technical.md](docs/technical.md) — struktur kode dan API yang dipakai tiap halaman.
