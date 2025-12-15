<?php
// ====================================================================
// ADMIN PANEL: Manage Crypto Withdrawal Requests
// ====================================================================

session_start();


if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// --- Database Credentials ---
$servername = "localhost";
$username = "root";       // Your MySQL username
$password = "";           // Your MySQL password
$dbname = "mywebsite";    // Database for user and withdrawal data

// Initialize message and error variables
$message = "";
$message_type = "";

// --- Establish Database Connection ---
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ====================================================================
// Handle Admin Actions (Confirm/Deny)
// ====================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $request_id = isset($_POST['request_id']) ? intval($_POST['request_id']) : 0;
    
    if (isset($_POST['confirm'])) {
        // Handle 'Confirm' action
        $stmt = $conn->prepare("UPDATE crypto_withdrawals SET status = 'Succeed' WHERE id = ?");
        $stmt->bind_param("i", $request_id);
        if ($stmt->execute()) {
            $message = "Withdrawal request #" . $request_id . " confirmed successfully!";
            $message_type = "success";
        } else {
            $message = "Error confirming withdrawal: " . $stmt->error;
            $message_type = "error";
        }
        $stmt->close();

    } elseif (isset($_POST['deny'])) {
        // Handle 'Deny' action with transaction to refund the user
        $conn->begin_transaction();
        try {
            // Get the user_id and amount from the request
            $get_info_stmt = $conn->prepare("SELECT user_id, amount FROM crypto_withdrawals WHERE id = ?");
            $get_info_stmt->bind_param("i", $request_id);
            $get_info_stmt->execute();
            $result = $get_info_stmt->get_result();
            $withdrawal = $result->fetch_assoc();
            $get_info_stmt->close();

            if ($withdrawal) {
                // Update the status of the withdrawal request to 'Denied'
                $update_withdrawal_stmt = $conn->prepare("UPDATE crypto_withdrawals SET status = 'Denied' WHERE id = ?");
                $update_withdrawal_stmt->bind_param("i", $request_id);
                $update_withdrawal_stmt->execute();
                $update_withdrawal_stmt->close();
                
                // Refund the amount to the user's balance
                $refund_stmt = $conn->prepare("UPDATE userdata SET account_balance = account_balance + ? WHERE id = ?");
                $refund_stmt->bind_param("di", $withdrawal['amount'], $withdrawal['user_id']);
                $refund_stmt->execute();
                $refund_stmt->close();

                // Commit the transaction
                $conn->commit();
                $message = "Withdrawal request #" . $request_id . " denied and funds refunded to the user.";
                $message_type = "success";
            } else {
                $conn->rollback();
                $message = "Error: Withdrawal request not found.";
                $message_type = "error";
            }
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            $message = "Transaction failed: " . $exception->getMessage();
            $message_type = "error";
        }
    }
}

// ====================================================================
// Fetch All Pending Withdrawals
// ====================================================================
$pending_withdrawals = [];
// This query now fetches crypto_address directly from the crypto_withdrawals table
// and user info from the userdata table without a redundant JOIN.
$sql = "SELECT cw.id, cw.amount, cw.network, cw.crypto_address, cw.created_at, ud.username
        FROM crypto_withdrawals cw
        JOIN userdata ud ON cw.user_id = ud.id
        WHERE cw.status = 'Pending'
        ORDER BY cw.created_at ASC";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $pending_withdrawals[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Crypto Withdrawals</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #03060a;
            color: #e2e8f0;
            padding: 2rem;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        .card {
            background-color: #0d1117;
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 2rem;
        }
        .btn-confirm {
            @apply bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-4 rounded-lg transition-transform duration-300 transform hover:scale-105;
        }
        .btn-deny {
            @apply bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-lg transition-transform duration-300 transform hover:scale-105;
        }
        .btn-copy {
            @apply bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg transition-transform duration-300 transform hover:scale-105;
        }
        .message-box {
            @apply p-4 rounded-lg mb-6 text-center;
        }
        .message-success {
            @apply bg-green-500 text-white;
        }
        .message-error {
            @apply bg-red-500 text-white;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Main Title -->
        <h1 class="text-3xl md:text-4xl font-extrabold text-blue-400 text-center mb-8">Manage Crypto Withdrawals</h1>

        <!-- Message Box -->
        <?php if (!empty($message)): ?>
            <div class="message-box <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Pending Withdrawals Table -->
        <div class="card overflow-x-auto">
            <h2 class="text-2xl font-bold text-white mb-4">Pending Requests</h2>
            <?php if (!empty($pending_withdrawals)): ?>
                <table class="min-w-full text-left">
                    <thead>
                        <tr class="border-b border-gray-700">
                            <th class="p-4 font-semibold text-gray-300">ID</th>
                            <th class="p-4 font-semibold text-gray-300">User</th>
                            <th class="p-4 font-semibold text-gray-300">Amount</th>
                            <th class="p-4 font-semibold text-gray-300">Network</th>
                            <th class="p-4 font-semibold text-gray-300">Address</th>
                            <th class="p-4 font-semibold text-gray-300">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_withdrawals as $request): ?>
                            <tr class="border-b border-gray-700">
                                <td class="p-4"><?php echo htmlspecialchars($request['id']); ?></td>
                                <td class="p-4 font-medium"><?php echo htmlspecialchars($request['username']); ?></td>
                                <td class="p-4 text-green-400">$<?php echo number_format(htmlspecialchars($request['amount']), 2); ?></td>
                                <td class="p-4"><?php echo htmlspecialchars($request['network']); ?></td>
                                <td class="p-4">
                                    <span class="text-gray-400 text-sm break-all" id="address-<?php echo htmlspecialchars($request['id']); ?>">
                                        <?php echo htmlspecialchars($request['crypto_address']); ?>
                                    </span>
                                    <button class="btn-copy text-xs ml-2" onclick="copyToClipboard('address-<?php echo htmlspecialchars($request['id']); ?>')">
                                        Copy
                                    </button>
                                </td>
                                <td class="p-4">
                                    <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" class="inline-block">
                                        <input type="hidden" name="request_id" value="<?php echo htmlspecialchars($request['id']); ?>">
                                        <button type="submit" name="confirm" class="btn-confirm">Confirm</button>
                                    </form>
                                    <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="post" class="inline-block ml-2">
                                        <input type="hidden" name="request_id" value="<?php echo htmlspecialchars($request['id']); ?>">
                                        <button type="submit" name="deny" class="btn-deny">Deny</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-center text-gray-400 text-lg py-12">No pending withdrawal requests at this time.</p>
            <?php endif; ?>
        </div>
    </div>
    <script>
        // Use document.execCommand for better clipboard support in more environments
        function copyToClipboard(elementId) {
            const copyText = document.getElementById(elementId).textContent;
            const tempInput = document.createElement("textarea");
            tempInput.value = copyText;
            document.body.appendChild(tempInput);
            tempInput.select();
            document.execCommand('copy');
            document.body.removeChild(tempInput);
            
            // Replaced alert with a simple text message on the UI
            const messageBox = document.createElement("div");
            messageBox.textContent = "Address copied to clipboard!";
            messageBox.style.cssText = "position:fixed; bottom:20px; right:20px; background-color:#34d399; color:white; padding:10px 20px; border-radius:8px; z-index:1000; transition:all 0.5s ease-in-out;";
            document.body.appendChild(messageBox);
            
            setTimeout(() => {
                messageBox.style.opacity = '0';
                messageBox.style.transform = 'translateY(20px)';
                setTimeout(() => messageBox.remove(), 500);
            }, 2000);
        }
    </script>
</body>
</html>
