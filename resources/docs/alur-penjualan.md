# 📈 Alur Penjualan (Sales Flow)

Dokumen ini menjelaskan Standar Operasional Prosedur (SOP) siklus penjualan (*Order-to-Cash*), mulai dari penawaran/pemesanan pelanggan hingga barang dikirim dan pembayaran lunas.

## Diagram Alur Penjualan

```mermaid
graph TD
    classDef sales fill:#ea580c,stroke:#c2410c,stroke-width:2px,color:#fff
    classDef finance fill:#9333ea,stroke:#7e22ce,stroke-width:2px,color:#fff
    classDef gudang fill:#0284c7,stroke:#0369a1,stroke-width:2px,color:#fff
    classDef customer fill:#1e293b,stroke:#0f172a,stroke-width:2px,color:#fff
    classDef decision fill:#334155,stroke:#f59e0b,stroke-width:2px,color:#fff

    C1(["🧑‍💼 Pelanggan Memesan"]):::customer

    subgraph Fase_1 [Fase 1: Penawaran & Input Pesanan]
        S1["Buat Penawaran / Quotation (Opsional)"]:::sales
        S2["Input Sales Order (SO)"]:::sales
    end

    subgraph Fase_2 [Fase 2: Persetujuan Sales Order]
        D1{"Butuh Approval Sales?"}:::decision
        S3["Review & ACC oleh Kepala Sales / Manager"]:::sales
    end

    subgraph Fase_3 [Fase 3: Pemenuhan & Pengiriman]
        G1{"Cek Ketersediaan Stok (ATP)"}:::decision
        G2["Packing & Kirim Barang"]:::gudang
        G3["Terbit Permintaan Barang (Beli / Produksi)"]:::gudang
    end

    subgraph Fase_4 [Fase 4: Pembayaran & Pelunasan]
        C2(["Pelanggan Transfer / Bayar (DP atau Lunas)"]):::customer
        F1["Input Pembayaran di SO / Piutang"]:::sales
        F2["Validasi Finance (Inbox) / Auto-Verified di Mode Solo"]:::finance
    end

    C1 --> S1
    S1 --> S2
    S2 --> D1

    D1 -- "Ya (Mode Tim / Sales Delegated ON)" --> S3
    S3 -- "Ditolak" --> S2
    S3 -- "Disetujui" --> G1
    D1 -- "Tidak (Mode Solo / Auto)" --> G1

    G1 -- "Stok Cukup" --> G2
    G1 -- "Stok Kurang" --> G3
    G3 -- "Barang Siap" --> G2

    S2 -. "DP / Bayar Awal" .-> C2
    G2 --> C2
    C2 --> F1
    F1 --> F2
```

---

## Penjelasan Fase

### 1. Penerimaan Pesanan (*Order Intake*)
Tim **Sales** (atau pemilik di Mode Solo) dapat membuat **Quotation** terlebih dahulu (`/sales/quotations`) lalu mengonversinya menjadi **Sales Order (SO)**, atau langsung membuat SO di `/sales/orders/create` (termasuk memilih brand, deadline, ongkir, diskon, pajak, serta item standar maupun custom).

### 2. Persetujuan Pesanan (*Approval Kepala Sales*)
- **Mode Tim / Sales didelegasikan dengan `require_sales_approval = ON`**: SO baru berstatus `Menunggu Persetujuan`. **Kepala Sales / Manager** meninjau detail lengkap SO (item, stok/ATP, ongkir, deadline, pembayaran) melalui modal approval sebelum menyetujui (`Diproses`), menyesuaikan, atau menolak pesanan.
- **Mode Solo atau `require_sales_approval = OFF`**: SO langsung berstatus `Diproses`.

### 3. Pemenuhan Stok & Pengiriman (*Fulfillment & Delivery*)
- Jika stok mencukupi, pesanan diproses untuk penyiapan/packing dan pengiriman.
- Jika stok defisit, sistem otomatis membuat tiket di **Permintaan Barang** (`/inventory/requests`) untuk diproduksi atau dibeli.
- Pada **Mode Tim / Gudang didelegasikan**, proses packing dan surat jalan dikelola di `/inventory/sales-deliveries` (input resi oleh Gudang atau Sales sesuai pengaturan `gudang_handles_shipping`). Pada **Mode Solo**, eksekusi penyiapan/kirim dapat langsung dilakukan dari detail SO atau Kokpit Usaha.

### 4. Pencatatan Pembayaran & Validasi Finance
- Pembayaran pelanggan (DP, cicilan, maupun pelunasan) dapat dicatat kapan saja sejak SO dibuat hingga setelah barang terkirim melalui modal **Pembayaran SO** atau `/finance/receivables`.
- Nominal **Tervalidasi (`verified`)** dan **Pending Verifikasi (`pending`)** dipisahkan secara jelas.
- Pada **Mode Solo** (atau saat `require_finance_approval = OFF`), pembayaran langsung tervalidasi otomatis masuk ke kas dan Buku Besar. Pada **Mode Tim** dengan validasi aktif, Finance memverifikasi bukti transfer di **Validasi Transaksi** (`/finance/inbox`) sebelum status pembayaran SO berubah menjadi `DP / Sebagian` atau `Lunas`.
