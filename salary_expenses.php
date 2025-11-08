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
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_expense'])) {
        $salary_id = intval($_POST['salary_id']);
        $amount = floatval($_POST['amount']);
        $category = sanitize($_POST['category']);
        $description = sanitize($_POST['description']);

        if ($amount > 0) {
            // Get salary info
            $stmt = $conn->prepare("SELECT * FROM salary WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $salary_id, $_SESSION['user_id']);
            $stmt->execute();
            $salary = $stmt->get_result()->fetch_assoc();

            if ($salary && $salary['remaining_amount'] >= $amount) {
                $conn->begin_transaction();
                try {
                    // Update salary remaining amount
                    $new_remaining = $salary['remaining_amount'] - $amount;
                    $stmt = $conn->prepare("UPDATE salary SET remaining_amount = ? WHERE id = ?");
                    $stmt->bind_param("di", $new_remaining, $salary_id);
                    $stmt->execute();

                    // Add expense record to income_expense table with salary_id
                    $stmt = $conn->prepare("INSERT INTO income_expense (user_id, salary_id, amount, type, category, description) VALUES (?, ?, ?, 'expense', ?, ?)");
                    $stmt->bind_param("iidss", $_SESSION['user_id'], $salary_id, $amount, $category, $description);
                    $stmt->execute();

                    $conn->commit();
                    $message = "Pengeluaran berhasil dicatat!";
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "Gagal mencatat pengeluaran.";
                }
            } else {
                $error = "Saldo gaji tidak mencukupi.";
            }
        } else {
            $error = "Jumlah tidak valid.";
        }
    }
}

// Get user's salaries with remaining balance
$stmt = $conn->prepare("SELECT * FROM salary WHERE user_id = ? AND remaining_amount > 0 ORDER BY year DESC, month DESC");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$salaries = $stmt->get_result();

// Get recent salary expenses
$stmt = $conn->prepare("
    SELECT ie.*, s.month, s.year
    FROM income_expense ie
    JOIN salary s ON ie.salary_id = s.id
    WHERE ie.user_id = ? AND ie.type = 'expense' AND ie.salary_id IS NOT NULL
    ORDER BY ie.created_at DESC
    LIMIT 20
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$recent_expenses = $stmt->get_result();

// Indonesian month names
$bulan = array(1=>'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengeluaran dari Gaji - Tabungan App</title>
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
                <a class="nav-link" href="salary.php">Gaji</a>
                <a class="nav-link active" href="salary_expenses.php">Pengeluaran Gaji</a>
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
                <a class="nav-link py-3 active" href="salary_expenses.php">Pengeluaran Gaji</a>
                <a class="nav-link py-3" href="statistics.php">Statistik</a>
                <a class="nav-link py-3" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link py-3" href="export.php">Export</a>
                <a class="nav-link py-3" href="profile.php">Profil</a>
                <a class="nav-link py-3 text-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <h2 class="mb-4">Pengeluaran dari Gaji</h2>

        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Add Expense Form -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">Catat Pengeluaran dari Gaji</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="salary_id" class="form-label">Pilih Gaji</label>
                            <select class="form-control" id="salary_id" name="salary_id" required onchange="updateMaxAmount()">
                                <option value="">Pilih Periode Gaji</option>
                                <?php while ($salary = $salaries->fetch_assoc()): ?>
                                    <option value="<?php echo $salary['id']; ?>" data-max="<?php echo $salary['remaining_amount']; ?>">
                                        <?php echo str_pad($salary['month'], 2, '0', STR_PAD_LEFT) . ' ' . $salary['year']; ?> - Sisa: Rp <?php echo number_format($salary['remaining_amount'], 0, ',', '.'); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="amount" class="form-label">Jumlah Pengeluaran</label>
                            <input type="number" class="form-control" id="amount" name="amount" step="0.01" min="0.01" required>
                            <small class="text-muted">Maksimal: Rp <span id="max_amount">0</span></small>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="category" class="form-label">Kategori</label>
                        <select class="form-control" id="category" name="category" required>
                            <option value="">Pilih Kategori</option>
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
                            <option value="Lainnya">Lainnya</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="description" class="form-label">Deskripsi</label>
                        <textarea class="form-control" id="description" name="description" rows="3" placeholder="Jelaskan pengeluaran..." required></textarea>
                    </div>

                    <button type="submit" name="add_expense" class="btn btn-danger">Catat Pengeluaran</button>
                </form>
            </div>
        </div>

        <!-- Recent Expenses -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Pengeluaran Terbaru dari Gaji</h5>
            </div>
            <div class="card-body">
                <?php if ($recent_expenses->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>Periode Gaji</th>
                                    <th>Kategori</th>
                                    <th>Jumlah</th>
                                    <th>Deskripsi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($expense = $recent_expenses->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y H:i', strtotime($expense['created_at'])); ?></td>
                                        <td><?php echo str_pad($expense['month'], 2, '0', STR_PAD_LEFT) . ' ' . $expense['year']; ?></td>
                                        <td><?php echo htmlspecialchars($expense['category']); ?></td>
                                        <td class="text-danger fw-bold">Rp <?php echo number_format($expense['amount'], 0, ',', '.'); ?></td>
                                        <td><?php echo htmlspecialchars(substr($expense['description'], 0, 50)); ?><?php echo strlen($expense['description']) > 50 ? '...' : ''; ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted">Belum ada pengeluaran dari gaji.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateMaxAmount() {
            const select = document.getElementById('salary_id');
            const maxAmountSpan = document.getElementById('max_amount');
            const amountInput = document.getElementById('amount');

            const selectedOption = select.options[select.selectedIndex];
            const maxAmount = selectedOption.getAttribute('data-max') || 0;

            maxAmountSpan.textContent = parseFloat(maxAmount).toLocaleString('id-ID');
            amountInput.max = maxAmount;
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateMaxAmount();
        });
    </script>
</body>
</html>
