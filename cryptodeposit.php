<?php
// ====================================================================
// PHP Backend Logic: Database Connection & Form Handling
// ====================================================================

// --- Start a session to access user data ---
session_start();

// --- Redirect if user is not logged in ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'] ?? "Guest User";

// --- Placeholder Database Credentials ---
$db_host = "localhost";
$db_user = "root"; // PLACEHOLDER: Replace with actual secure username
$db_pass = ""; // PLACEHOLDER: Replace with actual secure password

// Database for Admin Settings (networks/addresses)
$admin_dbname = "cryptodepositneed";
// Database for User Deposits (transactions/TXIDs)
$user_dbname = "user_deposits_db";

// --- Stage Management & Data Variables ---
$step = 1;
$selected_network = null;
$deposit_amount = 0.00;
$wallet_address = null;
$message = "";

// ====================================================================
// 1. Fetch Network Configuration from Admin Database
// ====================================================================

$networks = [];
// Connect to Admin Database
$admin_conn = new mysqli($db_host, $db_user, $db_pass, $admin_dbname);
if ($admin_conn->connect_error) {
    error_log("Connection to admin database failed: " . $admin_conn->connect_error);
    $message = "Admin configuration service unavailable. Cannot load networks.";
} else {
    // Fetch all available deposit networks and wallet addresses
    $sql_networks = "SELECT network_name, wallet_address FROM crypto_deposits";
    $result = $admin_conn->query($sql_networks);

    if ($result && $result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            $networks[] = $row;
        }
    }
    $admin_conn->close();
}

// ====================================================================
// 2. Handle Form Submissions
// ====================================================================

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and validate common post data before stage specific logic
    $selected_network = isset($_POST['network']) ? htmlspecialchars($_POST['network']) : null;
    $deposit_amount = isset($_POST['deposit_amount']) ? (float)htmlspecialchars($_POST['deposit_amount']) : 0.00;

    if (isset($_POST['proceed_deposit']) && $deposit_amount > 0 && $selected_network) {
        // Stage 1 -> Stage 2: User selected network and amount. Find the corresponding address.
        $step = 2;
        foreach ($networks as $network) {
            if ($network['network_name'] === $selected_network) {
                $wallet_address = $network['wallet_address'];
                break;
            }
        }
        if (!$wallet_address) {
            $message = "Error: Invalid network selected. Please try again.";
            $step = 1;
        }
    } elseif (isset($_POST['check_arrival']) && $selected_network && $deposit_amount > 0) {
        // Stage 2 -> Stage 3: User confirms they have sent the deposit and is ready to enter TXID.
        $step = 3;
    } elseif (isset($_POST['submit_txid'])) {
        // Final Stage (3 -> 4): Save user deposit record to the database
        
        $txid = isset($_POST['txid']) ? trim(htmlspecialchars($_POST['txid'])) : '';

        if (empty($txid) || $deposit_amount <= 0 || !$selected_network) {
            $message = "Error: Missing transaction ID or deposit details.";
            $step = 3; 
        } else {
            // Connect to User Deposits Database
            $user_conn = new mysqli($db_host, $db_user, $db_pass, $user_dbname);
            if ($user_conn->connect_error) {
                $message = "Deposit submission failed: " . $user_conn->connect_error;
                $step = 3;
            } else {
                // Ensure the deposits table exists (Idempotent operation)
                $sql_create_table = "CREATE TABLE IF NOT EXISTS user_deposits (
                    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    user_id INT(11) NOT NULL,
                    username VARCHAR(255) NOT NULL,
                    deposit_amount DECIMAL(10, 2) NOT NULL,
                    network_name VARCHAR(255) NOT NULL,
                    txid VARCHAR(255) NOT NULL,
                    status ENUM('pending', 'confirmed', 'denied') DEFAULT 'pending',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )";
                if (!$user_conn->query($sql_create_table)) {
                    error_log("Error creating table: " . $user_conn->error);
                    $message = "Database setup error. Please contact support.";
                    $step = 3;
                } else {
                    $sql_insert = "INSERT INTO user_deposits (user_id, username, deposit_amount, network_name, txid) VALUES (?, ?, ?, ?, ?)";
                    $stmt = $user_conn->prepare($sql_insert);
                    
                    if ($stmt) {
                        $stmt->bind_param("isdss", $user_id, $username, $deposit_amount, $selected_network, $txid); 
                        
                        if ($stmt->execute()) {
                            $message = "✅ Your deposit request of $" . number_format($deposit_amount, 2) . " on the " . htmlspecialchars($selected_network) . " network has been submitted for review. Status: Pending.";
                            $step = 4; // Success stage
                        } else {
                            $message = "Error submitting deposit: " . $stmt->error;
                            $step = 3;
                        }
                        $stmt->close();
                    } else {
                        $message = "Database preparation error. Please try again.";
                        $step = 3;
                    }
                }
                $user_conn->close();
            }
        }
    }
}

// ====================================================================
// 3. Deposit History Retrieval
// ====================================================================
$deposit_history = [];
$user_conn = new mysqli($db_host, $db_user, $db_pass, $user_dbname);
if ($user_conn->connect_error) {
    error_log("Connection to user deposits database failed for history: " . $user_conn->connect_error);
    // History will remain empty
} else {
    // PREVIOUS FIX REMOVED: The ALTER TABLE command is no longer needed 
    // because the 'user_id' column now exists. Running it again caused 
    // the "Duplicate column name" error.

    $history_stmt = $user_conn->prepare("SELECT deposit_amount, network_name, txid, status, created_at FROM user_deposits WHERE user_id = ? ORDER BY created_at DESC");

    if ($history_stmt) {
        $history_stmt->bind_param("i", $user_id);
        $history_stmt->execute();
        $history_result = $history_stmt->get_result();
        if ($history_result) {
            while ($row = $history_result->fetch_assoc()) {
                $deposit_history[] = $row;
            }
        }
        $history_stmt->close();
    }
    $user_conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crypto Deposit</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Custom styles for aesthetic consistency and component definition -->
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #03060a; /* Dark background */
            color: #e2e8f0; /* Light text */
            display: flex;
            flex-direction: column; /* Stack deposit form and history dashboard */
            justify-content: flex-start; /* Start content at the top */
            align-items: center; /* Center horizontally */
            min-height: 100vh;
            padding: 2rem;
            margin: 0;
        }
        .deposit-container {
            background-color: #0d1117; /* Very dark card */
            border-radius: 1rem;
            padding: 2rem;
            max-width: 500px;
            width: 100%;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
            animation: fadeIn 0.8s ease-out;
            margin-bottom: 2rem; /* Spacing before history section */
        }
        .history-container {
            max-width: 1000px;
            width: 100%;
            background-color: #0d1117; 
            border-radius: 1rem;
            padding: 2.5rem;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .input-field {
            width: 100%;
            padding: 0.75rem;
            margin-bottom: 1rem;
            background-color: rgb(31 41 55); /* bg-gray-800 */
            border: 1px solid rgb(55 65 81); /* border-gray-700 */
            border-radius: 0.5rem;
            color: white;
            transition-property: all;
            transition-duration: 300ms;
            outline: none;
        }
        .input-field:focus {
             box-shadow: 0 0 0 2px rgba(16, 185, 129, 0.5); /* focus:ring-green-500 */
             border-color: rgb(16 185 129);
        }
        .btn {
            width: 100%;
            font-weight: 700;
            padding: 0.75rem 1rem;
            border-radius: 0.75rem; 
            transition-property: background-color, transform, box-shadow;
            transition-duration: 300ms;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.2);
        }
        .btn:active {
            transform: translateY(1px);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }
        .btn-green {
            background-color: rgb(16 185 129); /* bg-green-500 */
            color: white;
        }
        .btn-green:hover {
            background-color: rgb(5 150 105); /* hover:bg-green-600 */
        }
        .btn-blue {
            background-color: rgb(59 130 246); /* bg-blue-500 */
            color: white;
        }
        .btn-blue:hover {
            background-color: rgb(37 99 235); /* hover:bg-blue-600 */
        }
        .btn-copy {
            background-color: rgb(245 158 11); /* bg-yellow-500 */
            color: black;
            font-weight: 700;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            transition-property: background-color;
            transition-duration: 300ms;
            white-space: nowrap; 
        }
        .btn-copy:hover {
            background-color: rgb(217 119 6); /* hover:bg-yellow-600 */
        }
        
        /* HISTORY STATUS STYLING */
        .status-pending { @apply text-yellow-400 font-extrabold; }
        .status-confirmed { @apply text-green-400 font-extrabold; } 
        .status-denied { @apply text-red-500 font-extrabold; }
        .amount-display { @apply text-green-400 font-extrabold; }
    </style>
</head>
<body>
    
    <!-- Deposit Form Container -->
    <div class="deposit-container">
        <h2 class="text-3xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-green-400 to-teal-500 mb-6 text-center">
            Crypto Deposit Flow (Step <?php echo $step; ?>/3)
        </h2>

        <?php if (!empty($message)): 
            $alert_class = $step === 4 ? 'bg-emerald-600 border-emerald-700' : ($step !== 1 ? 'bg-red-600 border-red-700' : 'bg-gray-700 border-gray-600');
            $icon = $step === 4 ? '✅' : ($step !== 1 ? '⚠️' : 'ℹ️');
        ?>
            <!-- Status/Error Message Display -->
            <div class="<?php echo $alert_class; ?> border-l-4 text-white p-4 rounded-lg mb-6 text-center shadow-lg">
                <p class="font-semibold text-lg"><?php echo $icon . " " . $message; ?></p>
            </div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <!-- Stage 1: Network Selection and Amount -->
            <form action="cryptodeposit.php" method="post">
                <div class="mb-4">
                    <label for="network" class="block text-sm font-medium text-gray-300 mb-2">Select Network</label>
                    <select id="network" name="network" class="input-field" required <?php echo count($networks) === 0 ? 'disabled' : ''; ?>>
                        <?php if (count($networks) === 0): ?>
                            <option value="">No networks available</option>
                        <?php else: ?>
                            <?php foreach ($networks as $network): ?>
                                <option value="<?php echo htmlspecialchars($network['network_name']); ?>">
                                    <?php echo htmlspecialchars($network['network_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="mb-6">
                    <label for="deposit_amount" class="block text-sm font-medium text-gray-300 mb-2">Deposit Amount (USD)</label>
                    <input type="number" step="0.01" min="1.00" id="deposit_amount" name="deposit_amount" 
                            class="input-field" placeholder="Enter amount (e.g., 500.00)" required 
                            value="<?php echo $deposit_amount > 0 ? number_format($deposit_amount, 2, '.', '') : ''; ?>">
                </div>
                <input type="hidden" name="proceed_deposit" value="1">
                <button type="submit" class="btn btn-green" <?php echo count($networks) === 0 ? 'disabled' : ''; ?>>
                    Proceed to Deposit Address
                </button>
            </form>

        <?php elseif ($step === 2): 
            if (!$wallet_address) {
                foreach ($networks as $network) {
                    if ($network['network_name'] === $selected_network) {
                        $wallet_address = $network['wallet_address'];
                        break;
                    }
                }
            }
        ?>
            <!-- Stage 2: Display Wallet Address and Warning -->
            <div class="text-center">
                <p class="text-gray-400 mb-2 font-light">Prepare to deposit:</p>
                <h3 class="text-2xl font-bold text-green-400 mb-4"><?php echo htmlspecialchars($selected_network); ?> - $<?php echo number_format($deposit_amount, 2); ?></h3>

                <p class="text-gray-300 mt-6 mb-2">Send funds to the following wallet address:</p>
                <div class="bg-gray-800 p-4 rounded-xl mb-4 flex items-center justify-between border border-gray-700 shadow-inner">
                    <span id="wallet-address" class="text-sm md:text-base break-all font-mono text-yellow-300 pr-2 select-all">
                        <?php echo htmlspecialchars($wallet_address); ?>
                    </span>
                    <button type="button" class="btn-copy ml-2" onclick="copyToClipboard()">
                        Copy
                    </button>
                </div>

                <div class="bg-red-900/30 border border-red-800 p-3 rounded-lg text-red-300 text-xs italic mb-8">
                    <p class="font-semibold mb-1">⚠️ IMPORTANT WARNING</p>
                    <p>You MUST use the <strong class="text-red-100"><?php echo htmlspecialchars($selected_network); ?></strong> network. Sending assets via an incorrect network will result in permanent loss of funds.</p>
                </div>

                <form action="cryptodeposit.php" method="post">
                    <input type="hidden" name="network" value="<?php echo htmlspecialchars($selected_network); ?>">
                    <input type="hidden" name="deposit_amount" value="<?php echo htmlspecialchars($deposit_amount); ?>">
                    <input type="hidden" name="check_arrival" value="1">
                    <button type="submit" class="btn btn-blue">
                        I Have Sent the Deposit (Enter TXID)
                    </button>
                </form>
            </div>
            
            <script>
                // JavaScript for copying the wallet address and showing a temporary success notification
                function copyToClipboard() {
                    const address = document.getElementById('wallet-address').textContent;
                    
                    fallbackCopy(address);
                    showToast("Address copied to clipboard!");
                }

                function fallbackCopy(text) {
                     const tempInput = document.createElement("textarea");
                     tempInput.value = text;
                     tempInput.style.position = 'fixed'; 
                     tempInput.style.opacity = 0;
                     document.body.appendChild(tempInput);
                     tempInput.select();
                     document.execCommand("copy");
                     document.body.removeChild(tempInput);
                }

                // Custom Toast Notification (replacing window.alert/confirm)
                function showToast(message) {
                    const existingToast = document.getElementById('deposit-toast');
                    if (existingToast) existingToast.remove();

                    const alertDiv = document.createElement("div");
                    alertDiv.id = 'deposit-toast';
                    alertDiv.textContent = message;
                    alertDiv.className = "fixed top-4 right-4 bg-green-500 text-white p-3 rounded-lg shadow-xl z-50 opacity-0 transition-opacity duration-300";
                    document.body.appendChild(alertDiv);
                    
                    setTimeout(() => {
                        alertDiv.style.opacity = '1';
                    }, 10);

                    setTimeout(() => {
                        alertDiv.style.opacity = '0';
                        setTimeout(() => alertDiv.remove(), 300);
                    }, 3000);
                }
            </script>

        <?php elseif ($step === 3): ?>
            <!-- Stage 3: Enter TXID and Final Submission -->
            <form action="cryptodeposit.php" method="post">
                <p class="text-center text-gray-400 mb-6">
                    Final Step: Enter the Transaction ID (TXID) for your deposit of 
                    <strong class="text-green-400">$<?php echo number_format($deposit_amount, 2); ?></strong> on the 
                    <strong class="text-green-400"><?php echo htmlspecialchars($selected_network); ?></strong> network.
                </p>
                <div class="mb-4">
                    <label for="txid" class="block text-sm font-medium text-gray-300 mb-2">Transaction ID (TXID)</label>
                    <textarea id="txid" name="txid" class="input-field" rows="3" placeholder="Paste the long transaction hash here..." required></textarea>
                </div>
                
                <input type="hidden" name="network" value="<?php echo htmlspecialchars($selected_network); ?>">
                <input type="hidden" name="deposit_amount" value="<?php echo htmlspecialchars($deposit_amount); ?>">
                <input type="hidden" name="submit_txid" value="1">

                <button type="submit" class="btn btn-green">
                    Submit Deposit for Review
                </button>
            </form>
        <?php elseif ($step === 4): ?>
            <!-- Stage 4: Confirmation/Success Screen -->
            <div class="text-center p-6 bg-gray-800 rounded-xl">
                <svg class="mx-auto h-16 w-16 text-green-500 mb-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <h3 class="text-xl font-bold text-white mb-2">Deposit Submitted!</h3>
                <p class="text-gray-400 mb-6">Your transaction details have been recorded. Our team will verify the deposit shortly and credit your account.</p>
                
                <a href="user-dashboard.php" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg transition duration-300">
                    Go to Dashboard
                </a>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Deposit History Section -->
    <div class="history-container w-full max-w-4xl">
        <h2 class="text-2xl font-extrabold mb-6 border-b border-gray-700 pb-3 text-transparent bg-clip-text bg-gradient-to-r from-blue-400 to-indigo-500">
            Deposit Request History
        </h2>

        <?php if (empty($deposit_history)): ?>
            <p class="text-center text-lg text-gray-500 py-8">You have no recorded deposit requests yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left divide-y divide-gray-700">
                    <thead>
                        <tr class="text-gray-400 uppercase text-xs bg-gray-900/50">
                            <th class="py-3 px-4 font-semibold">Amount</th>
                            <th class="py-3 px-4 font-semibold">Network</th>
                            <th class="py-3 px-4 font-semibold">TXID</th>
                            <th class="py-3 px-4 font-semibold">Status</th>
                            <th class="py-3 px-4 font-semibold">Date Submitted</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-800">
                        <?php foreach ($deposit_history as $deposit): 
                            $status_lower = strtolower($deposit['status']);
                            $status_class = match($status_lower) {
                                'pending' => 'status-pending',
                                'confirmed' => 'status-confirmed',
                                'denied' => 'status-denied',
                                default => 'text-gray-400',
                            };
                        ?>
                            <tr class="hover:bg-gray-800 transition duration-150">
                                <td class="py-3 px-4 text-lg amount-display">$<?php echo number_format(htmlspecialchars($deposit['deposit_amount']), 2); ?></td>
                                <td class="py-3 px-4 text-sm text-gray-400"><?php echo htmlspecialchars($deposit['network_name']); ?></td>
                                <td class="py-3 px-4 text-xs text-gray-500 truncate max-w-xs md:max-w-md font-mono">
                                    <?php echo substr(htmlspecialchars($deposit['txid']), 0, 12) . '...'; ?>
                                </td>
                                <td class="py-3 px-4 <?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars(ucfirst($status_lower)); ?>
                                </td>
                                <td class="py-3 px-4 text-sm text-gray-500 whitespace-nowrap"><?php echo date('Y-m-d H:i', strtotime(htmlspecialchars($deposit['created_at']))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>