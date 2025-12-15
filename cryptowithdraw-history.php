<?php
// ====================================================================
// USER PANEL: View Crypto Withdrawal History
// ====================================================================

session_start();

// NOTE: This page should be protected by a user authentication system.
// For example:
 if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$id = $_SESSION['user_id'];


// --- Database Credentials ---
$servername = "localhost";
$username = "root";       // Your MySQL username
$password = "";           // Your MySQL password
$dbname = "mywebsite";    // Database for user and withdrawal data

// --- Get the logged-in user's ID from the session ---
// Using a placeholder for demonstration.
 $_SESSION['user_id']; // Change this to $_SESSION['id'] in your live code.

// --- Establish Database Connection ---
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ====================================================================
// Fetch User's Withdrawal History
// ====================================================================
$withdrawal_history = [];
$stmt = $conn->prepare("SELECT amount, network, status, created_at FROM crypto_withdrawals WHERE user_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $withdrawal_history[] = $row;
    }
}
$stmt->close();
$conn->close();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Withdrawal History</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #03060a;
            color: #e2e8f0;
            padding: 2rem;
            min-height: 100vh;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
        }
        .card {
            background-color: #0d1117;
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .status-badge {
            @apply font-bold py-1 px-3 rounded-full text-xs;
        }
        .status-pending {
            @apply bg-yellow-500 text-yellow-900;
        }
        .status-succeed {
            @apply bg-green-500 text-green-900;
        }
        .status-denied {
            @apply bg-red-500 text-red-900;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Main Title -->
        <h1 class="text-3xl md:text-4xl font-extrabold text-blue-400 text-center mb-8">Your Withdrawal History</h1>

        <!-- History Table -->
        <div class="card overflow-x-auto">
            <?php if (!empty($withdrawal_history)): ?>
                <table class="min-w-full text-left">
                    <thead>
                        <tr class="border-b border-gray-700">
                            <th class="p-4 font-semibold text-gray-300">Date</th>
                            <th class="p-4 font-semibold text-gray-300">Amount</th>
                            <th class="p-4 font-semibold text-gray-300">Network</th>
                            <th class="p-4 font-semibold text-gray-300">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($withdrawal_history as $history): ?>
                            <tr class="border-b border-gray-700">
                                <td class="p-4"><?php echo htmlspecialchars(date("Y-m-d H:i", strtotime($history['created_at']))); ?></td>
                                <td class="p-4 text-green-400">$<?php echo number_format(htmlspecialchars($history['amount']), 2); ?></td>
                                <td class="p-4"><?php echo htmlspecialchars($history['network']); ?></td>
                                <td class="p-4">
                                    <?php
                                        $status_class = '';
                                        if ($history['status'] == 'Pending') {
                                            $status_class = 'status-pending';
                                        } elseif ($history['status'] == 'Succeed') {
                                            $status_class = 'status-succeed';
                                        } else {
                                            $status_class = 'status-denied';
                                        }
                                    ?>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <?php echo htmlspecialchars($history['status']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-center text-gray-400 text-lg py-12">You have no withdrawal history yet.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
