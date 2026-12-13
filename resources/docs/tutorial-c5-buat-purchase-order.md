# 🏭 Tutorial C.5 — Membuat & Mengelola Purchase Order (PO)

**Role:** Staf Purchasing, Kepala Purchasing, Super Admin / Manager

---

## Tujuan

Cara membuat Purchase Order (PO) ke vendor melalui `/purchase/orders/create`, memantau statusnya di Kanban `/purchase/orders`, hingga menerima barang dan mencatat pembayaran.

---

## Langkah-Langkah

### 1. Membuka Form Buat PO
1. Klik menu **PEMBELIAN → Buat PO Baru** (`/purchase/orders/create`), atau proses item dari **Daftar Permintaan** (`/purchase/queues`).
2. Pilih **Vendor / Supplier**, isi **Tanggal Order** dan **Estimasi Tiba**. Nomor PO (`PO-*`) di-generate otomatis oleh sistem.

### 2. Menambah Barang ke PO
1. Cari barang lewat kolom pencarian atau buka modal **Galeri** (mendukung multi-pilih serta tambah barang baru inline).
2. Isi per item:
   - **Jumlah (Qty)** dan **Harga Beli Satuan** (otomatis mengisi harga terakhir barang bila tersedia)
   - **Catatan Item** serta atribut/lampiran khusus jika barang bersifat **Custom**
3. Pada bagian ringkasan biaya, isi jika ada:
   - **Ongkos Kirim (`shipping_fee`)**
   - **Diskon Global (`discount`)**
   - **Pajak / PPN (`tax`)**

### 3. Menyimpan / Merilis PO
- **Simpan Draft**: PO masuk kolom `Draft / Konsep` dan masih bisa diedit atau diarsipkan.
- **Kirim / Rilis PO**:
  - Jika `require_purchase_approval = ON` (dan area Purchasing didelegasikan): PO berstatus **`Menunggu ACC Finance`** untuk direview di `/finance/payables`.
  - Jika Mode Solo atau approval nonaktif: PO langsung berstatus **`Diproses Vendor`**.

### 4. Mengelola PO di Kanban `/purchase/orders`
Klik kartu PO untuk membuka **Modal Detail PO**:
- **Terima Barang**: Membuka modal penerimaan fisik barang dari vendor.
- **Gabungkan PO (Merge)** & **Batalkan (Void)**: Tersedia di menu lanjutan (`...`) bagi `Kepala Purchasing` / `Manager` / `Super Admin` / pemegang izin `purchase.approve.update`.
- **Pembayaran PO**:
  - Di **Mode Solo** (dan **Mode +1** bagi Owner/Manager sebelum area Finance didelegasikan), muncul ringkasan `Terbayar / Sisa Hutang` dan tombol **Bayar** langsung di modal detail PO yang langsung memotong saldo kas dan mencatat mutasi buku besar.
  - Di **Mode Tim** (`delegated_finance = true`), seluruh pembayaran PO dilakukan terpusat melalui **KEUANGAN → Hutang Pembelian** (`/finance/payables`).

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
