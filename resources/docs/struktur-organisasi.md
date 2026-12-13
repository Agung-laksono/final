# 🏢 Struktur Organisasi & Alur Kerja

Dokumen ini merangkum pembagian peran (**Struktur Organisasi**) pada Mode Tim serta gambaran alur kerja terintegrasi di dalam aplikasi. Untuk skala usaha yang lebih ringkas (1 orang atau tim bertahap), lihat [Panduan Mode Solo, +1, & Tim](/docs/panduan-mode-solo-gradual-team).

## 1. Bagan Struktur Organisasi

```mermaid
graph TD
    classDef topLevel fill:#1e293b,stroke:#0f172a,stroke-width:2px,color:#f8fafc
    classDef gudang fill:#0284c7,stroke:#0369a1,stroke-width:2px,color:#f0f9ff
    classDef purchase fill:#059669,stroke:#047857,stroke-width:2px,color:#ecfdf5
    classDef sales fill:#ea580c,stroke:#c2410c,stroke-width:2px,color:#fff7ed
    classDef finance fill:#9333ea,stroke:#7e22ce,stroke-width:2px,color:#faf5ff
    classDef prod fill:#b45309,stroke:#92400e,stroke-width:2px,color:#fffbeb

    M["Super Admin & Manager"]:::topLevel

    M --- G["Gudang & Logistik"]:::gudang
    M --- S["Sales & Marketing"]:::sales
    M --- P["Purchasing"]:::purchase
    M --- R["Produksi"]:::prod
    M --- F["Finance & Keuangan"]:::finance

    G --- G1["Kepala Gudang (PPIC, Opname, Request)"]:::gudang
    G1 --- G2["Staf Gudang / Fulfillment / PPIC"]:::gudang

    S --- S1["Kepala Sales (ACC Sales Order)"]:::sales
    S1 --- S2["Staf Sales (Input SO & Bukti Bayar)"]:::sales

    P --- P1["Kepala Purchasing (ACC & Merge PO)"]:::purchase
    P1 --- P2["Staf Purchasing (Buat PO & Retur)"]:::purchase

    R --- R1["Kepala Produksi (BOM & Manajemen SPK)"]:::prod
    R1 --- R2["Staf Produksi (Eksekusi Work Order)"]:::prod

    F --- F1["Kepala Finance (Validasi Bayar & ACC Tagihan)"]:::finance
    F1 --- F2["Staf Finance (Kas, Transfer & Ledger)"]:::finance
```

---

## 2. Alur Kerja Terintegrasi (*Order to Cash*)

```mermaid
graph TD
    classDef step fill:#1e293b,stroke:#3b82f6,stroke-width:2px,color:#fff
    classDef decision fill:#334155,stroke:#f59e0b,stroke-width:2px,color:#fff
    classDef done fill:#065f46,stroke:#10b981,stroke-width:2px,color:#fff

    A(["1. Sales Input Pesanan (SO)"]):::step
    B{"2. Approval Kepala Sales"}:::decision
    C(["3. Cek Stok & Penyiapan Gudang"]):::step
    D{"4. Stok Cukup?"}:::decision
    E{"5. Cek Bahan Baku"}:::decision
    F(["6. Beli Bahan (PO)"]):::step
    G(["7. Produksi (SPK Internal / Maklon)"]):::step
    H(["8. Packing & Kirim Barang"]):::step
    I(["9. Pembayaran & Validasi Finance → Lunas"]):::done

    A --> B
    B -- "Ditolak" --> A
    B -- "Disetujui / Mode Solo" --> C

    C --> D
    D -- "Kurang (Tiket Permintaan)" --> E
    E -- "Bahan Kurang" --> F
    F -- "Bahan Diterima" --> G
    E -- "Bahan Cukup" --> G
    G -- "Barang Jadi Masuk Stok" --> C

    D -- "Cukup" --> H
    H --> I
```

## Deskripsi Divisi

1. **Gudang & Logistik**
   Mengelola penerimaan barang masuk (Inbound), permintaan pengadaan di `/inventory/requests`, pemenuhan bahan baku produksi, packing & pengiriman penjualan, transfer antar-gudang, serta stock opname.
2. **Sales & Marketing**
   Mengelola pelanggan, penawaran (Quotation), pembuatan Sales Order, persetujuan SO (oleh Kepala Sales jika workflow aktif), serta pencatatan bukti bayar dari pelanggan.
3. **Purchasing**
   Menindaklanjuti antrean permintaan barang/bahan baku (`/purchase/queues`), membuat PO ke vendor (`/purchase/orders/create`), menggabungkan PO bila diperlukan, serta mengelola retur pembelian.
4. **Produksi**
   Mengelola resep/BOM (`/production/recipes`), menerbitkan dan mengeksekusi Work Order Internal maupun SPK Jasa/Maklon ke vendor luar (`/production/orders`).
5. **Finance**
   Memvalidasi pembayaran pelanggan di **Validasi Transaksi** (`/finance/inbox`), mereview pengajuan PO & SPK Maklon serta membayar tagihan vendor di **Hutang Pembelian** (`/finance/payables`), memantau **Piutang** (`/finance/receivables`), transfer kas internal, dan **Buku Besar** (`/finance/ledger`).
