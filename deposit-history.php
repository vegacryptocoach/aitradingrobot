<?php
// ====================================================================
// PHP Backend Logic: Database Connection & Data Fetching
// ====================================================================

session_start();

// --- Database Credentials for USER deposits ---
$servername = "localhost";
$username = "root";       // Your MySQL username
$password = "";           // Your MySQL password
$dbname = "user_deposits_db"; // Database for user deposits

// Check if the user is logged in
if (!isset($_SESSION['is_logged_in']) || $_SESSION['is_logged_in'] !== true) {
    header("Location: login.php");
    exit();
}

$session_username = $_SESSION['username'] ?? 'User';

// --- Establish Database Connection ---
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- Fetch user's deposit data ---
$deposits = [];
$stmt = $conn->prepare("SELECT network_name, deposit_amount, txid, status, created_at FROM user_deposits WHERE username = ? ORDER BY created_at DESC");
$stmt->bind_param("s", $session_username);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $deposits[] = $row;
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
    <title>Deposit History</title>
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
            max-width: 1000px;
            margin: 0 auto;
        }
        .table-container {
            background-color: #0d1117;
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
            overflow-x: auto;
        }
        .status-badge {
            @apply font-bold py-1 px-3 rounded-full text-xs;
        }
        .status-badge.pending {
            @apply bg-yellow-500 text-yellow-900;
        }
        .status-badge.confirmed {
            @apply bg-green-500 text-green-900;
        }
        .status-badge.denied {
            @apply bg-red-500 text-red-900;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="text-3xl md:text-4xl font-extrabold text-green-400 text-center mb-8">Deposit History</h1>

        <div class="table-container">
            <?php if (!empty($deposits)): ?>
                <table class="min-w-full text-left">
                    <thead>
                        <tr>
                            <th class="p-4 font-semibold text-gray-300">Amount</th>
                            <th class="p-4 font-semibold text-gray-300">Network</th>
                            <th class="p-4 font-semibold text-gray-300">Transaction ID</th>
                            <th class="p-4 font-semibold text-gray-300">Status</th>
                            <th class="p-4 font-semibold text-gray-300">Date Submitted</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deposits as $deposit): ?>
                            <tr class="border-b border-gray-700">
                                <td class="p-4">$<?php echo htmlspecialchars(number_format($deposit['deposit_amount'], 2)); ?></td>
                                <td class="p-4"><?php echo htmlspecialchars($deposit['network_name']); ?></td>
                                <td class="p-4 break-all text-sm"><?php echo htmlspecialchars($deposit['txid']); ?></td>
                                <td class="p-4">
                                    <span class="status-badge <?php echo htmlspecialchars($deposit['status']); ?>">
                                        <?php echo ucfirst(htmlspecialchars($deposit['status'])); ?>
                                    </span>
                                </td>
                                <td class="p-4 text-sm text-gray-400"><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($deposit['created_at']))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p class="text-center text-gray-400 text-lg py-12">You have no deposit history yet.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
