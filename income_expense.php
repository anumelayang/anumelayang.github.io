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

// Get period type (weekly or monthly)
$period = isset($_GET['period']) ? $_GET['period'] : 'monthly';
$period = in_array($period, ['weekly', 'monthly']) ? $period : 'monthly';

// Get income/expense data based on period
if ($period === 'weekly') {
    $stmt = $conn->prepare("
        SELECT
            YEAR(created_at) as year,
            WEEK(created_at) as week,
            DATE_FORMAT(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY), '%Y-%m-%d') as week_start,
            DATE_FORMAT(DATE_ADD(DATE_SUB(created_at, INTERVAL WEEKDAY(created_at) DAY), INTERVAL 6 DAY), '%Y-%m-%d') as week_end,
            SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
            SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expense,
            COUNT(*) as total_transactions
        FROM income_expense
        WHERE user_id = ?
        GROUP BY YEAR(created_at), WEEK(created_at)
        ORDER BY year DESC, week DESC
        LIMIT 12
    ");
} else {
    $stmt = $conn->prepare("
        SELECT
            YEAR(created_at) as year,
            MONTH(created_at) as month,
            DATE_FORMAT(created_at, '%M %Y') as month_name,
            SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
            SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expense,
            COUNT(*) as total_transactions
        FROM income_expense
        WHERE user_id = ?
        GROUP BY YEAR(created_at), MONTH(created_at)
        ORDER BY year DESC, month DESC
        LIMIT 12
    ");
}

$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$period_data = $stmt->get_result();

// Get recent transactions
$stmt = $conn->prepare("SELECT * FROM income_expense WHERE user_id = ? ORDER BY created_at DESC LIMIT 20");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$recent_transactions = $stmt->get_result();

// Get category summary for current month
$stmt = $conn->prepare("
    SELECT
        category,
        type,
        SUM(amount) as total_amount,
        COUNT(*) as transaction_count
    FROM income_expense
    WHERE user_id = ? AND MONTH(created_at) = MONTH(CURRENT_DATE()) AND YEAR(created_at) = YEAR(CURRENT_DATE())
    GROUP BY category, type
    ORDER BY total_amount DESC
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$category_summary = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pemasukan & Pengeluaran - Tabungan App</title>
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
                <a class="nav-link" href="statistics.php">Statistik</a>
                <a class="nav-link active" href="income_expense.php">Pemasukan & Pengeluaran</a>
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
                <a class="nav-link py-3 active" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link py-3" href="export.php">Export</a>
                <a class="nav-link py-3" href="profile.php">Profil</a>
                <a class="nav-link py-3 text-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="mb-0">Pemasukan & Pengeluaran</h2>
            <a href="add_income_expense.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Tambah Transaksi
            </a>
        </div>

        <!-- Period Selection -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Pilih Periode</h5>
                        <div class="btn-group" role="group">
                            <a href="?period=weekly" class="btn btn-outline-primary <?php echo $period === 'weekly' ? 'active' : ''; ?>">Mingguan</a>
                            <a href="?period=monthly" class="btn btn-outline-primary <?php echo $period === 'monthly' ? 'active' : ''; ?>">Bulanan</a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Ringkasan Bulan Ini</h5>
                        <?php
                        $monthly_income = 0;
                        $monthly_expense = 0;
                        $category_summary->data_seek(0);
                        while ($cat = $category_summary->fetch_assoc()) {
                            if ($cat['type'] == 'income') {
                                $monthly_income += $cat['total_amount'];
                            } else {
                                $monthly_expense += $cat['total_amount'];
                            }
                        }
                        $net_balance = $monthly_income - $monthly_expense;
                        ?>
                        <div class="row text-center">
                            <div class="col-4">
                                <div class="text-success">
                                    <strong>Rp <?php echo number_format($monthly_income, 0, ',', '.'); ?></strong>
                                    <br><small>Pemasukan</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="text-danger">
                                    <strong>Rp <?php echo number_format($monthly_expense, 0, ',', '.'); ?></strong>
                                    <br><small>Pengeluaran</small>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="<?php echo $net_balance >= 0 ? 'text-success' : 'text-danger'; ?>">
                                    <strong>Rp <?php echo number_format($net_balance, 0, ',', '.'); ?></strong>
                                    <br><small>Saldo Bersih</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chart -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Grafik <?php echo $period === 'weekly' ? 'Mingguan' : 'Bulanan'; ?> - Pemasukan vs Pengeluaran</h5>
                    </div>
                    <div class="card-body">
                        <canvas id="periodChart" width="800" height="400"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Transactions and Category Summary -->
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Transaksi Terbaru</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Kategori</th>
                                        <th>Jenis</th>
                                        <th>Jumlah</th>
                                        <th>Deskripsi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($transaction = $recent_transactions->fetch_assoc()): ?>
                                        <tr class="<?php echo $transaction['type'] == 'income' ? 'table-success' : 'table-danger'; ?>">
                                            <td><?php echo date('d/m/Y H:i', strtotime($transaction['created_at'])); ?></td>
                                            <td><?php echo htmlspecialchars($transaction['category']); ?></td>
                                            <td><?php echo ucfirst($transaction['type']); ?></td>
                                            <td>Rp <?php echo number_format($transaction['amount'], 0, ',', '.'); ?></td>
                                            <td><?php echo htmlspecialchars(substr($transaction['description'], 0, 30)); ?><?php echo strlen($transaction['description']) > 30 ? '...' : ''; ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Kategori Bulan Ini</h5>
                    </div>
                    <div class="card-body">
                        <?php
                        $category_summary->data_seek(0);
                        $income_categories = [];
                        $expense_categories = [];

                        while ($cat = $category_summary->fetch_assoc()) {
                            if ($cat['type'] == 'income') {
                                $income_categories[] = $cat;
                            } else {
                                $expense_categories[] = $cat;
                            }
                        }

                        // Sort by amount descending
                        usort($income_categories, function($a, $b) { return $b['total_amount'] - $a['total_amount']; });
                        usort($expense_categories, function($a, $b) { return $b['total_amount'] - $a['total_amount']; });
                        ?>

                        <h6 class="text-success">Pemasukan</h6>
                        <?php foreach (array_slice($income_categories, 0, 3) as $cat): ?>
                            <div class="d-flex justify-content-between">
                                <small><?php echo htmlspecialchars($cat['category']); ?></small>
                                <small class="text-success">Rp <?php echo number_format($cat['total_amount'], 0, ',', '.'); ?></small>
                            </div>
                        <?php endforeach; ?>

                        <hr>

                        <h6 class="text-danger">Pengeluaran</h6>
                        <?php foreach (array_slice($expense_categories, 0, 3) as $cat): ?>
                            <div class="d-flex justify-content-between">
                                <small><?php echo htmlspecialchars($cat['category']); ?></small>
                                <small class="text-danger">Rp <?php echo number_format($cat['total_amount'], 0, ',', '.'); ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Data Table -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Detail <?php echo $period === 'weekly' ? 'Mingguan' : 'Bulanan'; ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Periode</th>
                                        <th>Pemasukan</th>
                                        <th>Pengeluaran</th>
                                        <th>Saldo Bersih</th>
                                        <th>Total Transaksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $total_income = 0;
                                    $total_expense = 0;
                                    $total_transactions = 0;

                                    $period_data->data_seek(0);
                                    while ($row = $period_data->fetch_assoc()):
                                        $net_balance = $row['income'] - $row['expense'];
                                        $total_income += $row['income'];
                                        $total_expense += $row['expense'];
                                        $total_transactions += $row['total_transactions'];

                                        $period_label = $period === 'weekly'
                                            ? "Minggu " . date('d/m', strtotime($row['week_start'])) . " - " . date('d/m/Y', strtotime($row['week_end']))
                                            : $row['month_name'];
                                    ?>
                                    <tr>
                                        <td><?php echo $period_label; ?></td>
                                        <td class="text-success">Rp <?php echo number_format($row['income'], 0, ',', '.'); ?></td>
                                        <td class="text-danger">Rp <?php echo number_format($row['expense'], 0, ',', '.'); ?></td>
                                        <td class="<?php echo $net_balance >= 0 ? 'text-success' : 'text-danger'; ?>">
                                            Rp <?php echo number_format($net_balance, 0, ',', '.'); ?>
                                        </td>
                                        <td><?php echo $row['total_transactions']; ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-dark">
                                        <th>Total</th>
                                        <th class="text-success">Rp <?php echo number_format($total_income, 0, ',', '.'); ?></th>
                                        <th class="text-danger">Rp <?php echo number_format($total_expense, 0, ',', '.'); ?></th>
                                        <th class="<?php echo ($total_income - $total_expense) >= 0 ? 'text-success' : 'text-danger'; ?>">
                                            Rp <?php echo number_format($total_income - $total_expense, 0, ',', '.'); ?>
                                        </th>
                                        <th><?php echo $total_transactions; ?></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-4">
            <a href="dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Period chart
        const periodCtx = document.getElementById('periodChart').getContext('2d');
        const periodData = {
            labels: [
                <?php
                $period_data->data_seek(0);
                while ($row = $period_data->fetch_assoc()) {
                    $label = $period === 'weekly'
                        ? "Minggu " . date('d/m', strtotime($row['week_start'])) . "-" . date('d/m', strtotime($row['week_end']))
                        : $row['month_name'];
                    echo "'" . addslashes($label) . "', ";
                }
                ?>
            ],
            datasets: [{
                label: 'Pemasukan',
                data: [
                    <?php
                    $period_data->data_seek(0);
                    while ($row = $period_data->fetch_assoc()) {
                        echo $row['income'] . ", ";
                    }
                    ?>
                ],
                borderColor: 'rgb(40, 167, 69)',
                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                tension: 0.1
            }, {
                label: 'Pengeluaran',
                data: [
                    <?php
                    $period_data->data_seek(0);
                    while ($row = $period_data->fetch_assoc()) {
                        echo $row['expense'] . ", ";
                    }
                    ?>
                ],
                borderColor: 'rgb(220, 53, 69)',
                backgroundColor: 'rgba(220, 53, 69, 0.1)',
                tension: 0.1
            }]
        };

        new Chart(periodCtx, {
            type: 'line',
            data: periodData,
            options: {
                responsive: true,
                plugins: {
                    title: {
                        display: true,
                        text: 'Trend Pemasukan vs Pengeluaran <?php echo $period === 'weekly' ? 'Mingguan' : 'Bulanan'; ?>'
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
    </script>
</body>
</html>
