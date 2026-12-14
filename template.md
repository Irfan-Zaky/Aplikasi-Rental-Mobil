Tolong review dan perbaiki alur Data Diri pada proses pemesanan rental mobil.

Konteks:

\- Pemesanan menggunakan wizard multi-step.

\- Data sementara disimpan di session draft dengan key \`pemesanan\_draft\`.

\- Pada langkah Data Diri, customer mengisi:

  - nama\_lengkap

  - nomor\_hp

  - nik

  - foto\_ktp

  - foto\_sim

  - swafoto

\- Setelah submit berhasil, data disimpan ke draft dan user menuju halaman Ringkasan.

\- Dari Ringkasan user dapat kembali ke langkah sebelumnya lalu kembali lagi ke Data Diri.

Masalah:

Saat kembali ke halaman Data Diri, data draft sudah tersedia:

\- nama dan nomor HP otomatis terisi kembali.

\- preview KTP, SIM, dan selfie juga masih muncul.

Namun field upload masih diwajibkan (\`required\`) sehingga user harus mengunggah ulang seluruh dokumen meskipun file lama masih tersimpan di draft.

Perilaku ini tidak konsisten dengan konsep draft dan menurunkan UX.

Target perbaikan:

1\. Jika draft sudah memiliki:

   - customer.foto\_ktp

   - customer.foto\_sim

   - customer.swafoto

   maka upload ulang tidak wajib.

2\. User dapat membuka kembali halaman Data Diri tanpa kehilangan dokumen yang sudah diunggah.

3\. Saat submit ulang:

   - jika user tidak memilih file baru, gunakan file yang sudah ada di draft.

   - jika user memilih file baru, hapus file lama lalu simpan file baru.

4\. Pastikan validasi tetap aman:

   - dokumen wajib pada pengisian pertama.

   - dokumen tidak wajib jika draft sudah memiliki file yang valid.

5\. Review:

   - DataDiriRequest

   - PemesananController::dataDiri()

   - PemesananController::dataDiriStore()

   - data-diri.blade.php

6\. Berikan:

   - analisis masalah

   - perubahan yang diperlukan

   - alasan desain

   - patch kode yang direkomendasikan

Jangan mengubah flow bisnis lain. Fokus hanya pada pengalaman edit ulang Data Diri menggunakan data yang sudah tersimpan di draft.
