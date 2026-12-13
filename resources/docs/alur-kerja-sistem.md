# 📖 Alur Kerja Sistem (End-to-End)

Sistem ERP ini mengintegrasikan 5 area operasional utama: **Penjualan (Sales)**, **Gudang (Inventory)**, **Produksi (Manufacturing/Maklon)**, **Pembelian (Purchasing)**, dan **Keuangan (Finance)**.

Anda dapat menyesuaikan tingkat kerumitan alur kerja melalui `/settings/workflow` dengan memilih salah satu dari **3 Mode Usaha**: **Mode Solo (1 Orang)**, **Mode Bertahap (+1 Karyawan)**, atau **Mode Tim Penuh**. Lihat detail lengkapnya pada [Panduan Mode Solo, +1, & Tim](/docs/panduan-mode-solo-gradual-team).

---

## 1. 🛒 Fase Penjualan (Sales)

### Step 1: Penawaran & Input Sales Order (SO)
- Tim Sales (atau pemilik di Mode Solo) dapat membuat **Penawaran** (`/sales/quotations`) terlebih dahulu atau langsung membuat **Sales Order** (`/sales/orders/create`).
- **Jika area `sales` didelegasikan & `require_sales_approval` aktif**: SO berstatus `Menunggu Persetujuan` dan harus di-ACC Kepala Sales/Manager melalui modal approval di `/sales/orders`.
- **Mode Solo atau approval nonaktif**: SO langsung berstatus `Diproses`.

### Step 2: Pemenuhan Stok & Deteksi Defisit
- Saat SO diproses, sistem memeriksa kecukupan stok tersedia (**ATP / Available to Promise**):
  - **Stok cukup**: Pesanan siap masuk tahap penyiapan/packing dan pengiriman.
  - **Stok kurang**: Sistem otomatis menerbitkan tiket **Permintaan Barang** di `/inventory/requests` (*Pivot Permintaan Barang*).

---

## 2. 📦 Fase Gudang (Pivot Keputusan)

### Step 3: Tinjauan Permintaan di `/inventory/requests`
- Di Kanban **Permintaan Barang**, pengelola melihat kebutuhan barang (termasuk pelanggan SO & deadline jika berasal dari penjualan), posisi stok fisik/ATP, status BOM resep, serta filter cepat (`Semua`, `Produk Jadi`, `Bahan Baku`, `Custom`).

### Step 4: Routing Pengadaan
- **Dialihkan ke Produksi**: Untuk barang produksi/custom. Sistem memeriksa atau membuat resep **BOM** (standar atau Custom BOM), menghitung kebutuhan bahan baku, lalu menerbitkan **Work Order (`PROD-*`)**. Jika bahan baku kurang, sistem otomatis menerbitkan tiket permintaan pembelian bahan baku.
- **Dialihkan ke Pembelian**: Untuk bahan baku atau barang beli-jadi, tiket dikirim ke **Antrean Pembelian** (`/purchase/queues`).

---

## 3. 🏭 Fase Produksi (Internal & Maklon)

### Step 5: Perencanaan & Penerbitan SPK (`/production/orders`)
- Produksi dapat dikerjakan secara **Internal** maupun dikirim ke vendor jasa luar (**SPK Maklon / `GUNJAS-*`**) melalui `/production/orders/maklon/create`.
- **Jika `require_production_approval` aktif** (saat produksi didelegasikan): SPK menunggu persetujuan Kepala Produksi sebelum mulai dikerjakan.
- **Jika SPK Maklon diterbitkan saat `require_purchase_approval` aktif**: pengajuan SPK Vendor masuk ke antrean `Menunggu ACC` Finance di `/finance/payables`.

### Step 6: Bahan Baku & Penerimaan Hasil Produksi
- **Mode Tim / Gudang Terdelegasi**: Bahan baku disiapkan lewat **Pemenuhan Produksi** (`/inventory/fulfillments`). Setelah produksi selesai dan `require_qc_approval` aktif, barang jadi diverifikasi terlebih dahulu melalui **Penerimaan Fisik (QC)** (`/inventory/production-receipts`) sebelum menambah stok gudang jual.
- **Mode Solo / Non-Delegated**: Bahan non-label otomatis teralokasi dan hasil produksi langsung masuk stok tanpa antrean QC terpisah.

---

## 4. 💳 Fase Pembelian (Purchasing)

### Step 7: Antrean & Pembuatan Purchase Order (`/purchase/orders`)
- Purchasing mengonversi **Daftar Permintaan** (`/purchase/queues`) atau membuat PO baru (`/purchase/orders/create`) lengkap dengan ongkir, diskon global, pajak/PPN, dan item custom jika ada.
- **Jika `require_purchase_approval` aktif** (saat purchase didelegasikan): PO berstatus `Menunggu ACC Finance` untuk direview di `/finance/payables`.
- **Mode Solo atau approval nonaktif**: PO langsung berstatus `Diproses Vendor`.

### Step 8: Penerimaan Barang Masuk (Inbound)
- Saat kiriman vendor tiba, penerimaan dicatat melalui modal **Terima Barang** pada `/purchase/orders`.
- Jika `require_inventory_approval` aktif dan area gudang didelegasikan, masuk ke **Alokasi Kedatangan / Penerimaan Fisik** terlebih dahulu; jika tidak, stok gudang langsung bertambah otomatis.

---

## 5. 🚚 Fase Pengiriman Barang

### Step 9: Packing & Pengiriman ke Pelanggan
- **Mode Tim / Gudang Terdelegasi**: Tim gudang memproses pengemasan dan pengiriman melalui **Pengiriman Penjualan** (`/inventory/sales-deliveries`). Penginputan kurir dan nomor resi mengikuti saklar `gudang_handles_shipping` (Gudang atau Sales).
- **Mode Solo**: Persiapan/Scan & pengiriman dapat dieksekusi langsung dari Kokpit Usaha (`/dashboard`) atau modal detail SO (`/sales/orders`).

---

## 6. 💰 Fase Keuangan (Finance)

### Step 10: Piutang Pelanggan (Receivables)
- Pembayaran pelanggan (DP, cicilan, maupun pelunasan) dapat diinput melalui modal detail SO atau menu **Piutang / Receivables** (`/finance/receivables`).
- Sistem selalu memisahkan nominal **Tervalidasi (`verified`)** dan **Pending Verifikasi**.
- **Mode Solo / `require_finance_approval` nonaktif**: Pembayaran langsung berstatus `verified` dan masuk ke Buku Besar (`/finance/ledger`).
- **Mode Tim / `require_finance_approval` aktif**: Bukti transfer masuk ke **Validasi Transaksi** (`/finance/inbox`) untuk dicek manual oleh Finance.

### Step 11: Hutang Vendor & Jasa Maklon (Payables)
- Seluruh tagihan PO Pembelian maupun SPK Jasa Maklon (`GUNJAS-*`) terkumpul di **Hutang Pembelian** (`/finance/payables`), dengan modal review yang membedakan rincian **PO Pembelian** vs **SPK Produksi**.
- Pada **Mode Solo** (atau **Mode +1** bagi Owner/Manager sebelum area Finance didelegasikan), tombol **Bayar** juga tersedia langsung di modal detail PO (`/purchase/orders`) dan tab **Pembayaran & Keuangan** di modal SPK Maklon (`/production/orders`). Pada **Mode Tim**, pembayaran dipusatkan sepenuhnya di `/finance/payables`.

---

> **Ringkasan**: Seluruh alur di atas menggunakan satu basis data terintegrasi. Mode Solo menyederhanakan layar dan persetujuan untuk 1 orang, Mode +1 mengaktifkan handoff bertahap per divisi, dan Mode Tim menjaga kontrol berlapis antar-departemen.
