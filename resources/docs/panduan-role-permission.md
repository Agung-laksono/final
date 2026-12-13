# Panduan Jobdesk, Role, dan Permission Sistem

Dokumen ini berisi panduan peran (role) bawaan dari `RolePermissionSeeder`, deskripsi pekerjaan, serta hak akses utamanya.

> [!NOTE]
> Hak akses bisa disesuaikan lebih lanjut melalui **Settings → Users & Roles**. Selain role, perilaku layar dan persetujuan juga dipengaruhi oleh **Mode Usaha** (`Solo`, `+1 / Gradual`, atau `Team`) di `/settings/workflow` — lihat [Panduan Mode Solo, +1, & Tim](/docs/panduan-mode-solo-gradual-team).

---

## 1. Manajemen Eksekutif

### Super Admin
- **Jobdesk:** Administrator tertinggi sistem (juga digunakan sebagai akun pemilik pada **Mode Solo**).
- **Hak Akses Khusus:** Akses penuh ke seluruh modul, approval, pengaturan mode usaha & workflow, manajemen user/brand/integrasi, serta penghapusan data.

### Manager
- **Jobdesk:** Pimpinan operasional lintas divisi.
- **Hak Akses:** Memiliki seluruh hak akses operasional di semua modul (View, Create, Update, Delete) serta berhak menyetujui order/transaksi lintas divisi.

---

## 2. Divisi Gudang & Logistik (Inventory)

### Kepala Gudang
- **Jobdesk:** Mengawasi stok, gudang, pergerakan barang, opname, serta routing permintaan pengadaan di `/inventory/requests`.
- **Hak Akses Utama:** CRUD Master Barang & Gudang, Transfer, Mutasi, Opname, Alokasi Kedatangan (Dispatch), Penerimaan Fisik (QC), Pemenuhan Produksi, Pengiriman Penjualan, Resep BOM (`production.recipe.view/create/update`), serta melihat Purchase Queue, Purchase Order, dan Sales Order.

### Staf Gudang
- **Jobdesk:** Eksekutor operasional harian gudang.
- **Hak Akses Utama:** Melihat Data Barang, Gudang, Dashboard Inventory, Mutasi, Sales Order, Production Order; membuat & mengubah Transfer, Opname, Request Barang, Penerimaan, Pemenuhan Produksi, dan Pengiriman Penjualan (tanpa hak hapus).

### Staf Gudang PPIC *(Production Planning and Inventory Control)*
- **Jobdesk:** Menjembatani kebutuhan material antara gudang dan produksi.
- **Hak Akses Utama:** Melihat Data Barang & Gudang, mengelola Transfer, Request, Mutasi, serta mengelola Work Order / Production Order & melihat Resep Produksi.

### Staf Gudang Fulfillment
- **Jobdesk:** Staf gudang khusus bagian Outbound.
- **Hak Akses Utama:** Akses fokus pada menu **Pemenuhan Produksi** (`/inventory/fulfillments`) dan **Pengiriman Penjualan** (`/inventory/sales-deliveries`), serta melihat Data Barang, Gudang, dan Mutasi.

---

## 3. Divisi Purchasing (Pembelian)

### Kepala Purchasing
- **Jobdesk:** Mengelola pengadaan, vendor, penggabungan PO (Merge), serta approval pembelian (`purchase.approve.*`).
- **Hak Akses Utama:** CRUD Purchase Queue, Purchase Order (termasuk void/merge), Vendor, Retur Pembelian, serta akses melihat Master Inventory.

### Staf Purchasing
- **Jobdesk:** Mencari vendor dan membuat Purchase Order.
- **Hak Akses Utama:** Membuat & mengubah Purchase Queue, Purchase Order, dan Vendor (tanpa hak Hapus/ACC/Void).

---

## 4. Divisi Sales (Penjualan)

### Kepala Sales
- **Jobdesk:** Mengawasi penjualan, menyetujui Sales Order (`sales.approve.update`), dan mengelola pelanggan.
- **Hak Akses Utama:** CRUD Customer, Quotation, Sales Order, Retur Penjualan, Approval SO, serta menginput bukti pembayaran pelanggan (`sales.payment.create`).

### Staf Sales
- **Jobdesk:** Melayani pelanggan, membuat Quotation dan Sales Order baru, serta menginput bukti pembayaran (`sales.payment.create`).
- **Hak Akses Utama:** Membuat & mengubah Customer, Quotation, dan Sales Order (tanpa hak Hapus dan tanpa hak Approval SO).

---

## 5. Divisi Finance (Keuangan)

### Kepala Finance
- **Jobdesk:** Mengelola arus kas, memvalidasi uang masuk pelanggan (`sales.payment.validate`), mereview pengajuan PO/SPK & melunasi hutang vendor di `/finance/payables`, dan mengelola laporan keuangan.
- **Hak Akses Utama:** CRUD Finance Inbox, Piutang (`receivables`), Hutang (`payables`), Akun Keuangan, Kategori, Buku Besar (Ledger), Mutasi Internal (Transfer), serta melihat SO & Master Barang.

### Staf Finance
- **Jobdesk:** Administrasi keuangan harian dan pencatatan mutasi/jurnal.
- **Hak Akses Utama:** Melihat Dashboard Keuangan, Akun, Kategori, Buku Besar, Hutang; membuat entri Buku Besar & Transfer Kas; memproses pembaruan di Inbox Finance (`finance.inbox.update`).

---

## 6. Divisi Produksi

### Kepala Produksi
- **Jobdesk:** Mengelola resep produksi (BOM), menerbitkan/mengawasi Work Order Internal & SPK Maklon.
- **Hak Akses Utama:** CRUD Resep Produksi & Production Order, serta akses melihat Data Barang & Gudang.

### Staf Produksi
- **Jobdesk:** Menjalankan produksi dan memperbarui progres Work Order.
- **Hak Akses Utama:** Melihat Resep Produksi dan melihat/memperbarui progres Production Order (tidak dapat membuat/menghapus resep).

---

## 7. Divisi Marketing

### Kepala Marketing & Staf Marketing
- **Jobdesk:** Memantau performa penjualan dan ketersediaan stok untuk kampanye pemasaran.
- **Hak Akses Utama:** Mengakses kanban marketing, melihat Dashboard Penjualan dan Data Barang (Inventory).

---

> [!TIP]
> **Pemisahan Fitur Bayar Langsung pada Mode +1:** Meskipun pada Mode `+1` area Keuangan belum didelegasikan (`delegated_finance = false`), tombol **Bayar** pada modal detail PO Pembelian (`/purchase/orders`) dan SPK Maklon (`/production/orders`) tetap disembunyikan bagi Staf/Kepala Purchasing dan Staf/Kepala Produksi — hanya dapat diakses oleh **Super Admin**, **Manager**, atau pengguna dengan permission `finance.payables.create`.
