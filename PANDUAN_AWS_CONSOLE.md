# Panduan Lengkap Pengerjaan Proyek di AWS Management Console (AWS Learner Lab)

Panduan ini disusun langkah demi langkah untuk membangun dan mengintegrasikan **Amazon VPC**, **Amazon EC2**, dan **Amazon RDS** pada lingkungan **AWS Academy Learner Lab** untuk menjalankan aplikasi **Pendaftaran Lomba Mobile Legends**.

---

## Ketentuan Penting AWS Learner Lab

Sebelum memulai, perhatikan batasan lingkungan AWS Academy Learner Lab agar tidak terkena *permission denied* atau kredit cepat habis:
1. **Region wajib**: Gunakan **US East (N. Virginia) `us-east-1`** (default Learner Lab).
2. **Tipe Instance**: Gunakan **`t2.micro` / `t3.micro`** untuk EC2 dan **`db.t3.micro`** (Template **Free tier**, **Single-AZ**) untuk RDS. Jangan mengaktifkan Multi-AZ atau NAT Gateway.
3. **Sesi 4 Jam**: Saat waktu lab habis atau Anda menekan *End Lab*, instance EC2 berhenti dan **Public IPv4 EC2 akan berubah** saat Lab dimulai kembali (namun data di EC2 dan RDS tetap tersimpan).
4. **IAM Role**: Jangan membuat IAM Role baru (dibatasi oleh Learner Lab). Proyek ini menggunakan koneksi jaringan VPC + username/password database sehingga tidak memerlukan IAM Role tambahan.

---

## Tahap 0: Menjalankan AWS Learner Lab

1. Login ke portal **AWS Academy / Canvas**, buka kelas Anda, lalu masuk ke menu **Modules** &rarr; **AWS Academy Learner Lab**.
2. Klik tombol **Start Lab** di pojok kanan atas dan tunggu beberapa menit hingga indikator bulat di sebelah tulisan **AWS** berubah dari kuning menjadi **hijau**.
3. Klik tulisan **AWS** (dengan ikon titik hijau) untuk membuka **AWS Management Console** di tab baru.
4. Di pojok kanan atas AWS Console, pastikan Region terpilih adalah **US East (N. Virginia) `us-east-1`**.

---

## Tahap 1: Membuat Arsitektur Jaringan (Amazon VPC)

Kita akan membuat VPC khusus bernama `mlbb-vpc` beserta **2 Public Subnet** (untuk EC2) dan **2 Private Subnet** (wajib minimal 2 AZ berbeda untuk *DB Subnet Group* Amazon RDS).

### 1.1 Membuat VPC
1. Di kolom pencarian atas AWS Console, ketik **`VPC`** lalu buka layanan **VPC**.
2. Di menu kiri, pilih **Your VPCs**, lalu klik **Create VPC**.
3. Pilih **VPC only**, lalu isi:
   - **Name tag**: `mlbb-vpc`
   - **IPv4 CIDR block**: **IPv4 CIDR manual input** &rarr; isi `10.0.0.0/16`
   - **IPv6 CIDR block**: `No IPv6 CIDR block`
   - **Tenancy**: `Default`
4. Klik **Create VPC**.

### 1.2 Membuat 4 Subnet (2 Public & 2 Private)
Di menu kiri pilih **Subnets** &rarr; klik **Create subnet**, pilih **VPC ID** = `mlbb-vpc`, lalu buat ke-4 subnet berikut (Anda bisa klik **Add new subnet** untuk membuat keempatnya sekaligus):

| Nama Subnet | Availability Zone | IPv4 VPC CIDR | IPv4 Subnet CIDR | Fungsi |
| :--- | :--- | :--- | :--- | :--- |
| `mlbb-public-subnet-1` | `us-east-1a` | `10.0.0.0/16` | `10.0.1.0/24` | Web Server EC2 |
| `mlbb-public-subnet-2` | `us-east-1b` | `10.0.0.0/16` | `10.0.2.0/24` | Cadangan Public AZ-b |
| `mlbb-private-subnet-1` | `us-east-1a` | `10.0.0.0/16` | `10.0.10.0/24` | Database RDS (AZ-a) |
| `mlbb-private-subnet-2` | `us-east-1b` | `10.0.0.0/16` | `10.0.11.0/24` | Database RDS (AZ-b) |

Klik **Create subnet** setelah keempatnya terisi.

#### Mengaktifkan Auto-assign Public IP pada Public Subnet
1. Centang `mlbb-public-subnet-1`.
2. Klik **Actions** (kanan atas) &rarr; **Edit subnet settings**.
3. Centang **Enable auto-assign public IPv4 address**.
4. Klik **Save**.
5. *(Ulangi langkah 1–4 untuk `mlbb-public-subnet-2` jika diperlukan).*

### 1.3 Membuat & Menghubungkan Internet Gateway (IGW)
1. Di menu kiri VPC, pilih **Internet gateways** &rarr; klik **Create internet gateway**.
2. **Name tag**: `mlbb-igw` &rarr; klik **Create internet gateway**.
3. Setelah berhasil dibuat, klik tombol **Attach to a VPC** (atau menu **Actions** &rarr; **Attach to VPC**).
4. Pilih **Available VPCs**: `mlbb-vpc` &rarr; klik **Attach internet gateway**.

### 1.4 Mengatur Route Table (Public & Private)

#### A. Public Route Table
1. Di menu kiri VPC, pilih **Route tables** &rarr; klik **Create route table**.
2. **Name**: `mlbb-public-rt`, **VPC**: `mlbb-vpc` &rarr; klik **Create route table**.
3. Masuk ke detail `mlbb-public-rt`, buka tab **Routes** &rarr; klik **Edit routes**.
4. Klik **Add route**:
   - **Destination**: `0.0.0.0/0`
   - **Target**: pilih **Internet Gateway** &rarr; pilih `mlbb-igw`
5. Klik **Save changes**.
6. Buka tab **Subnet associations** &rarr; di bagian *Explicit subnet associations*, klik **Edit subnet associations**.
7. Centang **`mlbb-public-subnet-1`** dan **`mlbb-public-subnet-2`** &rarr; klik **Save associations**.

#### B. Private Route Table
1. Klik **Create route table** lagi.
2. **Name**: `mlbb-private-rt`, **VPC**: `mlbb-vpc` &rarr; klik **Create route table**.
3. Di tab **Routes**, biarkan hanya route `10.0.0.0/16 -> local` (jangan ditambahkan Internet Gateway agar tetap terisolasi).
4. Buka tab **Subnet associations** &rarr; **Edit subnet associations**.
5. Centang **`mlbb-private-subnet-1`** dan **`mlbb-private-subnet-2`** &rarr; klik **Save associations**.

---

## Tahap 2: Membuat Security Group (Firewall EC2 & RDS)

Prinsip keamanan: **EC2** boleh diakses dari internet (HTTP 80 & SSH 22), sedangkan **RDS** hanya boleh diakses dari **EC2** pada port MySQL `3306`.

### 2.1 Security Group untuk Web Server (`mlbb-ec2-sg`)
1. Di menu kiri VPC (bagian *Security*), pilih **Security groups** &rarr; klik **Create security group**.
2. Isi detail dasar:
   - **Security group name**: `mlbb-ec2-sg`
   - **Description**: `Allow HTTP and SSH for MLBB Web Server`
   - **VPC**: pilih `mlbb-vpc`
3. Pada **Inbound rules**, tambahkan 2 aturan:
   - Rule 1: **Type** = `HTTP`, **Port** = `80`, **Source** = `Anywhere-IPv4` (`0.0.0.0/0`)
   - Rule 2: **Type** = `SSH`, **Port** = `22`, **Source** = `Anywhere-IPv4` (`0.0.0.0/0`) *(disarankan `0.0.0.0/0` selama lab agar fitur EC2 Instance Connect di browser dapat terhubung; atau pilih `My IP` jika memakai SSH lokal)*
4. Biarkan **Outbound rules** default (`All traffic -> 0.0.0.0/0`).
5. Klik **Create security group**.

### 2.2 Security Group untuk Database RDS (`mlbb-rds-sg`)
1. Klik **Create security group** lagi.
2. Isi detail dasar:
   - **Security group name**: `mlbb-rds-sg`
   - **Description**: `Allow MySQL 3306 only from mlbb-ec2-sg`
   - **VPC**: pilih `mlbb-vpc`
3. Pada **Inbound rules**, klik **Add rule**:
   - **Type**: `MYSQL/Aurora` (otomatis TCP port `3306`)
   - **Source**: Pilih **Custom**, lalu klik kotak pencarian di sebelahnya dan ketik/pilih Security Group **`mlbb-ec2-sg`** (berawalan `sg-...`).
   > **Penting:** Jangan mengisi `0.0.0.0/0` pada Security Group RDS! Mengarahkan Source ke `mlbb-ec2-sg` membuktikan integrasi keamanan antar-tier di dalam VPC.
4. Klik **Create security group**.

---

## Tahap 3: Membuat Database (Amazon RDS MySQL)

### 3.1 Membuat DB Subnet Group
1. Di kolom pencarian atas AWS Console, ketik **`RDS`** lalu buka layanan **RDS**.
2. Di menu kiri, pilih **Subnet groups** &rarr; klik **Create DB subnet group**.
3. Isi formulir:
   - **Name**: `mlbb-db-subnet-group`
   - **Description**: `Private subnets for MLBB RDS`
   - **VPC**: pilih `mlbb-vpc`
4. Di bagian **Add subnets**:
   - **Availability Zones**: centang **`us-east-1a`** dan **`us-east-1b`**
   - **Subnets**: centang **`10.0.10.0/24`** (`mlbb-private-subnet-1`) dan **`10.0.11.0/24`** (`mlbb-private-subnet-2`)
5. Klik **Create**.

### 3.2 Membuat Instance Database RDS
1. Di menu kiri RDS, pilih **Databases** &rarr; klik **Create database**.
2. **Choose a database creation method**: `Standard create`.
3. **Engine options**:
   - **Engine type**: `MySQL`
   - **Engine Version**: pilih default MySQL 8.0.x (misal `MySQL 8.0.xx`)
4. **Templates**: pilih **`Free tier`** *(sangat penting di Learner Lab agar tidak gagal atau boros kredit)*.
5. **Settings**:
   - **DB instance identifier**: `mlbb-rds-db`
   - **Master username**: `admin`
   - **Credentials management**: `Self managed`
   - **Master password** & **Confirm password**: isi password yang kuat dan catat baik-baik (contoh: `MlbbCloud2026!`, hindari karakter `@`, `/`, `"` agar tidak menyulitkan di file `.env`).
6. **Instance configuration**: pastikan `db.t3.micro` (atau `db.t4g.micro`).
7. **Storage**: `General Purpose SSD (gp2/gp3)`, **Allocated storage**: `20` GiB. *(Boleh matikan centang "Enable storage autoscaling" agar hemat).*
8. **Connectivity**:
   - **Compute resource**: `Don't connect to an EC2 compute resource` (kita hubungkan manual via Security Group yang sudah disiapkan).
   - **Virtual private cloud (VPC)**: pilih `mlbb-vpc`
   - **DB subnet group**: pilih `mlbb-db-subnet-group`
   - **Public access**: pilih **`No`** *(RDS berada di Private Subnet, aman dari internet)*.
   - **VPC security group (firewall)**: pilih **Choose existing**, hapus `default`, lalu pilih **`mlbb-rds-sg`**.
9. Buka bagian **Additional configuration** (di bawah):
   - **Initial database name**: `db_mlbb`
10. Klik **Create database**.
11. Tunggu sekitar **5–10 menit** sampai status database berubah dari *Creating* menjadi **`Available`**.
12. Klik nama database **`mlbb-rds-db`**, lalu pada tab **Connectivity & security**, **salin dan catat nilai `Endpoint`** (contoh: `mlbb-rds-db.c123abc456.us-east-1.rds.amazonaws.com`).

---

## Tahap 4: Membuat Server Web (Amazon EC2)

1. Di kolom pencarian atas AWS Console, ketik **`EC2`** lalu buka layanan **EC2**.
2. Di menu kiri pilih **Instances**, lalu klik **Launch instances**.
3. **Name and tags**:
   - **Name**: `mlbb-web-server`
4. **Application and OS Images (Amazon Machine Image)**:
   - Pilih **Amazon Linux** &rarr; **Amazon Linux 2023 AMI** (64-bit x86).
5. **Instance type**: pilih **`t2.micro`** (atau **`t3.micro`**).
6. **Key pair (login)**:
   - Anda dapat memilih **`vockey`** (key pair bawaan AWS Learner Lab yang bisa diunduh dari portal Vocareum tombol *AWS Details* &rarr; *Download PEM*), **ATAU** klik **Create new key pair** &rarr; beri nama `mlbb-key` (format `.pem`) &rarr; unduh filenya.
7. **Network settings** &rarr; klik tombol **Edit**:
   - **VPC**: pilih `mlbb-vpc`
   - **Subnet**: pilih **`mlbb-public-subnet-1`** (`10.0.1.0/24`)
   - **Auto-assign public IP**: pilih **`Enable`**
   - **Firewall (security groups)**: pilih **Select existing security group**, lalu pilih **`mlbb-ec2-sg`**.
8. Biarkan **Configure storage** default (`8 GiB gp3`).
9. Klik **Launch instance**.
10. Klik **View all instances**, tunggu hingga **Instance state** = `Running` dan **Status check** = `2/2 checks passed`.
11. Klik instance `mlbb-web-server`, lalu catat **Public IPv4 address** (contoh: `54.123.45.67`).

---

## Tahap 5: Instalasi Web Server & Deploy Aplikasi di EC2

### 5.1 Masuk ke Terminal EC2
Cara paling mudah tanpa aplikasi tambahan:
1. Pada halaman detail instance `mlbb-web-server`, klik tombol **Connect** di kanan atas.
2. Pilih tab **EC2 Instance Connect**.
3. Biarkan **Username** = `ec2-user`, lalu klik **Connect**. Terminal Linux akan terbuka di tab browser baru.

*(Alternatif dari Windows PowerShell/CMD jika memakai file `.pem`: `ssh -i path\ke\vockey.pem ec2-user@<PUBLIC_IP_EC2>`).*

### 5.2 Install Apache Web Server & PHP
Jalankan perintah berikut di terminal EC2:

```bash
sudo dnf update -y
sudo dnf install -y httpd php php-mysqlnd php-json unzip
sudo systemctl start httpd
sudo systemctl enable httpd
```

Pastikan Apache berjalan:
```bash
sudo systemctl status httpd
```
*(Tekan `q` untuk keluar dari status).* Coba akses `http://<PUBLIC_IP_EC2>` di browser; jika muncul halaman "It works!" atau test page Apache, berarti VPC + IGW + EC2 + Security Group sudah berhasil!

### 5.3 Upload Kode Aplikasi ke EC2
Pilih salah satu cara berikut untuk memindahkan folder `app/` dari komputer Anda ke `/var/www/html/` di EC2:

#### Cara A: Menggunakan SCP dari Terminal Windows (PowerShell)
Buka PowerShell di komputer Anda (di dalam folder proyek `e:\2026\Materi\cloud computing\soal_uas`), lalu jalankan (ganti path key `.pem` dan IP EC2 Anda):

```powershell
scp -i "C:\lokasi\vockey.pem" -r .\app\* ec2-user@<PUBLIC_IP_EC2>:/tmp/mlbb-app/
```

*(Jika folder `/tmp/mlbb-app` belum ada, buat dulu di terminal EC2 dengan `mkdir -p /tmp/mlbb-app` sebelum menjalankan `scp`.)*

Setelah upload selesai, kembali ke terminal **EC2** dan salin ke `/var/www/html/`:
```bash
sudo rm -rf /var/www/html/*
sudo cp -r /tmp/mlbb-app/* /var/www/html/
sudo cp /tmp/mlbb-app/.htaccess /var/www/html/ 2>/dev/null || true
sudo chown -R apache:apache /var/www/html
```

#### Cara B: Menggunakan Git (Jika Kode Di-push ke GitHub)
Di terminal EC2:
```bash
sudo dnf install -y git
git clone https://github.com/<username>/<repo-anda>.git /tmp/mlbb-repo
sudo rm -rf /var/www/html/*
sudo cp -r /tmp/mlbb-repo/app/. /var/www/html/
sudo chown -R apache:apache /var/www/html
```

### 5.4 Konfigurasi Koneksi Amazon RDS (`/var/www/.env`)
Kita menaruh file `.env` di `/var/www/.env` (satu level di atas `html/`) agar kredensial database **tidak pernah bisa diakses langsung melalui URL browser**.

Di terminal EC2, jalankan perintah berikut (ganti `DB_HOST` dengan **Endpoint RDS** Anda dan `DB_PASS` dengan password RDS Anda):

```bash
sudo tee /var/www/.env > /dev/null <<'EOF'
DB_HOST=mlbb-rds-db.xxxxxxxxxxxx.us-east-1.rds.amazonaws.com
DB_PORT=3306
DB_NAME=db_mlbb
DB_USER=admin
DB_PASS=MlbbCloud2026!
MAX_TEAMS=32
EOF

sudo chown root:apache /var/www/.env
sudo chmod 640 /var/www/.env
sudo systemctl restart httpd
```

> **Catatan:** Aplikasi sudah dilengkapi fitur *auto-migration*. Saat halaman web pertama kali dibuka, `config/database.php` otomatis membuat database `db_mlbb` (jika belum ada) dan tabel `teams` di Amazon RDS.

*(Opsional) Jika ingin menguji koneksi langsung dari terminal EC2 ke RDS menggunakan MariaDB/MySQL client:*
```bash
sudo dnf install -y mariadb105
mysql -h <ENDPOINT_RDS_ANDA> -u admin -p
```
Masukkan password RDS Anda. Jika berhasil masuk ke prompt `MySQL [(none)]>`, ketik `SHOW DATABASES;` lalu `exit;`.

---

## Tahap 6: Pengujian & Verifikasi Integrasi

1. Buka browser dan akses:
   ```text
   http://<PUBLIC_IP_EC2>/
   ```
2. **Verifikasi Status Bar AWS (Bagian Atas Halaman)**:
   - Pill **EC2** menampilkan `Instance ID` (`i-...`), `Private IP` (`10.0.1.x`), dan `AZ` (`us-east-1a`).
   - Pill **RDS MySQL** berwarna **hijau** dengan tulisan `Connected (mlbb-rds-db.... • v8.0.xx)`.
3. **Uji Fungsionalitas Aplikasi (CRUD ke RDS)**:
   - Klik tombol **+ Tambah Tim Demo** atau isi **Formulir Pendaftaran Tim** secara manual (Nama Tim, Tag Squad, Kapten, 5 Pemain Inti), lalu klik **Daftarkan Tim Sekarang**.
   - Pastikan tim muncul di **Daftar Tim Terdaftar** dan angka **Total Tim / Sisa Slot** bertambah/berkurang.
   - Uji tombol **Roster** (untuk melihat modal detail ke-5 pemain), tombol **Verifikasi** (mengubah status `Pending` &rarr; `Terverifikasi`), fitur **Filter/Pencarian**, dan tombol **Hapus**.
4. **Verifikasi Isolasi Jaringan (Bukti Keamanan VPC)**:
   - Coba akses/ping Endpoint RDS dari laptop lokal Anda (atau cek pada detail RDS di Console bahwa **Publicly accessible** = `No`). Koneksi dari luar VPC harus ditolak/timeout, sedangkan aplikasi di EC2 tetap berjalan lancar karena berada di VPC yang sama dan diizinkan oleh `mlbb-rds-sg`.

---

## Troubleshooting Umum di AWS Learner Lab

| Masalah | Penyebab Umum | Solusi |
| :--- | :--- | :--- |
| Browser *Connection Timed Out* saat buka IP EC2 | EC2 tidak punya Public IP, atau memakai `https://` bukan `http://`, atau `mlbb-ec2-sg` belum buka port 80, atau `mlbb-public-rt` belum terhubung ke `mlbb-igw`. | Pastikan akses pakai `http://<PUBLIC_IP>` (bukan `https`), cek Inbound rule port `80` di `mlbb-ec2-sg`, dan cek Route `0.0.0.0/0 -> igw` pada `mlbb-public-rt`. |
| Status RDS di aplikasi **Disconnected** (`Connection timed out`) | Security Group `mlbb-rds-sg` salah Source (misal lupa mengarahkan ke `mlbb-ec2-sg`), atau RDS masih berstatus `Creating`. | Pastikan status RDS di Console sudah `Available`, dan Inbound rule TCP `3306` di `mlbb-rds-sg` memiliki Source `mlbb-ec2-sg`. |
| Status RDS **Disconnected** (`Access denied for user`) | `DB_HOST`, `DB_USER`, atau `DB_PASS` di `/var/www/.env` salah ketik. | Periksa ulang isi `/var/www/.env` dengan `sudo cat /var/www/.env` lalu `sudo systemctl restart httpd`. |
| Tidak bisa `EC2 Instance Connect` | Security Group `mlbb-ec2-sg` membatasi port 22 hanya ke IP tertentu atau belum dibuka. | Untuk keperluan lab, ubah sementara Inbound SSH port `22` menjadi `0.0.0.0/0` pada `mlbb-ec2-sg`. |
| Halaman blank / HTTP 500 | Ekstensi `php-mysqlnd` (PDO MySQL) belum terpasang atau ada error permission. | Jalankan `sudo dnf install -y php-mysqlnd && sudo systemctl restart httpd` dan cek log di `sudo tail -n 30 /var/log/httpd/error_log`. |
| Web tidak bisa diakses setelah Lab di-start ulang | Public IPv4 EC2 berubah setiap kali Lab di-stop dan di-start ulang. | Cek kembali **Public IPv4 address** terbaru di menu **EC2 &rarr; Instances** dan perbarui URL di browser. |
