# 🔙 Alur Retur Penjualan (Sales Returns)

Dokumen ini menjelaskan prosedur pengembalian barang dari pelanggan melalui menu **PENJUALAN → Retur Penjualan** (`/sales/returns`).

## Diagram Alur Retur Penjualan

```mermaid
graph TD
    classDef sales fill:#ea580c,stroke:#c2410c,stroke-width:2px,color:#fff
    classDef gudang fill:#0284c7,stroke:#0369a1,stroke-width:2px,color:#fff
    classDef finance fill:#9333ea,stroke:#7e22ce,stroke-width:2px,color:#fff

    A["1. Buat Retur Penjualan (/sales/returns/create)"]:::sales
    B["2. Pilih Sales Order (Status: Completed)"]:::sales
    C["3. Centang Item, Isi Qty, Kondisi (Good/Damaged) & Alasan"]:::sales
    D["4. Simpan Retur (Status: Pending)"]:::sales
    E["5. Klik 'Setujui Retur' pada Detail Retur"]:::gudang
    F["6. Stok Otomatis Dikembalikan ke Gudang (Adjust Stock In)"]:::gudang
    G["7. Status Pembayaran SO Ditandai 'refund_pending' untuk Finance"]:::finance

    A --> B --> C --> D --> E
    E --> F
    E --> G
```

---

## Penjelasan Proses di Aplikasi

1. **Buat Dokumen Retur (`/sales/returns/create`)**:
   - Pilih **Sales Order** yang sudah berstatus `completed`.
   - Centang item yang dikembalikan pelanggan, tentukan kuantitas, kondisi barang (`good` / `damaged`), tanggal retur, dan alasan pengembalian.
   - Saat disimpan, dokumen retur mendapat nomor otomatis dengan status awal **`pending`**.
2. **Persetujuan Retur (`Setujui Retur`)**:
   - Buka detail retur (`/sales/returns/{id}`) dan klik **Setujui Retur**.
   - Sistem langsung menjalankan penyesuaian stok masuk (`InventoryService::adjustStock(..., 'in', ...)`) ke gudang utama beserta catatan riwayat mutasi nomor retur dan kondisi barang.
   - Status retur berubah menjadi **`approved`**, dan `SalesOrder` terkait ditandai `payment_status = 'refund_pending'` agar tim Finance dapat menindaklanjuti pengembalian dana pelanggan.
