<?php
require_once 'config.php';

if (!isLoggedIn()) {
    header('Location: index.php');
    exit();
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = sanitize($_POST['name']);
    $amount = floatval($_POST['amount']);
    $partner_username = sanitize($_POST['partner_username']);

    // Check if partner exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->bind_param("s", $partner_username);
    $stmt->execute();
    $partner = $stmt->get_result()->fetch_assoc();

    if ($partner) {
        // Create savings
        $stmt = $conn->prepare("INSERT INTO savings (user_id, name, amount, type) VALUES (?, ?, ?, 'shared')");
        $stmt->bind_param("isd", $_SESSION['user_id'], $name, $amount);

        if ($stmt->execute()) {
            $savings_id = $conn->insert_id;

            // Create shared link
            $stmt = $conn->prepare("INSERT INTO shared_savings (savings_id, user1_id, user2_id) VALUES (?, ?, ?)");
            $stmt->bind_param("iii", $savings_id, $_SESSION['user_id'], $partner['id']);

            if ($stmt->execute()) {
                $message = 'Tabungan bersama berhasil dibuat!';
            } else {
                $message = 'Gagal membuat link bersama: ' . $conn->error;
            }
        } else {
            $message = 'Gagal membuat tabungan: ' . $conn->error;
        }
    } else {
        $message = 'Username partner tidak ditemukan!';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Tabungan Bersama - Tabungan App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="#">Tabungan App</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="dashboard.php">Dashboard</a>
                <a class="nav-link" href="logout.php">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header">
                        <h2 class="mb-0">Buat Tabungan Bersama</h2>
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
                                <input type="text" name="partner_username" class="form-control" placeholder="Username Partner" required>
                            </div>
                            <button type="submit" class="btn btn-success w-100">Buat Tabungan Bersama</button>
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
