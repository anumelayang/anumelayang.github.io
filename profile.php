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
$message = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['update_theme'])) {
        $theme = sanitize($_POST['theme']);
        $stmt = $conn->prepare("UPDATE users SET theme = ? WHERE id = ?");
        $stmt->bind_param("si", $theme, $_SESSION['user_id']);
        if ($stmt->execute()) {
            $message = 'Tema berhasil diubah!';
            $user['theme'] = $theme;
        } else {
            $message = 'Gagal mengubah tema.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil - Tabungan App</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="themes/<?php echo $user['theme']; ?>.css">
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
                        <h2 class="mb-0">Profil Pengguna</h2>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert alert-info"><?php echo $message; ?></div>
                        <?php endif; ?>

                        <div class="mb-4">
                            <h5>Informasi Profil</h5>
                            <p><strong>Username:</strong> <?php echo htmlspecialchars($user['username']); ?></p>
                            <p><strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                            <p><strong>Tema Saat Ini:</strong> <?php echo htmlspecialchars($user['theme']); ?></p>
                        </div>

                        <form method="post">
                            <div class="mb-3">
                                <label for="theme" class="form-label">Pilih Tema:</label>
                                <select name="theme" id="theme" class="form-select">
                                    <option value="default" <?php echo $user['theme'] == 'default' ? 'selected' : ''; ?>>Default</option>
                                    <option value="dark" <?php echo $user['theme'] == 'dark' ? 'selected' : ''; ?>>Gelap</option>
                                    <option value="light" <?php echo $user['theme'] == 'light' ? 'selected' : ''; ?>>Terang</option>
                                    <option value="blue" <?php echo $user['theme'] == 'blue' ? 'selected' : ''; ?>>Biru</option>
                                    <option value="green" <?php echo $user['theme'] == 'green' ? 'selected' : ''; ?>>Hijau</option>
                                    <option value="pink" <?php echo $user['theme'] == 'pink' ? 'selected' : ''; ?>>Pink</option>
                                </select>
                            </div>
                            <button type="submit" name="update_theme" class="btn btn-primary w-100">Ubah Tema</button>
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
