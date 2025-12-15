<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

$conn = new mysqli("localhost", "root", "", "cryptowithdrawneed");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = "";
$error = "";

// Add New Network
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_network'])) {
    $network_name = trim($_POST['network_name']);
    $min_withdraw = floatval($_POST['min_withdraw']);
    $withdraw_fee_percent = floatval($_POST['withdraw_fee_percent']);

    if (empty($network_name) || $min_withdraw < 0 || $withdraw_fee_percent < 0 || $withdraw_fee_percent > 100) {
        $error = "Invalid input. Fee must be between 0 and 100%.";
    } else {
        $stmt = $conn->prepare("INSERT INTO withdrawdata (network_name, min_withdraw, withdraw_fee) VALUES (?, ?, ?)");
        $stmt->bind_param("sdd", $network_name, $min_withdraw, $withdraw_fee_percent);
        if ($stmt->execute()) {
            $message = "New network '$network_name' added successfully!";
        } else {
            $error = "Error adding network.";
        }
        $stmt->close();
    }
}

// Update Network
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_network'])) {
    $id = intval($_POST['network_id']);
    $min_withdraw = floatval($_POST['min_withdraw']);
    $withdraw_fee_percent = floatval($_POST['withdraw_fee_percent']);

    if ($min_withdraw < 0 || $withdraw_fee_percent < 0 || $withdraw_fee_percent > 100) {
        $error = "Invalid values.";
    } else {
        $stmt = $conn->prepare("UPDATE withdrawdata SET min_withdraw = ?, withdraw_fee = ? WHERE id = ?");
        $stmt->bind_param("ddi", $min_withdraw, $withdraw_fee_percent, $id);
        if ($stmt->execute()) {
            $message = "Settings updated successfully!";
        } else {
            $error = "Update failed.";
        }
        $stmt->close();
    }
}

// Fetch networks
$networks = [];
$result = $conn->query("SELECT id, network_name, min_withdraw, withdraw_fee, created_at FROM withdrawdata ORDER BY network_name");
while ($row = $result->fetch_assoc()) {
    $networks[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set Crypto Withdrawal - Billionaire Trade</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: white;
            min-height: 100vh;
            font-family: 'Segoe UI', sans-serif;
        }
        .glass-card {
            background: rgba(30, 41, 59, 0.6);
            backdrop-filter: blur(12px);
            border-radius: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.5);
        }
        .gradient-btn {
            background: linear-gradient(45deg, #06b6d4, #3b82f6);
            transition: all 0.3s;
        }
        .gradient-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(59, 130, 246, 0.4);
        }
        .input-field {
            @apply w-full px-5 py-4 rounded-xl bg-slate-800/80 border border-gray-600 text-white text-lg placeholder-gray-400 focus:placeholder-gray-500 focus:border-cyan-400 focus:ring-2 focus:ring-cyan-400/50 focus:outline-none transition-all;
        }
        .value-display {
            @apply bg-gray-700/70 px-6 py-4 rounded-xl text-2xl font-bold text-green-400 text-center border border-green-500/30;
        }
    </style>
</head>
<body class="p-6 md:p-12">
    <div class="max-w-5xl mx-auto">

        <!-- Title -->
        <div class="text-center mb-12">
            <h1 class="text-5xl md:text-6xl font-extrabold bg-gradient-to-r from-cyan-400 to-purple-600 bg-clip-text text-transparent mb-4">
                Set Crypto Withdrawal
            </h1>
            <p class="text-xl text-gray-300">Configure minimum withdrawal and fee percentage for each network</p>
        </div>

        <!-- Messages -->
        <?php if ($message): ?>
            <div class="glass-card p-6 mb-8 text-center text-green-400 text-xl font-bold border border-green-500/50">
                <i class="fas fa-check-circle mr-3"></i> <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="glass-card p-6 mb-8 text-center text-red-400 text-xl font-bold border border-red-500/50">
                <i class="fas fa-exclamation-triangle mr-3"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Add New Network -->
        <div class="glass-card p-8 mb-12">
            <h2 class="text-3xl font-bold text-cyan-400 mb-8 text-center">
                <i class="fas fa-plus-circle mr-3"></i> Add New Withdrawal Network
            </h2>
            <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div>
                    <label class="block text-lg font-medium text-gray-300 mb-2">Network Name</label>
                    <input type="text" name="network_name" placeholder="e.g. TRC20, ERC20, BEP20, BTC" required class="input-field">
                </div>
                <div>
                    <label class="block text-lg font-medium text-gray-300 mb-2">Minimum Withdrawal (USDT)</label>
                    <input type="number" step="0.01" name="min_withdraw" value="10.00" placeholder="10.00" required class="input-field">
                </div>
                <div>
                    <label class="block text-lg font-medium text-gray-300 mb-2">Withdrawal Fee (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="withdraw_fee_percent" value="2.00" placeholder="2.50" required class="input-field">
                    <p class="text-sm text-gray-400 mt-2">Fee = Amount × Percentage (e.g. $100 × 2.5% = $2.50 fee)</p>
                </div>
                <div class="md:col-span-3 text-center mt-8">
                    <button name="add_network" class="px-12 py-5 text-2xl font-bold text-white rounded-2xl gradient-btn shadow-2xl">
                        <i class="fas fa-paper-plane mr-3"></i> Add Network
                    </button>
                </div>
            </form>
        </div>

        <!-- Current Settings -->
        <div class="glass-card p-8">
            <h2 class="text-3xl font-bold text-purple-400 mb-10 text-center">
                <i class="fas fa-cog mr-3"></i> Current Withdrawal Settings
            </h2>

            <?php if (empty($networks)): ?>
                <p class="text-center text-gray-400 text-2xl py-16">No networks configured yet. Add one above!</p>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                    <?php foreach ($networks as $net): ?>
                        <div class="glass-card p-6 border border-purple-500/30 hover:border-purple-400 transition-all">
                            <div class="text-center mb-8">
                                <!-- Network Name in Green on Gray -->
                                <div class="value-display mb-4">
                                    <?= htmlspecialchars($net['network_name']) ?>
                                </div>
                            </div>

                            <form method="POST" class="space-y-6">
                                <input type="hidden" name="network_id" value="<?= $net['id'] ?>">

                                <div>
                                    <label class="text-gray-300 text-sm">Minimum Withdrawal (USDT)</label>
                                    <!-- Min Withdraw in Green on Gray -->
                                    <div class="value-display">
                                        <?= number_format($net['min_withdraw'], 2) ?> USDT
                                    </div>
                                    <input type="number" step="0.01" name="min_withdraw" value="<?= $net['min_withdraw'] ?>" 
                                           placeholder="10.00" required class="input-field mt-3">
                                </div>

                                <div>
                                    <label class="text-gray-300 text-sm">Fee Percentage (%)</label>
                                    <!-- Fee % in Green on Gray -->
                                    <div class="value-display">
                                        <?= number_format($net['withdraw_fee'], 2) ?>%
                                    </div>
                                    <div class="relative mt-3">
                                        <input type="number" step="0.01" min="0" max="100" name="withdraw_fee_percent" 
                                               value="<?= $net['withdraw_fee'] ?>" placeholder="2.50" required class="input-field pr-12">
                                        <span class="absolute right-4 top-1/2 -translate-y-1/2 text-2xl text-green-400 font-bold">%</span>
                                    </div>
                                    <p class="text-sm text-gray-400 mt-2 text-center">
                                        Fee charged: <strong><?= number_format($net['withdraw_fee'], 2) ?>%</strong> of amount
                                    </p>
                                </div>

                                <button name="update_network" class="w-full py-4 rounded-xl font-bold text-white
                                    bg-gradient-to-r from-pink-600 to-purple-600 hover:from-pink-700 hover:to-purple-700
                                    shadow-lg transform hover:scale-105 transition text-lg">
                                    <i class="fas fa-save mr-2"></i> Update Settings
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Back to Dashboard -->
        <div class="text-center mt-12">
            <a href="admin-dashboard.php" class="text-cyan-400 text-xl hover:underline font-medium">
                <i class="fas fa-arrow-left mr-3"></i> Back to Dashboard
            </a>
        </div>
    </div>
</body>
</html>