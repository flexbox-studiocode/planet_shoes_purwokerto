# Matriks Permission Super Admin

Super Admin adalah user berrole `admin` dengan `branch_id = null`.

Hak global seperti pengelolaan cabang, pengaturan, AI, audit, dan penghapusan backup hanya tersedia untuk Super Admin. Modul operasional tetap menggunakan permission `canManage()` dan scope cabang pada backend.

Tidak ada hak Super Admin yang hanya ditegakkan melalui tombol UI.
