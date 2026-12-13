# 🔄 Tutorial Z.2 — Alur Lengkap: SO hingga Pengiriman & Pembayaran

**Role:** Staf Sales → Kepala Sales → Staf Gudang / Fulfillment → Finance *(Atau dikendalikan langsung oleh Pemilik di Mode Solo)*

---

## Tujuan

Gambaran alur *end-to-end* untuk Sales Order dari pencatatan pesanan pelanggan sampai barang terkirim dan pembayaran lunas.

---

## Gambaran Alur (Mode Tim Penuh)

```
[SALES] Buat SO → [KEPALA SALES] ACC SO → [GUDANG] Siapkan / Packing / Kirim
    ↓
[SALES] Input Bukti Bayar → [FINANCE] Validasi Inbox → SO Lunas & Selesai ✅
```

*(Pada **Mode Solo**, langkah ACC Kepala Sales dan validasi manual Inbox Finance dilewati otomatis sehingga pemilik dapat memproses penyiapan barang, pengiriman, dan pencatatan pembayaran langsung dari Kokpit Usaha atau Modal Detail SO.)*

---

## Tahapan Detail (Mode Tim)

### Tahap 1 — Input Sales Order (`/sales/orders/create`)
1. Pilih **Pelanggan**, **Brand**, **Tanggal Order**, **Deadline**, dan alamat pengiriman.
2. Tambahkan item produk beserta qty, harga jual, ongkir/diskon/pajak bila ada.
3. Ajukan SO. Jika `require_sales_approval = ON`, status menjadi **`Menunggu Persetujuan`**; jika `OFF`, langsung **`Diproses`**.

### Tahap 2 — Approval Kepala Sales (`/sales/orders`)
1. **Kepala Sales** membuka kolom `Menunggu Persetujuan` dan mengecek modal detail approval (item, stok/ATP, ongkir, deadline, dan status DP bila sudah diinput).
2. Klik **Setujui** → status berubah menjadi **`Diproses`**. Jika ada barang yang stok ATP-nya kurang, tiket otomatis dibuat di `/inventory/requests`.

### Tahap 3 — Packing & Pengiriman (`/inventory/sales-deliveries`)
1. Saat barang sudah tersedia, tim **Gudang / Fulfillment** menyiapkan & melakukan packing pesanan.
2. Pengisian ekspedisi dan nomor resi dilakukan oleh **Gudang** jika saklar `gudang_handles_shipping = ON`, atau oleh **Sales** jika `OFF`.
3. Setelah pengiriman dikonfirmasi, stok gudang berkurang dan pesanan menuju status terkirim / selesai.

### Tahap 4 — Pencatatan Pembayaran & Validasi (`/sales/orders` & `/finance/inbox`)
1. **Sales** (atau Admin) membuka tombol **Bayar** pada SO (bisa untuk DP sejak awal maupun pelunasan setelah kirim), lalu mengisi nominal, rekening tujuan, dan foto bukti transfer (maks 2MB).
2. Jika `require_finance_approval = ON`, pembayaran berstatus **`Pending Verifikasi`** dan muncul di **KEUANGAN → Validasi Transaksi** (`/finance/inbox`).
3. **Kepala/Staf Finance** memverifikasi kecocokan mutasi bank dan menekan validasi → saldo rekening bertambah, mutasi masuk Buku Besar, dan bila total pembayaran tervalidasi sudah menutupi tagihan, SO berstatus **Lunas**.

---

## Dokumentasi Terkait
- [Panduan Mode Solo, +1, & Tim](/docs/panduan-mode-solo-gradual-team)
- [Tutorial D.4 — Membuat Sales Order](/docs/tutorial-d4-buat-sales-order)
- [Tutorial D.5 — Approval Sales Order](/docs/tutorial-d5-approval-sales-order)
- [Tutorial D.7 — Input Pembayaran](/docs/tutorial-d7-input-pembayaran)
- [Tutorial F.4 — Validasi Transaksi & Payables](/docs/tutorial-f4-inbox-finance)

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
