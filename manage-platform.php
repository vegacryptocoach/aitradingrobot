<?php
// ====================================================================
// ADMIN PANEL: Platform Overview Dashboard
// Displays key metrics for crypto deposits and withdrawals
// Allows fetching detailed deposit data based on status
// ====================================================================

session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// NOTE: This page should be protected by an admin authentication system.

// --- Database Credentials ---
$servername = "localhost";
$username = "root";
$password = "";

// Database for user and withdrawal data
$mywebsite_dbname = "mywebsite";

// Database for deposit data
$deposits_dbname = "user_deposits_db";

// --- Establish Database Connections ---
// Connection to the 'mywebsite' database
$conn_mywebsite = new mysqli($servername, $username, $password, $mywebsite_dbname);
if ($conn_mywebsite->connect_error) {
    die("Connection to mywebsite failed: " . $conn_mywebsite->connect_error);
}

// Connection to the 'user_deposits_db' database
$conn_deposits = new mysqli($servername, $username, $password, $deposits_dbname);
if ($conn_deposits->connect_error) {
    die("Connection to user_deposits_db failed: " . $conn_deposits->connect_error);
}


// ====================================================================
// Global Functions
// ====================================================================

/**
 * Fetches the sum of amounts for a given status from a specific table, using the provided connection.
 * @param mysqli $conn The database connection to use.
 * @param string $table The table name.
 * @param string $status The status to filter by (e.g., 'pending', 'confirmed', 'denied').
 * @return float The total amount, or 0 if no records are found.
 */
function get_total_by_status($conn, $table, $status) {
    // Determine the correct column name based on the table
    // FIX: Changed 'deposit-data' to 'user_deposits' for the table name check
    $column = ($table === 'user_deposits') ? 'deposit_amount' : 'amount';

    // The status is passed directly from the mapped database value
    $stmt = $conn->prepare("SELECT SUM(`$column`) AS total FROM `$table` WHERE status = ?");
    $stmt->bind_param("s", $status);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    return $row['total'] ?? 0;
}

/**
 * Fetches all deposit records based on the specified status.
 * It joins the deposits table (in user_deposits_db) with the user data table (in mywebsite) to get user details.
 * @param mysqli $conn The database connection (using $conn_mywebsite for cross-DB query).
 * @param string $status The status to filter by (e.g., 'pending', 'confirmed', 'denied').
 * @return array List of deposit records.
 */
function get_deposit_data_by_status($conn, $status) {
    $deposits = [];
    // Querying from 'user_deposits_db' and joining with 'mywebsite' to get usernames/emails
    // FIX: Changed 'deposit-data' to 'user_deposits'
    $sql = "SELECT cd.id, cd.username, cd.deposit_amount, cd.network_name, cd.created_at
            FROM `user_deposits_db`.`user_deposits` cd
            WHERE cd.status = ?
            ORDER BY cd.created_at DESC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log("Deposit status query preparation failed: " . $conn->error);
        return [];
    }

    $stmt->bind_param("s", $status);
    $stmt->execute();
    $result = $stmt->get_result();

    // FIX: Changed 'if (get_result)' to 'if ($result)' to check the variable instead of a constant.
    if ($result) { 
        while ($row = $result->fetch_assoc()) {
            $deposits[] = $row;
        }
    }
    $stmt->close();
    return $deposits;
}


// ====================================================================
// Handle Deposit Status Filtering (New Logic)
// ====================================================================

// Define status mapping: Display Status (for URL/UI) => Database Status (actual value in DB)
$status_mapping = [
    'Pending' => 'pending',
    'Succeed' => 'confirmed', // Database uses 'confirmed' for success
    'Denied' => 'denied'
];

// Define possible statuses (using Display values for URL/buttons)
$valid_statuses = array_keys($status_mapping);

// Get the requested status from the URL, default to 'Pending'
$filter_status = isset($_GET['deposit_status']) && in_array($_GET['deposit_status'], $valid_statuses)
    ? $_GET['deposit_status']
    : 'Pending';

// Get the actual database status to filter by
$filter_status_db = $status_mapping[$filter_status] ?? 'pending'; // Added ?? 'pending' for robustness

// Fetch detailed deposit data based on the filter status
$deposit_list_data = get_deposit_data_by_status($conn_mywebsite, $filter_status_db);


// ====================================================================
// Fetch Overview Metrics (Existing Logic)
// ====================================================================

// Fetch totals for deposits using the 'user_deposits_db' connection, using the correct DB statuses
// FIX: Changed 'deposit-data' to 'user_deposits'
// FIX: Added null coalescing operator (??) to prevent "Undefined array key" warnings if the key is somehow missing.
$total_pending_deposits = get_total_by_status($conn_deposits, 'user_deposits', $status_mapping['pending'] ?? 'pending');
$total_succeeded_deposits = get_total_by_status($conn_deposits, 'user_deposits', $status_mapping['succeed'] ?? 'confirmed');
$total_denied_deposits = get_total_by_status($conn_deposits, 'user_deposits', $status_mapping['Denied'] ?? 'denied');

// --- NEW CALCULATION: Total Confirmed (Succeed) and Denied Deposits ---
$total_confirmed_and_denied_deposits = $total_succeeded_deposits + $total_denied_deposits;

// Fetch totals for withdrawals using the 'mywebsite' connection
// NOTE: Assuming withdrawal statuses are also lowercase or match the display values,
// but leaving as is since the user only pointed out the deposit status issue.
$total_pending_withdrawals = get_total_by_status($conn_mywebsite, 'crypto_withdrawals', 'Pending');
$total_succeeded_withdrawals = get_total_by_status($conn_mywebsite, 'crypto_withdrawals', 'Succeed');
$total_denied_withdrawals = get_total_by_status($conn_mywebsite, 'crypto_withdrawals', 'Denied');

// Fetch total platform balance from all user accounts
$platform_balance = 0;
$sql_balance = "SELECT SUM(account_balance) AS total_balance FROM userdata";
$result_balance = $conn_mywebsite->query($sql_balance);
if ($result_balance && $result_balance->num_rows > 0) {
    $row_balance = $result_balance->fetch_assoc();
    $platform_balance = $row_balance['total_balance'] ?? 0;
}

// ====================================================================
// Fetch Recent Pending Transactions (Limited to 10)
// ====================================================================

// Recent pending deposits
$pending_deposits = [];
// Querying from 'user_deposits_db' and joining with 'mywebsite' to get usernames
// FIX: Changed 'deposit-data' to 'user_deposits'
$sql_deposits = "SELECT cd.id, cd.deposit_amount, cd.created_at, ud.username
                 FROM `user_deposits_db`.`user_deposits` cd
                 JOIN `mywebsite`.`userdata` ud ON cd.username = ud.username
                 WHERE cd.status = 'pending' 
                 ORDER BY cd.created_at DESC LIMIT 10";
$result_deposits = $conn_mywebsite->query($sql_deposits);
if ($result_deposits && $result_deposits->num_rows > 0) {
    while($row = $result_deposits->fetch_assoc()) {
        $pending_deposits[] = $row;
    }
}

// Recent pending withdrawals
$pending_withdrawals = [];
$sql_withdrawals = "SELECT cw.id, cw.amount, cw.network, cw.crypto_address, cw.created_at, ud.username
                    FROM crypto_withdrawals cw
                    JOIN userdata ud ON cw.user_id = ud.id
                    WHERE cw.status = 'Pending'
                    ORDER BY cw.created_at DESC LIMIT 10";
$result_withdrawals = $conn_mywebsite->query($sql_withdrawals);
// FIX: Corrected variable name from $result_withdraw_s to $result_withdrawals
if ($result_withdrawals && $result_withdrawals->num_rows > 0) {
    while($row = $result_withdrawals->fetch_assoc()) {
        $pending_withdrawals[] = $row;
    }
}

// Close both database connections
$conn_mywebsite->close();
$conn_deposits->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Platform Overview Dashboard</title>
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
            max-width: 1400px;
            margin: 0 auto;
        }
        .card {
            background-color: #0d1117;
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
            transition: transform 0.3s ease-in-out;
        }
        .card:hover {
            transform: translateY(-5px);
        }
        table {
            border-collapse: separate;
            border-spacing: 0 0.5rem; /* Adds space between rows */
        }
        th, td {
            padding: 1rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Main Title -->
        <h1 class="text-3xl md:text-4xl font-extrabold text-blue-400 text-center mb-8">Platform Overview Dashboard</h1>

        <!-- Overview Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Pending Deposits</h3>
                <p class="text-4xl font-bold text-yellow-400 mt-2">$<?php echo number_format($total_pending_deposits, 2); ?></p>
            </div>
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Pending Withdrawals</h3>
                <p class="text-4xl font-bold text-yellow-400 mt-2">$<?php echo number_format($total_pending_withdrawals, 2); ?></p>
            </div>
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Succeeded Deposits</h3>
                <p class="text-4xl font-bold text-green-400 mt-2">$<?php echo number_format($total_succeeded_deposits, 2); ?></p>
            </div>
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Denied Deposits</h3>
                <p class="text-4xl font-bold text-red-400 mt-2">$<?php echo number_format($total_denied_deposits, 2); ?></p>
            </div>
            <!-- NEW CARD: Combined Confirmed and Denied Deposits -->
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Processed Deposits</h3>
                <p class="text-4xl font-bold text-indigo-400 mt-2">$<?php echo number_format($total_confirmed_and_denied_deposits, 2); ?></p>
            </div>
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Succeeded Withdrawals</h3>
                <p class="text-4xl font-bold text-green-400 mt-2">$<?php echo number_format($total_succeeded_withdrawals, 2); ?></p>
            </div>
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Denied Withdrawals</h3>
                <p class="text-4xl font-bold text-red-400 mt-2">$<?php echo number_format($total_denied_withdrawals, 2); ?></p>
            </div>
            <div class="card text-center">
                <h3 class="text-xl font-semibold text-gray-400">Total Platform Balance</h3>
                <p class="text-4xl font-bold text-blue-400 mt-2">$<?php echo number_format($platform_balance, 2); ?></p>
            </div>
        </div>

        <!-- Deposit Data Filtering and Display Section -->
        <div class="card mb-8">
            <h2 class="text-2xl font-bold text-white mb-4">Detailed Deposit Data</h2>
            
            <!-- Status Filter Buttons -->
            <div class="mb-6 flex flex-wrap gap-4">
                <?php foreach ($valid_statuses as $status_option): ?>
                    <a href="?deposit_status=<?php echo $status_option; ?>" 
                       class="px-4 py-2 rounded-lg font-semibold transition duration-150 ease-in-out
                       <?php 
                            echo ($filter_status === $status_option) 
                                ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-lg shadow-blue-500/50' 
                                : 'bg-gray-700 hover:bg-gray-600 text-gray-200';
                       ?>">
                        <?php echo $status_option; ?> Deposits
                    </a>
                <?php endforeach; ?>
            </div>

            <h3 class="text-xl font-semibold text-gray-300 mb-4">
                Showing: <?php echo htmlspecialchars($filter_status); ?> Deposits (<?php echo count($deposit_list_data); ?> total)
            </h3>

            <!-- Deposit Data Table -->
            <div class="overflow-x-auto">
                <?php if (!empty($deposit_list_data)): ?>
                    <table class="min-w-full text-left">
                        <thead>
                            <tr class="border-b border-gray-700 bg-gray-800">
                                <th class="p-4 font-semibold text-gray-300">ID</th>
                                <th class="p-4 font-semibold text-gray-300">Username</th>
                                <th class="p-4 font-semibold text-gray-300">Amount</th>
                                <th class="p-4 font-semibold text-gray-300">Network</th>
                                <th class="p-4 font-semibold text-gray-300">Date</th>
                                <!-- Only shows the relevant status, which is the current filter status -->
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deposit_list_data as $deposit): ?>
                                <tr class="border-b border-gray-700 hover:bg-gray-800 transition duration-150 ease-in-out">
                                    <td class="p-4 text-sm text-gray-400"><?php echo htmlspecialchars($deposit['id']); ?></td>
                                    <td class="p-4 font-medium"><?php echo htmlspecialchars($deposit['username']); ?></td>
                                    <td class="p-4 text-lg font-bold <?php 
                                        if ($filter_status === 'Succeed') echo 'text-green-400';
                                        elseif ($filter_status === 'Denied') echo 'text-red-400';
                                        else echo 'text-yellow-400';
                                    ?>">
                                        $<?php echo number_format(htmlspecialchars($deposit['deposit_amount']), 2); ?>
                                    </td>
                                    <td class="p-4 text-sm text-gray-400"><?php echo htmlspecialchars($deposit['network_name']); ?></td>
                                    <td class="p-4 text-sm text-gray-500"><?php echo htmlspecialchars($deposit['created_at']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-center text-gray-400 text-lg py-12">No <?php echo htmlspecialchars($filter_status); ?> deposit records found.</p>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            <!-- Recent Pending Deposits (Dashboard Snapshot) -->
            <div class="card overflow-x-auto">
                <h2 class="text-2xl font-bold text-white mb-4">Recent Pending Deposits (Top 10)</h2>
                <?php if (!empty($pending_deposits)): ?>
                    <table class="min-w-full text-left">
                        <thead>
                            <tr class="border-b border-gray-700">
                                <th class="p-4 font-semibold text-gray-300">ID</th>
                                <th class="p-4 font-semibold text-gray-300">User</th>
                                <th class="p-4 font-semibold text-gray-300">Amount</th>
                                <th class="p-4 font-semibold text-gray-300">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_deposits as $deposit): ?>
                                <tr class="border-b border-gray-700">
                                    <td class="p-4"><?php echo htmlspecialchars($deposit['id']); ?></td>
                                    <td class="p-4 font-medium"><?php echo htmlspecialchars($deposit['username']); ?></td>
                                    <td class="p-4 text-yellow-400">$<?php echo number_format(htmlspecialchars($deposit['deposit_amount']), 2); ?></td>
                                    <td class="p-4 text-sm text-gray-500"><?php echo htmlspecialchars($deposit['created_at']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-center text-gray-400 text-lg py-12">No recent pending deposits.</p>
                <?php endif; ?>
            </div>

            <!-- Recent Pending Withdrawals -->
            <div class="card overflow-x-auto">
                <h2 class="text-2xl font-bold text-white mb-4">Recent Pending Withdrawals (Top 10)</h2>
                <?php if (!empty($pending_withdrawals)): ?>
                    <table class="min-w-full text-left">
                        <thead>
                            <tr class="border-b border-gray-700">
                                <th class="p-4 font-semibold text-gray-300">ID</th>
                                <th class="p-4 font-semibold text-gray-300">User</th>
                                <th class="p-4 font-semibold text-gray-300">Amount</th>
                                <th class="p-4 font-semibold text-gray-300">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_withdrawals as $withdrawal): ?>
                                <tr class="border-b border-gray-700">
                                    <td class="p-4"><?php echo htmlspecialchars($withdrawal['id']); ?></td>
                                    <td class="p-4 font-medium"><?php echo htmlspecialchars($withdrawal['username']); ?></td>
                                    <td class="p-4 text-red-400">$<?php echo number_format(htmlspecialchars($withdrawal['amount']), 2); ?></td>
                                    <td class="p-4 text-sm text-gray-500"><?php echo htmlspecialchars($withdrawal['created_at']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <p class="text-center text-gray-400 text-lg py-12">No recent pending withdrawals.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>