# 🔧 Tutorial I.6 — Pengaturan Mode Usaha & Workflow Approval

**Role:** Super Admin | **Lokasi Menu:** `Pengaturan Aplikasi → Mode Usaha & Workflow` (`/settings/workflow`)

---

## Tujuan

Menyesuaikan struktur alur aplikasi dengan jumlah karyawan saat ini — mulai dari **Mode Solo (1 Orang)**, **Mode Bertahap (+1 Karyawan)**, hingga **Mode Tim Penuh** — serta mengatur kapan transaksi membutuhkan persetujuan manual.

---

## 1. Memilih Mode Operasional Usaha

Di halaman `/settings/workflow`, terdapat 3 pilihan mode utama (selengkapnya lihat [Panduan Mode Solo, +1, & Tim](/docs/panduan-mode-solo-gradual-team)):

| Mode | Deskripsi | Cocok Untuk |
|---|---|---|
| **Mode Solo (1 Orang)** | Semua proses dikendalikan dari Kokpit Usaha & Detail Pesanan tanpa serah-terima antar-divisi | Pemilik = operator tunggal |
| **Mode Bertahap (+1 Karyawan)** | Memilih area mana saja yang sudah didelegasikan ke karyawan; area lain tetap ringkas | Tim kecil yang sedang bertumbuh |
| **Mode Tim Penuh** | Kelima area (`Sales`, `Gudang`, `Produksi`, `Purchasing`, `Finance`) aktif penuh dengan kontrol persetujuan terpisah | Perusahaan dengan struktur divisi lengkap |

---

## 2. Pengaturan Khusus Mode Solo

Saat **Mode Solo** dipilih, tersedia saklar tambahan:
- **Aktifkan Modul Produksi & Pengrajin (SPK / Maklon)** (`solo_enable_production`): matikan jika usaha murni jual-beli barang jadi tanpa perakitan/maklon sehingga seluruh menu produksi disembunyikan.

---

## 3. Saklar Delegasi Area pada Mode Bertahap (+1)

Saat **Mode Bertahap (+1)** dipilih, Anda dapat mencentang area mana saja yang sudah memiliki karyawan terpisah:
1. **Produksi & Pengrajin** (`delegated_production`)
2. **Gudang & Pengiriman** (`delegated_warehouse`)
3. **Penjualan / Admin Sales** (`delegated_sales`)
4. **Pembelian (Purchasing)** (`delegated_purchase`)
5. **Keuangan (Finance)** (`delegated_finance`)

Area yang **tidak dicentang** tetap melewati approval otomatis dan menyembunyikan menu handoff internalnya.

---

## 4. Pengaturan Detail Workflow (Saat Mode Tim / Area Terdelegasi)

Untuk area yang sudah didelegasikan (atau di Mode Tim Penuh), Anda dapat mengaktifkan/menonaktifkan 8 saklar kontrol:

| Kelompok | Saklar Pengaturan | Dampak Jika Aktif (`ON`) |
|---|---|---|
| **Gudang & Pengiriman** | `Tim Gudang Mengelola Pengiriman & Input Resi Ekspedisi` (`gudang_handles_shipping`) | Gudang mengisi kurir & resi di menu Pengiriman Penjualan; jika `OFF`, diisi oleh Sales |
| **Gudang & Pengiriman** | `Kepala Gudang: Verifikasi Pengeluaran Barang (Outbound)` (`require_outbound_approval`) | Pengeluaran stok saat packing butuh persetujuan Kepala Gudang terlebih dahulu |
| **Gudang & Pengiriman** | `Gudang Inbox: Verifikasi Penerimaan Barang Supplier (Inbound)` (`require_inventory_approval`) | Barang datang dari supplier wajib diverifikasi fisik sebelum menambah stok |
| **Penjualan** | `Sales Manager: Butuh Persetujuan Sales Order` (`require_sales_approval`) | SO baru masuk status `Menunggu Persetujuan` dan harus di-ACC Kepala Sales |
| **Keuangan** | `Finance: Butuh Validasi Pembayaran` (`require_finance_approval`) | Bukti pembayaran masuk ke `/finance/inbox` dan wajib diverifikasi Finance sebelum masuk kas |
| **Pembelian** | `Purchasing Manager: Butuh Persetujuan PO Baru` (`require_purchase_approval`) | PO baru & SPK Maklon baru masuk status `Menunggu ACC` untuk direview di `/finance/payables` |
| **Produksi** | `Kepala Produksi: Persetujuan Surat Perintah Kerja (SPK)` (`require_production_approval`) | SPK menunggu persetujuan Kepala Produksi sebelum dikerjakan |
| **Produksi** | `Quality Control: Verifikasi Barang Jadi` (`require_qc_approval`) | Barang jadi hasil produksi masuk menu `Penerimaan Fisik (QC)` sebelum masuk stok gudang |

> [!IMPORTANT]
> Perubahan mode dan workflow **hanya memengaruhi transaksi baru** atau alur setelah tombol **Simpan Pengaturan Mode & Workflow** diklik. Transaksi lama tetap melanjutkan statusnya tanpa kehilangan data.

---

## Yang Perlu Diperhatikan

- Pastikan sudah ada pengguna dengan role yang sesuai di `/settings/users` sebelum mendelegasikan area atau menyalakan approval di Mode Tim agar transaksi tidak menumpuk di antrean ACC.
- Klik tombol **Simpan Pengaturan Mode & Workflow** di bagian bawah halaman setelah melakukan perubahan (sistem akan otomatis membersihkan cache navigasi & workflow).

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
