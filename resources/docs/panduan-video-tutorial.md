# 📚 Indeks Panduan & Dokumentasi Aplikasi

Dokumen ini adalah daftar lengkap panduan penggunaan sistem ERP — mencakup alur bisnis, pembagian role & permission, pengaturan **Mode Solo / +1 / Tim**, serta panduan per modul yang tersedia di halaman `/docs`.

---

## 📋 Daftar Role Pengguna (`RolePermissionSeeder`)

| Role | Divisi | Akses Utama |
|---|---|---|
| **Super Admin** | Sistem / Owner | Seluruh fitur, Mode Usaha & Workflow, Pengaturan Sistem |
| **Manager** | Lintas Divisi | Seluruh operasional modul & approval lintas divisi |
| **Kepala Gudang** | Inventory | Full inventory, routing `/inventory/requests`, BOM resep, lihat SO & PO |
| **Staf Gudang** | Inventory | Operasional gudang harian, transfer, opname, penerimaan & fulfillment |
| **Staf Gudang PPIC** | Inventory + Produksi | Permintaan barang, pemenuhan bahan baku, dan kelola Work Order |
| **Staf Gudang Fulfillment** | Inventory + Outbound | Fokus pemenuhan produksi & pengiriman penjualan |
| **Kepala Purchasing** | Pembelian | Full purchase, vendor, retur pembelian, merge/void & approval PO |
| **Staf Purchasing** | Pembelian | Kelola antrean beli, buat PO & kelola vendor |
| **Kepala Sales** | Penjualan | Full sales, pelanggan, penawaran, retur & approval SO |
| **Staf Sales** | Penjualan | Buat penawaran, SO, dan input bukti bayar pelanggan |
| **Kepala Finance** | Keuangan | Full finance, validasi inbox, receivables, payables, kas & ledger |
| **Staf Finance** | Keuangan | Catat buku besar, transfer kas & update inbox finance |
| **Kepala Produksi** | Produksi | Kelola resep BOM, Work Order internal & SPK Maklon |
| **Staf Produksi** | Produksi | Lihat resep & update progres Work Order |
| **Kepala / Staf Marketing** | Marketing | Kanban marketing, dashboard penjualan & lihat data barang |

---

## 🧭 Arsitektur Alur & Mode Usaha (Wajib Dibaca)

- [Panduan Mode Operasional: Solo, +1 (Bertahap), & Tim Penuh](/docs/panduan-mode-solo-gradual-team)
- [Alur Kerja Sistem (End-to-End)](/docs/alur-kerja-sistem)
- [Struktur Organisasi & Alur Kerja](/docs/struktur-organisasi)
- [Panduan Jobdesk, Role, dan Permission](/docs/panduan-role-permission)

---

## 🔄 Panduan Alur Standar (SOP)

- [Alur Penjualan (Sales Flow)](/docs/alur-penjualan)
- [Alur Penerimaan Barang (Inbound)](/docs/alur-penerimaan-barang)
- [Alur Produksi & Maklon](/docs/alur-produksi)
- [Alur Arus Kas & Keuangan](/docs/alur-keuangan)
- [Alur Mutasi Antar Gudang (Stock Transfer)](/docs/alur-mutasi-gudang)
- [Alur Stock Opname (Audit Gudang)](/docs/alur-opname-gudang)
- [Alur Retur Penjualan](/docs/alur-retur)
- [Alur Retur Pembelian](/docs/alur-retur-pembelian)

---

## 📘 Panduan Praktis & Tutorial Modul

### Pengenalan & Akun
- [Tutorial A.1 — Login & Keamanan Akun](/docs/tutorial-a1-login-keamanan)
- [Tutorial A.2 — Dashboard Utama & Navigasi Menu](/docs/tutorial-a2-dashboard-navigasi)
- [Tutorial A.3 — Profil & Pengaturan Pribadi](/docs/tutorial-a3-profil-pengguna)

### Gudang, Pembelian & Produksi
- [Tutorial B.3 — Master Data Barang](/docs/tutorial-b3-master-barang)
- [Tutorial C.5 — Membuat & Mengelola Purchase Order](/docs/tutorial-c5-buat-purchase-order)
- [Tutorial E.2 — Work Order Produksi, BOM Visual, & SPK Maklon](/docs/tutorial-e2-buat-work-order)

### Penjualan & Keuangan
- [Tutorial D.4 — Membuat Sales Order](/docs/tutorial-d4-buat-sales-order)
- [Tutorial D.5 — Approval Sales Order](/docs/tutorial-d5-approval-sales-order)
- [Tutorial D.7 — Input Pembayaran Pelanggan & Bukti Transfer](/docs/tutorial-d7-input-pembayaran)
- [Tutorial F.4 — Validasi Transaksi (Inbox) & Review Pengajuan (Payables)](/docs/tutorial-f4-inbox-finance)
- [Tutorial Z.2 — Alur Lengkap: SO hingga Pengiriman & Pembayaran](/docs/tutorial-z2-alur-penjualan)

### Pengaturan Sistem (Super Admin)
- [Tutorial I.1 — Manajemen Pengguna](/docs/tutorial-i1-manajemen-pengguna)
- [Tutorial I.6 — Pengaturan Mode Usaha & Workflow Approval](/docs/tutorial-i6-workflow-approval)
