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

// Get savings statistics
$stmt = $conn->prepare("
    SELECT
        COUNT(*) as total_savings,
        SUM(amount) as total_amount,
        AVG(amount) as avg_amount,
        MIN(amount) as min_amount,
        MAX(amount) as max_amount
    FROM savings
    WHERE user_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$savings_stats = $stmt->get_result()->fetch_assoc();

// Get salary statistics
$stmt = $conn->prepare("
    SELECT
        COUNT(*) as total_salaries,
        SUM(amount) as total_salary_amount,
        SUM(remaining_amount) as total_remaining_salary,
        AVG(amount) as avg_salary
    FROM salary
    WHERE user_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$salary_stats = $stmt->get_result()->fetch_assoc();

// Get transaction statistics from both tables
$stmt = $conn->prepare("
    SELECT
        COUNT(*) as total_transactions,
        SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END) as total_deposits,
        SUM(CASE WHEN type = 'withdraw' THEN amount ELSE 0 END) as total_withdrawals,
        AVG(amount) as avg_transaction
    FROM transactions
    WHERE savings_id IN (SELECT id FROM savings WHERE user_id = ?)
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$savings_transaction_stats = $stmt->get_result()->fetch_assoc();

// Get income/expense statistics
$stmt = $conn->prepare("
    SELECT
        COUNT(*) as total_ie_transactions,
        SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as total_income,
        SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as total_expenses,
        AVG(amount) as avg_ie_transaction
    FROM income_expense
    WHERE user_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$ie_transaction_stats = $stmt->get_result()->fetch_assoc();

// Combine transaction statistics
$transaction_stats = [
    'total_transactions' => ($savings_transaction_stats['total_transactions'] ?? 0) + ($ie_transaction_stats['total_ie_transactions'] ?? 0),
    'total_deposits' => ($savings_transaction_stats['total_deposits'] ?? 0) + ($ie_transaction_stats['total_income'] ?? 0),
    'total_withdrawals' => ($savings_transaction_stats['total_withdrawals'] ?? 0) + ($ie_transaction_stats['total_expenses'] ?? 0),
    'avg_transaction' => (($savings_transaction_stats['avg_transaction'] ?? 0) + ($ie_transaction_stats['avg_ie_transaction'] ?? 0)) / 2
];

// Get monthly data for charts from both tables
$stmt = $conn->prepare("
    SELECT
        DATE_FORMAT(created_at, '%Y-%m') as month,
        SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END) as deposits,
        SUM(CASE WHEN type = 'withdraw' THEN amount ELSE 0 END) as withdrawals
    FROM transactions
    WHERE savings_id IN (SELECT id FROM savings WHERE user_id = ?) AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$savings_monthly_data = $stmt->get_result();

// Get monthly data from income_expense table
$stmt = $conn->prepare("
    SELECT
        DATE_FORMAT(created_at, '%Y-%m') as month,
        SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
        SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expenses
    FROM income_expense
    WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY DATE_FORMAT(created_at, '%Y-%m')
    ORDER BY month
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$ie_monthly_data = $stmt->get_result();

// Combine monthly data
$monthly_data = [];
$savings_data = [];
while ($row = $savings_monthly_data->fetch_assoc()) {
    $savings_data[$row['month']] = $row;
}
while ($row = $ie_monthly_data->fetch_assoc()) {
    $month = $row['month'];
    if (!isset($savings_data[$month])) {
        $savings_data[$month] = ['month' => $month, 'deposits' => 0, 'withdrawals' => 0];
    }
    $savings_data[$month]['deposits'] += $row['income'];
    $savings_data[$month]['withdrawals'] += $row['expenses'];
}

foreach ($savings_data as $data) {
    $monthly_data[] = $data;
}

// Sort by month
usort($monthly_data, function($a, $b) {
    return strcmp($a['month'], $b['month']);
});

// Get savings distribution
$stmt = $conn->prepare("
    SELECT name, amount, s.type
    FROM savings s
    WHERE user_id = ?
    ORDER BY amount DESC
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$savings_distribution = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Statistik - Tabungan App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                <a class="nav-link active" href="statistics.php">Statistik</a>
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
                <a class="nav-link py-3 active" href="statistics.php">Statistik</a>
                <a class="nav-link py-3" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link py-3" href="export.php">Export</a>
                <a class="nav-link py-3" href="profile.php">Profil</a>
                <a class="nav-link py-3 text-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <h2 class="mb-4">Statistik Tabungan</h2>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="card text-center h-100">
                    <div class="card-body">
                        <h5 class="card-title text-primary"><?php echo $savings_stats['total_savings']; ?></h5>
                        <p class="card-text">Total Tabungan</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card text-center h-100">
                    <div class="card-body">
                        <h5 class="card-title text-success">Rp <?php echo number_format($savings_stats['total_amount'], 0, ',', '.'); ?></h5>
                        <p class="card-text">Total Saldo</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card text-center h-100">
                    <div class="card-body">
                        <h5 class="card-title text-info"><?php echo $transaction_stats['total_transactions']; ?></h5>
                        <p class="card-text">Total Transaksi</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="card text-center h-100">
                    <div class="card-body">
                        <h5 class="card-title text-warning">Rp <?php echo number_format($transaction_stats['total_deposits'] - $transaction_stats['total_withdrawals'], 0, ',', '.'); ?></h5>
                        <p class="card-text">Net Savings</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <div class="col-md-8 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Trend Transaksi 12 Bulan Terakhir</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="monthlyChart" width="400" height="200"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Distribusi Tabungan</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="distributionChart" width="300" height="300"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detailed Statistics -->
        <div class="row">
            <div class="col-md-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Ringkasan Tabungan</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <strong>Rata-rata Saldo:</strong>
                            <span class="float-end">Rp <?php echo number_format($savings_stats['avg_amount'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div class="mb-3">
                            <strong>Saldo Terendah:</strong>
                            <span class="float-end">Rp <?php echo number_format($savings_stats['min_amount'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div class="mb-3">
                            <strong>Saldo Tertinggi:</strong>
                            <span class="float-end">Rp <?php echo number_format($savings_stats['max_amount'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Ringkasan Transaksi Keseluruhan</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <strong>Total Deposit:</strong>
                            <span class="float-end text-success">Rp <?php echo number_format($transaction_stats['total_deposits'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div class="mb-3">
                            <strong>Total Penarikan:</strong>
                            <span class="float-end text-danger">Rp <?php echo number_format($transaction_stats['total_withdrawals'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div class="mb-3">
                            <strong>Rata-rata Transaksi:</strong>
                            <span class="float-end">Rp <?php echo number_format($transaction_stats['avg_transaction'] ?? 0, 0, ',', '.'); ?></span>
                        </div>
                        <div class="mb-3">
                            <strong>Net Savings:</strong>
                            <span class="float-end text-primary">Rp <?php echo number_format(($transaction_stats['total_deposits'] ?? 0) - ($transaction_stats['total_withdrawals'] ?? 0), 0, ',', '.'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Per-Savings Statistics -->
        <div class="row">
            <div class="col-12 mb-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Statistik Per Tabungan</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Nama Tabungan</th>
                                        <th>Saldo Saat Ini</th>
                                        <th>Total Deposit</th>
                                        <th>Total Penarikan</th>
                                        <th>Net per Tabungan</th>
                                        <th>Jumlah Transaksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    // Get per-savings statistics
                                    $stmt = $conn->prepare("
                                        SELECT
                                            s.id,
                                            s.name,
                                            s.amount as current_balance,
                                            COALESCE(SUM(CASE WHEN t.type = 'deposit' THEN t.amount ELSE 0 END), 0) as total_deposits,
                                            COALESCE(SUM(CASE WHEN t.type = 'withdraw' THEN t.amount ELSE 0 END), 0) as total_withdrawals,
                                            COUNT(t.id) as transaction_count
                                        FROM savings s
                                        LEFT JOIN transactions t ON s.id = t.savings_id
                                        WHERE s.user_id = ?
                                        GROUP BY s.id, s.name, s.amount
                                        ORDER BY s.amount DESC
                                    ");
                                    $stmt->bind_param("i", $_SESSION['user_id']);
                                    $stmt->execute();
                                    $per_savings_stats = $stmt->get_result();

                                    while ($saving = $per_savings_stats->fetch_assoc()):
                                        $net_per_saving = $saving['total_deposits'] - $saving['total_withdrawals'];
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($saving['name']); ?></td>
                                            <td class="text-success fw-bold">Rp <?php echo number_format($saving['current_balance'], 0, ',', '.'); ?></td>
                                            <td class="text-success">Rp <?php echo number_format($saving['total_deposits'], 0, ',', '.'); ?></td>
                                            <td class="text-danger">Rp <?php echo number_format($saving['total_withdrawals'], 0, ',', '.'); ?></td>
                                            <td class="<?php echo $net_per_saving >= 0 ? 'text-success' : 'text-danger'; ?> fw-bold">
                                                Rp <?php echo number_format($net_per_saving, 0, ',', '.'); ?>
                                            </td>
                                            <td><?php echo $saving['transaction_count']; ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <a href="dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Monthly trend chart
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        const monthlyData = {
            labels: [
                <?php
                foreach ($monthly_data as $row) {
                    echo "'" . date('M Y', strtotime($row['month'] . '-01')) . "', ";
                }
                ?>
            ],
            datasets: [{
                label: 'Deposit',
                data: [
                    <?php
                    foreach ($monthly_data as $row) {
                        echo $row['deposits'] . ", ";
                    }
                    ?>
                ],
                borderColor: 'rgb(40, 167, 69)',
                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                tension: 0.1
            }, {
                label: 'Penarikan',
                data: [
                    <?php
                    foreach ($monthly_data as $row) {
                        echo $row['withdrawals'] . ", ";
                    }
                    ?>
                ],
                borderColor: 'rgb(220, 53, 69)',
                backgroundColor: 'rgba(220, 53, 69, 0.1)',
                tension: 0.1
            }]
        };

        new Chart(monthlyCtx, {
            type: 'line',
            data: monthlyData,
            options: {
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: 'Trend Deposit vs Penarikan'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(value) {
                                return 'Rp ' + value.toLocaleString('id-ID');
                            }
                        }
                    }
                }
            }
        });

        // Distribution pie chart
        const distributionCtx = document.getElementById('distributionChart').getContext('2d');
        const distributionData = {
            labels: [
                <?php
                $savings_distribution->data_seek(0);
                while ($row = $savings_distribution->fetch_assoc()) {
                    echo "'" . addslashes($row['name']) . "', ";
                }
                ?>
            ],
            datasets: [{
                data: [
                    <?php
                    $savings_distribution->data_seek(0);
                    while ($row = $savings_distribution->fetch_assoc()) {
                        echo $row['amount'] . ", ";
                    }
                    ?>
                ],
                backgroundColor: [
                    'rgba(255, 99, 132, 0.8)',
                    'rgba(54, 162, 235, 0.8)',
                    'rgba(255, 205, 86, 0.8)',
                    'rgba(75, 192, 192, 0.8)',
                    'rgba(153, 102, 255, 0.8)',
                    'rgba(255, 159, 64, 0.8)'
                ],
                borderWidth: 1
            }]
        };

        new Chart(distributionCtx, {
            type: 'pie',
            data: distributionData,
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const label = context.label || '';
                                const value = context.parsed;
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const percentage = ((value / total) * 100).toFixed(1);
                                return label + ': Rp ' + value.toLocaleString('id-ID') + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>
