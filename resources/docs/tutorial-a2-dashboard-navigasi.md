# 🏠 Tutorial A.2 — Dashboard Utama & Navigasi Menu

**Role:** Semua pengguna

---

## Tujuan

Memahami tampilan Dashboard sesuai Mode Usaha dan role pengguna, serta cara berpindah antar modul melalui navigasi menu.

---

## 1. Tampilan Dashboard Utama (`/dashboard`)

Tampilan halaman Dashboard otomatis menyesuaikan mode operasional dan peran Anda:
- **Mode Solo**: Menampilkan **Kokpit Usaha (`solo-cockpit`)** sebagai pusat kendali cepat untuk pesanan aktif, status stok/produksi/pembelian, eksekusi pengiriman, dan pencatatan pembayaran tanpa berpindah banyak halaman.
- **Mode Bertahap (+1) & Mode Tim Penuh**: Menampilkan dashboard sesuai area kerja dan widget ringkasan sesuai role pengguna (`Super Admin`, `Manager`, `Gudang`, `Sales`, `Finance`, `Produksi`, `Purchasing`).

---

## 2. Navigasi Menu Utama

Buka navigasi menu utama (sidebar / menu mengambang) untuk berpindah antar divisi:
- **INVENTORY** — Gudang & Lokasi, Data Barang, Dashboard Inventory, Permintaan Barang, Transfer Barang, Mutasi, Opname *(ditambah Alokasi Kedatangan, Penerimaan Fisik QC, Pemenuhan Produksi, dan Pengiriman Penjualan saat area Gudang didelegasikan)*
- **PEMBELIAN** — Data Vendor, Buat PO Baru, Daftar Purchase Order, Daftar Permintaan, Dashboard Pembelian, Retur Pembelian
- **PRODUKSI** — Resep Produksi, Daftar Produksi *(muncul saat Produksi aktif)*
- **PENJUALAN** — Data Pelanggan, Daftar Penawaran, Buat SO Baru, Daftar Sales Order, Retur Penjualan
- **KOMUNIKASI** — Chat WhatsApp
- **KEUANGAN** — Dashboard Keuangan, Piutang, Hutang Pembelian *(ditambah Validasi Transaksi & Mutasi Internal saat area Finance didelegasikan)*
- **LAINNYA** — Dashboard Utama, Artikel Dokumen, Pengaturan Aplikasi, Dokumentasi (`/docs`)

> [!TIP]
> **Badge Angka Merah** pada menu menandakan jumlah item yang sedang membutuhkan tindakan Anda (misalnya SO menunggu approval, antrean transaksi di Inbox Finance, atau permintaan barang baru). Menu yang tidak diizinkan untuk role Anda atau disembunyikan oleh Mode Solo/+1 otomatis tidak ditampilkan.

---

## 3. Mengubah Tema (Light / Dark / System) & PWA

1. Buka menu **Pengaturan Aplikasi → Tampilan** (`/settings/appearance`) untuk memilih mode **Light**, **Dark**, atau **System**.
2. Aplikasi mendukung **PWA (Progressive Web App)** sehingga dapat diinstal ke layar utama HP/desktop melalui tombol **Install App / Tambahkan ke Layar Utama** pada browser.

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
