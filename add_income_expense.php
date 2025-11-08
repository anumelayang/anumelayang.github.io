<?php
require_once 'config.php';

if (!isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$user = getUser($_SESSION['user_id']);
if (!$user) {
    header('Location: index.php');
    exit();
}
$theme = $user['theme'];

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $amount = floatval($_POST['amount']);
    $type = $_POST['type'];
    $category = sanitize($_POST['category']);
    $description = sanitize($_POST['description']);

    $stmt = $conn->prepare("INSERT INTO income_expense (user_id, amount, type, category, description) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("idsss", $_SESSION['user_id'], $amount, $type, $category, $description);

    if ($stmt->execute()) {
        $message = ucfirst($type) . ' berhasil ditambahkan!';
    } else {
        $message = 'Gagal menambahkan ' . $type . ': ' . $conn->error;
    }
}

// Get recent income/expense records
$stmt = $conn->prepare("SELECT * FROM income_expense WHERE user_id = ? ORDER BY created_at DESC LIMIT 10");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$recent_records = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Pemasukan/Pengeluaran - Tabungan App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="themes/<?php echo $theme; ?>.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="#">Tabungan App</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu" aria-controls="mobileMenu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <!-- Desktop menu -->
            <div class="navbar-nav ms-auto d-none d-lg-flex">
                <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link" href="statistics.php">Statistik</a>
                <a class="nav-link" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link" href="export.php">Export</a>
                <a class="nav-link" href="profile.php">Profil</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <!-- Mobile slide menu -->
    <div class="offcanvas offcanvas-end" tabindex="-1" id="mobileMenu" aria-labelledby="mobileMenuLabel">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title" id="mobileMenuLabel">Menu</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body">
            <div class="d-flex flex-column">
                <a class="nav-link py-3" href="dashboard.php">Dashboard</a>
                <a class="nav-link py-3" href="statistics.php">Statistik</a>
                <a class="nav-link py-3" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link py-3" href="export.php">Export</a>
                <a class="nav-link py-3" href="profile.php">Profil</a>
                <a class="nav-link py-3 text-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <div class="row">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h2 class="mb-0">Tambah Pemasukan/Pengeluaran</h2>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-info"><?php echo $message; ?></div>
                        <?php endif; ?>

                        <form method="post">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Tipe</label>
                                    <select name="type" class="form-select" required>
                                        <option value="">Pilih Tipe</option>
                                        <option value="income">Pemasukan</option>
                                        <option value="expense">Pengeluaran</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Jumlah (Rp)</label>
                                    <input type="number" name="amount" class="form-control" placeholder="0.00" step="0.01" min="0.01" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Kategori</label>
                                <select name="category" class="form-select" required>
                                    <option value="">Pilih Kategori</option>
                                    <!-- Income categories -->
                                    <optgroup label="Pemasukan">
                                        <option value="Gaji">Gaji</option>
                                        <option value="Bonus">Bonus</option>
                                        <option value="Uang Saku">Uang Saku</option>
                                        <option value="Hadiah">Hadiah</option>
                                        <option value="Penjualan">Penjualan</option>
                                        <option value="Investasi">Investasi</option>
                                        <option value="Bisnis">Bisnis</option>
                                        <option value="Lainnya">Pemasukan Lain</option>
                                    </optgroup>
                                    <!-- Expense categories -->
                                    <optgroup label="Pengeluaran">
                                        <option value="Makanan">Makanan</option>
                                        <option value="Transportasi">Transportasi</option>
                                        <option value="Belanja">Belanja</option>
                                        <option value="Komunikasi">Komunikasi</option>
                                        <option value="Tagihan">Tagihan</option>
                                        <option value="Hiburan">Hiburan</option>
                                        <option value="Pendidikan">Pendidikan</option>
                                        <option value="Kesehatan">Kesehatan</option>
                                        <option value="Asuransi">Asuransi</option>
                                        <option value="Sewa">Sewa/Kontrak</option>
                                        <option value="Lainnya">Pengeluaran Lain</option>
                                    </optgroup>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Deskripsi</label>
                                <textarea name="description" class="form-control" rows="3" placeholder="Deskripsi transaksi..." required></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">Simpan</button>
                            <a href="income_expense.php" class="btn btn-secondary ms-2">Kembali</a>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Transaksi Terbaru</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($recent_records->num_rows > 0): ?>
                            <div class="list-group list-group-flush">
                                <?php while ($record = $recent_records->fetch_assoc()): ?>
                                    <div class="list-group-item px-0">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <small class="text-muted"><?php echo date('d/m/Y H:i', strtotime($record['created_at'])); ?></small>
                                                <p class="mb-1 fw-bold <?php echo $record['type'] == 'income' ? 'text-success' : 'text-danger'; ?>">
                                                    <?php echo htmlspecialchars($record['category']); ?>
                                                </p>
                                                <small><?php echo htmlspecialchars(substr($record['description'], 0, 30)); ?><?php echo strlen($record['description']) > 30 ? '...' : ''; ?></small>
                                            </div>
                                            <span class="badge <?php echo $record['type'] == 'income' ? 'bg-success' : 'bg-danger'; ?>">
                                                <?php echo $record['type'] == 'income' ? '+' : '-'; ?>Rp <?php echo number_format($record['amount'], 0, ',', '.'); ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </div>
                            <div class="mt-3">
                                <a href="income_expense.php" class="btn btn-outline-primary btn-sm w-100">Lihat Semua</a>
                            </div>
                        <?php else: ?>
                            <p class="text-muted text-center">Belum ada transaksi</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
