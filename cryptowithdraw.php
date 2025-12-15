<?php
session_start();

// Check if user is logged in using the session key set by the login page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id']; 

// ====================================================================
// Database Connections
// ====================================================================

$need_db_servername = "localhost";
$need_db_username = "root";
$need_db_password = "";
$need_db_name = "cryptowithdrawneed";

$need_conn = new mysqli($need_db_servername, $need_db_username, $need_db_password, $need_db_name);
if ($need_conn->connect_error) {
    die("Connection to cryptowithdrawneed database failed: " . $need_conn->connect_error);
}

$user_db_servername = "localhost";
$user_db_username = "root";
$user_db_password = "";
$user_db_name = "mywebsite";

$user_conn = new mysqli($user_db_servername, $user_db_username, $user_db_password, $user_db_name);
if ($user_conn->connect_error) {
    die("Connection to mywebsite database failed: " . $user_conn->connect_error);
}

// ====================================================================
// Initial Data Retrieval (User and Networks)
// ====================================================================

$networks = [];
$network_sql = "SELECT network_name, min_withdraw, withdraw_fee FROM withdrawdata ORDER BY created_at DESC";
$network_result = $need_conn->query($network_sql);

if ($network_result->num_rows > 0) {
    while ($row = $network_result->fetch_assoc()) {
        $networks[] = $row;
    }
}

// Get user data
$user_data = [];
$user_stmt = $user_conn->prepare("SELECT username, account_balance FROM userdata WHERE id = ?");
if ($user_stmt) {
    $user_stmt->bind_param("i", $user_id); 
    $user_stmt->execute();
    $result = $user_stmt->get_result();
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
    }
    $user_stmt->close();
}
$username = isset($user_data['username']) ? htmlspecialchars($user_data['username']) : "Guest";
$current_balance = isset($user_data['account_balance']) ? $user_data['account_balance'] : 0;

// ====================================================================
// Withdrawal History
// ====================================================================
$withdrawal_history = [];
$history_stmt = $user_conn->prepare("SELECT amount, network, crypto_address, status, created_at FROM crypto_withdrawals WHERE user_id = ? ORDER BY created_at DESC");
if ($history_stmt) {
    $history_stmt->bind_param("i", $user_id);
    $history_stmt->execute();
    $history_result = $history_stmt->get_result();
    if ($history_result) {
        while ($row = $history_result->fetch_assoc()) {
            $withdrawal_history[] = $row;
        }
    }
    $history_stmt->close();
}

// ====================================================================
// Form Submission Logic (NOW WITH % FEE)
// ====================================================================
$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $withdrawal_amount = isset($_POST['withdrawal_amount']) ? floatval($_POST['withdrawal_amount']) : 0;
    $selected_network_name = isset($_POST['network_name']) ? $_POST['network_name'] : '';
    $crypto_address = isset($_POST['crypto_address']) ? trim($_POST['crypto_address']) : '';
    
    // Find selected network
    $selected_network = null;
    foreach ($networks as $network) {
        if ($network['network_name'] === $selected_network_name) {
            $selected_network = $network;
            break;
        }
    }
    
    if ($selected_network === null) {
        $message = "Error: Invalid network selected.";
        $message_type = "message-error";
    } elseif (empty($crypto_address)) { 
        $message = "Error: Crypto address is required.";
        $message_type = "message-error";
    } elseif ($withdrawal_amount <= 0) {
        $message = "Error: Withdrawal amount must be greater than zero.";
        $message_type = "message-error";
    } elseif ($withdrawal_amount < $selected_network['min_withdraw']) {
        $message = "Error: Minimum withdrawal for this network is $" . number_format($selected_network['min_withdraw'], 2) . ".";
        $message_type = "message-error";
    } elseif ($withdrawal_amount > $current_balance) {
        $message = "Error: Insufficient funds. Your balance is $" . number_format($current_balance, 2) . ".";
        $message_type = "message-error";
    } else {
        // === FEE IS NOW PERCENTAGE ===
        $fee_percent = $selected_network['withdraw_fee']; // e.g., 2.5 means 2.5%
        $fee_amount = $withdrawal_amount * ($fee_percent / 100);
        $total_deduct = $withdrawal_amount + $fee_amount; // Total taken from balance
        $net_amount = $withdrawal_amount; // User receives this (after fee)

        // Check if user has enough to cover amount + fee
        if ($total_deduct > $current_balance) {
            $message = "Error: Insufficient balance to cover withdrawal + fee ($" . number_format($fee_amount, 2) . ").";
            $message_type = "message-error";
        } else {
            $user_conn->begin_transaction();
            try {
                // Deduct total (amount + fee)
                $update_balance_stmt = $user_conn->prepare("UPDATE userdata SET account_balance = account_balance - ? WHERE id = ?");
                $update_balance_stmt->bind_param("di", $total_deduct, $user_id);
                $update_balance_stmt->execute();
                $update_balance_stmt->close();
                
                // Record withdrawal (net amount user receives)
                $record_withdrawal_stmt = $user_conn->prepare("INSERT INTO crypto_withdrawals (user_id, amount, network, crypto_address, status) VALUES (?, ?, ?, ?, 'Pending')");
                $record_withdrawal_stmt->bind_param("idss", $user_id, $net_amount, $selected_network_name, $crypto_address);
                $record_withdrawal_stmt->execute();
                $record_withdrawal_stmt->close();

                $user_conn->commit();
                $message = "Withdrawal request successful! You requested $" . number_format($withdrawal_amount, 2) . 
                           " USDT. Fee (" . number_format($fee_percent, 2) . "%): $" . number_format($fee_amount, 2) . 
                           ". Net amount sent: $" . number_format($net_amount, 2) . 
                           " to address: " . htmlspecialchars(substr($crypto_address, 0, 10)) . "..." . 
                           substr($crypto_address, -8) . " on " . htmlspecialchars($selected_network_name) . " network.";
                $message_type = "message-success";
                
                // Refresh balance
                $refresh_stmt = $user_conn->prepare("SELECT account_balance FROM userdata WHERE id = ?");
                $refresh_stmt->bind_param("i", $user_id);
                $refresh_stmt->execute();
                $refresh_result = $refresh_stmt->get_result();
                $refresh_row = $refresh_result->fetch_assoc();
                $current_balance = $refresh_row['account_balance'];
                $refresh_stmt->close();

            } catch (Exception $e) {
                $user_conn->rollback();
                $message = "Transaction failed: " . $e->getMessage();
                $message_type = "message-error";
            }
        }
    }
    
    if ($message_type === "message-success") {
        $_SESSION['message'] = $message;
        $_SESSION['message_type'] = $message_type;
        header("Location: cryptowithdraw.php");
        exit();
    }
}

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

$need_conn->close();
$user_conn->close();
?>

<!-- HTML remains exactly the same as your original -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crypto Withdrawal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0d1117;
            color: #c9d1d9;
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            align-items: center;
            min-height: 100vh;
            padding: 2rem;
        }
        .form-container {
            max-width: 550px;
            width: 100%;
            background-color: #161b22;
            border-radius: 1.5rem;
            padding: 2.5rem;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(49, 54, 63, 0.4);
            transition: all 0.3s ease-in-out;
            margin-bottom: 2rem;
        }
        .history-container {
            max-width: 1000px;
            width: 100%;
            background-color: #161b22;
            border-radius: 1.5rem;
            padding: 2.5rem;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(49, 54, 63, 0.4);
        }
        .input-field, .select-field {
            @apply bg-[#0d1117] text-gray-300 p-3 rounded-xl w-full mt-1 border border-gray-700 placeholder-gray-500 transition-all duration-300;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.5);
        }
        .input-field:focus, .select-field:focus {
            @apply border-blue-500 ring-2 ring-blue-500 ring-opacity-50;
        }
        .btn-withdraw {
            background: linear-gradient(135deg, #1d90ff 0%, #0077ff 100%);
            @apply text-white font-extrabold py-3 px-6 rounded-xl shadow-lg transition-all duration-300 transform hover:scale-[1.02] active:scale-[0.98] w-full mt-4;
            box-shadow: 0 5px 15px rgba(0, 119, 255, 0.4);
        }
        .message-box {
            @apply p-4 rounded-xl mb-6 text-center font-medium shadow-md;
        }
        .message-success {
            @apply bg-green-700 text-white border-l-4 border-green-400;
        }
        .message-error {
            @apply bg-red-700 text-white border-l-4 border-red-400;
        }
        .balance-display {
            @apply text-3xl font-extrabold text-green-400 tracking-wide;
            text-shadow: 0 0 10px rgba(6, 200, 138, 0.3);
        }
        .status-pending { @apply text-yellow-400 font-extrabold; }
        .status-succeed { @apply text-green-400 font-extrabold; }
        .status-denied { @apply text-red-500 font-extrabold; }
        .amount-display { @apply text-green-400 font-extrabold; }
    </style>
</head>
<body>
    <div class="form-container">
        <h1 class="text-3xl md:text-4xl font-extrabold text-center mb-8" style="color: #1d90ff; text-shadow: 0 0 15px rgba(29, 144, 255, 0.5);">
            Crypto Withdrawal
        </h1>
        
        <div class="text-center mb-8 p-4 bg-[#0d1117] rounded-xl border border-gray-800">
            <p class="text-lg text-gray-400 mb-2">Hello, <?php echo $username; ?>! Your available balance is:</p>
            <span class="balance-display">$<?php echo number_format($current_balance, 2); ?></span>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message-box <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <form action="cryptowithdraw.php" method="post" class="space-y-6">
            <div>
                <label for="network_name" class="block text-sm font-bold text-gray-300 mb-1">Select Network</label>
                <select id="network_name" name="network_name" class="select-field" required>
                    <option value="">-- Choose a Network --</option>
                    <?php foreach ($networks as $network): ?>
                        <option value="<?php echo htmlspecialchars($network['network_name']); ?>">
                            <?php echo htmlspecialchars($network['network_name']); ?> (Min: $<?php echo number_format($network['min_withdraw'], 2); ?>, Fee: <?php echo number_format($network['withdraw_fee'], 2); ?>%)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div>
                <label for="crypto_address" class="block text-sm font-bold text-gray-300 mb-1">Recipient Crypto Address</label>
                <input type="text" id="crypto_address" name="crypto_address" class="input-field" placeholder="Paste crypto address here (e.g., 0xAbC...)" required>
            </div>

            <div>
                <label for="withdrawal_amount" class="block text-sm font-bold text-gray-300 mb-1">Withdrawal Amount ($)</label>
                <input type="number" step="0.01" id="withdrawal_amount" name="withdrawal_amount" class="input-field" placeholder="Enter amount to withdraw (e.g., 100.00)" required>
            </div>
            
            <button type="submit" class="btn-withdraw">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 inline-block mr-2 -mt-0.5" viewBox="0 0 20 20" fill="currentColor">
                    <path d="M8.433 7.41c.214-.236.195-.492-.047-.533L4.205 6.78c-.242-.04-.457.14-.457.382v2.443c0 .242.215.422.457.381l4.18-.098c.242-.041.261-.297.047-.533l-2.09-2.265 2.09-2.265zM11.567 12.59c-.214.236-.195.492.047.533l4.18.098c.242.04.457-.14.457-.382V9.8c0-.242-.215-.422-.457-.381l-4.18.098c-.242.041-.261.297-.047.533l2.09 2.265-2.09 2.265z" />
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm.707-10.293a1 1 0 00-1.414-1.414l-3 3a1 1 0 000 1.414l3 3a1 1 0 001.414-1.414L8.414 11H12a1 1 0 100-2H8.414l2.293-2.293z" clip-rule="evenodd" />
                </svg>
                CONFIRM WITHDRAWAL REQUEST
            </button>
        </form>
        
        <p class="text-xs text-gray-500 text-center mt-6">All transactions are processed in USD equivalent.</p>
    </div>
    
    <!-- History Section remains unchanged -->
    <div class="history-container mt-8 w-full">
        <h2 class="text-2xl font-extrabold text-white mb-6 border-b border-gray-700 pb-3">
            Your Withdrawal History
        </h2>

        <?php if (empty($withdrawal_history)): ?>
            <p class="text-center text-lg text-gray-500 py-8">You have no recorded withdrawal requests yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left divide-y divide-gray-700">
                    <thead>
                        <tr class="text-gray-400 uppercase text-xs">
                            <th class="py-3 px-4 font-semibold">Amount</th>
                            <th class="py-3 px-4 font-semibold">Network</th>
                            <th class="py-3 px-4 font-semibold">Address</th>
                            <th class="py-3 px-4 font-semibold">Status</th>
                            <th class="py-3 px-4 font-semibold">Date Submitted</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-800">
                        <?php foreach ($withdrawal_history as $withdrawal): 
                            $status_lower = strtolower($withdrawal['status']);
                            $status_class = match($status_lower) {
                                'pending' => 'status-pending',
                                'succeed', 'confirmed' => 'status-succeed',
                                'denied' => 'status-denied',
                                default => 'text-gray-400',
                            };
                        ?>
                            <tr class="hover:bg-gray-800 transition duration-150">
                                <td class="py-3 px-4 text-lg amount-display">$<?php echo number_format(htmlspecialchars($withdrawal['amount']), 2); ?></td>
                                <td class="py-3 px-4 text-sm text-gray-400"><?php echo htmlspecialchars($withdrawal['network']); ?></td>
                                <td class="py-3 px-4 text-xs text-gray-500 truncate max-w-xs md:max-w-md"><?php echo htmlspecialchars($withdrawal['crypto_address']); ?></td>
                                <td class="py-3 px-4 <?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars(ucfirst($status_lower)); ?>
                                </td>
                                <td class="py-3 px-4 text-sm text-gray-500"><?php echo date('Y-m-d H:i', strtotime(htmlspecialchars($withdrawal['created_at']))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>