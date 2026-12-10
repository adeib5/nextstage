# NextStage — Game Backlog & Progress Tracker

NextStage adalah aplikasi web sederhana untuk mengelola backlog game dalam satu tempat. Catat game yang ingin dimainkan, pantau game yang sedang dimainkan, dan tandai game yang sudah selesai. Setiap game menyimpan platform, status, rating 0–10, dan tanggal penambahannya.

## Fitur

- Menambahkan game dengan judul, platform, dan status.
- Melihat seluruh daftar backlog dengan badge status berwarna.
- Memberi rating 1–10 setelah game berstatus **Completed**.
- Mengubah status dengan cepat menjadi **Playing** atau **Completed**.
- Mengunci status setelah game berstatus **Completed**.
- Menghapus game dari daftar.
- Tampilan dark mode yang responsif.
- Data tersimpan di MySQL dan tetap tersedia melalui named volume Docker.

## Arsitektur container

Proyek ini terdiri dari dua service yang terhubung melalui custom bridge network `game_net`:

- **`web`** — PHP 8.2 dengan Apache dan ekstensi `mysqli`. Aplikasi tersedia di port `8080` pada host dan meneruskan permintaan ke port 80 container.
- **`db`** — MySQL 8.0. Saat pertama kali volume database dibuat, MySQL menjalankan `db/init.sql` untuk membuat tabel `games` dan mengisinya dengan empat data awal.

Service web menunggu healthcheck database sebelum dijalankan. Data MySQL disimpan di named volume `mysql_data`, sehingga tidak hilang ketika container dihentikan atau dibuat ulang.

## Menjalankan aplikasi

Pastikan Docker dan Docker Compose tersedia, lalu dari direktori proyek jalankan:

```bash
docker compose up -d --build
```

Tunggu sampai service database sehat, kemudian buka [http://localhost:8080](http://localhost:8080).

Untuk melihat status container dan log:

```bash
docker compose ps
docker compose logs -f
```

Hentikan container tanpa menghapus data database:

```bash
docker compose down
```

Volume `mysql_data` dipertahankan oleh perintah tersebut. Jika container database dijalankan lagi, data backlog sebelumnya akan tetap ada. Skrip inisialisasi hanya dijalankan otomatis saat MySQL pertama kali membuat direktori data baru.

## Konfigurasi database

Service web membaca pengaturan database dari environment variables berikut, yang telah diisi di `compose.yaml`:

| Variable | Nilai pada Compose |
| --- | --- |
| `DB_HOST` | `db` |
| `DB_NAME` | `game_backlog` |
| `DB_USER` | `root` |
| `DB_PASS` | `rootpassword` |

Nilai kredensial bawaan ini ditujukan untuk pengembangan lokal. Ganti dengan rahasia yang sesuai sebelum menggunakan aplikasi di lingkungan produksi.
