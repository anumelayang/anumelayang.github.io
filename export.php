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

if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    // Set headers for Excel download
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename=laporan_keuangan_' . date('Y-m-d') . '.xls');
    header('Cache-Control: max-age=0');

    // Start Excel content
    echo "<html xmlns:o=\"urn:schemas-microsoft-com:office:office\" xmlns:x=\"urn:schemas-microsoft-com:office:excel\" xmlns=\"http://www.w3.org/TR/REC-html40\">";
    echo "<head><meta charset=\"utf-8\"><title>Laporan Keuangan</title></head><body>";

    // Title
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><td colspan='8' style='text-align: center; font-size: 18px; font-weight: bold; background-color: #007bff; color: white;'>LAPORAN KEUANGAN LENGKAP - " . date('d/m/Y') . "</td></tr>";
    echo "<tr><td colspan='8' style='text-align: center; font-size: 12px;'>Dibuat pada: " . date('d/m/Y H:i:s') . "</td></tr>";
    echo "<tr><td colspan='8'></td></tr>"; // Empty row

    // Get savings summary
    $stmt = $conn->prepare("
        SELECT
            COUNT(*) as total_savings,
            SUM(amount) as total_amount
        FROM savings
        WHERE user_id = ?
    ");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $summary = $stmt->get_result()->fetch_assoc();

    // Summary section
    echo "<tr><td colspan='8' style='text-align: center; font-weight: bold; background-color: #f8f9fa;'>RINGKASAN KEUANGAN</td></tr>";
    echo "<tr><td colspan='2' style='font-weight: bold;'>Total Tabungan:</td><td colspan='6'>" . $summary['total_savings'] . " tabungan</td></tr>";
    echo "<tr><td colspan='2' style='font-weight: bold;'>Total Saldo Tabungan:</td><td colspan='6'>Rp " . number_format($summary['total_amount'], 0, ',', '.') . "</td></tr>";
    echo "<tr><td colspan='8'></td></tr>"; // Empty row

    // Get income/expense summary for current month from both tables
    $stmt = $conn->prepare("
        SELECT
            SUM(CASE WHEN type = 'deposit' THEN amount ELSE 0 END) as monthly_income,
            SUM(CASE WHEN type = 'withdraw' THEN amount ELSE 0 END) as monthly_expense
        FROM transactions
        WHERE savings_id IN (SELECT id FROM savings WHERE user_id = ?)
        AND MONTH(created_at) = MONTH(CURRENT_DATE())
        AND YEAR(created_at) = YEAR(CURRENT_DATE())
    ");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $monthly_data = $stmt->get_result()->fetch_assoc();

    // Get income/expense from income_expense table
    $stmt = $conn->prepare("
        SELECT
            SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as ie_monthly_income,
            SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as ie_monthly_expense
        FROM income_expense
        WHERE user_id = ?
        AND MONTH(created_at) = MONTH(CURRENT_DATE())
        AND YEAR(created_at) = YEAR(CURRENT_DATE())
    ");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $ie_monthly_data = $stmt->get_result()->fetch_assoc();

    // Combine the data
    $monthly_data['monthly_income'] = ($monthly_data['monthly_income'] ?? 0) + ($ie_monthly_data['ie_monthly_income'] ?? 0);
    $monthly_data['monthly_expense'] = ($monthly_data['monthly_expense'] ?? 0) + ($ie_monthly_data['ie_monthly_expense'] ?? 0);

    // Monthly summary
    echo "<tr><td colspan='8' style='text-align: center; font-weight: bold; background-color: #e9ecef;'>RINGKASAN BULAN INI (" . date('M Y') . ")</td></tr>";
    echo "<tr><td colspan='2' style='font-weight: bold;'>Total Pemasukan:</td><td colspan='6' style='color: #28a745;'>Rp " . number_format($monthly_data['monthly_income'] ?? 0, 0, ',', '.') . "</td></tr>";
    echo "<tr><td colspan='2' style='font-weight: bold;'>Total Pengeluaran:</td><td colspan='6' style='color: #dc3545;'>Rp " . number_format($monthly_data['monthly_expense'] ?? 0, 0, ',', '.') . "</td></tr>";
    echo "<tr><td colspan='2' style='font-weight: bold;'>Saldo Bersih:</td><td colspan='6' style='color: #007bff;'>Rp " . number_format(($monthly_data['monthly_income'] ?? 0) - ($monthly_data['monthly_expense'] ?? 0), 0, ',', '.') . "</td></tr>";
    echo "<tr><td colspan='8'></td></tr>"; // Empty row

    // Headers for transactions
    echo "<tr style='background-color: #007bff; color: white; font-weight: bold;'>";
    echo "<td style='width: 12%;'>Tanggal</td>";
    echo "<td style='width: 15%;'>Nama Tabungan</td>";
    echo "<td style='width: 8%;'>Jenis</td>";
    echo "<td style='width: 12%;'>Jumlah</td>";
    echo "<td style='width: 25%;'>Deskripsi</td>";
    echo "<td style='width: 10%;'>Kategori</td>";
    echo "<td style='width: 8%;'>Pengguna</td>";
    echo "<td style='width: 10%;'>Sumber</td>";
    echo "</tr>";

    // Get all transactions for the user with categorization from both tables
    $stmt = $conn->prepare("
        SELECT
            t.created_at,
            s.name as savings_name,
            t.type,
            t.amount,
            t.description,
            u.username,
            CASE
                WHEN t.type = 'deposit' THEN
                    CASE
                        WHEN LOWER(t.description) LIKE '%gaji%' OR LOWER(t.description) LIKE '%salary%' THEN 'Gaji'
                        WHEN LOWER(t.description) LIKE '%bonus%' THEN 'Bonus'
                        WHEN LOWER(t.description) LIKE '%uang saku%' OR LOWER(t.description) LIKE '%pocket money%' THEN 'Uang Saku'
                        WHEN LOWER(t.description) LIKE '%hadiah%' OR LOWER(t.description) LIKE '%gift%' THEN 'Hadiah'
                        WHEN LOWER(t.description) LIKE '%penjualan%' OR LOWER(t.description) LIKE '%sale%' THEN 'Penjualan'
                        ELSE 'Pemasukan Lain'
                    END
                WHEN t.type = 'withdraw' THEN
                    CASE
                        WHEN LOWER(t.description) LIKE '%makan%' OR LOWER(t.description) LIKE '%food%' THEN 'Makanan'
                        WHEN LOWER(t.description) LIKE '%transport%' OR LOWER(t.description) LIKE '%angkot%' OR LOWER(t.description) LIKE '%bensin%' THEN 'Transportasi'
                        WHEN LOWER(t.description) LIKE '%belanja%' OR LOWER(t.description) LIKE '%shopping%' THEN 'Belanja'
                        WHEN LOWER(t.description) LIKE '%pulsa%' OR LOWER(t.description) LIKE '%internet%' THEN 'Komunikasi'
                        WHEN LOWER(t.description) LIKE '%listrik%' OR LOWER(t.description) LIKE '%air%' OR LOWER(t.description) LIKE '%tagihan%' THEN 'Tagihan'
                        WHEN LOWER(t.description) LIKE '%hiburan%' OR LOWER(t.description) LIKE '%entertainment%' THEN 'Hiburan'
                        WHEN LOWER(t.description) LIKE '%pendidikan%' OR LOWER(t.description) LIKE '%sekolah%' THEN 'Pendidikan'
                        WHEN LOWER(t.description) LIKE '%kesehatan%' OR LOWER(t.description) LIKE '%obat%' THEN 'Kesehatan'
                        ELSE 'Pengeluaran Lain'
                    END
            END as category,
            CASE WHEN t.type = 'deposit' THEN 'Pemasukan' ELSE 'Pengeluaran' END as source_type,
            'Tabungan' as source_table
        FROM transactions t
        JOIN savings s ON t.savings_id = s.id
        JOIN users u ON t.user_id = u.id
        WHERE s.user_id = ? OR EXISTS (
            SELECT 1 FROM shared_savings ss
            WHERE ss.savings_id = s.id AND (ss.user1_id = ? OR ss.user2_id = ?)
        )
        ORDER BY t.created_at DESC
    ");
    $stmt->bind_param("iii", $_SESSION['user_id'], $_SESSION['user_id'], $_SESSION['user_id']);
    $stmt->execute();
    $savings_transactions = $stmt->get_result();

    // Get income/expense transactions
    $stmt = $conn->prepare("
        SELECT
            ie.created_at,
            ie.category as savings_name,
            ie.type,
            ie.amount,
            ie.description,
            u.username,
            ie.category,
            CASE WHEN ie.type = 'income' THEN 'Pemasukan' ELSE 'Pengeluaran' END as source_type,
            'Pemasukan/Pengeluaran' as source_table
        FROM income_expense ie
        JOIN users u ON ie.user_id = u.id
        WHERE ie.user_id = ?
        ORDER BY ie.created_at DESC
    ");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $income_expense_transactions = $stmt->get_result();

    // Combine all transactions
    $all_transactions = [];
    while ($transaction = $savings_transactions->fetch_assoc()) {
        $all_transactions[] = $transaction;
    }
    while ($transaction = $income_expense_transactions->fetch_assoc()) {
        $all_transactions[] = $transaction;
    }

    // Sort by date descending
    usort($all_transactions, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });

    // Write transaction data
    $total_deposit = 0;
    $total_withdraw = 0;
    $category_totals = [];
    foreach ($all_transactions as $transaction) {
        $bg_color = ($transaction['type'] == 'deposit' || $transaction['type'] == 'income') ? '#d4edda' : '#f8d7da';
        $type_text = ($transaction['type'] == 'deposit' || $transaction['type'] == 'income') ? 'Deposit' : 'Penarikan';
        $amount_formatted = 'Rp ' . number_format($transaction['amount'], 0, ',', '.');

        if ($transaction['type'] == 'deposit' || $transaction['type'] == 'income') {
            $total_deposit += $transaction['amount'];
        } else {
            $total_withdraw += $transaction['amount'];
        }

        // Track category totals
        if (!isset($category_totals[$transaction['category']])) {
            $category_totals[$transaction['category']] = ['income' => 0, 'expense' => 0];
        }
        if ($transaction['type'] == 'deposit' || $transaction['type'] == 'income') {
            $category_totals[$transaction['category']]['income'] += $transaction['amount'];
        } else {
            $category_totals[$transaction['category']]['expense'] += $transaction['amount'];
        }

        echo "<tr style='background-color: $bg_color;'>";
        echo "<td>" . date('d/m/Y H:i', strtotime($transaction['created_at'])) . "</td>";
        echo "<td>" . htmlspecialchars($transaction['savings_name']) . "</td>";
        echo "<td>$type_text</td>";
        echo "<td style='text-align: right;'>$amount_formatted</td>";
        echo "<td>" . htmlspecialchars($transaction['description']) . "</td>";
        echo "<td>" . htmlspecialchars($transaction['category']) . "</td>";
        echo "<td>" . htmlspecialchars($transaction['username']) . "</td>";
        echo "<td>" . htmlspecialchars($transaction['source_type']) . "</td>";
        echo "</tr>";
    }

    // Summary totals
    echo "<tr><td colspan='8'></td></tr>"; // Empty row
    echo "<tr style='background-color: #f8f9fa; font-weight: bold;'>";
    echo "<td colspan='3'>TOTAL PEMASUKAN:</td>";
    echo "<td colspan='5' style='text-align: right; color: #28a745;'>Rp " . number_format($total_deposit, 0, ',', '.') . "</td>";
    echo "</tr>";
    echo "<tr style='background-color: #f8f9fa; font-weight: bold;'>";
    echo "<td colspan='3'>TOTAL PENGELUARAN:</td>";
    echo "<td colspan='5' style='text-align: right; color: #dc3545;'>Rp " . number_format($total_withdraw, 0, ',', '.') . "</td>";
    echo "</tr>";
    echo "<tr style='background-color: #f8f9fa; font-weight: bold;'>";
    echo "<td colspan='3'>NET SAVINGS:</td>";
    echo "<td colspan='5' style='text-align: right; color: #007bff;'>Rp " . number_format($total_deposit - $total_withdraw, 0, ',', '.') . "</td>";
    echo "</tr>";

    // Category breakdown
    echo "<tr><td colspan='8'></td></tr>"; // Empty row
    echo "<tr><td colspan='8' style='text-align: center; font-weight: bold; background-color: #e9ecef;'>BREAKDOWN PER KATEGORI</td></tr>";

    foreach ($category_totals as $category => $totals) {
        if ($totals['income'] > 0 || $totals['expense'] > 0) {
            echo "<tr style='background-color: #f8f9fa;'>";
            echo "<td colspan='2' style='font-weight: bold;'>$category</td>";
            echo "<td colspan='2' style='text-align: right; color: #28a745;'>Pemasukan: Rp " . number_format($totals['income'], 0, ',', '.') . "</td>";
            echo "<td colspan='4' style='text-align: right; color: #dc3545;'>Pengeluaran: Rp " . number_format($totals['expense'], 0, ',', '.') . "</td>";
            echo "</tr>";
        }
    }

    echo "</table>";
    echo "</body></html>";
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Export Data - Tabungan App</title>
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
                <a class="nav-link" href="statistics.php">Statistik</a>
                <a class="nav-link" href="income_expense.php">Pemasukan & Pengeluaran</a>
                <a class="nav-link active" href="export.php">Export</a>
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
                <a class="nav-link py-3 active" href="export.php">Export</a>
                <a class="nav-link py-3" href="profile.php">Profil</a>
                <a class="nav-link py-3 text-danger" href="logout.php">Logout</a>
            </div>
        </div>
    </div>

    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h2 class="mb-0">Export Data Tabungan</h2>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-info"><?php echo $message; ?></div>
                        <?php endif; ?>

                        <div class="alert alert-info">
                            <h5><i class="fas fa-info-circle"></i> Informasi Export</h5>
                            <p>Export laporan keuangan lengkap dalam format Excel (.xls) yang mencakup pemasukan, pengeluaran, dan tabungan. Laporan akan membedakan antara pemasukan gaji dan pengeluaran berdasarkan kategori yang telah dibeli.</p>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <div class="card h-100">
                                    <div class="card-header bg-success text-white">
                                        <h5 class="mb-0"><i class="fas fa-file-excel"></i> Export Laporan Keuangan</h5>
                                    </div>
                                    <div class="card-body text-center">
                                        <p class="card-text">Download laporan keuangan lengkap dengan kategori pemasukan dan pengeluaran</p>
                                        <a href="export.php?export=excel" class="btn btn-success btn-lg">
                                            <i class="fas fa-download"></i> Download Excel
                                        </a>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="card h-100">
                                    <div class="card-header bg-primary text-white">
                                        <h5 class="mb-0"><i class="fas fa-chart-line"></i> Lihat Statistik</h5>
                                    </div>
                                    <div class="card-body text-center">
                                        <p class="card-text">Lihat analisis dan grafik data tabungan Anda</p>
                                        <a href="statistics.php" class="btn btn-primary btn-lg">
                                            <i class="fas fa-chart-bar"></i> Buka Statistik
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-4">
                            <h5>Format Laporan Excel Lengkap:</h5>
                            <div class="row">
                                <div class="col-md-6">
                                    <h6>Ringkasan Keuangan:</h6>
                                    <ul class="list-group list-group-flush">
                                        <li class="list-group-item">Total jumlah tabungan</li>
                                        <li class="list-group-item">Total saldo tabungan</li>
                                        <li class="list-group-item">Total pemasukan bulan ini</li>
                                        <li class="list-group-item">Total pengeluaran bulan ini</li>
                                        <li class="list-group-item">Saldo bersih bulan ini</li>
                                    </ul>
                                </div>
                                <div class="col-md-6">
                                    <h6>Detail Transaksi:</h6>
                                    <ul class="list-group list-group-flush">
                                        <li class="list-group-item">Tanggal dan waktu transaksi</li>
                                        <li class="list-group-item">Nama tabungan</li>
                                        <li class="list-group-item">Jenis (Deposit/Penarikan)</li>
                                        <li class="list-group-item">Jumlah nominal (Rp)</li>
                                        <li class="list-group-item">Deskripsi transaksi</li>
                                        <li class="list-group-item"><strong>Kategori</strong> (Gaji, Makanan, Transportasi, dll.)</li>
                                        <li class="list-group-item">Nama pengguna</li>
                                        <li class="list-group-item">Sumber (Pemasukan/Pengeluaran)</li>
                                    </ul>
                                </div>
                            </div>
                            <div class="mt-3">
                                <h6>Breakdown Per Kategori:</h6>
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item"><strong>Pemasukan:</strong> Gaji, Bonus, Uang Saku, Hadiah, Penjualan, dll.</li>
                                    <li class="list-group-item"><strong>Pengeluaran:</strong> Makanan, Transportasi, Belanja, Komunikasi, Tagihan, Hiburan, Pendidikan, Kesehatan, dll.</li>
                                    <li class="list-group-item">Total per kategori dengan breakdown pemasukan vs pengeluaran</li>
                                </ul>
                            </div>
                            <div class="mt-3">
                                <h6>Ringkasan Total:</h6>
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item">Total Pemasukan</li>
                                    <li class="list-group-item">Total Pengeluaran</li>
                                    <li class="list-group-item">Net Savings (Pemasukan - Pengeluaran)</li>
                                </ul>
                            </div>
                        </div>

                        <div class="mt-4 text-center">
                            <a href="dashboard.php" class="btn btn-secondary">Kembali ke Dashboard</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
