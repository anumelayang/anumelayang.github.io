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

// Indonesian month names
$bulan = array(1=>'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember');

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_salary'])) {
        $amount = floatval($_POST['amount']);
        $month = intval($_POST['month']);
        $year = intval($_POST['year']);

        if ($amount > 0 && $month >= 1 && $month <= 12 && $year >= 2020) {
            // Check if salary for this month/year already exists
            $stmt = $conn->prepare("SELECT id FROM salary WHERE user_id = ? AND month = ? AND year = ?");
            $stmt->bind_param("iii", $_SESSION['user_id'], $month, $year);
            $stmt->execute();
            $existing = $stmt->get_result()->fetch_assoc();

            if ($existing) {
                $error = "Gaji untuk bulan " . $bulan[$month] . " $year sudah ada.";
            } else {
                $stmt = $conn->prepare("INSERT INTO salary (user_id, amount, month, year, remaining_amount) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("idiii", $_SESSION['user_id'], $amount, $month, $year, $amount);
                if ($stmt->execute()) {
                    $message = "Gaji berhasil ditambahkan!";
                } else {
                    $error = "Gagal menambahkan gaji.";
                }
            }
        } else {
            $error = "Data tidak valid.";
        }
    } elseif (isset($_POST['transfer_to_savings'])) {
        $salary_id = intval($_POST['salary_id']);
        $savings_id = intval($_POST['savings_id']);
        $transfer_amount = floatval($_POST['transfer_amount']);

        if ($transfer_amount > 0) {
            // Get salary info
            $stmt = $conn->prepare("SELECT * FROM salary WHERE id = ? AND user_id = ?");
            $stmt->bind_param("ii", $salary_id, $_SESSION['user_id']);
            $stmt->execute();
            $salary = $stmt->get_result()->fetch_assoc();

            if ($salary && $salary['remaining_amount'] >= $transfer_amount) {
                // Get savings info
                $stmt = $conn->prepare("SELECT * FROM savings WHERE id = ? AND (user_id = ? OR id IN (SELECT savings_id FROM shared_savings WHERE user1_id = ? OR user2_id = ?))");
                $stmt->bind_param("iiii", $savings_id, $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']);
                $stmt->execute();
                $savings = $stmt->get_result()->fetch_assoc();

                if ($savings) {
                    $conn->begin_transaction();
                    try {
                        // Update salary remaining amount
                        $new_remaining = $salary['remaining_amount'] - $transfer_amount;
                        $stmt = $conn->prepare("UPDATE salary SET remaining_amount = ? WHERE id = ?");
                        $stmt->bind_param("di", $new_remaining, $salary_id);
                        $stmt->execute();

                        // Update savings amount
                        $new_savings_amount = $savings['amount'] + $transfer_amount;
                        $stmt = $conn->prepare("UPDATE savings SET amount = ? WHERE id = ?");
                        $stmt->bind_param("di", $new_savings_amount, $savings_id);
                        $stmt->execute();

                        // Add transaction record
                        $stmt = $conn->prepare("INSERT INTO transactions (savings_id, user_id, amount, type, description) VALUES (?, ?, ?, 'deposit', ?)");
                        $description = "Transfer dari gaji bulan " . (($salary['month'] >= 1 && $salary['month'] <= 12) ? $bulan[$salary['month']] : $salary['month']) . " " . $salary['year'];
                        $stmt->bind_param("iids", $savings_id, $_SESSION['user_id'], $transfer_amount, $description);
                        $stmt->execute();

                        $conn->commit();
                        $message = "Transfer berhasil!";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Gagal melakukan transfer.";
                    }
                } else {
                    $error = "Tabungan tidak ditemukan.";
                }
            } else {
                $error = "Saldo gaji tidak mencukupi.";
            }
        } else {
            $error = "Jumlah transfer tidak valid.";
        }
    }
}

// Get user's salaries
$stmt = $conn->prepare("SELECT * FROM salary WHERE user_id = ? ORDER BY year DESC, month DESC");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$salaries = $stmt->get_result();

// Get user's savings for transfer dropdown (personal + shared)
$stmt = $conn->prepare("SELECT s.id, s.name FROM savings s WHERE s.user_id = ? UNION SELECT s.id, s.name FROM savings s JOIN shared_savings ss ON s.id = ss.savings_id WHERE (ss.user1_id = ? OR ss.user2_id = ?) AND s.type = 'shared'");
$stmt->bind_param("iii", $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']);
$stmt->execute();
$user_savings = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gaji - Tabungan App</title>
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
                <a class="nav-link active" href="salary.php">Gaji</a>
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
                <a class="nav-link py-3" href="dashboard.php">Dashboard</a>
                <a class="nav-link py-3 active" href="salary.php">Gaji</a>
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
        <h2 class="mb-4">Manajemen Gaji</h2>

        <?php if ($message): ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Add Salary Form -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0">Tambah Gaji Bulanan</h5>
            </div>
            <div class="card-body">
                <form method="POST">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="amount" class="form-label">Jumlah Gaji</label>
                            <input type="number" class="form-control" id="amount" name="amount" step="0.01" min="0" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="month" class="form-label">Bulan</label>
                            <select class="form-control" id="month" name="month" required>
                                <?php for ($i = 1; $i <= 12; $i++): ?>
                                    <option value="<?php echo $i; ?>" <?php echo ($i == date('n')) ? 'selected' : ''; ?>>
                                        <?php echo $bulan[$i]; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="year" class="form-label">Tahun</label>
                            <input type="number" class="form-control" id="year" name="year" value="<?php echo date('Y'); ?>" min="2020" required>
                        </div>
                    </div>
                    <button type="submit" name="add_salary" class="btn btn-primary">Tambah Gaji</button>
                </form>
            </div>
        </div>

        <!-- Salary List -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0">Riwayat Gaji</h5>
            </div>
            <div class="card-body">
                <?php if ($salaries->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Bulan/Tahun</th>
                                    <th>Jumlah Gaji</th>
                                    <th>Sisa Saldo</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($salary = $salaries->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo str_pad($salary['month'], 2, '0', STR_PAD_LEFT) . ' ' . $salary['year']; ?></td>
                                        <td class="text-success fw-bold">Rp <?php echo number_format($salary['amount'], 0, ',', '.'); ?></td>
                                        <td class="text-primary fw-bold">Rp <?php echo number_format($salary['remaining_amount'], 0, ',', '.'); ?></td>
                                        <td>
                                            <?php if ($salary['remaining_amount'] > 0 && $user_savings->num_rows > 0): ?>
                                                <button class="btn btn-outline-success btn-sm" onclick="showTransferModal(<?php echo $salary['id']; ?>, <?php echo $salary['remaining_amount']; ?>)">
                                                    Transfer ke Tabungan
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted">Belum ada data gaji.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Transfer Modal -->
    <div class="modal fade" id="transferModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Transfer ke Tabungan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" id="salary_id" name="salary_id">
                        <div class="mb-3">
                            <label for="savings_id" class="form-label">Pilih Tabungan</label>
                            <select class="form-control" id="savings_id" name="savings_id" required>
                                <?php $user_savings->data_seek(0); ?>
                                <?php while ($saving = $user_savings->fetch_assoc()): ?>
                                    <option value="<?php echo $saving['id']; ?>"><?php echo htmlspecialchars($saving['name']); ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="transfer_amount" class="form-label">Jumlah Transfer</label>
                            <input type="number" class="form-control" id="transfer_amount" name="transfer_amount" step="0.01" min="0" required>
                            <small class="text-muted">Maksimal: Rp <span id="max_amount">0</span></small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" name="transfer_to_savings" class="btn btn-success">Transfer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showTransferModal(salaryId, maxAmount) {
            document.getElementById('salary_id').value = salaryId;
            document.getElementById('max_amount').textContent = maxAmount.toLocaleString('id-ID');
            document.getElementById('transfer_amount').max = maxAmount;
            new bootstrap.Modal(document.getElementById('transferModal')).show();
        }
    </script>
</body>
</html>
