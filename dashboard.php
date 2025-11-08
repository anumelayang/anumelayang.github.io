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

// Get personal savings
$stmt = $conn->prepare("SELECT * FROM savings WHERE user_id = ? AND type = 'personal'");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$personal_savings = $stmt->get_result();

// Get shared savings
$stmt = $conn->prepare("
    SELECT s.*, u.username as partner_name
    FROM savings s
    JOIN shared_savings ss ON s.id = ss.savings_id
    JOIN users u ON (u.id = ss.user1_id OR u.id = ss.user2_id) AND u.id != ?
    WHERE (ss.user1_id = ? OR ss.user2_id = ?) AND s.type = 'shared'
");
$stmt->bind_param("iii", $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']);
$stmt->execute();
$shared_savings = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Tabungan App</title>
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
                <a class="nav-link active" href="dashboard.php">Dashboard</a>
                <a class="nav-link" href="salary.php">Gaji</a>
                <a class="nav-link" href="salary_expenses.php">Pengeluaran Gaji</a>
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
                <a class="nav-link py-3 active" href="dashboard.php">Dashboard</a>
                <a class="nav-link py-3" href="salary.php">Gaji</a>
                <a class="nav-link py-3" href="salary_expenses.php">Pengeluaran Gaji</a>
                <a class="nav-link py-3" href="statistics.php">Statistik</a>
                <a class="nav-link py-3" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link py-3" href="export.php">Export</a>
                <a class="nav-link py-3" href="profile.php">Profil</a>
                <a class="nav-link py-3 text-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <h2 class="mb-4">Selamat datang, <?php echo htmlspecialchars($user['username']); ?>!</h2>

        <div class="row">
            <div class="col-12 mb-4">
                <div class="d-flex justify-content-between align-items-center">
                    <h3>Tabungan Pribadi</h3>
                    <a href="add_savings.php?type=personal" class="btn btn-primary">Tambah Tabungan Pribadi</a>
                </div>
                <div class="row">
                    <?php while ($saving = $personal_savings->fetch_assoc()): ?>
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-body">
                                    <h5 class="card-title"><?php echo htmlspecialchars($saving['name']); ?></h5>
                                    <p class="card-text text-success fw-bold">Rp <?php echo number_format($saving['amount'], 0, ',', '.'); ?></p>
                                    <?php if ($saving['goal_amount']): ?>
                                        <div class="progress mb-2" style="height: 10px;">
                                            <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo min(100, ($saving['amount'] / $saving['goal_amount']) * 100); ?>%"></div>
                                        </div>
                                        <small class="text-muted">Target: Rp <?php echo number_format($saving['goal_amount'], 0, ',', '.'); ?> (<?php echo $saving['goal_date'] ? 'sampai ' . date('d/m/Y', strtotime($saving['goal_date'])) : 'tanpa batas waktu'; ?>)</small>
                                    <?php endif; ?>
                                    <div class="d-flex gap-2 mt-2">
                                        <a href="manage_savings.php?id=<?php echo $saving['id']; ?>" class="btn btn-outline-primary btn-sm">Kelola</a>
                                        <button class="btn btn-outline-danger btn-sm" onclick="confirmDelete(<?php echo $saving['id']; ?>, '<?php echo htmlspecialchars($saving['name']); ?>')">Hapus</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>

            <div class="col-12">
                <div class="d-flex justify-content-between align-items-center">
                    <h3>Tabungan Bersama</h3>
                    <a href="create_shared.php" class="btn btn-success">Buat Tabungan Bersama</a>
                </div>
                <div class="row">
                    <?php while ($saving = $shared_savings->fetch_assoc()): ?>
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100 border-warning">
                                <div class="card-body">
                                    <h5 class="card-title"><?php echo htmlspecialchars($saving['name']); ?> (dengan <?php echo htmlspecialchars($saving['partner_name']); ?>)</h5>
                                    <p class="card-text text-success fw-bold">Rp <?php echo number_format($saving['amount'], 0, ',', '.'); ?></p>
                                    <div class="d-flex gap-2 mt-2">
                                        <a href="manage_savings.php?id=<?php echo $saving['id']; ?>" class="btn btn-outline-primary btn-sm">Kelola</a>
                                        <button class="btn btn-outline-danger btn-sm" onclick="confirmDelete(<?php echo $saving['id']; ?>, '<?php echo htmlspecialchars($saving['name']); ?>')">Hapus</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function confirmDelete(savingsId, savingsName) {
            if (confirm('Apakah Anda yakin ingin menghapus tabungan "' + savingsName + '"? Semua data transaksi akan hilang dan tidak dapat dikembalikan.')) {
                window.location.href = 'delete_savings.php?id=' + savingsId;
            }
        }
    </script>
</body>
</html>
