# 🛒 Tutorial D.4 — Membuat Sales Order (SO)

**Role:** Staf Sales, Kepala Sales, Super Admin / Manager

---

## Tujuan

Cara membuat Sales Order (pesanan penjualan) dari awal hingga siap diproses gudang atau produksi.

---

## Langkah-Langkah

### 1. Membuka Form Buat SO
1. Klik menu **PENJUALAN → Buat SO Baru** (`/sales/orders/create`), atau konversi dari **Daftar Penawaran** (`/sales/quotations`).

### 2. Mengisi Header & Data Pengiriman
- **Pelanggan**: Cari atau tambahkan pelanggan baru langsung jika belum terdaftar.
- **Brand**: Pilih brand asal transaksi (jika memakai multi-brand).
- **Tanggal Order** & **Deadline / Estimasi Kirim**.
- **Ekspedisi / Kurir** & **Alamat Pengiriman** (bisa berbeda dari alamat utama pelanggan).

### 3. Menambah Item Pesanan
1. Cari barang atau buka **Galeri Barang**.
2. Isi jumlah (`qty`), harga jual satuan, diskon, catatan, atau **atribut/lampiran custom** jika pesanan bersifat custom (akan menandai pesanan sebagai `[CUSTOM]`).
3. Tambahkan biaya **Ongkos Kirim**, **Diskon Global**, dan **Pajak/PPN** bila ada.

### 4. Status Setelah Disimpan
- **Simpan Draft**: Tersimpan di kolom `Draft` dan bisa dilanjutkan/diubah kapan saja.
- **Ajukan / Proses Pesanan**:
  - Jika `require_sales_approval = ON` (Mode Tim atau area Sales didelegasikan): status menjadi **`Menunggu Persetujuan`** untuk direview Kepala Sales.
  - Jika **Mode Solo** atau approval nonaktif: status langsung **`Diproses`**, stok dicek otomatis, dan jika defisit akan otomatis membuat tiket di `/inventory/requests`.

---

## Catatan Penting
- Pembayaran pelanggan (DP, cicilan, atau lunas) dapat dicatat langsung sejak SO dibuat maupun setelah barang dikirim.
- Stok fisik baru berkurang saat tahap pengeluaran/pengiriman barang (atau scan/siapkan di Mode Solo), sementara ketersediaan ATP langsung menghitung pesanan aktif (`approved`/`processing`).

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
