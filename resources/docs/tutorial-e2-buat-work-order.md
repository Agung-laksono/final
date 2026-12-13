# 🏭 Tutorial E.2 — Work Order Produksi, BOM Visual, & SPK Maklon

**Role:** Kepala Produksi, Staf Produksi, Staf Gudang PPIC, Super Admin / Manager

---

## Tujuan

Cara menerbitkan dan memantau perintah kerja produksi (`PROD-*`), mengelola resep/BOM visual (termasuk **Custom BOM**), serta membuat **SPK Maklon / Vendor Luar (`GUNJAS-*`)**.

---

## 1. Resep / BOM Visual (`/production/recipes`)

Sebelum menerbitkan Work Order standar, produk jadi perlu memiliki resep aktif:
- Modal **Resep Produksi (BOM)** menampilkan gambar produk target berukuran besar, daftar komponen bahan baku beserta stok & ATP saat ini, estimasi HPP bahan vs harga jual, dan tombol salin dari resep lain.
- Khusus **pesanan Custom (`[CUSTOM]`)** dari `/inventory/requests`, Anda dapat menyesuaikan komposisi bahan per order melalui **Custom BOM Tweaker** sebelum menerbitkan WO.

---

## 2. Menerbitkan Work Order (`/inventory/requests` & `/production/orders`)

1. **Dari Pivot Permintaan Barang (`/inventory/requests`)**: Klik tombol **Produksi** pada tiket defisit produk jadi → tentukan **Target Kuantitas** dan catatan → klik **Terbitkan WO**.
   - Jika produk belum memiliki resep aktif, sistem memunculkan prompt **Buat Resep Sekarang** dengan target produk terkunci agar resep dapat dibuat langsung tanpa keluar halaman.
2. Sistem otomatis mengecek bahan baku:
   - Bahan non-label otomatis teralokasi pada mode non-delegated, sedangkan pada Mode Tim gudang disiapkan melalui **Pemenuhan Produksi**.
   - Jika bahan baku kurang, sistem otomatis menerbitkan tiket permintaan bahan di `/inventory/requests`.

---

## 3. Membuat SPK Maklon / Jasa Vendor Luar (`GUNJAS-*`)

Untuk pekerjaan yang disubkontrakkan ke pengrajin/vendor luar (seperti ukir, mentahan, amplas, atau finishing):
1. Dari `/production/orders`, pilih order pada kolom **Antrean Jasa / Vendor** dan buka form pembuatan Maklon (`/production/orders/maklon/create`).
2. Pilih **Vendor / Pengrajin**, **Fase Pengerjaan**, **Tenggat Waktu**, dan **Biaya Jasa** (bisa per order atau digabung).
3. Klik **Preview & Simpan SPK**:
   - Sistem menerbitkan nomor **`GUNJAS-*`**.
   - Jika `require_purchase_approval = ON` (dan Purchasing didelegasikan): pengajuan SPK masuk ke kolom `Menunggu ACC` Finance di `/finance/payables`.

---

## 4. Fitur Pembayaran SPK Maklon (Perbedaan Mode Usaha)

Pada modal detail SPK Maklon (`GUNJAS-*`) di `/production/orders`:
- **Mode Solo** (dan **Mode +1** khusus Owner/Manager sebelum area Finance didelegasikan): tampil ringkasan `Total Tagihan / Sudah Dibayar / Sisa Utang` serta tab **Pembayaran & Keuangan** untuk mencatat pembayaran langsung.
- **Mode Tim** (`delegated_finance = true`) dan akun Staf/Kepala Produksi non-Finance: tab dan form pembayaran **disembunyikan** karena seluruh pencairan biaya vendor dipusatkan di `/finance/payables`.

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
