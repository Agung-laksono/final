# 💰 Arus Kas & Keuangan (Finance Flow)

Dokumen ini merangkum pergerakan uang di dalam sistem — mulai dari piutang penjualan (`Sales`), pengajuan & hutang pembelian/jasa maklon (`Purchase` & `Production`), hingga pencatatan Buku Besar (`General Ledger`).

## Diagram Arus Uang

```mermaid
graph TD
    classDef finance fill:#9333ea,stroke:#7e22ce,stroke-width:2px,color:#fff
    classDef sales fill:#ea580c,stroke:#c2410c,stroke-width:2px,color:#fff
    classDef purchase fill:#059669,stroke:#047857,stroke-width:2px,color:#fff
    classDef database fill:#1e293b,stroke:#0f172a,stroke-width:2px,color:#fff

    subgraph Pemicu [Sumber Transaksi]
        S1["Pembayaran Pelanggan (Sales / Piutang)"]:::sales
        P1["Pengajuan & Tagihan PO Pembelian / SPK Maklon"]:::purchase
    end

    subgraph Modul_Finance [Sistem Finance]
        F1["Validasi Transaksi / Inbox Keuangan<br>(Mode Tim / Finance Delegated)"]:::finance
        F2["Hutang Pembelian / Payables<br>(Review Pengajuan & Bayar Vendor)"]:::finance
        F3["Piutang / Receivables & Mutasi Kas"]:::finance
        F4["Buku Besar & Jurnal (Ledger)"]:::finance
    end

    DB[("Saldo Akun Kas/Bank & Laporan")]:::database

    S1 -- "Mode Tim (Validasi ON)" --> F1
    F1 -- "Disetujui" --> F4
    S1 -- "Mode Solo / Auto-Verified" --> F4

    P1 --> F2
    F2 -- "Bayar Vendor" --> F4
    P1 -. "Bayar Langsung (Khusus Mode Solo / +1 Owner)" .-> F4

    F3 --> F4
    F4 --> DB
```

---

## Penjelasan Fase

### 1. Uang Masuk (Piutang / *Account Receivables*)
- Pembayaran pelanggan (DP, cicilan, maupun lunas) dapat dicatat dari modal detail/pembayaran **Sales Order** (`/sales/orders`) atau melalui menu **Piutang** (`/finance/receivables`).
- Sistem selalu memisahkan ringkasan pembayaran menjadi **Tervalidasi (`verified`)**, **Pending Verifikasi (`pending`)**, dan **Ditolak (`rejected`)** sehingga nominal yang belum dicek tidak langsung dianggap lunas.
- **Mode Tim (`delegated_finance = true` & `require_finance_approval = ON`)**: Pembayaran berstatus `pending` dan masuk ke **Validasi Transaksi** (`/finance/inbox`). Setelah Finance menekan validasi, saldo rekening tujuan bertambah, transaksi masuk Buku Besar, dan status pembayaran SO berubah menjadi `DP / Sebagian` atau `Lunas` (jika total tervalidasi >= tagihan).
- **Mode Solo (atau `require_finance_approval = OFF`)**: Pembayaran langsung berstatus `verified` dan otomatis tercatat ke akun kas & Buku Besar tanpa antrean Inbox.

### 2. Pengajuan & Hutang Usaha (*Account Payables* — `/finance/payables`)
- **Review Pengajuan (`Menunggu ACC`)**: Jika `require_purchase_approval = ON`, PO Pembelian maupun SPK Jasa/Maklon (`GUNJAS-*`) masuk ke kolom `Menunggu ACC` di `/finance/payables`. Modal review menampilkan tampilan terpisah antara:
  - **PO Pembelian**: daftar barang, harga beli, ongkos kirim, diskon global, pajak/PPN, dan tenggat vendor (`Setujui PO` / `Tolak PO`).
  - **SPK Produksi / Maklon**: pekerjaan vendor, daftar Work Order (`PROD-*`) & fase produksi terkait, serta total biaya jasa (`Setujui SPK` / `Tolak SPK`).
- **Pembayaran Tagihan Vendor**:
  - **Mode Tim**: Seluruh pembayaran tagihan PO & SPK Maklon dilakukan Finance melalui `/finance/payables` (mengecek kecukupan saldo akun sumber dana, mencatat `PurchasePayment` berstatus `verified`, dan otomatis memotong saldo akun + mencatat pengeluaran ke Buku Besar).
  - **Mode Solo & `+1` (jika area Finance belum didelegasikan)**: Owner/Manager juga dapat langsung mengklik tombol **Bayar** di modal detail PO (`/purchase/orders`) atau tab **Pembayaran & Keuangan** di modal SPK Maklon (`/production/orders`).

### 3. Mutasi Internal & Buku Besar (`/finance/ledger` & `/finance/transfers`)
- Seluruh pemasukan, pengeluaran, serta **Mutasi Internal** antar rekening kas/bank (saat area Finance didelegasikan) langsung memperbarui saldo rekening pada **Akun Keuangan** (`/finance/accounts`) dan terekam pada **Buku Besar** (`/finance/ledger`) beserta kategorinya (`/finance/categories`).
