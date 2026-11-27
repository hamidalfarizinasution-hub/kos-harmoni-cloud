# Kos Harmoni Cloud

Aplikasi web manajemen hunian & reservasi kos berbasis kontainer Docker yang di-deploy pada Virtual Machine (VM) Ubuntu di VMware sebagai simulasi infrastruktur Cloud Computing.

## Arsitektur & Komponen
- **VM & Skalabilitas:** Ubuntu VM di VMware (`192.168.129.131`) dengan strategi **Vertical Scaling** (penambahan vCPU/RAM VM) karena beban kerja terpusat pada satu node simulasi cloud yang ringkas, mudah dikelola, dan efisien untuk kebutuhan kampus.
- **Kontainerisasi (`docker-compose.yml`):**
  - `kh_web`: Aplikasi web (`app/Dockerfile`, `app/index.php`).
  - `kh_proxysql`: Database proxy / load balancing (`proxysql/proxysql.cnf`) ke backend MySQL.
  - `kh_mysql`: Database relasional MySQL.
  - `kh_monitoring`: Pemantauan resource server (CPU, memori, disk, dan status layanan).
- **Backup & Restore (`backup_db.sh`):** Backup otomatis terjadwal melalui cron (`0 2 * * *`) dengan kompresi `.sql.gz`, kebijakan retensi 7 hari, dan prosedur restore database.

## Cara Menjalankan
```bash
docker compose up -d
docker compose ps
