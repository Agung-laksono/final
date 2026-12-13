# 🧭 Panduan Mode Operasional: Solo, +1 (Bertahap), & Tim Penuh

Aplikasi ini dirancang agar bisa mengikuti skala bisnis Anda — mulai dari dikerjakan **1 orang (Pemilik = Operator)** hingga **perusahaan multi-divisi** dengan banyak staf. Seluruh data pesanan, stok, produksi, dan akuntansi tetap tersimpan di database yang sama saat Anda berpindah mode.

Pengaturan mode dapat diakses oleh **Super Admin** melalui menu **Pengaturan Aplikasi → Mode Usaha & Workflow** (`/settings/workflow`).

---

## 📊 Perbandingan 3 Mode Usaha

| Aspek | Mode Solo (`solo`) | Mode Bertahap / +1 (`gradual`) | Mode Tim Penuh (`team`) |
|---|---|---|---|
| **Target Pengguna** | Usaha perintis / dikelola sendiri oleh pemilik | Pemilik mulai merekrut karyawan di area tertentu | Perusahaan dengan divisi lengkap & terpisah |
| **Dashboard Utama** | **Kokpit Usaha** (`solo-cockpit`) + ringkasan | Sesuai area yang sudah didelegasikan | Dashboard & workbench masing-masing divisi |
| **Approval Antar-Divisi** | Otomatis dilewati (SO, PO, SPK langsung jalan) | Mengikuti area yang dicentang & saklar approval | Mengikuti 8 saklar kontrol workflow |
| **Menu Handoff Gudang & Finance** | Disembunyikan agar navigasi ringkas | Hanya muncul untuk area yang sudah dicentang | Semua menu operasional tampil penuh |
| **Validasi Pembayaran** | Otomatis **Tervalidasi (`verified`)** langsung masuk Buku Besar | Mengikuti status delegasi area **Keuangan (`finance`)** | Bisa diwajibkan validasi manual di **Inbox Finance** |
| **Bayar Langsung di Modal SO / PO / SPK Maklon** | **Tampil** untuk kontrol cepat pemilik | Tampil **hanya untuk Owner/Manager/Finance** jika area Keuangan belum didelegasikan | **Disembunyikan** di PO & SPK Maklon (terpusat di `/finance/payables`) |

---

## 1. 🧑 Mode Solo (`solo`)

Saat **Mode Solo** aktif (`is_solo_mode()`):
1. **Kokpit Usaha (`/dashboard`)**: Menampilkan pusat kontrol ringkas untuk memantau & mengeksekusi pesanan pelanggan, kebutuhan produksi/pembelian, dan kas usaha tanpa bolak-balik banyak layar.
2. **Default Otomatis**: Sistem otomatis memastikan Gudang utama, Kategori, Unit, dan Brand dasar tersedia agar input barang/pesanan lebih cepat.
3. **Bypass Persetujuan Internal**:
   - **Sales Order** baru langsung berstatus `Diproses`.
   - **Purchase Order** & **SPK Produksi** langsung berstatus aktif tanpa menunggu ACC.
   - **Penerimaan Barang** & **Hasil Produksi** otomatis menambah stok tanpa pos QC terpisah.
   - **Pengeluaran Stok Bahan Baku non-label** dilakukan otomatis (`autoConsumeNonLabeled`) tanpa antrean Pemenuhan Produksi terpisah.
4. **Menu Handoff Disembunyikan**:
   - Menu gudang internal (`Alokasi Kedatangan`, `Penerimaan Fisik (QC)`, `Pemenuhan Produksi`, `Pengiriman Penjualan`) dan menu serah-terima keuangan (`Validasi Transaksi`, `Mutasi Internal`) disembunyikan dari navigasi.
5. **Saklar Produksi Opsional (`solo_enable_production`)**:
   - Di `/settings/workflow`, jika usaha Anda murni jual-beli (trading) tanpa perakitan/maklon, Anda dapat mematikan **Aktifkan Modul Produksi & Pengrajin** sehingga seluruh menu produksi tersembunyi.

---

## 2. 🤝 Mode Bertahap / +1 Karyawan (`gradual`)

Cocok ketika Anda baru menambah 1–2 staf (misalnya admin gudang atau staf produksi) sementara area lainnya masih Anda pegang sendiri.

Di `/settings/workflow`, Anda memilih **5 saklar delegasi area**:

| Area Delegasi | Setting Key | Dampak Jika Dicentang (Aktif) |
|---|---|---|
| **Produksi & Pengrajin** | `delegated_production` | Mengaktifkan alur SPK penuh, antrean bahan, serah-terima fase, serta opsi approval SPK & QC |
| **Gudang & Pengiriman** | `delegated_warehouse` | Memunculkan menu `Alokasi Kedatangan`, `Penerimaan Fisik (QC)`, `Pemenuhan Produksi`, dan `Pengiriman Penjualan`, serta menonaktifkan alokasi otomatis bahan non-label |
| **Penjualan / Admin Sales** | `delegated_sales` | Memisahkan tugas Staf Sales vs persetujuan Kepala Sales (`require_sales_approval`) |
| **Pembelian (Purchasing)** | `delegated_purchase` | Memisahkan pembuatan PO vs persetujuan PO (`require_purchase_approval`) |
| **Keuangan (Finance)** | `delegated_finance` | Memunculkan `Validasi Transaksi` (`/finance/inbox`) & `Mutasi Internal` (`/finance/transfers`), mengaktifkan opsi `require_finance_approval`, dan memusatkan pembayaran PO/SPK ke `/finance/payables` |

> [!TIP]
> **Aturan Keamanan di Mode +1:** Meskipun area Keuangan belum didelegasikan (`delegated_finance = false`), tombol **Bayar** di modal detail PO Pembelian dan SPK Maklon **hanya muncul untuk Owner/Manager/pemegang izin `finance.payables.create`** — tidak muncul di akun Staf/Kepala Purchasing maupun Staf/Kepala Produksi.

---

## 3. 🏢 Mode Tim Penuh (`team`)

Saat **Mode Tim Penuh** dipilih, kelima area dianggap sudah didelegasikan (`is_area_delegated(...)` = `true`), dan seluruh **8 saklar detail workflow** di `/settings/workflow` tersedia untuk dikonfigurasi:

1. **`gudang_handles_shipping`**: Menentukan apakah kurir & nomor resi diinput oleh tim **Gudang** (`Pengiriman Penjualan`) atau **Sales**.
2. **`require_outbound_approval`**: Pengeluaran barang SO memerlukan persetujuan Kepala Gudang sebelum stok terpotong.
3. **`require_inventory_approval`**: Penerimaan barang dari supplier wajib diverifikasi fisik oleh tim Gudang sebelum stok bertambah.
4. **`require_sales_approval`**: Sales Order baru masuk kolom `Menunggu Persetujuan` dan wajib disetujui Kepala Sales.
5. **`require_finance_approval`**: Bukti pembayaran dari Sales masuk ke `Validasi Transaksi` (`/finance/inbox`) dan wajib dicek Finance sebelum status tagihan menjadi terbayar/lunas.
6. **`require_purchase_approval`**: Purchase Order (PO) dan SPK Vendor Jasa (`GUNJAS-*`) berstatus `Menunggu ACC` untuk direview oleh Finance di `/finance/payables`.
7. **`require_production_approval`**: SPK Produksi menunggu persetujuan Kepala Produksi sebelum dikerjakan.
8. **`require_qc_approval`**: Barang jadi hasil produksi masuk antrean **Penerimaan Fisik (QC)** sebelum menambah stok gudang jual.

---

## 🔄 Tips Naik Kelas (Solo → +1 → Tim)

1. Mulai dari **Mode Solo** agar operasional harian cepat dan minim klik.
2. Ketika merekrut karyawan pertama (misal Staf Gudang atau Admin Sales), buat akun user di **Pengaturan → Pengguna** (`/settings/users`), berikan role yang sesuai, lalu ubah mode menjadi **Mode Bertahap (+1)** dan centang **hanya area yang dipegang karyawan tersebut**.
3. Jika seluruh divisi sudah memiliki penanggung jawab, beralihlah ke **Mode Tim Penuh** dan aktifkan saklar approval sesuai kebutuhan kontrol internal perusahaan Anda.

---

[← Kembali ke Alur Kerja Sistem](/docs/alur-kerja-sistem) | [Pengaturan Workflow Approval →](/docs/tutorial-i6-workflow-approval)
