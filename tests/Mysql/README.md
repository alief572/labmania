# Suite integrasi MySQL

Menguji hal yang tidak bisa dibuktikan SQLite: kunci baris dan antar proses, batasan database, mode strict, dan alur lewat HTTP. Konfigurasi: `phpunit.mysql.xml`. Hanya database berakhiran `_test` yang dijatuhkan dan dibangun ulang (`MysqlTestCase::resetSchema` menyalin struktur dari `labmania_laravel`, tanpa data).

## Jalankan di mesin lokal (XAMPP)

`phpunit.mysql.xml` tidak mengunci host. `MysqlTestCase` menolak host selain `127.0.0.1`, `localhost`, atau `rehearsal-db`, tetapi tetap beri override eksplisit supaya `.env` (server remote) tidak terpakai:

```bash
DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= DB_SOCKET= \
  C:/xampp/php/php.exe vendor/phpunit/phpunit/phpunit -c phpunit.mysql.xml --filter PrDepartemenMysqlTest --do-not-cache-result
```

Jalankan satu proses suite pada satu waktu; dua proses pada DB test yang sama saling menimpa.

## Menyiapkan database lokal (sekali)

Butuh dua database kosong dan satu sumber skema. Dump `database/schema/rehearsal.mysql.sql` berasal dari MySQL 8, sedangkan XAMPP memakai MariaDB, sehingga collation diterjemahkan lewat pipe (berkas tidak diubah):

```bash
M=/c/xampp/mysql/bin/mysql.exe
$M -h127.0.0.1 -uroot -e "CREATE DATABASE labmania_laravel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE labmania_laravel_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sed 's/utf8mb4_0900_ai_ci/utf8mb4_unicode_ci/g' database/schema/rehearsal.mysql.sql | $M -h127.0.0.1 -uroot labmania_laravel
```

Dump itu hanya sampai "fase 1–6". Susulkan migrasi skema berikutnya ke `labmania_laravel` **lokal** (override host wajib, jangan pernah ke server remote). Dua migrasi sidebar dilewati karena butuh baris menu nyata:

```bash
export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=labmania_laravel DB_USERNAME=root DB_PASSWORD= DB_URL= DB_SOCKET=
for f in $(ls database/migrations | sed 's/\.php$//' | awk '$0 >= "2026_11_16"' | grep -v sidebar); do
  C:/xampp/php/php.exe artisan migrate --path=database/migrations/$f.php --force
done
```

Hapus bila tidak diperlukan lagi: `DROP DATABASE labmania_laravel; DROP DATABASE labmania_laravel_test;` (hanya di XAMPP lokal).

## Batas yang perlu diketahui

- Lokal adalah **MariaDB 10.11**, bukan MySQL 8. Perilaku kunci rentang (gap lock) dan beberapa pesan galat bisa berbeda; tes balapan nomor PR Departemen lulus di MariaDB dan transaksinya diulang otomatis bila deadlock (`PrDepartemen::ATTEMPTS`), tetapi MySQL 8 asli belum teruji.
- Baseline suite lama di DB lokal ini (06-12-2026): 43 dari 158 lulus. Penyebab kegagalan: ekstensi GD tidak terpasang di PHP XAMPP (32), `ms_menu` sumber kosong sehingga seed konfigurasi tes lama tidak lengkap, dan asumsi migrasi di `setUp` beberapa kelas lama terhadap keadaan sumber. Itu bukan regresi dari modul tertentu; perbaiki dengan DB sumber yang berisi data konfigurasi nyata atau lingkungan Docker `rehearsal-db`.
- `PrDepartemenMysqlTest` tidak memakai `seedConfiguration`, sehingga tidak terpengaruh kegagalan tersebut.
