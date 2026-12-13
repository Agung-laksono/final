# 🚛 Alur Mutasi Antar Gudang (Stock Transfer)

Dokumen ini menjelaskan prosedur pemindahan stok barang dari satu gudang ke gudang lain melalui menu **INVENTORY → Transfer Barang** (`/inventory/transfers`).

## Diagram Alur Transfer Barang

```mermaid
graph TD
    classDef gudang1 fill:#0284c7,stroke:#0369a1,stroke-width:2px,color:#fff
    classDef gudang2 fill:#0ea5e9,stroke:#0284c7,stroke-width:2px,color:#fff
    classDef done fill:#065f46,stroke:#10b981,stroke-width:2px,color:#fff

    A["1. Buka Transfer Barang & Klik 'Transfer Baru'"]:::gudang1
    B["2. Pilih Gudang Asal, Gudang Tujuan & Tanggal"]:::gudang1
    C["3. Pilih Barang, Qty & Label Barcode (Jika Item Berlabel)"]:::gudang2
    D["4. Simpan Transfer"]:::gudang2
    E["5. Stok Gudang Asal Berkurang & Stok Tujuan Bertambah Otomatis (Status: Selesai)"]:::done
    F["6. Tercatat di Riwayat Mutasi Stok"]:::done

    A --> B --> C --> D --> E --> F
```

---

## Penjelasan Proses di Aplikasi

1. **Pembuatan Dokumen Transfer**: Pengguna dengan izin `inventory.transfer.create` membuka `/inventory/transfers` dan menekan tombol **Transfer Baru**.
2. **Pemilihan Gudang & Item**:
   - Pilih **Gudang Asal** dan **Gudang Tujuan** yang berbeda.
   - Tambahkan barang beserta kuantitas yang ingin dipindahkan.
   - Jika barang bertipe **Wajib Scan ID (`requires_label`)**, pilih/scan label SN spesifik yang dipindahkan agar kepemilikan lokasi gudang pada `ItemLabel` juga berpindah ke gudang tujuan.
3. **Eksekusi Stok Langsung (`completed`)**:
   - Saat disimpan dalam transaksi database, sistem langsung menerbitkan nomor referensi transfer, mengurangi stok di **Gudang Asal**, menambah stok di **Gudang Tujuan**, serta memindahkan `warehouse_id` label barang terkait.
   - Status dokumen langsung menjadi **Selesai** dan seluruh riwayat keluar-masuk tercatat di **Riwayat Mutasi** (`/inventory/movements`).
4. **Melihat Detail Dokumen**: Klik baris transfer pada tabel `/inventory/transfers` untuk melihat detail gudang asal/tujuan, daftar barang, pembuat dokumen, dan status transfer.
