<?php
// ====================================================================
// PHP Backend Logic: Database Connection, Data Fetching & CRUD
// ====================================================================

session_start();

// Enforce UTF-8 encoding for the page content
header('Content-Type: text/html; charset=UTF-8');


if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}
// --- Database Credentials for USER deposits (DB 1) ---
$deposits_servername = "localhost";
$deposits_username = "root";              // Your MySQL username
$deposits_password = "";                  // Your MySQL password
// CHANGED: Correct table name is 'user_deposits' based on previous context.
$deposits_dbname = "user_deposits_db";    // Database for user deposits

// --- Database Credentials for User Account Balances (DB 2) ---
$users_servername = "localhost";
$users_username = "root";              // Your MySQL username
$users_password = "";                  // Your MySQL password
$users_dbname = "mywebsite";           // Database with user data (userdata table)

// Initialize message variable
$message = "";

// --- Handle Confirmation or Denial of a Deposit ---
if (isset($_GET['action']) && isset($_GET['id'])) {
    $action = $_GET['action'];
    $id = intval($_GET['id']);

    // --- Connect to Deposits Database (DB 1) ---
    $deposits_conn = new mysqli($deposits_servername, $deposits_username, $deposits_password, $deposits_dbname);
    if ($deposits_conn->connect_error) {
        // Use error_log for real-world applications instead of die()
        die("Connection to deposits database failed: " . $deposits_conn->connect_error);
    }

    // Begin a transaction on the deposits database to ensure atomicity
    $deposits_conn->begin_transaction();

    try {
        // 1. Get the deposit details. Only target 'pending' deposits to prevent double-spending.
        // FIXED: Using `user_deposits` table name
        $stmt_select = $deposits_conn->prepare("SELECT username, deposit_amount FROM `user_deposits` WHERE id = ? AND status = 'pending'");
        $stmt_select->bind_param("i", $id);
        $stmt_select->execute();
        $result = $stmt_select->get_result();

        if ($result->num_rows > 0) {
            $deposit = $result->fetch_assoc();
            $username = $deposit['username'];
            $deposit_amount = $deposit['deposit_amount'];
            
            // --- Connect to Users Database (DB 2) to update the balance ---
            $users_conn = new mysqli($users_servername, $users_username, $users_password, $users_dbname);
            if ($users_conn->connect_error) {
                // If this connection fails, throw an exception to trigger rollback on DB1
                throw new Exception("Connection to users database failed: " . $users_conn->connect_error);
            }
            
            $new_status = '';

            // 2. Handle the action (Confirm or Deny)
            if ($action === 'confirm') {
                // Update user's account balance (Transactional step 1)
                $stmt_update_balance = $users_conn->prepare("UPDATE userdata SET `account_balance` = `account_balance` + ? WHERE username = ?");
                $stmt_update_balance->bind_param("ds", $deposit_amount, $username);
                $stmt_update_balance->execute();
                
                if ($stmt_update_balance->affected_rows > 0) {
                    $message = "Deposit for '" . $username . "' confirmed. User balance updated.";
                    $new_status = 'confirmed';
                } else {
                    // User not found in 'mywebsite' database. Deny the deposit and notify admin.
                    $message = "Error: Could not update user balance for '" . $username . "'. User may not exist or username is wrong. Deposit denied.";
                    $new_status = 'denied'; 
                }
                $stmt_update_balance->close();
            } elseif ($action === 'deny') {
                $message = "Deposit for '" . $username . "' denied. No user balance updated.";
                $new_status = 'denied';
            }
            $users_conn->close();

            // 3. Update deposit status in the deposits database (Transactional step 2)
            // FIXED: Using `user_deposits` table name
            $stmt_update_status = $deposits_conn->prepare("UPDATE `user_deposits` SET status = ? WHERE id = ?");
            $stmt_update_status->bind_param("si", $new_status, $id);
            $stmt_update_status->execute();
            $stmt_update_status->close();
            
            // 4. Commit the transaction on DB 1
            $deposits_conn->commit();

            // Redirect to refresh the page and show the updated status
            header("Location: manage-cryptodeposit.php?message=" . urlencode($message));
            exit();

        } else {
            $message = "Error: Deposit request not found or already processed.";
        }
        $stmt_select->close();

    } catch (Exception $e) {
        // 5. Rollback the transaction on DB 1 if any error occurred
        $deposits_conn->rollback();
        $message = "Transaction failed: " . $e->getMessage();
    }
    $deposits_conn->close();
}

// --- Display Connection & Data Fetch ---
// Use the message from the redirect if present
if (isset($_GET['message'])) {
    $message = htmlspecialchars($_GET['message']);
}

// Establish Deposits Database Connection for Display
$conn = new mysqli($deposits_servername, $deposits_username, $deposits_password, $deposits_dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch all deposit data for display
$deposits = [];
$total_confirmed_deposits = 0.00; // Initialize as float

// Fetch main deposit data
// FIXED: Using `user_deposits` table name
$sql = "SELECT id, username, network_name, deposit_amount, txid, status, created_at FROM `user_deposits` ORDER BY created_at DESC";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $deposits[] = $row;
    }
}

// Calculate Total Confirmed Deposits
// FIXED: Using `user_deposits` table name
$sql_total = "SELECT SUM(deposit_amount) as total FROM `user_deposits` WHERE status = 'confirmed'";
$result_total = $conn->query($sql_total);
if ($result_total && $result_total->num_rows > 0) {
    $total_data = $result_total->fetch_assoc();
    $total_confirmed_deposits = floatval($total_data['total'] ?? 0);
}

// Close the database connection for display query
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Crypto Deposits - Admin Panel</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@100..900&display=swap');
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0d1117; /* Darker background */
            color: #e2e8f0;
            min-height: 100vh;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 2rem 1rem;
        }
        .card {
            background-color: #161b22; /* Slightly lighter than body for depth */
            border-radius: 1rem;
            padding: 1.5rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.5);
            border: 1px solid rgba(255, 255, 255, 0.15);
        }
        .status-badge {
            @apply font-bold py-1 px-3 rounded-full text-xs transition duration-150 ease-in-out;
            min-width: 75px; /* Ensure badge stability */
            text-align: center;
        }
        .status-badge.pending {
            @apply bg-yellow-500/20 text-yellow-300 border border-yellow-500;
        }
        .status-badge.confirmed {
            @apply bg-green-600/30 text-green-300 border border-green-600;
        }
        .status-badge.denied {
            @apply bg-red-600/30 text-red-300 border border-red-600;
        }
        .btn-confirm {
            @apply bg-green-500 hover:bg-green-600 text-white font-semibold py-2 px-3 rounded-lg transition duration-300 ease-in-out shadow-lg shadow-green-500/20 text-sm;
        }
        .btn-deny {
            @apply bg-red-500 hover:bg-red-600 text-white font-semibold py-2 px-3 rounded-lg transition duration-300 ease-in-out shadow-lg shadow-red-500/20 text-sm;
        }
        .table-row-hover:hover {
            background-color: rgba(255, 255, 255, 0.05);
        }
        th {
             /* Increase padding for better readability */
             padding: 1rem 1rem; 
        }
        td {
             /* Increase padding for better readability */
             padding: 1rem 1rem; 
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header Section -->
        <header class="mb-10 text-center">
            <h1 class="text-4xl md:text-5xl font-extrabold text-white mb-2">
                <span class="text-green-500">Crypto</span> Deposit Manager
            </h1>
            <p class="text-gray-400">Review and process user deposit requests efficiently.</p>
        </header>

        <!-- Total Confirmed Card -->
        <div class="card mb-10 w-full md:w-1/3 mx-auto text-center">
            <h2 class="text-xl font-semibold text-gray-300 mb-2">Total Confirmed Deposits Value</h2>
            <p class="text-green-400 text-5xl font-extrabold tracking-wider">
                $<?php echo htmlspecialchars(number_format($total_confirmed_deposits, 2)); ?>
            </p>
        </div>

        <!-- Message for success or error -->
        <?php if (!empty($message)): 
            $is_error = strpos($message, 'Error') !== false || strpos($message, 'failed') !== false;
            $bg_color = $is_error ? 'bg-red-700/50 border-red-500' : 'bg-green-700/50 border-green-500';
            $text_color = $is_error ? 'text-red-200' : 'text-green-200';
        ?>
            <div class="<?php echo $bg_color; ?> border p-4 rounded-lg mb-8 text-center <?php echo $text_color; ?> font-medium">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Deposits Table Container -->
        <div class="card overflow-x-auto">
            <h3 class="text-2xl font-bold text-gray-200 mb-6">Deposit Requests</h3>
            <?php if (!empty($deposits)): ?>
                <table class="min-w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-800/50 text-sm uppercase text-gray-400 border-b border-gray-700">
                            <th class="p-4 font-semibold rounded-tl-lg">ID</th>
                            <th class="p-4 font-semibold">User</th>
                            <th class="p-4 font-semibold">Network</th>
                            <th class="p-4 font-semibold text-right">Amount</th>
                            <th class="p-4 font-semibold">Transaction ID</th>
                            <th class="p-4 font-semibold">Date</th>
                            <th class="p-4 font-semibold text-center rounded-tr-lg">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deposits as $deposit): 
                            // Add visual cue for pending requests
                            $row_class = $deposit['status'] === 'pending' ? 'bg-[#1e232c] border-yellow-500/30' : 'border-gray-800';
                        ?>
                            <tr class="border-b <?php echo $row_class; ?> table-row-hover transition duration-150 ease-in-out">
                                <td class="p-4 text-gray-500 text-sm"><?php echo htmlspecialchars($deposit['id']); ?></td>
                                <td class="p-4 font-medium text-white"><?php echo htmlspecialchars($deposit['username']); ?></td>
                                <td class="p-4 text-gray-400"><?php echo htmlspecialchars($deposit['network_name']); ?></td>
                                <td class="p-4 text-green-400 font-bold text-right">$<?php echo htmlspecialchars(number_format($deposit['deposit_amount'], 2)); ?></td>
                                <td class="p-4 break-all text-xs text-gray-500 max-w-xs cursor-pointer hover:text-green-500" 
                                    title="Click to copy" 
                                    onclick="copyToClipboard('<?php echo htmlspecialchars($deposit['txid']); ?>')">
                                    <?php echo htmlspecialchars($deposit['txid']); ?>
                                </td>
                                <td class="p-4 text-gray-500 text-sm"><?php echo date("Y-m-d H:i", strtotime($deposit['created_at'])); ?></td>
                                <td class="p-4 whitespace-nowrap text-center">
                                    <?php if ($deposit['status'] === 'pending'): ?>
                                        <a href="?action=confirm&id=<?php echo $deposit['id']; ?>" class="btn-confirm">Approve</a>
                                        <a href="?action=deny&id=<?php echo $deposit['id']; ?>" class="btn-deny ml-2">Deny</a>
                                    <?php else: ?>
                                        <span class="status-badge <?php echo htmlspecialchars($deposit['status']); ?>">
                                            <?php echo ucfirst(htmlspecialchars($deposit['status'])); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-center text-gray-500 text-lg py-12 border border-dashed border-gray-700 rounded-lg">
                    ✅ All clear! No pending deposit requests at this time.
                </p>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Custom clipboard functions to avoid using the alert() function.
        function copyToClipboard(text) {
            // Fallback method using a temporary textarea
            const tempInput = document.createElement("textarea");
            tempInput.value = text;
            document.body.appendChild(tempInput);
            tempInput.select();
            
            try {
                // Execute copy command
                document.execCommand("copy");
                showCustomMessage("Transaction ID copied to clipboard!");
            } catch (err) {
                showCustomMessage("Failed to copy text.", true);
                console.error('Copy failed: ', err);
            }
            
            document.body.removeChild(tempInput);
        }

        function showCustomMessage(message, isError = false) {
            // Remove any existing alert to prevent stacking
            const existingAlert = document.getElementById('custom-alert');
            if(existingAlert) existingAlert.remove();
            
            const alertDiv = document.createElement("div");
            alertDiv.id = 'custom-alert';
            alertDiv.textContent = message;

            const bgColor = isError ? '#dc2626' : '#10b981'; // Red for error, Green for success
            
            alertDiv.style.cssText = `
                position:fixed; 
                top:20px; 
                right:20px; 
                background-color:${bgColor}; 
                color:white; 
                padding:12px 24px; 
                border-radius:10px; 
                z-index:10000; 
                opacity:0; 
                transition:opacity 0.5s, transform 0.5s;
                transform: translateX(100%);
                font-family: 'Inter', sans-serif;
                font-weight: 600;
            `;
            document.body.appendChild(alertDiv);
            
            // Fade in and slide in
            setTimeout(() => {
                alertDiv.style.opacity = 1;
                alertDiv.style.transform = 'translateX(0)';
            }, 50);

            // Fade out and slide out after 3 seconds
            setTimeout(() => {
                alertDiv.style.opacity = 0;
                alertDiv.style.transform = 'translateX(100%)';
                setTimeout(() => alertDiv.remove(), 500); // Remove after transition
            }, 3000);
        }
    </script>
</body>
</html>