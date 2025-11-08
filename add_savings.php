<?php
require_once 'config.php';

if (!isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$message = '';
$type = isset($_GET['type']) ? $_GET['type'] : 'personal';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = sanitize($_POST['name']);
    $amount = floatval($_POST['amount']);
    $goal_amount = !empty($_POST['goal_amount']) ? floatval($_POST['goal_amount']) : null;
    $goal_date = !empty($_POST['goal_date']) ? $_POST['goal_date'] : null;

    $stmt = $conn->prepare("INSERT INTO savings (user_id, name, amount, type, goal_amount, goal_date) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("isdsds", $_SESSION['user_id'], $name, $amount, $type, $goal_amount, $goal_date);

    if ($stmt->execute()) {
        $message = 'Tabungan berhasil ditambahkan!';
    } else {
        $message = 'Gagal menambahkan tabungan: ' . $conn->error;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Tabungan - Tabungan App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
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
                <a class="nav-link" href="salary.php">Gaji</a>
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
                <a class="nav-link py-3" href="salary.php">Gaji</a>
                <a class="nav-link py-3" href="statistics.php">Statistik</a>
                <a class="nav-link py-3" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link py-3" href="export.php">Export</a>
                <a class="nav-link py-3" href="profile.php">Profil</a>
                <a class="nav-link py-3 text-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h2 class="mb-0">Tambah Tabungan <?php echo ucfirst($type); ?></h2>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-info"><?php echo $message; ?></div>
                        <?php endif; ?>

                        <form method="post">
                            <div class="mb-3">
                                <input type="text" name="name" class="form-control" placeholder="Nama Tabungan" required>
                            </div>
                            <div class="mb-3">
                                <input type="number" name="amount" class="form-control" placeholder="Jumlah Awal (Rp)" step="0.01" min="0" required>
                            </div>
                            <div class="mb-3">
                                <input type="number" name="goal_amount" class="form-control" placeholder="Target Tabungan (Opsional)" step="0.01" min="0">
                            </div>
                            <div class="mb-3">
                                <input type="date" name="goal_date" class="form-control" placeholder="Tanggal Target (Opsional)">
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Tambah Tabungan</button>
                        </form>

                        <a href="dashboard.php" class="btn btn-secondary w-100 mt-3">Kembali ke Dashboard</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
