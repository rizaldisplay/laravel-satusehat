# Bridging BPJS Kesehatan

Integrasi dengan web service BPJS Kesehatan:

| Layanan | Untuk | Kegunaan |
|---|---|---|
| **VClaim** v2 | FKRTL (Klinik Utama/RS) | Cek peserta, rujukan, SEP, rencana kontrol, monitoring |
| **Antrean RS** | FKRTL | Antrean Online / Mobile JKN: jadwal dokter, kirim antrean, task ID |
| **P-Care** | FKTP (Klinik Pratama/Puskesmas) | Cek peserta, pendaftaran, kunjungan, obat, tindakan |
| **Antrean FKTP** | FKTP | Antrean Online / Mobile JKN untuk FKTP |
| **Aplicares** | Faskes dengan rawat inap | Ketersediaan tempat tidur |

> Satu faskes biasanya **FKRTL atau FKTP**, tidak keduanya. Klinik Utama memakai VClaim + Antrean RS
> (+ Aplicares bila ada rawat inap). Klinik Pratama memakai P-Care + Antrean FKTP. Isi credential hanya
> untuk layanan yang diberikan BPJS; layanan lain otomatis dilewati.

## Konfigurasi `.env`

```
BPJS_ENV=development              # development | production
BPJS_FASKES_TYPE=fkrtl            # fkrtl | fktp
BPJS_KODE_PPK=0101R001
BPJS_CONS_ID=...
BPJS_SECRET_KEY=...
BPJS_VCLAIM_USER_KEY=...
BPJS_ANTREAN_RS_USER_KEY=...
BPJS_PCARE_USER_KEY=...           # khusus FKTP
BPJS_PCARE_USERNAME=...
BPJS_PCARE_PASSWORD=...
BPJS_ANTREAN_FKTP_USER_KEY=...
BPJS_APLICARES_USER_KEY=          # isi bila diberikan BPJS

MOBILEJKN_USERNAME=...            # didaftarkan ke BPJS untuk WS Mobile JKN
MOBILEJKN_PASSWORD=...
```

Cons ID/secret bisa dibedakan per layanan (`BPJS_VCLAIM_CONS_ID`, dst). Base URL default ada di
`config/bpjs.php`. Bila BPJS memberi URL lain (terutama **Aplicares** dan **Antrean FKTP**), override
dengan `BPJS_<LAYANAN>_URL`, mis. `BPJS_APLICARES_URL=https://.../aplicaresws`.

## Langkah awal

```bash
php artisan migrate
php artisan bpjs:check            # uji semua layanan yang sudah dikonfigurasi
php artisan bpjs:check vclaim     # satu layanan
```

Lalu isi kode BPJS di master data:

- `locations.bpjs_poli_code`: kode poli BPJS (mis. `INT`, `ANA`, `001`)
- `practitioners.bpjs_doctor_code`: kode dokter HFIS
- `patients.bpjs_number`: nomor kartu JKN (13 digit)

## Cara kerja teknis

- Setiap request diberi header `X-cons-id`, `X-timestamp`, `X-signature` (HMAC-SHA256), dan `user_key`.
  P-Care juga diberi `X-Authorization`.
- Respons terenkripsi (AES-256-CBC + LZString) didekripsi otomatis. Hasilnya disimpan di `bpjs_logs`
  dalam bentuk sudah terbaca.
- `metaData`/`metadata` disatukan menjadi `BpjsResponse` (`ok()`, `code`, `message`, `get('peserta.nama')`, `throw()`).

```php
$peserta = app(\App\Services\Bpjs\VClaimService::class)->pesertaByNik('3171...', now());
if ($peserta->ok()) {
    $nama = $peserta->get('peserta.nama');
}

// Endpoint yang belum punya method khusus:
app('bpjs.vclaim')->get('referensi/kelasrawat');
app('bpjs.pcare')->post('mcu', [...]);
```

## API aplikasi (header `X-API-Key`)

| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/bpjs/status` | Status konfigurasi tiap layanan |
| GET | `/api/bpjs/peserta?nik=` / `?nokartu=` | Cek peserta (VClaim untuk FKRTL, P-Care untuk FKTP; paksa dengan `&service=`) |
| ANY | `/api/bpjs/{layanan}/ws/{path}` | Proxy ke endpoint BPJS **mana pun**: method, query, dan body JSON diteruskan |
| GET | `/api/bpjs/queues?tanggal=&kodepoli=` | Daftar antrean |
| POST | `/api/bpjs/queues` | Pendaftaran onsite (langsung dikirim ke `antrean/add`) |
| POST | `/api/bpjs/queues/{id}/task` | `{"taskid": 1-7}` update waktu layanan |
| POST | `/api/bpjs/queues/{id}/cancel` | `{"alasan": "..."}` |
| POST | `/api/bpjs/queues/{id}/push` | Kirim ulang antrean yang gagal ke BPJS |

Contoh proxy:

```
GET  /api/bpjs/vclaim/ws/referensi/diagnosa/A09
GET  /api/bpjs/vclaim/ws/Rujukan/List/Peserta/0001234567890
POST /api/bpjs/vclaim/ws/SEP/2.0/insert        body: {"request":{"t_sep":{...}}}
GET  /api/bpjs/antrean_rs/ws/jadwaldokter/kodepoli/INT/tanggal/2026-12-11
GET  /api/bpjs/pcare/ws/dokter/0/100
GET  /api/bpjs/aplicares/ws/rest/bed/read/0101R001/1/100
```

### Task ID (FKRTL)

| Task | Arti |
|---|---|
| 1 | Mulai tunggu admisi |
| 2 | Mulai layan admisi |
| 3 | Mulai tunggu poli |
| 4 | Mulai layan poli (dipanggil) |
| 5 | Selesai poli / mulai tunggu farmasi |
| 6 | Mulai buat obat |
| 7 | Obat selesai |

Untuk FKTP, task 4 dikirim ke BPJS sebagai `antrean/panggil`.

## Web service untuk Mobile JKN

BPJS memanggil endpoint ini. Daftarkan base URL, username, dan password ke BPJS. Aplikasi harus bisa
diakses dari internet lewat HTTPS.

**FKRTL**, base URL `{APP_URL}/api/mobilejkn/rs`:

| Method | Path | |
|---|---|---|
| GET | `/token` | header `x-username`, `x-password` |
| POST | `/statusantrean` | |
| POST | `/ambilantrean` | Membalas code **202** bila pasien belum terdaftar, agar Mobile JKN memanggil `/pasienbaru` |
| POST | `/sisaantrean` | |
| POST | `/batalantrean` | |
| POST | `/checkin` | |
| POST | `/pasienbaru` | Membuat data pasien dan memberi No. RM |
| POST | `/jadwaloperasirs`, `/jadwaloperasipasien` | Mengembalikan daftar kosong (klinik tanpa operasi) |

**FKTP**, base URL `{APP_URL}/api/mobilejkn/fktp`:
`GET /auth`, `GET /antrean/status/{kodepoli}/{tanggal}`, `POST /antrean`,
`GET /antrean/sisapeserta/{nomorkartu}/{kodepoli}/{tanggal}`, `PUT /antrean/batal`, `POST /peserta`.

Semua endpoint selain token butuh header `x-token` dan `x-username`.

**Jadwal & kuota** diambil dari jadwal HFIS milik BPJS (`jadwaldokter` / `ref/dokter`, di-cache 10 menit).
Bila gagal atau belum dikonfigurasi, nama poli diambil dari `locations.bpjs_poli_code` dan kuota dari
`MOBILEJKN_DEFAULT_QUOTA`. Nomor antrean berformat `{kodepoli}-{urutan}` per poli per hari.
Estimasi dilayani = jam mulai praktik + urutan × `MOBILEJKN_MINUTES_PER_PATIENT`.

## Yang perlu dikerjakan terpisah

- **Form SEP & rujukan di aplikasi**: service dan proxy-nya sudah siap, tetapi isian `t_sep` ditentukan
  alur admisi klinik.
- **Kirim kunjungan otomatis ke P-Care** (seperti sinkronisasi SatuSehat): butuh data tambahan
  (kesadaran, status pulang, terapi) yang belum ada di tabel `visits`.
- **Menautkan antrean ke kunjungan**: kolom `bpjs_queues.visit_id` sudah tersedia.
