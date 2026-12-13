# 💳 Tutorial D.7 — Input Pembayaran Pelanggan & Bukti Transfer

**Role:** Staf Sales, Kepala Sales, Finance, Super Admin / Manager

---

## Tujuan

Cara mencatat pembayaran pelanggan (DP, cicilan, maupun pelunasan) pada Sales Order dan memahami status **Tervalidasi** vs **Pending Verifikasi**.

---

## Langkah-Langkah

### 1. Membuka Modal Pembayaran SO
1. Buka **PENJUALAN → Daftar Sales Order** (`/sales/orders`) — atau langsung dari **Kokpit Usaha** di Mode Solo.
2. Klik pesanan → buka **Modal Detail SO** → klik tombol **Bayar**, atau buka melalui `/finance/receivables`.

### 2. Mengisi Form Catat Pembayaran
1. Pilih tab **Catat Pembayaran**.
2. Isi data berikut:
   - **Nominal Bayar**: Jumlah yang dibayar pelanggan (maksimal sebesar sisa tagihan).
   - **Metode Bayar**: Transfer / Tunai / lainnya.
   - **Rekening Tujuan**: Rekening kas/bank penerima (difilter sesuai brand & hak akses role).
   - **Tanggal Pembayaran**.
   - **Bukti Transfer**: Upload gambar struk/bukti transfer (format gambar **JPG/PNG/WEBP**, maksimal **2MB** via cropper).
   - **Catatan**: Keterangan DP / cicilan / pelunasan (opsional).
3. Klik simpan.

### 3. Memahami Status Pembayaran
Di tab **Riwayat Pembayaran** serta header Detail/Approval SO, sistem selalu memisahkan nominal:
- **Tervalidasi (`verified`)**: Uang yang sudah sah masuk ke kas dan memotong sisa tagihan resmi.
- **Pending Verifikasi (`pending`)**: Bukti sudah diupload dan sedang menunggu pengecekan Finance (tidak langsung dianggap lunas sebelum divalidasi).
- **Ditolak (`rejected`)**: Disertai alasan penolakan dari Finance.

### 4. Perbedaan Mode Solo vs Mode Tim
- **Mode Solo** (atau saat `require_finance_approval = OFF`): Pembayaran langsung otomatis berstatus **`verified`** (*Auto-Verified*), saldo rekening bertambah, dan mutasi langsung masuk ke Buku Besar (`/finance/ledger`).
- **Mode Tim** (dengan `require_finance_approval = ON` dan area Finance terdelegasi): Pembayaran berstatus **`pending`** dan masuk ke **KEUANGAN → Validasi Transaksi** (`/finance/inbox`) untuk diverifikasi staf/Kepala Finance.

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
