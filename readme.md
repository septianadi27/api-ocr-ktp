# OCR KTP API Service - Dokumentasi Teknis

API ringan dan *stateless* untuk ekstraksi data dokumen identitas menggunakan Google Gemini AI.

## 🚀 Fitur Utama

* **Multi-Document & Auto Detection:** Mendukung ekstraksi berbagai jenis dokumen identitas (KTP, NPWP, SIM, KK, PASSPORT). Mendukung mode `AUTO` untuk pengenalan dokumen secara otomatis.
* **Smart Blur Detection:** Pra-pemrosesan citra lokal menggunakan PHP GD untuk menolak secara otomatis gambar yang terlalu buram (menghemat kuota AI).
* **Advanced Data Validation:** Validasi presisi untuk NIK (wajib 16 digit), standarisasi format tanggal lahir, dan *auto-correction* karakter (misal: huruf 'O' yang terbaca '0' oleh AI).
* **Multi-Key Fallback:** Rotasi otomatis API Key (metode *Round Robin*) jika salah satu key terkena limit (429).
* **Smart Caching:** Menyimpan hasil berdasarkan *hash* gambar (TTL 7 hari) untuk menghemat kuota AI dan mempercepat response.
* **Stateless & Self-Cleaning:** Menggunakan file sistem lokal untuk *logging* dan *caching* tanpa database, dilengkapi pembersihan otomatis log akses (>30 hari) dan cache (>7 hari) tanpa *Cronjob*.
* **Client Management & Quota:** Mendukung pembuatan banyak Client Token dengan konfigurasi Rate Limit dan Kuota Bulanan yang independen.
* **Security & Rate Limiting:** Dilengkapi dengan pembatasan akses (*Rate Limiting*) terpusat, pengamanan *header*, serta filter CORS.
* **Admin Dashboard:** Antarmuka visual (GUI) modern di rute `/admin` untuk memonitor statistik, IP *ratelimit*, memodifikasi konfigurasi, serta manajemen *cache* dan *Riwayat AI*.

## 🛠 Tech Stack

| Komponen | Spesifikasi |
| --- | --- |
| **Language** | PHP 8.x |
| **Framework** | Slim Framework |
| **AI Engine** | Google Gemini API |

## 📁 Struktur Proyek

```text
/ocr-ktp-api
├── .env                 # Konfigurasi API Keys, Auth Token, Rate Limit, CORS
├── openapi.yaml         # Spesifikasi Swagger/OpenAPI (Dokumentasi Interaktif)
├── public/
│   ├── index.php        # Entry point API
│   └── admin.html       # Antarmuka Admin Dashboard
├── src/
│   ├── Auth.php         # Middleware validasi token
│   ├── RateLimit.php    # Middleware untuk Rate Limiting
│   ├── Cors.php         # Middleware untuk pengaturan CORS
│   ├── OCRProcessor.php # Logika utama (Gemini, Sanitasi)
│   ├── Validator.php    # Modul khusus validasi data hasil OCR
│   └── Utils.php        # Helper (Hash, Cleanup, Logging, Image Blur)
├── cache/               # Penyimpanan hasil OCR (Auto-clean)
└── logs/                # ratelimit.json & cooldown_keys.log
```

## 💻 Cara Install & Konfigurasi

1. Clone repositori ini atau *download* *source code*-nya.
2. Buka terminal dan jalankan `composer install` untuk menginstal dependensi (Slim Framework, dll).
3. Ubah nama file `.env.example` menjadi `.env`.
4. Sesuaikan variabel di dalam `.env`:
   ```env
   API_MASTER_TOKEN=your_secure_token_here
   GEMINI_KEYS=key1,key2,key3,key4,key5
   RATE_LIMIT_PER_MINUTE=60
   ALLOWED_CORS_ORIGINS=https://app.domain.com,http://localhost:3000
   BLUR_TOLERANCE=100
   ```
5. Pastikan folder `cache/` dan `logs/` memiliki *permission* agar dapat ditulis oleh sistem (*writable*, misal `chmod 775`).
6. Jalankan server (contoh menggunakan PHP built-in server):
   ```bash
   php -S localhost:8080 -t public/
   ```

### 🌍 Panduan Deployment (Localhost, Shared Hosting, VPS)

Cara menjalankan aplikasi ini berbeda-beda tergantung pada lingkungan server Anda:

**1. Localhost (Pengembangan Lokal)**
*   Cara termudah adalah menggunakan PHP Built-in Server melalui terminal.
*   Perintah: `php -S localhost:8080 -t public/`
*   Akses API via: `http://localhost:8080/ocr/ktp`
*   Akses Admin Dashboard: `http://localhost:8080/admin`

**2. Shared Hosting (cPanel / DirectAdmin)**
*   Karena struktur *Slim Framework* menggunakan folder `public/` sebagai *entry point*, Anda perlu menyesuaikan struktur folder di *hosting*.
*   **Cara Rekomendasi:** Upload seluruh isi folder proyek ini, lalu arahkan *Document Root* dari *Addon Domain* atau *Subdomain* Anda ke folder `/public`.
*   **Alternatif (Jika tidak bisa mengubah Document Root):** Pindahkan isi folder `/public` (seperti `index.php` dan `admin.html`) ke dalam folder `public_html/`. Kemudian, tempatkan folder `src/`, `cache/`, `logs/`, serta file `.env` di luar atau terpisah. Anda perlu mengedit *path* di dalam `index.php` (misalnya baris yang memuat `require __DIR__ . '/../vendor/autoload.php';` menjadi `require __DIR__ . '/vendor/autoload.php';` sesuai posisi baru).
*   **Penting:** Jika menggunakan Apache, buat file `.htaccess` di dalam folder eksekusi (sebelah `index.php`) berisi aturan *URL Rewrite* standar untuk mengarahkan semua *request* ke `index.php`.
*   Pastikan folder `cache/` dan `logs/` diberi *permission* setidaknya `755` atau `775`.

**3. VPS (Virtual Private Server) / Dedicated Server**
*   **Nginx:** Atur *server block* agar direktori *root* mengarah tepat ke folder `/public` dari proyek. Tambahkan konfigurasi URL *rewrite* agar semua URL dilempar ke `index.php`:
    ```nginx
    location / {
        try_files $uri $uri/ /index.php$is_args$args;
    }
    ```
*   **Apache:** Arahkan *DocumentRoot* ke folder `/public` dan pastikan konfigurasi `AllowOverride All` aktif agar `.htaccess` dapat berjalan.
*   **Permissions:** Berikan kepemilikan folder (*ownership*) kepada *user web server* (misalnya: `www-data` untuk Nginx/Apache di Ubuntu).
    ```bash
    sudo chown -R www-data:www-data cache/ logs/ .env
    sudo chmod -R 775 cache/ logs/
    ```

## ⚙️ Pengaturan via Admin Dashboard (GUI)

Selain mengedit `.env` secara manual, Anda dapat memonitor serta mengonfigurasi aplikasi ini secara langsung melalui **Admin Dashboard**.

1. Buka browser dan navigasikan ke `http://localhost:8080/admin`.
2. Masukkan **API Master Token** (sesuai konfigurasi `.env`) untuk *login*.
3. Pada halaman *dashboard*, Anda akan menemukan beberapa tab menu berikut:
   - **📊 Dashboard:** Ringkasan statistik utama API. Menampilkan metrik seperti Total Sukses OCR, daftar IP yang sedang diblokir, total ukuran *cache*, serta grafik visual penggunaan API selama 24 jam atau 7 hari terakhir.
   - **👥 Client Management:** Mengelola berbagai akun Klien (Client). Membuat *Client Token* unik yang bisa digunakan pengguna lain untuk mengakses API, serta menetapkan limit permintaan (rate limit) individu dan membatasi kuota sukses OCR bulanan tiap Klien.
   - **🔑 Gemini Keys:** Manajemen *Multi-Key* untuk Google Gemini. Anda dapat menambah atau menghapus API Key secara *real-time*. Mendukung *Round Robin* (otomatis beralih ke key lain jika salah satunya terkena limit).
   - **📁 File Manager:** Mengelola media penyimpanan bawaan aplikasi tanpa *database*. Terdiri dari peninjauan **Cache OCR** (hasil ekstraksi OCR) dan **System Logs** (termasuk .jsonl). Anda dapat membuka file, melihat isinya dengan preview cantik, melihat tanggal, maupun menghapusnya satu per satu.
   - **🛡️ Security:** Memantau perlindungan *Rate Limit* & *Cooldown*. Anda bisa melihat IP Address klien mana yang sementara diblokir, serta API Key mana yang sedang diistirahatkan (cooldown). Menyediakan juga tombol untuk melakukan pemutihan/reset secara manual.
   - **🧪 API Tester:** Fitur interaktif untuk menguji langsung API OCR Anda. Anda dapat mengunggah dokumen dan melihat *response* secara utuh. Tersedia juga opsi *Auth Sandbox* untuk melakukan pengetesan menggunakan token Klien (Client) spesifik.
   - **🕒 Riwayat AI:** Mencatat 100 interaksi Request dan Response terakhir antara API dan AI Gemini. Anda dapat melihat secara komprehensif apa *Payload/Prompt* yang dikirim, nama Klien yang meminta, dan respons penuh dari AI.
   - **⚙️ Config:** Pengaturan fleksibel untuk memodifikasi variabel sistem `.env` secara langsung. Beberapa konfigurasi yang dapat Anda ubah meliputi:
     * `RATE_LIMIT_PER_MINUTE`: Mengatur jumlah maksimal akses yang diizinkan per alamat IP dalam rentang waktu satu menit (berguna menahan *spam* API).
     * `ALLOWED_CORS_ORIGINS`: Menentukan daftar URL atau *domain* mana saja yang diizinkan berinteraksi dengan API ini dari sisi *browser* klien, dipisah dengan tanda koma (mencegah *Cross-Origin Error*).
     * `BLUR_TOLERANCE`: Mengontrol tingkat ketatnya deteksi gambar buram secara lokal sebelum dikirim ke AI. Nilai standar adalah 100. Semakin tinggi nilainya, semakin ketat sistem menolak gambar yang blur. Berikan nilai `0` untuk menonaktifkan fitur pra-validasi ini.
     * **Danger Zone (Force Clean All)**: Fitur administratif darurat/rutinitas untuk melakukan penghapusan paksa secara total terhadap seluruh file *cache* OCR dan *System Logs* tanpa terkecuali (data tidak bisa dikembalikan).

## 📖 Dokumentasi API & Penggunaan

### Endpoint & Autentikasi

* **URL:** `POST /ocr/{jenis_dokumen}`
* **Variasi Endpoint:** `/ocr/ktp`, `/ocr/npwp`, `/ocr/sim`, `/ocr/kk`, `/ocr/passport`, `/ocr/auto`
* **Header Wajib:** `X-API-Key: {API_MASTER_TOKEN}` atau `{CLIENT_TOKEN}`

### Cara Mengirim Request (Contoh cURL)

```bash
curl -X POST http://localhost:8080/ocr/ktp \
  -H "X-API-Key: your_secure_token_here" \
  -H "Content-Type: application/json" \
  -d '{
    "dokumen_base64": "BASE64_STRING_GAMBAR",
    "mime_type": "image/jpeg",
    "jenis_dokumen": "KTP"
  }'
```

### Parameter Body (JSON)

* **`dokumen_base64`** *(String, Wajib)*: Gambar atau file PDF dokumen identitas yang telah di-encode ke format Base64.
* **`mime_type`** *(String, Wajib)*: MIME type dari file yang diunggah (contoh: `image/jpeg`, `image/png`, `application/pdf`).
* **`jenis_dokumen`** *(String, Opsional)*: Harus sesuai dengan tipe dokumen di URL (contoh: `KTP`, `NPWP`, `SIM`, `KK`, `PASSPORT`, `AUTO`).

> 💡 **Tips Mode AUTO**: Jika Anda menggunakan *endpoint* `/ocr/auto` dan menset parameter `jenis_dokumen` ke `AUTO`, AI akan secara cerdas mengenali apakah gambar tersebut KTP, SIM, NPWP atau dokumen identitas lainnya, lalu mengembalikan struktur data yang sesuai.

### Contoh Format Response (JSON)

<details>
<summary><b>Klik untuk melihat struktur response KTP</b></summary>

```json
{
  "status": "success",
  "data": {
    "nik": "3507123456789000",
    "nama": "SEPTIAN ADI PRATAMA",
    "tempat_lahir": "MALANG",
    "tanggal_lahir": "27-09-1997",
    "jenis_kelamin": "LAKI-LAKI",
    "golongan_darah": "O",
    "alamat": "JL. CONTOH NO. 123",
    "rt_rw": "001/005",
    "kel_desa": "KEL. SUKAJADI",
    "kecamatan": "KEC. KLOJEN",
    "kabupaten_kota": "KOTA MALANG",
    "provinsi": "JAWA TIMUR",
    "agama": "ISLAM",
    "status_perkawinan": "KAWIN",
    "pekerjaan": "KARYAWAN SWASTA",
    "kewarganegaraan": "WNI",
    "berlaku_hingga": "SEUMUR HIDUP",
    "tanggal_dikeluarkan": "09-11-2018"
  }
}
```
</details>

<details>
<summary><b>Klik untuk melihat struktur response NPWP</b></summary>

```json
{
  "status": "success",
  "data": {
    "npwp": "12.345.678.9-012.000",
    "nama": "SEPTIAN ADI PRATAMA",
    "alamat": "JL. CONTOH NO. 123"
  }
}
```
</details>

<details>
<summary><b>Klik untuk melihat struktur response SIM</b></summary>

```json
{
  "status": "success",
  "data": {
    "jenis_sim": "C",
    "nomor_sim": "123456789012",
    "nama": "SEPTIAN ADI PRATAMA",
    "tempat_lahir": "MALANG",
    "tanggal_lahir": "27-09-1997",
    "jenis_kelamin": "PRIA",
    "alamat": "JL. CONTOH NO. 123",
    "pekerjaan": "KARYAWAN SWASTA",
    "berlaku_hingga": "27-09-2028"
  }
}
```
</details>

<details>
<summary><b>Klik untuk melihat struktur response Kartu Keluarga (KK)</b></summary>

```json
{
  "status": "success",
  "data": {
    "nomor_kk": "3507123456789000",
    "nama_kepala_keluarga": "SEPTIAN ADI PRATAMA",
    "alamat": "JL. CONTOH NO. 123",
    "rt_rw": "001/005",
    "kel_desa": "KEL. SUKAJADI",
    "kecamatan": "KEC. KLOJEN",
    "kabupaten_kota": "MALANG",
    "kodepos": "65111",
    "provinsi": "JAWA TIMUR",
    "anggota_keluarga": [
      {
        "no": 1,
        "nama": "SEPTIAN ADI PRATAMA",
        "nik": "3507123456789001",
        "jenis_kelamin": "LAKI-LAKI",
        "tempat_lahir": "MALANG",
        "tanggal_lahir": "27-09-1997",
        "agama": "ISLAM",
        "pendidikan": "S1",
        "jenis_pekerjaan": "KARYAWAN SWASTA",
        "status_perkawinan": "KAWIN",
        "status_hubungan": "KEPALA KELUARGA",
        "kewarganegaraan": "WNI",
        "nama_ayah": "BAPAK CONTOH",
        "nama_ibu": "IBU CONTOH"
      }
    ],
    "dikeluarkan_tanggal": "14-02-2012",
    "pejabat": {
        "nama": "ADNAN, SH",
        "nip": "195809211980031007"
    }
  }
}
```
</details>

<details>
<summary><b>Klik untuk melihat struktur response PASSPORT</b></summary>

```json
{
  "status": "success",
  "data": {
    "nomor_paspor": "A1234567",
    "nama_lengkap": "SEPTIAN ADI PRATAMA",
    "kewarganegaraan": "WNI",
    "tempat_lahir": "MALANG",
    "tanggal_lahir": "27-09-1997",
    "jenis_kelamin": "L/M",
    "tanggal_pengeluaran": "10-10-2023",
    "berlaku_hingga": "10-10-2033",
    "mrz_code": "P<IDNPRATAMA<<SEPTIAN<ADI<<<<<<<<<<<<<<<<<<<\nA1234567<5IDN9709277M3310100<<<<<<<<<<<<<<02"
  }
}
```
</details>


## 🚨 List Kode Error (HTTP Status Codes)

API ini menggunakan standar HTTP Status Codes untuk mengindikasikan sukses atau gagalnya sebuah *request*.

| Kode | Status | Deskripsi |
| :--- | :--- | :--- |
| **`200`** | `OK` | *Request* berhasil diproses dan data dokumen berhasil diekstrak. |
| **`400`** | `Bad Request` | Parameter tidak valid, tipe dokumen tidak didukung, format JSON salah, atau parameter yang wajib tidak disertakan dalam *body request*. |
| **`401`** | `Unauthorized` | Header `X-API-Key` tidak disertakan, atau *token* yang dimasukkan salah. |
| **`404`** | `Not Found` | *Endpoint* atau *route* tidak valid, atau file tidak ditemukan (pada operasi Admin). |
| **`413`** | `Payload Too Large` | Ukuran file dokumen (Base64) yang dikirim melebihi batas maksimum yaitu 10 MB. |
| **`422`** | `Unprocessable Entity` | Dokumen tidak dapat diproses (misalnya file PDF memiliki lebih dari 1 halaman, atau gambar dinilai terlalu buram/blur oleh deteksi otomatis). |
| **`429`** | `Too Many Requests` | Anda telah melewati batas *Rate Limit* atau batas akses per menit. Tunggu sesaat sebelum mencoba lagi. |
| **`500`** | `Internal Server Error` | Terjadi kesalahan pada sisi server (contoh: Google Gemini API gagal dihubungi, gagal *parsing* respons dari AI, dsb). |

## 🧠 Alur Logika Sistem (Development Notes)

### 1. Security (Auth, Rate Limiting, & CORS)
* **Otentikasi:** Menggunakan header `X-API-Key` untuk memverifikasi kecocokan dengan `API_MASTER_TOKEN`.
* **Rate Limiting:** Menggunakan file lokal sementara (`logs/ratelimit.json`) untuk melacak hit per IP address.
* **CORS:** Memeriksa *Origin header* klien dengan mencocokkan pada variabel `ALLOWED_CORS_ORIGINS`.

### 2. Cache & Pre-Validasi
* **Cache Check:** Menghitung MD5 dari `dokumen_base64 + jenis_dokumen`. Jika `cache/{md5}.json` ada dan belum kedaluwarsa, server langsung merespons dari cache.
* **Size Validation:** Secara kasar menghitung batas 10MB dari payload base64.
* **Format Validation:** Khusus PDF, dilakukan cek Regex untuk memastikan dokumen hanya berisi 1 halaman demi menghemat token AI.
* **Blur Detection:** Gambar akan dikalkulasi tingkat variasinya (menggunakan PHP GD). Jika varians pixel di bawah nilai `BLUR_TOLERANCE`, gambar akan ditolak lebih awal sebelum dikirim ke AI.

### 3. OCR Engine & Ekstraksi AI
* Mengirimkan instruksi (prompt) yang dinamis ke Gemini sesuai parameter `{jenis_dokumen}` dan mengharapkan format respons JSON murni.

### 4. Advanced Data Validation (Sanitasi)
* Modul `Validator.php` membaca *output* dari Gemini dan melakukan *auto-correction* ringan.
* Contoh: Membedakan huruf 'O' vs angka '0', atau huruf 'I' vs angka '1' sesuai dengan *rule* konteks kolom. 
* Pada NIK, sistem memastikan *output* adalah numerik wajib berjumlah 16 digit.

### 5. Rotasi API Key (Round Robin & Cooldown)
* Jika limit kuota sebuah API Key Google AI tercapai (`429`), *key* tersebut akan ditulis ke file `logs/cooldown_keys.log` dengan metode `flock()`.
* *Key* yang masuk daftar ini akan dilewati oleh skrip selama 60 detik secara otomatis untuk menghindari error beruntun.

### 6. Self-Cleaning Logic
Setiap API dipanggil secara probabilistik (atau langsung):
* `cleanCache()`: Akan menghapus file di direktori `/cache` jika usianya sudah lebih dari 7 hari.
* `cleanLogs()`: Akan menghapus file `access_*.log` di dalam direktori `/logs` jika usianya melebihi 30 hari.
