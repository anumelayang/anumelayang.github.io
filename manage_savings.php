<?php
require_once 'config.php';

if (!isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$savings_id = intval($_GET['id']);

// Check if user has access to this savings
$stmt = $conn->prepare("
    SELECT s.*, ss.user1_id, ss.user2_id
    FROM savings s
    LEFT JOIN shared_savings ss ON s.id = ss.savings_id
    WHERE s.id = ?
");
$stmt->bind_param("i", $savings_id);
$stmt->execute();
$saving = $stmt->get_result()->fetch_assoc();

if (!$saving || ($saving['user_id'] != $_SESSION['user_id'] && $saving['user1_id'] != $_SESSION['user_id'] && $saving['user2_id'] != $_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['deposit'])) {
        $amount = floatval($_POST['amount']);
        $description = sanitize($_POST['description']);

        // Update savings amount
        $stmt = $conn->prepare("UPDATE savings SET amount = amount + ? WHERE id = ?");
        $stmt->bind_param("di", $amount, $savings_id);
        $stmt->execute();

        // Add transaction
        $stmt = $conn->prepare("INSERT INTO transactions (savings_id, user_id, amount, type, description) VALUES (?, ?, ?, 'deposit', ?)");
        $stmt->bind_param("iids", $savings_id, $_SESSION['user_id'], $amount, $description);
        $stmt->execute();

        $message = 'Deposit berhasil!';
    } elseif (isset($_POST['withdraw'])) {
        $amount = floatval($_POST['amount']);
        $description = sanitize($_POST['description']);

        if ($saving['amount'] >= $amount) {
            // Update savings amount
            $stmt = $conn->prepare("UPDATE savings SET amount = amount - ? WHERE id = ?");
            $stmt->bind_param("di", $amount, $savings_id);
            $stmt->execute();

            // Add transaction
            $stmt = $conn->prepare("INSERT INTO transactions (savings_id, user_id, amount, type, description) VALUES (?, ?, ?, 'withdraw', ?)");
            $stmt->bind_param("iids", $savings_id, $_SESSION['user_id'], $amount, $description);
            $stmt->execute();

            $message = 'Penarikan berhasil!';
        } else {
            $message = 'Saldo tidak mencukupi!';
        }
    }
}

// Get transactions
$stmt = $conn->prepare("SELECT t.*, u.username FROM transactions t JOIN users u ON t.user_id = u.id WHERE t.savings_id = ? ORDER BY t.created_at DESC");
$stmt->bind_param("i", $savings_id);
$stmt->execute();
$transactions = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Tabungan - Tabungan App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="themes/<?php echo $user['theme']; ?>.css">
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
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h2 class="mb-0"><?php echo htmlspecialchars($saving['name']); ?></h2>
                        <p class="text-success fw-bold fs-4 mt-2">Saldo: Rp <?php echo number_format($saving['amount'], 0, ',', '.'); ?></p>
                        <?php if ($saving['goal_amount']): ?>
                            <div class="progress mt-2" style="height: 15px;">
                                <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo min(100, ($saving['amount'] / $saving['goal_amount']) * 100); ?>%">
                                    <?php echo round(min(100, ($saving['amount'] / $saving['goal_amount']) * 100), 1); ?>%
                                </div>
                            </div>
                            <small class="text-muted">Target: Rp <?php echo number_format($saving['goal_amount'], 0, ',', '.'); ?> (<?php echo $saving['goal_date'] ? 'sampai ' . date('d/m/Y', strtotime($saving['goal_date'])) : 'tanpa batas waktu'; ?>)</small>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-info"><?php echo $message; ?></div>
                        <?php endif; ?>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="card h-100">
                                    <div class="card-header bg-success text-white">
                                        <h5 class="mb-0">Deposit</h5>
                                    </div>
                                    <div class="card-body">
                                        <form method="post">
                                            <div class="mb-3">
                                                <input type="number" name="amount" class="form-control" placeholder="Jumlah (Rp)" step="0.01" min="0.01" required>
                                            </div>
                                            <div class="mb-3">
                                                <input type="text" name="description" class="form-control" placeholder="Deskripsi" required>
                                            </div>
                                            <button type="submit" name="deposit" class="btn btn-success w-100">Deposit</button>
                                        </form>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="card h-100">
                                    <div class="card-header bg-danger text-white">
                                        <h5 class="mb-0">Penarikan</h5>
                                    </div>
                                    <div class="card-body">
                                        <form method="post">
                                            <div class="mb-3">
                                                <input type="number" name="amount" class="form-control" placeholder="Jumlah (Rp)" step="0.01" min="0.01" required>
                                            </div>
                                            <div class="mb-3">
                                                <input type="text" name="description" class="form-control" placeholder="Deskripsi" required>
                                            </div>
                                            <button type="submit" name="withdraw" class="btn btn-danger w-100">Tarik</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <h3 class="mt-4">Riwayat Transaksi</h3>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Pengguna</th>
                                        <th>Jenis</th>
                                        <th>Jumlah</th>
                                        <th>Deskripsi</th>
                                        <th>Tanggal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($transaction = $transactions->fetch_assoc()): ?>
                                        <tr class="<?php echo $transaction['type'] == 'deposit' ? 'table-success' : 'table-danger'; ?>">
                                            <td><?php echo htmlspecialchars($transaction['username']); ?></td>
                                            <td><?php echo ucfirst($transaction['type']); ?></td>
                                            <td>Rp <?php echo number_format($transaction['amount'], 0, ',', '.'); ?></td>
                                            <td><?php echo htmlspecialchars($transaction['description']); ?></td>
                                            <td><?php echo date('d/m/Y H:i', strtotime($transaction['created_at'])); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>

                        <a href="dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
