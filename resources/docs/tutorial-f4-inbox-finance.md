# 📥 Tutorial F.4 — Validasi Transaksi (Inbox) & Review Pengajuan (Payables)

**Role:** Kepala Finance, Staf Finance, Super Admin / Manager

---

## Tujuan

Memahami fungsi **Validasi Transaksi / Inbox Finance** (`/finance/inbox`) untuk uang masuk pelanggan serta **Hutang Pembelian / Payables** (`/finance/payables`) untuk ACC pengajuan & pembayaran ke vendor.

---

## 1. Validasi Transaksi (`/finance/inbox`)

> [!NOTE]
> Menu **Validasi Transaksi** (`/finance/inbox`) hanya muncul ketika area Keuangan didelegasikan (`Mode Tim` atau `Mode +1` dengan `delegated_finance` aktif). Pada **Mode Solo**, pembayaran langsung otomatis berstatus `verified`.

Transaksi pembayaran bertipe `pending` (bukti transfer pelanggan dari Sales atau pengajuan bayar `PurchasePayment` berstatus `pending`) masuk ke sini:
1. Buka **KEUANGAN → Validasi Transaksi** (`/finance/inbox`).
2. Periksa nominal, nomor SO/PO, rekening tujuan/sumber, serta foto bukti transfer.
3. Pilih aksi:
   - **✓ Validasi / Setujui**: Mengubah status menjadi `verified`, memperbarui saldo **Akun Keuangan**, dan mencatat mutasi ke **Buku Besar** (`/finance/ledger`).
   - **✗ Tolak**: Mengisi alasan penolakan agar penginput mengetahui sebabnya dan dapat mengirim ulang bukti yang valid.

---

## 2. Review Pengajuan & Pembayaran Vendor (`/finance/payables`)

Halaman **Hutang Pembelian** (`/finance/payables`) memiliki dua peran utama:

### A. Kolom `Menunggu ACC` (Review Pengajuan)
Jika `require_purchase_approval = ON`, PO Pembelian maupun SPK Jasa Produksi (`GUNJAS-*`) masuk ke kolom `Menunggu ACC`. Modal review secara otomatis menyesuaikan tampilan berdasarkan jenis dokumen:
- **PO Pembelian (`PO-*`)**: Menampilkan detail barang dibeli, harga satuan, **Ongkos Kirim**, **Diskon Global**, **Pajak/PPN**, estimasi tiba, serta tombol **`Setujui PO`** / **`Tolak PO`**.
- **SPK Produksi / Maklon (`GUNJAS-*`)**: Menampilkan daftar **Order Produksi (WO)** & fase terkait, rincian biaya jasa, serta tombol **`Setujui SPK`** / **`Tolak SPK`**.

### B. Pencairan & Catat Pembayaran Vendor
1. Klik kartu PO/SPK pada kolom **Belum Dibayar** atau **Dibayar Sebagian**.
2. Buka tab **Catat Pembayaran**, isi nominal (maksimal sebesar sisa hutang), pilih rekening sumber dana (sistem otomatis menolak rekening dengan saldo kurang), tanggal, catatan, dan bukti transfer.
3. Klik **Proses & Catat Jurnal** — pembayaran langsung berstatus `verified`, memotong saldo kas/bank, dan tercatat di Buku Besar.

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
