# ✅ Tutorial D.5 — Approval Sales Order

**Role:** Kepala Sales, Manager, Super Admin *(Aktif saat `require_sales_approval = ON` pada Mode Tim atau Mode +1 dengan area Sales terdelegasi)*

---

## Tujuan

Cara meninjau, menyesuaikan, menyetujui, atau menolak Sales Order yang berstatus `Menunggu Persetujuan`.

---

## Langkah-Langkah

### 1. Menemukan SO yang Menunggu Persetujuan
1. Buka **PENJUALAN → Daftar Sales Order** (`/sales/orders`).
2. Lihat kolom **Menunggu Persetujuan** (`pending_approval`).

### 2. Membuka Modal Persetujuan Pesanan
Klik kartu/tombol review pada SO untuk membuka **Modal Persetujuan Pesanan**, yang menampilkan seluruh informasi kunci:
- Nomor SO, tanggal order, **badge deadline**, pembuat SO, dan **Brand**
- Data pelanggan, kurir/ekspedisi, dan alamat pengiriman tujuan
- Rincian item pesanan beserta **stok fisik & ATP**, atribut custom, serta lampiran bila ada
- Rincian biaya (`Subtotal`, `Ongkir`, `Diskon`, `Pajak`, `Total Nilai`)
- Ringkasan status pembayaran yang memisahkan nominal **Tervalidasi (`verified`)**, **Pending Verifikasi**, dan **Sisa Tagihan** + riwayat pembayaran

### 3. Mengambil Keputusan
- **✓ Setujui**: Status SO berubah menjadi **`Diproses`**, catatan reviewer tersimpan, dan sistem mengecek kecukupan stok (membuat tiket `/inventory/requests` jika defisit).
- **✎ Sesuaikan**: Mengarahkan ke form edit SO untuk mengubah item/harga/deadline sebelum disetujui.
- **✕ Tolak**: Memunculkan **modal konfirmasi penolakan** (catatan alasan wajib diisi) dan memindahkan SO ke kolom **`Dibatalkan (Void)`** dengan label `Ditolak`.

---

## Pembatalan (Void) & Pemulihan (Restore)
- Pada **Modal Detail SO** di kolom `Dibatalkan (Void)`, pengguna berwenang dapat membuka menu lanjutan (ikon titik tiga `...`) untuk melakukan **Pulihkan (`Restore`)** pesanan kembali ke antrean aktif sesuai aturan workflow.

---

[← Kembali ke Indeks Tutorial](/docs/panduan-video-tutorial)
