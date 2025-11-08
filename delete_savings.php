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

// Delete transactions first (due to foreign key constraint)
$stmt = $conn->prepare("DELETE FROM transactions WHERE savings_id = ?");
$stmt->bind_param("i", $savings_id);
$stmt->execute();

// Delete shared savings link if exists
$stmt = $conn->prepare("DELETE FROM shared_savings WHERE savings_id = ?");
$stmt->bind_param("i", $savings_id);
$stmt->execute();

// Delete the savings
$stmt = $conn->prepare("DELETE FROM savings WHERE id = ?");
$stmt->bind_param("i", $savings_id);
$stmt->execute();

header('Location: dashboard.php');
exit();
?>
