<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "mywebsite");
if ($conn->connect_error) die("Connection failed.");

$message = '';

// Add new rank
if (isset($_POST['add_rank'])) {
    $rank_name = trim($_POST['rank_name']);
    $condition = trim($_POST['condition_text']);
    $salary = floatval($_POST['monthly_salary']);

    if (!empty($rank_name)) {
        $stmt = $conn->prepare("INSERT INTO ranks (rank_name, condition_text, monthly_salary) VALUES (?, ?, ?)");
        $stmt->bind_param("ssd", $rank_name, $condition, $salary);
        $stmt->execute();
        $message = "Rank '$rank_name' added successfully!";
        $stmt->close();
    }
}

// Delete rank
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $conn->query("DELETE FROM ranks WHERE id = $id");
    $message = "Rank deleted.";
}

// Fetch ranks
$ranks = $conn->query("SELECT * FROM ranks ORDER BY monthly_salary DESC")->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Ranks</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body { background: #0f172a; color: white; font-family: 'Segoe UI', sans-serif; padding: 2rem; }
        .card { background: #1e293b; padding: 2rem; border-radius: 1.5rem; box-shadow: 0 10px 30px rgba(0,0,0,0.6); }
    </style>
</head>
<body>
    <div class="max-w-4xl mx-auto">
        <h1 class="text-5xl font-bold text-cyan-400 text-center mb-10">Manage Ranks</h1>
        <a href="manage-user.php" class="text-yellow-400 hover:underline mb-8 inline-block">← Back to Manage Users</a>

        <?php if ($message): ?>
            <div class="bg-green-600 p-4 rounded-xl text-center mb-8"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <!-- Add New Rank -->
        <div class="card mb-10">
            <h2 class="text-2xl mb-6">Add New Rank</h2>
            <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <input type="text" name="rank_name" placeholder="Rank Name (e.g. Senior Broker)" required class="p-4 bg-gray-800 rounded border border-gray-700">
                <input type="text" name="condition_text" placeholder="Condition (e.g. Invite 50 people)" required class="p-4 bg-gray-800 rounded border border-gray-700">
                <input type="number" step="0.01" name="monthly_salary" placeholder="Monthly Salary (USDT)" required class="p-4 bg-gray-800 rounded border border-gray-700">
                <button name="add_rank" class="md:col-span-3 btn bg-green-600 hover:bg-green-700">Add Rank</button>
            </form>
        </div>

        <!-- Existing Ranks -->
        <div class="card">
            <h2 class="text-2xl mb-6">Existing Ranks (Beginner is default)</h2>
            <table class="w-full">
                <thead>
                    <tr class="text-left">
                        <th class="pb-4">Rank Name</th>
                        <th class="pb-4">Condition</th>
                        <th class="pb-4">Monthly Salary</th>
                        <th class="pb-4">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ranks as $r): ?>
                    <tr class="border-t border-gray-700">
                        <td class="py-4"><?= htmlspecialchars($r['rank_name']) ?></td>
                        <td class="py-4"><?= htmlspecialchars($r['condition_text']) ?></td>
                        <td class="py-4"><?= number_format($r['monthly_salary'], 2) ?> USDT</td>
                        <td class="py-4">
                            <a href="?delete=<?= $r['id'] ?>" onclick="return confirm('Delete this rank?')" class="text-red-400 hover:underline">Delete</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>