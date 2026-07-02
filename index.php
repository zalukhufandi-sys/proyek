<?php
// ================================================
// KONFIGURASI DATABASE - GANTI JIKA PERLU
// ================================================
$host   = 'localhost';
$dbuser = 'root';
$dbpass = '';
$dbname = 'absensi_matahari';

// ================================================
// KONEKSI + AUTO-BUAT DATABASE & TABEL (tidak perlu import SQL manual)
// ================================================
$conn = new mysqli($host, $dbuser, $dbpass);
if ($conn->connect_error) {
    die('❌ Koneksi ke MySQL gagal: ' . $conn->connect_error . '<br>Pastikan MySQL sudah Start di XAMPP Control Panel.');
}
$conn->query("CREATE DATABASE IF NOT EXISTS `$dbname`");
$conn->select_db($dbname);
$conn->set_charset('utf8mb4');
$conn->query("
    CREATE TABLE IF NOT EXISTS absensi (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama VARCHAR(100) NOT NULL,
        nip VARCHAR(50) NOT NULL,
        jabatan VARCHAR(50) DEFAULT NULL,
        status ENUM('hadir','telat','alfa') NOT NULL,
        tanggal DATE NOT NULL,
        jam TIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_nip_tanggal (nip, tanggal)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ================================================
// EXPORT CSV (lewat ?export=csv, ditangani di file yang sama)
// ================================================
if (($_GET['export'] ?? '') === 'csv') {
    $filterDate   = $_GET['filterDate'] ?? '';
    $filterStatus = $_GET['filterStatus'] ?? '';

    $sql = "SELECT * FROM absensi WHERE 1=1";
    $params = []; $types = '';
    if ($filterDate !== '')   { $sql .= " AND tanggal = ?"; $params[] = $filterDate;   $types .= 's'; }
    if ($filterStatus !== '') { $sql .= " AND status = ?";  $params[] = $filterStatus; $types .= 's'; }
    $sql .= " ORDER BY id DESC";

    $stmt = $conn->prepare($sql);
    if ($params) { $stmt->bind_param($types, ...$params); }
    $stmt->execute();
    $result = $stmt->get_result();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Absensi_Matahari_' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['No', 'Nama', 'NIP', 'Jabatan', 'Status', 'Tanggal', 'Jam']);
    $no = 1;
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [$no++, $row['nama'], $row['nip'], $row['jabatan'], $row['status'], $row['tanggal'], $row['jam']]);
    }
    fclose($output);
    exit;
}

// ================================================
// TAMBAH ABSENSI (dari form)
// ================================================
$message = ''; $messageType = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah') {
    $nama    = trim($_POST['nama'] ?? '');
    $nip     = trim($_POST['nip'] ?? '');
    $jabatan = trim($_POST['jabatan'] ?? '');
    $status  = trim($_POST['status'] ?? '');
    $tanggal = date('Y-m-d');
    $jam     = date('H:i:s');

    if ($nama === '' || $nip === '' || $status === '') {
        $message = '❌ Lengkapi field wajib (nama, NIP, status)!';
        $messageType = 'error';
    } else {
        $cek = $conn->prepare("SELECT id FROM absensi WHERE nip = ? AND tanggal = ?");
        $cek->bind_param("ss", $nip, $tanggal);
        $cek->execute();
        if ($cek->get_result()->num_rows > 0) {
            $message = '❌ NIP ini sudah absen hari ini!';
            $messageType = 'error';
        } else {
            $ins = $conn->prepare("INSERT INTO absensi (nama, nip, jabatan, status, tanggal, jam) VALUES (?, ?, ?, ?, ?, ?)");
            $ins->bind_param("ssssss", $nama, $nip, $jabatan, $status, $tanggal, $jam);
            $ins->execute();
            $ins->close();
            $message = '✅ Absensi berhasil disimpan!';
            $messageType = 'success';
        }
        $cek->close();
    }
}

// ================================================
// HAPUS SATU DATA
// ================================================
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $del = $conn->prepare("DELETE FROM absensi WHERE id = ?");
    $del->bind_param("i", $id);
    $del->execute();
    $del->close();
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

// ================================================
// HAPUS SEMUA DATA
// ================================================
if (($_GET['clear'] ?? '') === 'all') {
    $conn->query("TRUNCATE TABLE absensi");
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

// ================================================
// FILTER & AMBIL DATA
// ================================================
$filterDate   = $_GET['filterDate'] ?? date('Y-m-d');
$filterStatus = $_GET['filterStatus'] ?? '';

$sql = "SELECT * FROM absensi WHERE 1=1";
$params = []; $types = '';
if ($filterDate !== '')   { $sql .= " AND tanggal = ?"; $params[] = $filterDate;   $types .= 's'; }
if ($filterStatus !== '') { $sql .= " AND status = ?";  $params[] = $filterStatus; $types .= 's'; }
$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$absensiList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ================================================
// STATISTIK (dari seluruh data)
// ================================================
$totalAbsensi = $conn->query("SELECT COUNT(*) c FROM absensi")->fetch_assoc()['c'];
$hadirCount   = $conn->query("SELECT COUNT(*) c FROM absensi WHERE status='hadir'")->fetch_assoc()['c'];
$telatCount   = $conn->query("SELECT COUNT(*) c FROM absensi WHERE status='telat'")->fetch_assoc()['c'];
$alfaCount    = $conn->query("SELECT COUNT(*) c FROM absensi WHERE status='alfa'")->fetch_assoc()['c'];

// ================================================
// URL UNTUK QR CODE (otomatis, jalan di localhost maupun online)
// ================================================
$protocol   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?');
$qrImage    = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($currentUrl);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🔥 Absensi Karyawan Matahari Medan Fair</title>
    <style>
        * {margin:0;padding:0;box-sizing:border-box;}
        body {font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);min-height:100vh;padding:20px;}
        .container {max-width:1200px;margin:0 auto;background:white;border-radius:15px;box-shadow:0 20px 40px rgba(0,0,0,0.1);overflow:hidden;}
        .header {background:linear-gradient(135deg,#fb0202 0%,#fe0000 100%);color:white;padding:30px;text-align:center;}
        .header h1 {font-size:2.5em;margin-bottom:10px;}
        .content {padding:30px;}
        .qr-container {text-align:center;padding:20px;background:#f8f9fa;border-radius:10px;margin-bottom:30px;}
        .qr-container img {border:5px solid white;border-radius:10px;box-shadow:0 10px 20px rgba(0,0,0,0.1);}
        .alert {padding:15px;border-radius:8px;margin-bottom:20px;font-weight:600;}
        .alert-success {background:#d4edda;color:#155724;}
        .alert-error {background:#f8d7da;color:#721c24;}
        .form-section {background:#8bf904;padding:25px;border-radius:10px;margin-bottom:30px;border-left:5px solid #3207f2;}
        .form-grid {display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;margin-bottom:20px;}
        .form-group {display:flex;flex-direction:column;}
        label {font-weight:600;margin-bottom:8px;color:#333;}
        input,select {padding:12px;border:2px solid #e1e5e9;border-radius:8px;font-size:16px;transition:all 0.3s ease;}
        input:focus,select:focus {outline:none;border-color:#4facfe;box-shadow:0 0 0 3px rgba(79,172,254,0.1);}
        .btn {padding:12px 30px;border:none;border-radius:8px;font-size:16px;font-weight:600;cursor:pointer;transition:all 0.3s ease;text-decoration:none;display:inline-block;}
        .btn-primary {background:linear-gradient(135deg,#4facfe 0%,#00f2fe 100%);color:white;}
        .btn-primary:hover {transform:translateY(-2px);box-shadow:0 10px 20px rgba(79,172,254,0.3);}
        .btn-danger {background:linear-gradient(135deg,#ff6b6b 0%,#ee5a52 100%);color:white;}
        .btn-danger:hover {transform:translateY(-2px);box-shadow:0 10px 20px rgba(255,107,107,0.3);}
        .btn-success {background:linear-gradient(135deg,#51cf66 0%,#40c057 100%);color:white;}
        .table-container {overflow-x:auto;border-radius:10px;box-shadow:0 5px 15px rgba(0,0,0,0.1);}
        table {width:100%;border-collapse:collapse;background:white;}
        th,td {padding:15px;text-align:left;border-bottom:1px solid #e1e5e9;}
        th {background:linear-gradient(135deg,#4facfe 0%,#00f2fe 100%);color:white;font-weight:600;position:sticky;top:0;}
        tr:hover {background:#f8f9fa;}
        .status {padding:6px 12px;border-radius:20px;font-size:12px;font-weight:600;text-transform:uppercase;}
        .status.hadir {background:#24f803;color:#155724;}
        .status.telat {background:#f4f803;color:#856404;}
        .status.alfa {background:#f8d7da;color:#721c24;}
        .actions {display:flex;gap:10px;}
        .no-data {text-align:center;padding:50px;color:#666;font-style:italic;}
        .stats {display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px;margin-bottom:30px;}
        .stat-card {background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:white;padding:20px;border-radius:10px;text-align:center;}
        .filter-section {background:#f8f9fa;padding:20px;border-radius:10px;margin-bottom:20px;}
        @media (max-width:768px) {.form-grid,.stats{grid-template-columns:1fr;}.header h1{font-size:2em;}}
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📋 Absensi Karyawan <strong>Matahari Medan Fair</strong></h1>
            <p>✅ Sistem Absensi Online - Data Tersimpan di Database</p>
        </div>

        <div class="content">

            <div class="qr-container">
                <h3>📱 Scan untuk Absen</h3>
                <img src="<?php echo $qrImage; ?>" alt="QR Code Absensi">
                <p style="font-size:12px;color:#666;margin-top:10px;word-break:break-all;"><?php echo htmlspecialchars($currentUrl); ?></p>
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>"><?php echo $message; ?></div>
            <?php endif; ?>

            <div class="stats">
                <div class="stat-card"><h3><?php echo $totalAbsensi; ?></h3><p>Total Absensi</p></div>
                <div class="stat-card"><h3><?php echo $hadirCount; ?></h3><p>Hadir</p></div>
                <div class="stat-card"><h3><?php echo $telatCount; ?></h3><p>Telat</p></div>
                <div class="stat-card"><h3><?php echo $alfaCount; ?></h3><p>Alfa</p></div>
            </div>

            <div class="form-section">
                <h2 style="margin-bottom:20px;color:#333;">📝 Input Absensi Baru</h2>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="tambah">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nama">👤 Nama Karyawan *</label>
                            <input type="text" id="nama" name="nama" placeholder="Masukkan nama lengkap" required>
                        </div>
                        <div class="form-group">
                            <label for="nip">🆔 NIP / ID *</label>
                            <input type="text" id="nip" name="nip" placeholder="123456" required>
                        </div>
                        <div class="form-group">
                            <label for="jabatan">💼 Jabatan</label>
                            <select id="jabatan" name="jabatan">
                                <option value="">Pilih Jabatan</option>
                                <option value="Store Manager">Store Manager</option>
                                <option value="Asisten Manager">Asisten Manager</option>
                                <option value="Supervisor">Supervisor</option>
                                <option value="SA">SA</option>
                                <option value="SPB/SPG">SPB/SPG</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="status">📊 Status *</label>
                            <select id="status" name="status" required>
                                <option value="">Pilih Status</option>
                                <option value="hadir">✅ Hadir</option>
                                <option value="telat">⏰ Telat</option>
                                <option value="alfa">❌ Alfa</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">💾 Simpan Absensi</button>
                    <a href="?clear=all" onclick="return confirm('⚠️ HAPUS SEMUA DATA? Tidak bisa dikembalikan!')" class="btn btn-danger" style="margin-left:10px;">🗑️ Hapus Semua Data</a>
                </form>
            </div>

            <div class="filter-section">
                <form method="GET" action="" style="display:flex;gap:15px;flex-wrap:wrap;">
                    <input type="date" name="filterDate" value="<?php echo htmlspecialchars($filterDate); ?>" style="padding:10px;border:2px solid #4facfe;border-radius:8px;">
                    <select name="filterStatus" style="padding:10px;border:2px solid #4facfe;border-radius:8px;">
                        <option value="">Semua Status</option>
                        <option value="hadir" <?php echo $filterStatus === 'hadir' ? 'selected' : ''; ?>>Hadir</option>
                        <option value="telat" <?php echo $filterStatus === 'telat' ? 'selected' : ''; ?>>Telat</option>
                        <option value="alfa" <?php echo $filterStatus === 'alfa' ? 'selected' : ''; ?>>Alfa</option>
                    </select>
                    <button type="submit" class="btn btn-primary" style="padding:10px 20px;">🔍 Filter</button>
                    <a href="?" class="btn btn-success" style="padding:10px 20px;">🔄 Reset</a>
                </form>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
                <h2 style="color:#333;">📊 Daftar Absensi</h2>
                <div>
                    <a href="?export=csv&filterDate=<?php echo urlencode($filterDate); ?>&filterStatus=<?php echo urlencode($filterStatus); ?>" class="btn btn-success">📥 Export Excel</a>
                    <button onclick="window.print()" class="btn btn-primary" style="margin-left:10px;">🖨️ Print</button>
                </div>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>No</th><th>Nama</th><th>NIP</th><th>Jabatan</th>
                            <th>Status</th><th>Tanggal</th><th>Jam</th><th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($absensiList)): ?>
                            <tr><td colspan="8" class="no-data">Tidak ada data yang sesuai filter</td></tr>
                        <?php else: $no = 1; foreach ($absensiList as $item): ?>
                            <tr>
                                <td><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($item['nama']); ?></td>
                                <td><strong><?php echo htmlspecialchars($item['nip']); ?></strong></td>
                                <td><?php echo htmlspecialchars($item['jabatan'] ?: '-'); ?></td>
                                <td><span class="status <?php echo $item['status']; ?>"><?php echo strtoupper($item['status']); ?></span></td>
                                <td><?php echo date('d-m-Y', strtotime($item['tanggal'])); ?></td>
                                <td><?php echo date('H:i:s', strtotime($item['jam'])); ?></td>
                                <td class="actions">
                                    <a href="?delete=<?php echo $item['id']; ?>" onclick="return confirm('Yakin hapus data ini?')" class="btn btn-danger" style="padding:6px 12px;font-size:12px;">🗑️</a>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>
<?php $conn->close(); ?>
