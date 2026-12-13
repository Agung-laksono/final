# 📤 Alur Retur Pembelian (Purchase Returns)

Dokumen ini menjelaskan prosedur pengembalian barang ke vendor/supplier melalui menu **PEMBELIAN → Retur Pembelian** (`/purchase/returns`).

## Diagram Alur Retur Pembelian

```mermaid
graph TD
    classDef purchase fill:#059669,stroke:#047857,stroke-width:2px,color:#fff
    classDef gudang fill:#0284c7,stroke:#0369a1,stroke-width:2px,color:#fff
    classDef finance fill:#9333ea,stroke:#7e22ce,stroke-width:2px,color:#fff

    A["1. Buat Retur Pembelian (/purchase/returns/create)"]:::purchase
    B["2. Pilih Purchase Order (Status: Received / Completed)"]:::purchase
    C["3. Centang Item, Isi Qty, Kondisi (Damaged/Good) & Alasan"]:::purchase
    D["4. Simpan Retur (Status: Pending)"]:::purchase
    E["5. Klik 'Setujui Retur' pada Detail Retur"]:::gudang
    F["6. Stok Otomatis Dipotong dari Gudang (Adjust Stock Out)"]:::gudang
    G["7. PO Ditandai 'refund_pending' untuk Ditindaklanjuti Finance"]:::finance

    A --> B --> C --> D --> E
    E --> F
    E --> G
```

---

## Penjelasan Proses di Aplikasi

1. **Buat Dokumen Retur Pembelian (`/purchase/returns/create`)**:
   - Pilih **Purchase Order (PO)** yang sudah berstatus `received` atau `completed`.
   - Centang item yang akan dikembalikan ke vendor, tentukan kuantitas, kondisi barang (default `damaged`), tanggal retur, dan alasan pengembalian.
   - Saat disimpan, dokumen retur mendapat nomor urut otomatis dengan status **`pending`**.
2. **Persetujuan Retur (`Setujui Retur`)**:
   - Buka detail retur (`/purchase/returns/{id}`) dan klik **Setujui Retur**.
   - Sistem langsung mengurangi stok gudang (`InventoryService::adjustStock(..., 'out', ...)`) dengan catatan nomor retur dan kondisi barang.
   - Status retur berubah menjadi **`approved`** dan tagihan PO terkait ditandai `refund_pending` untuk proses penyelesaian dana/refund bersama Finance dan Vendor.
