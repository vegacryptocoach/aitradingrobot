<?php
session_start();

// Admin authentication
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true || !isset($_SESSION['user_id'])) {
    header("Location: admin.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$conn = new mysqli("localhost", "root", "", "mywebsite");
if ($conn->connect_error) die("DB Error");

// Verify is_admin = 1
$stmt = $conn->prepare("SELECT is_admin FROM userdata WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$admin_check = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$admin_check || $admin_check['is_admin'] != 1) {
    die("Access denied. Admin only.");
}

$message = "";

// Handle Fee Update
if (isset($_POST['update_fees'])) {
    $m_sell = floatval($_POST['merchant_sell_fee']);
    $m_buy = floatval($_POST['merchant_buy_fee']);
    $u_sell = floatval($_POST['user_sell_fee']);

    $stmt = $conn->prepare("UPDATE p2p_fees SET merchant_sell_fee_percent = ?, merchant_buy_fee_percent = ?, user_sell_fee_percent = ? WHERE id = 1");
    $stmt->bind_param("ddd", $m_sell, $m_buy, $u_sell);
    if ($stmt->execute()) {
        $message = "P2P fees updated successfully!";
    } else {
        $message = "Error updating fees.";
    }
    $stmt->close();
}

// Handle Edit User Payment
if (isset($_POST['edit_user_payment'])) {
    $edit_user_id = intval($_POST['edit_user_id']);
    $full_name = trim($_POST['full_name']);
    $type = $_POST['payment_type'];
    $mobile_provider = ($type == 'mobile_money') ? $_POST['mobile_provider'] : null;
    $mobile_number = ($type == 'mobile_money') ? trim($_POST['mobile_number']) : null;
    $bank_name = ($type == 'bank') ? trim($_POST['bank_name']) : null;
    $bank_account = ($type == 'bank') ? trim($_POST['bank_account']) : null;

    $stmt = $conn->prepare("REPLACE INTO p2p_user_payments (user_id, full_name, payment_type, mobile_provider, mobile_number, bank_name, bank_account_number) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("issssss", $edit_user_id, $full_name, $type, $mobile_provider, $mobile_number, $bank_name, $bank_account);
    if ($stmt->execute()) {
        $message = "Payment details updated for user ID $edit_user_id.";
    } else {
        $message = "Error updating payment details.";
    }
    $stmt->close();
}

// Handle Dispute Resolution
if (isset($_POST['resolve_dispute'])) {
    $dispute_id = intval($_POST['dispute_id']);
    $decision = $_POST['decision']; // buyer, seller, cancel

    $stmt = $conn->prepare("SELECT d.*, o.amount, o.buyer_id, o.seller_id FROM p2p_disputes d JOIN p2p_orders o ON d.order_id = o.id WHERE d.id = ? AND d.status = 'open'");
    $stmt->bind_param("i", $dispute_id);
    $stmt->execute();
    $dispute = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($dispute) {
        $conn->autocommit(false);
        try {
            if ($decision == 'buyer') {
                $conn->query("UPDATE userdata SET account_balance = account_balance + {$dispute['amount']} WHERE id = {$dispute['buyer_id']}");
                $conn->query("UPDATE p2p_orders SET status = 'released' WHERE id = {$dispute['order_id']}");
            } elseif ($decision == 'seller') {
                $conn->query("UPDATE userdata SET account_balance = account_balance + {$dispute['amount']} WHERE id = {$dispute['seller_id']}");
                $conn->query("UPDATE p2p_orders SET status = 'cancelled' WHERE id = {$dispute['order_id']}");
            } elseif ($decision == 'cancel') {
                $conn->query("UPDATE userdata SET account_balance = account_balance + {$dispute['amount']} WHERE id = {$dispute['seller_id']}");
                $conn->query("UPDATE p2p_orders SET status = 'cancelled' WHERE id = {$dispute['order_id']}");
            }

            $conn->query("UPDATE p2p_disputes SET status = 'resolved', winner = '$decision', resolved_at = NOW() WHERE id = $dispute_id");
            $conn->commit();
            $message = "Dispute resolved: $decision wins.";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Resolution failed.";
        }
        $conn->autocommit(true);
    }
}

// Fetch current fees
$fees = $conn->query("SELECT * FROM p2p_fees WHERE id = 1")->fetch_assoc();

// Fetch all users with payment details
$users_payments = $conn->query("
    SELECT p.*, u.username, u.user_type 
    FROM p2p_user_payments p 
    JOIN userdata u ON p.user_id = u.id 
    ORDER BY u.username
")->fetch_all(MYSQLI_ASSOC);

// Fetch active disputes
$disputes = $conn->query("
    SELECT d.*, o.amount, 
           ub.username AS buyer_name, us.username AS seller_name, ur.username AS raised_by_name
    FROM p2p_disputes d
    JOIN p2p_orders o ON d.order_id = o.id
    JOIN userdata ub ON o.buyer_id = ub.id
    JOIN userdata us ON o.seller_id = us.id
    JOIN userdata ur ON d.raised_by = ur.id
    WHERE d.status = 'open'
    ORDER BY d.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// Fetch recent orders
$recent_orders = $conn->query("
    SELECT o.*, ub.username AS buyer, us.username AS seller
    FROM p2p_orders o
    JOIN userdata ub ON o.buyer_id = ub.id
    JOIN userdata us ON o.seller_id = us.id
    ORDER BY o.created_at DESC LIMIT 50
")->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Manage P2P</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg, #0a0e17 0%, #1a2332 100%); color: #e2e8f0; font-family: 'Segoe UI', sans-serif; }
        .glass { background: rgba(15, 23, 42, 0.8); backdrop-filter: blur(16px); border-radius: 1.5rem; border: 1px solid rgba(148, 163, 184, 0.2); box-shadow: 0 20px 40px rgba(0,0,0,0.6); }
        .btn { @apply py-4 px-8 rounded-xl font-bold transition transform hover:scale-105 shadow-2xl; }
        .btn-green { @apply bg-gradient-to-r from-green-500 to-emerald-600 hover:from-green-600 hover:to-emerald-700; }
        .btn-red { @apply bg-gradient-to-r from-red-500 to-pink-600 hover:from-red-600 hover:to-pink-700; }
        .btn-purple { @apply bg-gradient-to-r from-purple-500 to-indigo-600 hover:from-purple-600 hover:to-indigo-700; }
        .badge-merchant { @apply bg-gradient-to-r from-purple-600 to-indigo-600 px-6 py-3 rounded-full font-bold text-lg shadow-lg; }
    </style>
</head>
<body class="p-6 md:p-12">
    <div class="max-w-7xl mx-auto">

        <h1 class="text-6xl font-extrabold text-center mb-12 bg-gradient-to-r from-cyan-400 to-purple-600 bg-clip-text text-transparent">
            Admin - P2P Management Panel
        </h1>

        <?php if ($message): ?>
            <div class="glass p-6 mb-10 text-center text-2xl font-bold rounded-2xl <?= str_contains($message, 'success') ? 'text-green-400 border-2 border-green-500' : 'text-red-400 border-2 border-red-500' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Fee Settings -->
        <div class="glass p-10 mb-12 rounded-3xl">
            <h2 class="text-4xl font-bold text-center text-cyan-400 mb-10">P2P Fee Configuration (%)</h2>
            <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-8 max-w-4xl mx-auto">
                <div>
                    <label class="block text-xl mb-3">Merchant Sell Fee (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="merchant_sell_fee" value="<?= $fees['merchant_sell_fee_percent'] ?>" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl" required>
                </div>
                <div>
                    <label class="block text-xl mb-3">Merchant Buy Fee (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="merchant_buy_fee" value="<?= $fees['merchant_buy_fee_percent'] ?>" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl" required>
                </div>
                <div>
                    <label class="block text-xl mb-3">Regular User Sell Fee (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="user_sell_fee" value="<?= $fees['user_sell_fee_percent'] ?>" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl" required>
                </div>
                <div class="md:col-span-3 text-center mt-8">
                    <button name="update_fees" class="px-20 py-6 text-3xl font-bold rounded-2xl btn-purple">
                        Update Fees
                    </button>
                </div>
            </form>
        </div>

        <!-- User Payment Methods -->
        <div class="glass p-10 mb-12 rounded-3xl">
            <h2 class="text-4xl font-bold text-center text-purple-400 mb-10">User Payment Methods</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-800">
                        <tr>
                            <th class="p-4 text-left">Username</th>
                            <th class="p-4 text-left">Role</th>
                            <th class="p-4 text-left">Full Name</th>
                            <th class="p-4 text-left">Type</th>
                            <th class="p-4 text-left">Details</th>
                            <th class="p-4 text-left">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users_payments as $up): ?>
                            <tr class="border-t border-gray-700">
                                <td class="p-4 font-bold"><?= htmlspecialchars($up['username']) ?></td>
                                <td class="p-4"><?= $up['user_type'] == 'merchant' ? '<span class="badge-merchant">MERCHANT</span>' : 'Trader' ?></td>
                                <td class="p-4"><?= htmlspecialchars($up['full_name']) ?></td>
                                <td class="p-4"><?= ucfirst(str_replace('_', ' ', $up['payment_type'])) ?></td>
                                <td class="p-4 text-sm">
                                    <?php if ($up['payment_type'] == 'mobile_money'): ?>
                                        <?= $up['mobile_provider'] ?> - <?= htmlspecialchars($up['mobile_number']) ?>
                                    <?php else: ?>
                                        <?= htmlspecialchars($up['bank_name']) ?> - <?= htmlspecialchars($up['bank_account_number']) ?>
                                    <?php endif; ?>
                                </td>
                                <td class="p-4">
                                    <button onclick="openEditModal(<?= $up['user_id'] ?>, '<?= htmlspecialchars(addslashes($up['full_name'])) ?>', '<?= $up['payment_type'] ?>', '<?= htmlspecialchars(addslashes($up['mobile_provider'] ?? '')) ?>', '<?= htmlspecialchars(addslashes($up['mobile_number'] ?? '')) ?>', '<?= htmlspecialchars(addslashes($up['bank_name'] ?? '')) ?>', '<?= htmlspecialchars(addslashes($up['bank_account_number'] ?? '')) ?>')" class="px-6 py-3 rounded-xl btn-purple font-bold">
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Active Disputes -->
        <div class="glass p-10 mb-12 rounded-3xl">
            <h2 class="text-4xl font-bold text-center text-red-400 mb-10">Active Disputes</h2>
            <?php if (empty($disputes)): ?>
                <p class="text-center text-gray-400 text-2xl py-12">No active disputes.</p>
            <?php else: ?>
                <div class="space-y-10">
                    <?php foreach ($disputes as $d): ?>
                        <div class="glass p-8 border-2 border-red-500 rounded-3xl">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                                <div>
                                    <p><strong>Dispute ID:</strong> #<?= $d['id'] ?></p>
                                    <p><strong>Buyer:</strong> <?= htmlspecialchars($d['buyer_name']) ?></p>
                                    <p><strong>Seller:</strong> <?= htmlspecialchars($d['seller_name']) ?></p>
                                    <p><strong>Raised by:</strong> <?= htmlspecialchars($d['raised_by_name']) ?></p>
                                    <p><strong>Amount:</strong> <span class="text-green-400 font-bold">$<?= number_format($d['amount'], 2) ?></span></p>
                                    <p><strong>Reason:</strong> <?= nl2br(htmlspecialchars($d['reason'])) ?></p>
                                    <?php if ($d['proof']): ?>
                                        <a href="<?= htmlspecialchars($d['proof']) ?>" target="_blank" class="text-cyan-400 hover:underline block mt-4">View Proof</a>
                                    <?php endif; ?>
                                </div>
                                <div class="flex flex-col justify-center gap-6">
                                    <form method="POST">
                                        <input type="hidden" name="dispute_id" value="<?= $d['id'] ?>">
                                        <button name="resolve_dispute" value="buyer" class="w-full py-5 rounded-xl font-bold btn-green text-2xl">
                                            Release to Buyer
                                        </button>
                                    </form>
                                    <form method="POST">
                                        <input type="hidden" name="dispute_id" value="<?= $d['id'] ?>">
                                        <button name="resolve_dispute" value="seller" class="w-full py-5 rounded-xl font-bold btn-red text-2xl">
                                            Refund to Seller
                                        </button>
                                    </form>
                                    <form method="POST">
                                        <input type="hidden" name="dispute_id" value="<?= $d['id'] ?>">
                                        <button name="resolve_dispute" value="cancel" class="w-full py-5 rounded-xl font-bold bg-gradient-to-r from-gray-600 to-gray-700 text-2xl">
                                            Cancel Trade
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Orders -->
        <div class="glass p-10 rounded-3xl">
            <h2 class="text-4xl font-bold text-center text-purple-400 mb-10">Recent Orders</h2>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-slate-800">
                        <tr>
                            <th class="p-4 text-left">ID</th>
                            <th class="p-4 text-left">Buyer</th>
                            <th class="p-4 text-left">Seller</th>
                            <th class="p-4 text-left">Amount</th>
                            <th class="p-4 text-left">Status</th>
                            <th class="p-4 text-left">Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_orders as $o): ?>
                            <tr class="border-t border-gray-700">
                                <td class="p-4">#<?= $o['id'] ?></td>
                                <td class="p-4"><?= htmlspecialchars($o['buyer']) ?></td>
                                <td class="p-4"><?= htmlspecialchars($o['seller']) ?></td>
                                <td class="p-4 text-green-400 font-bold">$<?= number_format($o['amount'], 2) ?></td>
                                <td class="p-4">
                                    <span class="px-4 py-2 rounded-full font-bold <?= $o['status'] == 'released' ? 'bg-green-600' : ($o['status'] == 'disputed' ? 'bg-red-600' : 'bg-yellow-600') ?>">
                                        <?= ucfirst($o['status']) ?>
                                    </span>
                                </td>
                                <td class="p-4 text-gray-400"><?= date('M d, H:i', strtotime($o['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="text-center mt-16">
            <a href="admin-dashboard.php" class="text-cyan-400 text-2xl hover:underline font-medium">
                ← Back to Dashboard
            </a>
        </div>
    </div>

    <!-- Edit Payment Modal -->
    <div id="editModal" class="fixed inset-0 bg-black/80 hidden flex items-center justify-center z-50 p-4">
        <div class="glass p-10 max-w-2xl w-full rounded-3xl">
            <h3 class="text-3xl font-bold text-center text-purple-400 mb-8">Edit User Payment Method</h3>
            <form method="POST">
                <input type="hidden" name="edit_user_id" id="edit_user_id">
                <div class="space-y-6">
                    <div>
                        <label class="block text-xl mb-3">Full Name</label>
                        <input type="text" name="full_name" id="edit_full_name" required class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl">
                    </div>
                    <div>
                        <label class="block text-xl mb-3">Payment Type</label>
                        <select name="payment_type" id="edit_payment_type" onchange="toggleEditFields()" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl" required>
                            <option value="mobile_money">Mobile Money</option>
                            <option value="bank">Bank Transfer</option>
                        </select>
                    </div>
                    <div id="edit_mobile_section" class="space-y-6">
                        <div>
                            <label class="block text-xl mb-3">Provider</label>
                            <select name="mobile_provider" id="edit_mobile_provider" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl">
                                <option>MTN</option>
                                <option>LUMICASH</option>
                                <option>TIGO</option>
                                <option>AIRTEL MONEY</option>
                                <option>OTHER</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xl mb-3">Mobile Number</label>
                            <input type="text" name="mobile_number" id="edit_mobile_number" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl">
                        </div>
                    </div>
                    <div id="edit_bank_section" class="hidden space-y-6">
                        <div>
                            <label class="block text-xl mb-3">Bank Name</label>
                            <input type="text" name="bank_name" id="edit_bank_name" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl">
                        </div>
                        <div>
                            <label class="block text-xl mb-3">Account Number</label>
                            <input type="text" name="bank_account" id="edit_bank_account" class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 text-xl">
                        </div>
                    </div>
                </div>
                <div class="flex gap-4 mt-10">
                    <button name="edit_user_payment" class="flex-1 py-6 text-3xl font-bold rounded-2xl btn-purple">
                        Save Changes
                    </button>
                    <button type="button" onclick="document.getElementById('editModal').classList.add('hidden')" class="flex-1 py-6 text-3xl font-bold rounded-2xl bg-gray-600">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openEditModal(userId, fullName, type, provider, mobile, bankName, bankAccount) {
            document.getElementById('edit_user_id').value = userId;
            document.getElementById('edit_full_name').value = fullName;
            document.getElementById('edit_payment_type').value = type;
            document.getElementById('edit_mobile_provider').value = provider || 'MTN';
            document.getElementById('edit_mobile_number').value = mobile || '';
            document.getElementById('edit_bank_name').value = bankName || '';
            document.getElementById('edit_bank_account').value = bankAccount || '';
            toggleEditFields();
            document.getElementById('editModal').classList.remove('hidden');
        }

        function toggleEditFields() {
            const type = document.getElementById('edit_payment_type').value;
            document.getElementById('edit_mobile_section').classList.toggle('hidden', type !== 'mobile_money');
            document.getElementById('edit_bank_section').classList.toggle('hidden', type !== 'bank');
        }
    </script>
</body>
</html>