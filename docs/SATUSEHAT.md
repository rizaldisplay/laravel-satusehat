# Integrasi SatuSehat – Rawat Jalan Klinik Utama

Aplikasi ini mengirim data kunjungan rawat jalan ke platform SatuSehat (Kemenkes RI) dalam format FHIR R4.

## Data yang dikirim per kunjungan

Satu kunjungan dikirim sebagai **satu Bundle transaction**. Isinya tersimpan semua atau tidak sama sekali, jadi tidak ada data setengah terkirim.

| Resource FHIR | Isi | Standar kode |
|---|---|---|
| Encounter | Kunjungan rawat jalan (`AMB`), riwayat status arrived → in-progress → finished | — |
| Condition | Diagnosis (urutan pertama = diagnosis utama) | ICD-10 |
| Observation | Tanda vital: nadi, napas, sistol, diastol, suhu, BB, TB | LOINC + UCUM |
| Procedure | Tindakan | ICD-9-CM |
| Medication + MedicationRequest | Resep obat | KFA |

Pasien dan tenaga kesehatan dipetakan ke **IHS number** secara otomatis dari NIK.

## Konfigurasi `.env`

```
APP_TIMEZONE=Asia/Jakarta
SATUSEHAT_ENV=staging            # staging (sandbox) | production
SATUSEHAT_ORGANIZATION_ID=...
SATUSEHAT_CLIENT_ID=...
SATUSEHAT_CLIENT_SECRET=...
SATUSEHAT_AUTO_SYNC=true         # kirim otomatis via queue saat kunjungan selesai
SATUSEHAT_CA_BUNDLE=             # opsional, lihat "Troubleshooting"
API_KEY=...                      # header X-API-Key untuk semua endpoint /api
```

## Langkah awal

```bash
php artisan migrate
php artisan satusehat:check                                  # uji credential & Organization ID
php artisan satusehat:location POLI-UMUM "Poli Umum"         # daftarkan setiap ruang/poli
php artisan satusehat:lookup patient 9271060312000001        # cek IHS pasien dari NIK
php artisan satusehat:lookup practitioner 7209061211900001   # cek IHS nakes dari NIK
php artisan satusehat:verify REG-20261210-0001               # baca ulang data kunjungan dari server SatuSehat
```

Proses latar belakang di server:

```bash
php artisan queue:work          # memproses pengiriman otomatis
php artisan schedule:run        # via cron tiap menit; mengirim ulang yang tertunda/gagal tiap 10 menit
```

## Halaman uji coba (web)

Buka `http://127.0.0.1:8001/satusehat` (setelah `php artisan serve --port=8001`) atau lewat virtual host Laragon.

| Menu | Fungsi |
|---|---|
| Dashboard | Status koneksi, Organization ID, ringkasan status pengiriman |
| Pencarian NIK & KFA | Cek IHS pasien/nakes dan kode obat langsung ke SatuSehat |
| Master Data | Daftarkan lokasi; tambah pasien & nakes (IHS dicari otomatis) |
| Kunjungan Baru | Form rawat jalan (TTV, ICD-10, ICD-9-CM, obat KFA) dengan contoh data; bisa langsung dikirim |
| Daftar / Detail Kunjungan | Kirim, **Verifikasi** (baca ulang dari server SatuSehat), pratinjau Bundle FHIR, pesan error |
| Log Request | Semua request & response asli SatuSehat |

Akses: bebas di `APP_ENV=local`; di environment lain diminta login (username bebas, password = `API_KEY`).
Halaman ini otomatis **nonaktif** bila `SATUSEHAT_ENV=production`, kecuali `SATUSEHAT_TESTER=true`.

## Endpoint API

Setiap request wajib membawa header `X-API-Key: <API_KEY>` dan `Accept: application/json`.

| Method | Endpoint | Keterangan |
|---|---|---|
| GET | `/api/satusehat/status` | Cek koneksi & organisasi |
| GET | `/api/satusehat/patients?nik=` | Cari IHS pasien |
| GET | `/api/satusehat/practitioners?nik=` | Cari IHS nakes |
| GET | `/api/satusehat/kfa?keyword=` | Cari kode obat KFA |
| POST | `/api/patients` | Simpan pasien (IHS dicari otomatis) |
| POST | `/api/practitioners` | Simpan nakes (IHS dicari otomatis) |
| GET/POST | `/api/locations` | Daftar / daftarkan ruang ke SatuSehat |
| GET | `/api/visits?sync_status=failed` | Daftar kunjungan & status kirim |
| POST | `/api/visits` | Simpan kunjungan lengkap |
| GET | `/api/visits/{id}` | Detail kunjungan + ID SatuSehat |
| POST | `/api/visits/{id}/sync` | Kirim ke SatuSehat sekarang |

Contoh `POST /api/visits`:

```json
{
  "registration_number": "REG-20261210-0001",
  "patient_id": 1, "practitioner_id": 1, "location_id": 1,
  "arrived_at": "2026-12-10T08:00:00+07:00",
  "in_progress_at": "2026-12-10T08:15:00+07:00",
  "finished_at": "2026-12-10T08:40:00+07:00",
  "vital_signs": { "heart_rate": 82, "respiratory_rate": 20, "systolic": 120, "diastolic": 80,
                   "temperature": 37.8, "weight": 65, "height": 170 },
  "diagnoses": [ { "code": "J06.9", "display": "Acute upper respiratory infection, unspecified" } ],
  "procedures": [ { "code": "89.7", "display": "General physical examination" } ],
  "medications": [ {
    "kfa_code": "93015366", "name": "Paracetamol 500 mg Tablet", "form_code": "BS066", "form_name": "Tablet",
    "dosage_text": "3 x 1 tablet sesudah makan", "frequency": 3, "period": 1, "period_unit": "d",
    "dose": 1, "dose_unit": "TAB", "quantity": 10, "quantity_unit": "TAB"
  } ]
}
```

## Aturan penting

- Kunjungan baru dikirim setelah **selesai** (`finished_at` terisi) dan minimal punya **satu diagnosis**.
- Kunjungan yang sudah berhasil terkirim **tidak dikirim ulang**, supaya tidak ada data ganda di SatuSehat.
- Error data (4xx) tidak dicoba ulang oleh queue. Perbaiki datanya, lalu panggil `/sync` lagi. Gangguan jaringan atau server dicoba ulang otomatis.
- Semua request dan response tercatat di tabel `satusehat_logs` untuk audit dan debugging.

## Pindah ke production

1. Ajukan credential production di portal SatuSehat. Credential sandbox hanya berlaku di staging.
2. Ganti `SATUSEHAT_ENV=production`, Client ID/Secret, dan Organization ID production.
3. Daftarkan ulang semua lokasi (`satusehat:location`), karena ID Location di staging tidak berlaku di production. Kosongkan dulu `satusehat_id` di tabel `locations`.
4. Kosongkan `ihs_number` pasien dan nakes hasil sandbox.

## Troubleshooting

**`cURL error 60: SSL certificate problem`.** Biasanya antivirus (AVG/Avast) memeriksa koneksi HTTPS. Ada dua pilihan:
matikan "HTTPS scanning" di antivirus, atau isi `SATUSEHAT_CA_BUNDLE` dengan CA bundle yang memuat root antivirus tersebut.
Di server production, kosongkan `SATUSEHAT_CA_BUNDLE`.
