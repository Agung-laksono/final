# 🏭 Alur Produksi & Perakitan (Manufacturing & Maklon)

Dokumen ini memetakan alur pembuatan barang jadi dari bahan baku — baik melalui perakitan **Internal** maupun subkontrak vendor luar (**SPK Maklon / `GUNJAS-*`**) — serta perbedaannya pada Mode Solo, Mode +1, dan Mode Tim.

## Diagram Alur Produksi

```mermaid
graph TD
    classDef prod fill:#b45309,stroke:#92400e,stroke-width:2px,color:#fff
    classDef gudang fill:#0284c7,stroke:#0369a1,stroke-width:2px,color:#fff
    classDef finance fill:#9333ea,stroke:#7e22ce,stroke-width:2px,color:#fff
    classDef decision fill:#334155,stroke:#f59e0b,stroke-width:2px,color:#fff

    subgraph Fase_1 [Fase 1: Perencanaan & BOM]
        R1["Resep / BOM Standar atau Custom BOM"]:::prod
        O1["Terbit Work Order (PROD-*)"]:::prod
        M1{"Metode Pengerjaan"}:::decision
    end

    subgraph Fase_2 [Fase 2: Alokasi Bahan Baku]
        G1{"Bahan Baku Cukup?"}:::decision
        G2["Gudang Pemenuhan Produksi / Auto-Consume (Solo)"]:::gudang
        G3["Terbit Tiket Permintaan Bahan ke Pembelian"]:::gudang
    end

    subgraph Fase_3 [Fase 3: Eksekusi & Pembayaran Jasa]
        P1["Internal: Dikerjakan Tim Pabrik"]:::prod
        P2["Maklon: Terbit SPK Vendor (GUNJAS-*)"]:::prod
        F1["Review / Pembayaran Vendor di Payables (Tim) atau Modal SPK (Solo)"]:::finance
    end

    subgraph Fase_4 [Fase 4: Penerimaan Hasil Produksi]
        Q1{"Butuh Verifikasi QC?"}:::decision
        G4["Menu Penerimaan Fisik QC"]:::gudang
        G5["Stok Barang Jadi Bertambah"]:::gudang
    end

    R1 --> O1
    O1 --> G1
    G1 -- "Kurang" --> G3
    G3 -- "Bahan Masuk" --> G2
    G1 -- "Cukup" --> G2
    G2 --> M1
    M1 -- "Internal" --> P1
    M1 -- "Maklon Vendor Luar" --> P2
    P2 --> F1
    P1 --> Q1
    P2 --> Q1
    Q1 -- "Ya (Mode Tim / QC ON)" --> G4
    G4 --> G5
    Q1 -- "Tidak (Mode Solo / Auto)" --> G5
```

---

## Penjelasan Fase

### Fase 1: Perencanaan Resep (BOM) & Work Order
1. **Resep Produksi (`/production/recipes`)**: Kepala Produksi atau pengelola gudang menyiapkan komposisi bahan baku (BOM) lengkap dengan estimasi HPP bahan dan kesiapan stok ATP. Untuk pesanan khusus (`[CUSTOM]`), penyesuaian bahan juga dapat dilakukan per transaksi lewat **Custom BOM Tweaker** saat menerbitkan WO dari `/inventory/requests`.
2. **Work Order (`PROD-*`)**: Dapat diterbitkan otomatis dari `/inventory/requests` maupun langsung dari `/production/orders`.
   - Jika `require_production_approval` aktif (saat area produksi didelegasikan), SPK berstatus `Menunggu ACC` sebelum dikerjakan.

### Fase 2: Alokasi & Pemotongan Bahan Baku
3. **Pengecekan Defisit Bahan**: Saat WO diterbitkan, sistem mengecek ATP bahan baku. Jika ada bahan yang kurang, sistem otomatis mengalokasikan stok yang tersedia dan membuat tiket permintaan pengadaan bahan baku.
4. **Pengeluaran Bahan**:
   - **Mode Tim (`delegated_warehouse = true`)**: Staf Gudang/PPIC menyiapkan bahan melalui menu **Pemenuhan Produksi** (`/inventory/fulfillments`).
   - **Mode Solo / Gudang belum didelegasikan**: Bahan non-label langsung diproses otomatis (`autoConsumeNonLabeled`), sedangkan item berlabel barcode tetap memakai scan ID.

### Fase 3: Eksekusi Internal vs Maklon (`GUNJAS-*`)
5. **Internal**: Dikerjakan langsung oleh tim produksi perusahaan melalui Kanban `/production/orders`.
6. **Maklon (Vendor Luar)**: Dibuat melalui `/production/orders/maklon/create`, yang menerbitkan SPK ber nomor `GUNJAS-*` beserta rincian biaya jasa, fase pengerjaan, dan tenggat waktu.
   - Jika `require_purchase_approval` aktif (saat area pembelian didelegasikan), pengajuan SPK Vendor masuk kolom `Menunggu ACC` di `/finance/payables` untuk direview oleh Finance sebelum dikerjakan.
   - **Pembayaran Jasa Maklon**: Pada **Mode Solo** (dan Mode `+1` khusus Owner/Manager sebelum area Finance didelegasikan), tab **Pembayaran & Keuangan** tersedia langsung di modal detail SPK Maklon. Pada **Mode Tim**, pembayaran dipusatkan di `/finance/payables`.

### Fase 4: Penerimaan Barang Jadi
7. **Dengan QC (`require_qc_approval = ON` saat Produksi/Gudang didelegasikan)**: Hasil produksi masuk menu **Penerimaan Fisik (QC)** (`/inventory/production-receipts`) untuk dicek jumlah lolos dan cacat sebelum menambah stok jual.
8. **Bypass QC (Mode Solo atau `require_qc_approval = OFF`)**: Stok barang jadi langsung bertambah ke gudang setelah fase akhir produksi diselesaikan.
