
#!/usr/bin/env bash

set -euo pipefail



BACKUP_DIR="/home/hamid/kos-harmoni-cloud/backups"

DATE_TAG="$(date +'%Y%m%d_%H%M%S')"

OUT_FILE="$BACKUP_DIR/kos_harmoni_db_${DATE_TAG}.sql.gz"



mkdir -p "$BACKUP_DIR"



sudo docker exec kh_mysql mysqldump -uroot -prootpassword --single-transaction --routines --triggers kos_harmoni_db | gzip > "$OUT_FILE"



find "$BACKUP_DIR" -type f -name "kos_harmoni_db_*.sql.gz" -mtime +7 -delete



echo "Backup berhasil dibuat: $OUT_FILE"

ls -lh "$OUT_FILE"

