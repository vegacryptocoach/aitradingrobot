<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// Database Connection
$conn = new mysqli("localhost", "root", "", "mywebsite");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = '';

// Handle Actions
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Update Balance
    if (isset($_POST['update_balance'])) {
        $id = intval($_POST['id']);
        $new_balance = floatval($_POST['new_balance']);
        $stmt = $conn->prepare("UPDATE userdata SET account_balance = ? WHERE id = ?");
        $stmt->bind_param("di", $new_balance, $id);
        $stmt->execute();
        $message = "Balance updated.";
        $stmt->close();
    }

    // Promote/Demote User - Save rank_name directly to 'rank' column
    if (isset($_POST['assign_rank'])) {
        $user_id = intval($_POST['id']);
        $selected_rank = trim($_POST['rank_name']);

        // Allow empty to remove rank
        if ($selected_rank === '') {
            $selected_rank = null;
        }

        $stmt = $conn->prepare("UPDATE userdata SET rank = ? WHERE id = ?");
        $stmt->bind_param("si", $selected_rank, $user_id);
        $stmt->execute();
        $message = "User rank updated to: " . ($selected_rank ?: 'No Rank');
        $stmt->close();
    }

    // Reset Password
    if (isset($_POST['update_password'])) {
        $id = intval($_POST['id']);
        $pass1 = trim($_POST['new_password']);
        $pass2 = trim($_POST['confirm_password']);

        if ($pass1 !== $pass2) {
            $message = "Passwords do not match!";
        } elseif (strlen($pass1) < 8) {
            $message = "Password must be at least 8 characters!";
        } else {
            $hash = password_hash($pass1, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE userdata SET password_hash = ? WHERE id = ?");
            $stmt->bind_param("si", $hash, $id);
            $stmt->execute();
            $message = "Password reset successfully!";
            $stmt->close();
        }
    }

    // Delete User
    if (isset($_POST['delete_user'])) {
        $id = intval($_POST['id']);
        $conn->begin_transaction();
        try {
            $conn->query("DELETE FROM crypto_withdrawals WHERE id = $id");
            $conn->query("DELETE FROM userdata WHERE id = $id");
            $conn->commit();
            $message = "User deleted successfully.";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Delete failed.";
        }
    }
}

// Fetch all ranks from ranks table + add "beginner" manually
$ranks = ['beginner' => 'beginner']; // Default rank always available
$result = $conn->query("SELECT rank_name FROM ranks ORDER BY monthly_salary DESC");
while ($row = $result->fetch_assoc()) {
    $ranks[$row['rank_name']] = $row['rank_name'];
}

// Fetch users
$search = isset($_GET['search']) ? $conn->real_escape_string($_GET['search']) : '';
$where = $search ? "WHERE username LIKE '%$search%'" : "";

$sql = "SELECT id, username, counsellor_username, account_balance, date_joined, rank 
        FROM userdata 
        $where 
        ORDER BY date_joined DESC";

$users = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Billionaire Trade</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { background: #0f172a; color: white; font-family: 'Segoe UI', sans-serif; }
        .container { max-width: 1400px; margin: 0 auto; padding: 2rem; }
        .card { background: #1e293b; border-radius: 1.5rem; padding: 2rem; box-shadow: 0 10px 30px rgba(0,0,0,0.6); margin-bottom: 2rem; }
        table { width: 100%; border-collapse: separate; border-spacing: 0 0.75rem; }
        th { background: #334155; padding: 1rem; text-align: left; }
        td { background: #1e293b; padding: 1rem; vertical-align: middle; }
        .btn { padding: 0.6rem 1rem; border-radius: 0.75rem; font-weight: bold; transition: 0.3s; }
        .btn:hover { transform: scale(1.05); }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="text-5xl font-bold text-cyan-400 text-center mb-6">Manage Users</h1>

        <div class="text-center mb-8">
            <a href="manage-ranks.php" class="text-yellow-400 text-xl hover:underline font-bold">
                <i class="fas fa-trophy mr-2"></i> Click here to Manage Ranks (Add/Edit Rank Details)
            </a>
        </div>

        <?php if ($message): ?>
            <div class="bg-green-600 p-5 rounded-xl text-center mb-8 font-bold text-lg">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Search -->
        <div class="card">
            <form method="GET" class="flex gap-4">
                <input type="text" name="search" placeholder="Search by username..." value="<?= htmlspecialchars($search) ?>"
                       class="flex-1 p-4 bg-gray-800 rounded-lg border border-gray-700">
                <button class="btn bg-blue-600">Search</button>
            </form>
        </div>

        <!-- Users Table -->
        <div class="card overflow-x-auto">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Counsellor</th>
                        <th>Current Rank</th>
                        <th>Balance</th>
                        <th>Joined</th>
                        <th>Promote / Demote</th>
                        <th>Update Balance</th>
                        <th>Reset Password</th>
                        <th>Delete</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($users)): ?>
                        <tr><td colspan="10" class="text-center py-10 text-gray-400 text-xl">No users found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= $user['id'] ?></td>
                            <td><strong><?= htmlspecialchars($user['username']) ?></strong></td>
                            <td><?= htmlspecialchars($user['counsellor_username'] ?? '-') ?></td>
                            <td>
                                <span class="bg-purple-700 px-4 py-2 rounded-full font-bold">
                                    <?= htmlspecialchars($user['rank'] ?: 'No Rank') ?>
                                </span>
                            </td>
                            <td><?= number_format($user['account_balance'], 2) ?> USDT</td>
                            <td><?= $user['date_joined'] ?></td>

                            <!-- Promote/Demote -->
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="id" value="<?= $user['id'] ?>">
                                    <select name="rank_name" class="w-full p-2 bg-gray-800 rounded mb-2 border border-gray-700">
                                        <option value="">No Rank</option>
                                        <?php foreach ($ranks as $rname): ?>
                                            <option value="<?= $rname ?>" <?= ($user['rank'] == $rname) ? 'selected' : '' ?>>
                                                <?= ucfirst($rname) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button name="assign_rank" class="btn bg-purple-600 w-full">Update Rank</button>
                                </form>
                            </td>

                            <!-- Update Balance -->
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="id" value="<?= $user['id'] ?>">
                                    <input type="number" step="0.01" name="new_balance" value="<?= $user['account_balance'] ?>" class="w-28 p-2 bg-gray-800 rounded mb-2">
                                    <button name="update_balance" class="btn bg-blue-600 w-full">Update</button>
                                </form>
                            </td>

                            <!-- Reset Password -->
                            <td>
                                <form method="POST">
                                    <input type="hidden" name="id" value="<?= $user['id'] ?>">
                                    <input type="password" name="new_password" placeholder="New password" minlength="8" class="w-full p-2 bg-gray-800 rounded mb-1" required>
                                    <input type="password" name="confirm_password" placeholder="Confirm" class="w-full p-2 bg-gray-800 rounded mb-2" required>
                                    <button name="update_password" class="btn bg-green-600 w-full">Reset</button>
                                </form>
                            </td>

                            <!-- Delete -->
                            <td>
                                <form method="POST" onsubmit="return confirm('Delete user permanently?');">
                                    <input type="hidden" name="id" value="<?= $user['id'] ?>">
                                    <button name="delete_user" class="btn bg-red-600 w-full">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="text-center mt-12">
            <a href="admin-dashboard.php" class="text-cyan-400 text-2xl hover:underline">← Back to Dashboard</a>
        </div>
    </div>
</body>
</html>