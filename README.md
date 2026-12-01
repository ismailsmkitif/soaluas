# Portal Pendaftaran Lomba Mobile Legends (AWS VPC + EC2 + RDS)

Proyek aplikasi web sederhana untuk **pendaftaran turnamen Mobile Legends: Bang Bang (5v5)** yang dirancang khusus untuk di-deploy pada lingkungan **AWS Academy Learner Lab** menggunakan **AWS Management Console**.

## Arsitektur Sistem

Aplikasi ini mengintegrasikan tiga layanan inti AWS dalam satu jaringan terisolasi (**VPC**):

```text
Internet (User Browser)
        │
        ▼  HTTP (Port 80) / SSH (Port 22)
┌─────────────────────────────────────────────────────────────┐
│  VPC: mlbb-vpc (10.0.0.0/16) — Region: us-east-1            │
│                                                             │
│  ┌─ Public Subnet 1 (10.0.1.0/24 | us-east-1a) ──────────┐  │
│  │  Internet Gateway (mlbb-igw) ◄──► Route Table Public  │  │
│  │                                                       │  │
│  │  [Amazon EC2: mlbb-web-server]                        │  │
│  │   - OS: Amazon Linux 2023 (t2.micro / t3.micro)       │  │
│  │   - Stack: Apache (httpd) + PHP + PDO MySQL           │  │
│  │   - Security Group: mlbb-ec2-sg (80, 22)              │  │
│  └───────────────────────────┬───────────────────────────┘  │
│                              │ MySQL TCP 3306               │
│                              ▼ (Hanya dari mlbb-ec2-sg)     │
│  ┌─ Private Subnet 1 & 2 (us-east-1a & us-east-1b) ──────┐  │
│  │   10.0.10.0/24 & 10.0.11.0/24 (Tanpa Internet Gateway)│  │
│  │                                                       │  │
│  │  [Amazon RDS: mlbb-rds-db (MySQL 8.0)]                │  │
│  │   - Public Access: No                                 │  │
│  │   - Security Group: mlbb-rds-sg (3306 <- mlbb-ec2-sg) │  │
│  └───────────────────────────────────────────────────────┘  │
└─────────────────────────────────────────────────────────────┘
```

## Fitur Aplikasi

- **Status Infrastruktur Real-Time**: Menampilkan `Instance ID`, `Private IP`, dan `Availability Zone` EC2 (via IMDSv2) serta status koneksi ke **Amazon RDS MySQL**.
- **Pendaftaran Tim 5v5**: Input Nama Tim, Tag Squad, Kapten (Nama, WhatsApp, Email), Rata-rata Tier Rank, 5 Pemain Inti + 1 Cadangan.
- **Auto-Migration Database**: Tabel `teams` pada database `db_mlbb` dibuat otomatis saat pertama kali aplikasi terhubung ke RDS.
- **Manajemen Peserta (CRUD)**: Lihat daftar tim, pencarian & filter berdasarkan tier/status, modal detail roster, ubah status verifikasi (`Pending` / `Terverifikasi`), dan hapus pendaftaran.

## Struktur Folder

```text
soal_uas/
├── README.md                     # Ringkasan proyek & arsitektur
├── PANDUAN_AWS_CONSOLE.md        # Panduan lengkap langkah demi langkah di AWS Learner Lab
└── app/                          # Kode sumber aplikasi web (PHP + MySQL PDO)
    ├── .env.example              # Template konfigurasi koneksi Amazon RDS
    ├── .htaccess                 # Proteksi akses HTTP ke file .env dan .sql
    ├── index.php                 # Halaman utama & handler CRUD
    ├── assets/
    │   ├── style.css             # Tema Esports Mobile Legends responsif
    │   └── app.js                # Interaksi modal detail roster
    ├── config/
    │   ├── config.php            # Loader konfigurasi .env
    │   ├── database.php          # Koneksi PDO ke RDS & auto-create tabel
    │   └── aws_meta.php          # Pembaca metadata EC2 (IMDSv2)
    └── database/
        └── schema.sql            # Skema SQL manual (opsional)
```

## Cara Memulai

Ikuti panduan lengkap langkah demi langkah di **[PANDUAN_AWS_CONSOLE.md](./PANDUAN_AWS_CONSOLE.md)**.

# soaluas
