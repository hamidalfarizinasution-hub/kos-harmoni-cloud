<?php
$host = getenv('DB_HOST') ?: 'kh_proxysql';
$port = (int)(getenv('DB_PORT') ?: 6033);
$db   = getenv('DB_NAME') ?: 'kos_harmoni';
$user = getenv('DB_USER') ?: 'app_user';
$pass = getenv('DB_PASS') ?: 'app_pass';

$mysqli = @new mysqli($host, $user, $pass, $db, $port);
if ($mysqli->connect_errno) {
    die("Koneksi database gagal: " . htmlspecialchars($mysqli->connect_error));
}

$mysqli->query("CREATE TABLE IF NOT EXISTS kamar (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nomor_kamar VARCHAR(20) NOT NULL DEFAULT '',
    tipe_kamar VARCHAR(50) NOT NULL DEFAULT 'Standard',
    harga INT NOT NULL DEFAULT 0,
    status ENUM('Tersedia','Terisi') NOT NULL DEFAULT 'Tersedia',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

$mysqli->query("CREATE TABLE IF NOT EXISTS reservasi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kamar_id INT NOT NULL DEFAULT 0,
    nama_penghuni VARCHAR(100) NOT NULL DEFAULT '',
    tanggal_masuk DATE NULL,
    status ENUM('Aktif','Selesai','Batal') NOT NULL DEFAULT 'Aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");

// Baca struktur kolom tabel kamar & reservasi secara dinamis
$kamar_cols = [];
if ($res_cols = $mysqli->query("SHOW COLUMNS FROM kamar")) {
    while ($c = $res_cols->fetch_assoc()) {
        $kamar_cols[$c['Field']] = $c;
    }
}

$res_table_cols = [];
if ($r_cols = $mysqli->query("SHOW COLUMNS FROM reservasi")) {
    while ($c = $r_cols->fetch_assoc()) {
        $res_table_cols[$c['Field']] = $c;
    }
}

$has_stat = isset($kamar_cols['status']);
$has_res_stat = isset($res_table_cols['status']);

$pesan = '';

// 1. Tambah Kamar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_kamar'])) {
    $nomor  = strtoupper(trim($_POST['nomor_kamar'] ?? ''));
    $tipe   = trim($_POST['tipe_kamar'] ?? '');
    if ($tipe === '') {
        $tipe = 'Standard';
    }
    $harga  = (int)($_POST['harga'] ?? 0);
    $status = in_array($_POST['status'] ?? '', ['Tersedia', 'Terisi'], true) ? $_POST['status'] : 'Tersedia';

    if ($nomor !== '' && $harga > 0) {
        $insert_data = [];

        foreach ($kamar_cols as $col_name => $col_info) {
            if (strpos((string)($col_info['Extra'] ?? ''), 'auto_increment') !== false) {
                continue;
            }
            $default_val = $col_info['Default'] ?? null;
            $is_nullable = (($col_info['Null'] ?? 'NO') === 'YES');

            if (in_array($col_name, ['nomor_kamar', 'kode_kamar', 'nama_kamar'], true)) {
                $insert_data[$col_name] = $nomor;
            } elseif (in_array($col_name, ['tipe_kamar', 'tipe', 'jenis_kamar'], true)) {
                $insert_data[$col_name] = $tipe;
            } elseif (in_array($col_name, ['harga', 'harga_bulanan', 'tarif', 'tarif_bulanan'], true)) {
                $insert_data[$col_name] = $harga;
            } elseif ($col_name === 'status') {
                $insert_data[$col_name] = $status;
            } elseif (!$is_nullable && $default_val === null) {
                $type_str = strtolower((string)($col_info['Type'] ?? ''));
                if (preg_match('/int|decimal|float|double/', $type_str)) {
                    $insert_data[$col_name] = 0;
                } elseif (strpos($type_str, 'date') !== false) {
                    $insert_data[$col_name] = date('Y-m-d');
                } else {
                    $insert_data[$col_name] = '-';
                }
            }
        }

        if (!empty($insert_data)) {
            $cols_sql = implode(', ', array_keys($insert_data));
            $placeholders = implode(', ', array_fill(0, count($insert_data), '?'));
            $types = '';
            $params = [];
            foreach ($insert_data as $val) {
                $types .= is_int($val) ? 'i' : 's';
                $params[] = $val;
            }

            $stmt = $mysqli->prepare("INSERT INTO kamar ($cols_sql) VALUES ($placeholders)");
            if ($stmt) {
                if ($types !== '') {
                    $stmt->bind_param($types, ...$params);
                }
                $pesan = $stmt->execute() ? "Kamar berhasil ditambahkan." : "Gagal menambah kamar: " . $stmt->error;
                $stmt->close();
            }
        }
    } else {
        $pesan = "Lengkapi nomor kamar dan harga dengan benar.";
    }
}

// 2. Ubah Status Kamar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_status_kamar']) && $has_stat) {
    $kid = (int)($_POST['kamar_id'] ?? 0);
    $new_st = in_array($_POST['status_baru'] ?? '', ['Tersedia', 'Terisi'], true) ? $_POST['status_baru'] : 'Tersedia';
    if ($kid > 0) {
        $stmt = $mysqli->prepare("UPDATE kamar SET status = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $new_st, $kid);
            $pesan = $stmt->execute() ? "Status kamar diperbarui menjadi $new_st." : "Gagal memperbarui status kamar.";
            $stmt->close();
        }
    }
}

// 3. Hapus Kamar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_kamar'])) {
    $kid = (int)($_POST['kamar_id'] ?? 0);
    if ($kid > 0) {
        $stmt = $mysqli->prepare("DELETE FROM kamar WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $kid);
            $pesan = $stmt->execute() ? "Data kamar berhasil dihapus." : "Gagal menghapus kamar: " . $stmt->error;
            $stmt->close();
        }
    }
}

// 4. Tambah Reservasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_reservasi'])) {
    $kamar_id = (int)($_POST['kamar_id'] ?? 0);
    $nama = trim($_POST['nama_penghuni'] ?? '');
    $tgl = trim($_POST['tanggal_masuk'] ?? '');

    if ($kamar_id > 0 && $nama !== '' && $tgl !== '') {
        $stmt = $mysqli->prepare("INSERT INTO reservasi (kamar_id, nama_penghuni, tanggal_masuk) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("iss", $kamar_id, $nama, $tgl);
            if ($stmt->execute()) {
                if ($has_stat) {
                    $upd = $mysqli->prepare("UPDATE kamar SET status = 'Terisi' WHERE id = ?");
                    if ($upd) {
                        $upd->bind_param("i", $kamar_id);
                        $upd->execute();
                        $upd->close();
                    }
                }
                $pesan = "Reservasi berhasil disimpan.";
            } else {
                $pesan = "Gagal menyimpan reservasi: " . $stmt->error;
            }
            $stmt->close();
        }
    } else {
        $pesan = "Lengkapi data reservasi terlebih dahulu.";
    }
}

// 5. Ubah Status Reservasi (Selesai / Batal / Aktif)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_status_reservasi']) && $has_res_stat) {
    $rid = (int)($_POST['reservasi_id'] ?? 0);
    $kid = (int)($_POST['kamar_id'] ?? 0);
    $new_rst = in_array($_POST['status_res_baru'] ?? '', ['Aktif', 'Selesai', 'Batal'], true) ? $_POST['status_res_baru'] : 'Selesai';
    if ($rid > 0) {
        $stmt = $mysqli->prepare("UPDATE reservasi SET status = ? WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("si", $new_rst, $rid);
            if ($stmt->execute()) {
                if ($has_stat && $kid > 0) {
                    $k_st = ($new_rst === 'Aktif') ? 'Terisi' : 'Tersedia';
                    $upd = $mysqli->prepare("UPDATE kamar SET status = ? WHERE id = ?");
                    if ($upd) {
                        $upd->bind_param("si", $k_st, $kid);
                        $upd->execute();
                        $upd->close();
                    }
                }
                $pesan = "Status reservasi diperbarui menjadi $new_rst.";
            } else {
                $pesan = "Gagal memperbarui status reservasi.";
            }
            $stmt->close();
        }
    }
}

// 6. Hapus Reservasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_reservasi'])) {
    $rid = (int)($_POST['reservasi_id'] ?? 0);
    if ($rid > 0) {
        $stmt = $mysqli->prepare("DELETE FROM reservasi WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $rid);
            $pesan = $stmt->execute() ? "Data reservasi berhasil dihapus." : "Gagal menghapus reservasi.";
            $stmt->close();
        }
    }
}

$kamar = [];
if ($q1 = $mysqli->query("SELECT * FROM kamar ORDER BY id DESC")) {
    $kamar = $q1->fetch_all(MYSQLI_ASSOC);
}

$reservasi = [];
if ($q2 = $mysqli->query("SELECT * FROM reservasi ORDER BY id DESC")) {
    $reservasi = $q2->fetch_all(MYSQLI_ASSOC);
}

$total_kamar = count($kamar);
$tersedia_kamar = 0;
$label_kamar = [];
foreach ($kamar as $km) {
    if (($km['status'] ?? '') === 'Tersedia') {
        $tersedia_kamar++;
    }
    $kid_val = (int)($km['id'] ?? 0);
    $nama_km = $km['nomor_kamar'] ?? ($km['kode_kamar'] ?? ($km['nama_kamar'] ?? ''));
    $label_kamar[$kid_val] = ($nama_km !== '') ? $nama_km : ('Kamar #' . $kid_val);
}

$aktif_res = 0;
foreach ($reservasi as $rv) {
    if (($rv['status'] ?? 'Aktif') === 'Aktif') {
        $aktif_res++;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kos Harmoni Cloud</title>
  <style>
    :root {
      --bg: #f1f5f9;
      --card: #ffffff;
      --text: #0f172a;
      --muted: #64748b;
      --primary: #2563eb;
      --primary-hover: #1d4ed8;
      --border: #e2e8f0;
      --ok-bg: #dcfce7;
      --ok-fg: #166534;
      --warn-bg: #fef3c7;
      --warn-fg: #92400e;
      --danger-bg: #fee2e2;
      --danger-fg: #991b1b;
      --info-bg: #dbeafe;
      --info-fg: #1e40af;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: "Segoe UI", system-ui, -apple-system, sans-serif;
      background: var(--bg);
      color: var(--text);
      line-height: 1.5;
    }
    header {
      background: linear-gradient(135deg, #1e3a8a, #2563eb);
      color: #fff;
      padding: 22px 16px;
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.12);
    }
    .wrap {
      max-width: 1080px;
      margin: 0 auto;
      padding: 0 16px;
    }
    header h1 { margin: 0 0 4px; font-size: 1.7rem; }
    header p { margin: 0; opacity: 0.9; font-size: 0.95rem; }
    .main { padding: 22px 0 48px; }
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
      gap: 14px;
      margin-bottom: 20px;
    }
    .stat-card {
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 16px;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }
    .stat-label { font-size: 0.82rem; color: var(--muted); font-weight: 600; }
    .stat-val { font-size: 1.7rem; font-weight: 700; color: var(--primary); margin-top: 2px; }
    .grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 18px;
      margin-bottom: 20px;
    }
    .card {
      background: var(--card);
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 18px;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
      margin-bottom: 18px;
    }
    .card h2 {
      margin: 0 0 14px;
      font-size: 1.1rem;
      padding-bottom: 8px;
      border-bottom: 1px solid var(--border);
    }
    label { display: block; font-size: 0.85rem; font-weight: 600; margin-bottom: 5px; color: #334155; }
    .card form > input,
    .card form > select,
    .card form > button {
      width: 100%;
      padding: 9px 12px;
      margin-bottom: 12px;
      border-radius: 8px;
      border: 1px solid #cbd5e1;
      font-size: 0.93rem;
      background: #fff;
    }
    input:focus, select:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }
    .card form > button {
      background: var(--primary);
      color: #fff;
      border: none;
      font-weight: 600;
      cursor: pointer;
      margin-bottom: 0;
    }
    .card form > button:hover { background: var(--primary-hover); }
    .msg {
      background: var(--info-bg);
      color: var(--info-fg);
      padding: 11px 14px;
      border-radius: 10px;
      margin-bottom: 18px;
      font-weight: 500;
    }
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; }
    th, td {
      padding: 10px 12px;
      border-bottom: 1px solid var(--border);
      text-align: left;
      font-size: 0.9rem;
      vertical-align: middle;
    }
    th {
      background: #f8fafc;
      font-size: 0.76rem;
      text-transform: uppercase;
      color: #475569;
      letter-spacing: 0.03em;
    }
    .badge {
      display: inline-block;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 0.76rem;
      font-weight: 700;
    }
    .badge-ok { background: var(--ok-bg); color: var(--ok-fg); }
    .badge-warn { background: var(--warn-bg); color: var(--warn-fg); }
    .badge-danger { background: var(--danger-bg); color: var(--danger-fg); }
    .actions { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .inline-form { display: inline-flex; gap: 6px; align-items: center; margin: 0; }
    .inline-form select {
      width: auto;
      padding: 5px 8px;
      margin: 0;
      border-radius: 6px;
      border: 1px solid #cbd5e1;
      font-size: 0.82rem;
    }
    .btn-sm {
      padding: 5px 10px;
      font-size: 0.8rem;
      font-weight: 600;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      color: #fff;
      background: var(--primary);
    }
    .btn-sm:hover { background: var(--primary-hover); }
    .btn-danger { background: #dc2626; }
    .btn-danger:hover { background: #b91c1c; }
    .empty { text-align: center; color: var(--muted); padding: 18px; }
  </style>
</head>
<body>
  <header>
    <div class="wrap">
      <h1>Kos Harmoni Cloud</h1>
      <p>Manajemen Kamar &amp; Reservasi Penghuni</p>
    </div>
  </header>

  <main class="main">
    <div class="wrap">
      <?php if ($pesan !== ''): ?>
        <div class="msg"><?= htmlspecialchars($pesan) ?></div>
      <?php endif; ?>

      <section class="stats">
        <div class="stat-card">
          <div class="stat-label">Total Kamar</div>
          <div class="stat-val"><?= $total_kamar ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Kamar Tersedia</div>
          <div class="stat-val"><?= $tersedia_kamar ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Reservasi Aktif</div>
          <div class="stat-val"><?= $aktif_res ?></div>
        </div>
      </section>

      <section class="grid">
        <div class="card">
          <h2>Tambah Kamar</h2>
          <form method="post">
            <label for="nomor_kamar">Nomor / Kode Kamar</label>
            <input id="nomor_kamar" name="nomor_kamar" placeholder="Contoh: A01" required>

            <label for="tipe_kamar">Tipe Kamar</label>
            <input id="tipe_kamar" name="tipe_kamar" placeholder="Contoh: Standard / AC" value="Standard">

            <label for="harga">Harga per Bulan (Rp)</label>
            <input id="harga" type="number" name="harga" min="1" placeholder="Contoh: 1200000" required>

            <label for="status_kamar">Status Kamar</label>
            <select id="status_kamar" name="status">
              <option value="Tersedia">Tersedia</option>
              <option value="Terisi">Terisi</option>
            </select>

            <button type="submit" name="tambah_kamar">Simpan Kamar</button>
          </form>
        </div>

        <div class="card">
          <h2>Tambah Reservasi</h2>
          <form method="post">
            <label for="kamar_id">Pilih Kamar</label>
            <select id="kamar_id" name="kamar_id" required>
              <option value="">-- Pilih Kamar --</option>
              <?php foreach ($kamar as $km): ?>
                <?php $kid = (int)($km['id'] ?? 0); ?>
                <option value="<?= $kid ?>">
                  <?= htmlspecialchars($label_kamar[$kid] ?? ('Kamar #' . $kid)) ?>
                  <?php if (!empty($km['status'])): ?>(<?= htmlspecialchars($km['status']) ?>)<?php endif; ?>
                </option>
              <?php endforeach; ?>
            </select>

            <label for="nama_penghuni">Nama Penghuni</label>
            <input id="nama_penghuni" name="nama_penghuni" placeholder="Nama lengkap penghuni" required>

            <label for="tanggal_masuk">Tanggal Masuk</label>
            <input id="tanggal_masuk" type="date" name="tanggal_masuk" required>

            <button type="submit" name="tambah_reservasi">Simpan Reservasi</button>
          </form>
        </div>
      </section>

      <section class="card">
        <h2>Daftar Kamar</h2>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Nomor / Kode Kamar</th>
                <th>Tipe</th>
                <th>Harga</th>
                <th>Status</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($kamar)): ?>
                <tr><td colspan="6" class="empty">Belum ada data kamar.</td></tr>
              <?php else: ?>
                <?php foreach ($kamar as $km): ?>
                  <?php
                    $kid = (int)($km['id'] ?? 0);
                    $st  = $km['status'] ?? 'Tersedia';
                    $cls = ($st === 'Tersedia') ? 'badge-ok' : 'badge-warn';
                    $hrg = (int)($km['harga'] ?? ($km['harga_bulanan'] ?? 0));
                  ?>
                  <tr>
                    <td><?= $kid ?></td>
                    <td><strong><?= htmlspecialchars($label_kamar[$kid] ?? ('Kamar #' . $kid)) ?></strong></td>
                    <td><?= htmlspecialchars($km['tipe_kamar'] ?? 'Standard') ?></td>
                    <td>Rp <?= number_format($hrg, 0, ',', '.') ?></td>
                    <td><span class="badge <?= $cls ?>"><?= htmlspecialchars($st) ?></span></td>
                    <td>
                      <div class="actions">
                        <?php if ($has_stat): ?>
                          <form method="post" class="inline-form">
                            <input type="hidden" name="kamar_id" value="<?= $kid ?>">
                            <select name="status_baru">
                              <option value="Tersedia" <?= $st === 'Tersedia' ? 'selected' : '' ?>>Tersedia</option>
                              <option value="Terisi" <?= $st === 'Terisi' ? 'selected' : '' ?>>Terisi</option>
                            </select>
                            <button type="submit" name="ubah_status_kamar" class="btn-sm">Update</button>
                          </form>
                        <?php endif; ?>
                        <form method="post" class="inline-form" onsubmit="return confirm('Hapus kamar ini?');">
                          <input type="hidden" name="kamar_id" value="<?= $kid ?>">
                          <button type="submit" name="hapus_kamar" class="btn-sm btn-danger">Hapus</button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <section class="card">
        <h2>Daftar Reservasi</h2>
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Kamar</th>
                <th>Nama Penghuni</th>
                <th>Tanggal Masuk</th>
                <th>Status</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($reservasi)): ?>
                <tr><td colspan="6" class="empty">Belum ada data reservasi.</td></tr>
              <?php else: ?>
                <?php foreach ($reservasi as $rv): ?>
                  <?php
                    $rid = (int)($rv['id'] ?? 0);
                    $kid = (int)($rv['kamar_id'] ?? 0);
                    $rst = $rv['status'] ?? 'Aktif';
                    $rcls = ($rst === 'Aktif') ? 'badge-ok' : (($rst === 'Selesai') ? 'badge-warn' : 'badge-danger');
                  ?>
                  <tr>
                    <td><?= $rid ?></td>
                    <td><strong><?= htmlspecialchars($label_kamar[$kid] ?? ('#' . $kid)) ?></strong></td>
                    <td><?= htmlspecialchars($rv['nama_penghuni'] ?? '') ?></td>
                    <td><?= htmlspecialchars($rv['tanggal_masuk'] ?? '') ?></td>
                    <td><span class="badge <?= $rcls ?>"><?= htmlspecialchars($rst) ?></span></td>
                    <td>
                      <div class="actions">
                        <?php if ($has_res_stat): ?>
                          <form method="post" class="inline-form">
                            <input type="hidden" name="reservasi_id" value="<?= $rid ?>">
                            <input type="hidden" name="kamar_id" value="<?= $kid ?>">
                            <select name="status_res_baru">
                              <option value="Aktif" <?= $rst === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                              <option value="Selesai" <?= $rst === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                              <option value="Batal" <?= $rst === 'Batal' ? 'selected' : '' ?>>Batal</option>
                            </select>
                            <button type="submit" name="ubah_status_reservasi" class="btn-sm">Update</button>
                          </form>
                        <?php endif; ?>
                        <form method="post" class="inline-form" onsubmit="return confirm('Hapus reservasi ini?');">
                          <input type="hidden" name="reservasi_id" value="<?= $rid ?>">
                          <button type="submit" name="hapus_reservasi" class="btn-sm btn-danger">Hapus</button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</body>
</html>