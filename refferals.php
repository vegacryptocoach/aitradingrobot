<?php
// Start the session to access user data
session_start();

// === 0. CONFIGURATION & AUTHENTICATION ===
// --- USER AUTHENTICATION CHECK ---
// Check if the user is actually logged in.



if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$current_user = $_SESSION['username'];

$current_user = $_SESSION['username']; 

// === 1. DATABASE CREDENTIALS AND CONNECTIONS ===

// --- DB 1: Users/Accounts (mywebsite) ---
// Contains: userdata, commission_config, ranks
$users_servername = "localhost";
$users_username = "root";
$users_password = "";
$users_dbname = "mywebsite";

// --- DB 2: Deposits/Transactions (user_deposits_db) ---
// Contains: deposit-data
$deposits_servername = "localhost";
$deposits_username = "root";
$deposits_password = "";
$deposits_dbname = "user_deposits_db";

// Initialize variables
$message = '';
$commission_rate = 0.00;
$user_details = ['rank' => 'Base', 'account_balance' => 0.00];
$referrals = [];
$all_ranks = [];
$referral_link = "https://" . $_SERVER['HTTP_HOST'] . "/register.php?ref=" . urlencode($current_user);

// Handle message from redirect
if (isset($_GET['msg'])) {
    $message = "<div class='bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4'>" . htmlspecialchars($_GET['msg']) . "</div>";
}

// === 2. HANDLE COMMISSION CLAIM (GET Request) ===
if (isset($_GET['claim'])) {
    $downline = $_GET['claim'];

    // Establish Connections
    $conn_main = new mysqli($users_servername, $users_username, $users_password, $users_dbname);
    if ($conn_main->connect_error) {
        $msg = "Main DB connection failed.";
        header("Location: referrals.php?msg=" . urlencode($msg));
        exit();
    }

    $conn_dep = new mysqli($deposits_servername, $deposits_username, $deposits_password, $deposits_dbname);
    if ($conn_dep->connect_error) {
        $msg = "Deposit DB connection failed.";
        header("Location: referrals.php?msg=" . urlencode($msg));
        exit();
    }

    // Fetch commission rate
    $res_rate = $conn_main->query("SELECT commission_rate FROM commission_config LIMIT 1");
    $commission_rate = 0.00;
    if ($res_rate && $res_rate->num_rows > 0) {
        $commission_rate = floatval($res_rate->fetch_assoc()['commission_rate']);
    }

    // Fetch first deposit
    $sql_fd = $conn_dep->prepare("SELECT id, deposit_amount FROM `deposit-data` WHERE username = ? AND status='confirmed' ORDER BY id ASC LIMIT 1");
    $sql_fd->bind_param("s", $downline);
    $sql_fd->execute();
    $res_fd = $sql_fd->get_result();
    $deposit = $res_fd->fetch_assoc();
    $sql_fd->close();

    if ($deposit) {
        $first_deposit = floatval($deposit['deposit_amount']);
        $commission = ($commission_rate * $first_deposit) / 100;

        // Prevent duplicate claim
        $check_claim = $conn_main->prepare("SELECT id FROM commission_claims WHERE downline_username = ?");
        $check_claim->bind_param("s", $downline);
        $check_claim->execute();
        $res_claim = $check_claim->get_result();
        if ($res_claim->num_rows == 0) {
            // Update user balance
            $update = $conn_main->prepare("UPDATE userdata SET account_balance = account_balance + ? WHERE username = ?");
            $update->bind_param("ds", $commission, $current_user);
            $update->execute();

            // Record claim
            $insert = $conn_main->prepare("INSERT INTO commission_claims (username, downline_username, amount, date_claimed) VALUES (?, ?, ?, NOW())");
            $insert->bind_param("ssd", $current_user, $downline, $commission);
            $insert->execute();

            $msg = "Commission from $downline successfully claimed!";
        } else {
            $msg = "Already claimed commission from $downline.";
        }
        $check_claim->close();
    } else {
        $msg = "No valid first deposit found for $downline.";
    }

    $conn_dep->close();
    $conn_main->close();
    header("Location: referrals.php?msg=" . urlencode($msg));
    exit();
}

// === 3. DATA FETCHING (Always Runs for Display) ===

// Establish Connections
$users_conn = @new mysqli($users_servername, $users_username, $users_password, $users_dbname);
if ($users_conn->connect_error) {
    die("Connection to Users DB ('mywebsite') failed: " . $users_conn->connect_error);
}

$deposits_conn = @new mysqli($deposits_servername, $deposits_username, $deposits_password, $deposits_dbname);
if ($deposits_conn->connect_error) {
    die("Connection to Deposits DB ('user_deposits_db') failed: " . $deposits_conn->connect_error);
}

if ($users_conn->connect_error || $deposits_conn->connect_error) {
    // If we fail to connect here, display an error and halt data loading
    if (empty($message)) {
        $message = "<div class='bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4'>Critical Database Error: Could not connect to one or more databases.</div>";
    }
} else {
    // Fetch Commission Rate from Users DB (mywebsite -> commission_config)
    $res_rate = $users_conn->query("SELECT commission_rate FROM commission_config LIMIT 1");
    if ($res_rate && $res_rate->num_rows > 0) {
        $commission_rate = floatval($res_rate->fetch_assoc()['commission_rate']);
    }

    // Fetch all users referred by the current user from Users DB (mywebsite -> userdata)
    $downlines = [];
    $sql_down = $users_conn->prepare("SELECT username FROM userdata WHERE counsellor_username = ?");
    $sql_down->bind_param("s", $current_user);
    $sql_down->execute();
    $res_down = $sql_down->get_result();

    while ($row = $res_down->fetch_assoc()) {
        $downlines[] = $row['username'];
    }
    $sql_down->close();

    // Fetch current user's details (for current rank and balance) from Users DB
    $sql_user = "SELECT rank, account_balance FROM userdata WHERE username = ?";
    if ($stmt_user = $users_conn->prepare($sql_user)) {
        $stmt_user->bind_param("s", $current_user);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();
        if ($row = $result_user->fetch_assoc()) {
            $user_details = $row;
        }
        $stmt_user->close();
    }

    // Fetch all Ranks for the Promotions Section from Users DB
    $sql_ranks = "SELECT rank_name, condition_text, monthly_salary FROM ranks ORDER BY monthly_salary DESC"; 
    if ($result_ranks = $users_conn->query($sql_ranks)) {
        while ($row = $result_ranks->fetch_assoc()) {
            $all_ranks[] = ['rank_name' => $row['rank_name'], 'condition_text' => $row['condition_text'], 'reward' => $row['monthly_salary']];
        }
        $result_ranks->close();
    }

    // FETCH DOWNLINE DEPOSITS & COMMISSIONS
    foreach ($downlines as $dl) {
        // First confirmed deposit
        $q = $deposits_conn->prepare("SELECT deposit_amount FROM `deposit-data` WHERE username=? AND status='confirmed' ORDER BY id ASC LIMIT 1");
        $q->bind_param("s", $dl);
        $q->execute();
        $r = $q->get_result();
        $first_deposit = 0;
        if ($r->num_rows > 0) {
            $first_deposit = floatval($r->fetch_assoc()['deposit_amount']);
        }
        $q->close();

        // Check if already claimed
        $c = $users_conn->prepare("SELECT id FROM commission_claims WHERE downline_username=?");
        $c->bind_param("s", $dl);
        $c->execute();
        $res_c = $c->get_result();
        $is_claimed = $res_c->num_rows > 0;
        $c->close();

        $referrals[] = [
            'downline' => $dl,
            'first_deposit' => $first_deposit,
            'commission' => ($first_deposit * $commission_rate) / 100,
            'claimed' => $is_claimed
        ];
    }
}

// Final closing of connections
$users_conn->close();
$deposits_conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Referral & Promotions Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f7f9fb; }
        .card { background-color: white; border-radius: 12px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1); }
        .tab-button {
            padding: 10px 20px;
            font-weight: 600;
            border-radius: 8px 8px 0 0;
            transition: all 0.3s;
        }
        .tab-button.active {
            background-color: white;
            color: #4f46e5;
            border-bottom: 3px solid #4f46e5;
        }
        .tab-button:not(.active) {
            color: #6b7280;
            background-color: #f3f4f6;
            border-bottom: 3px solid #e5e7eb;
        }
    </style>
</head>
<body>

<div class="container mx-auto p-4 sm:p-8 max-w-6xl">
    <h1 class="text-3xl font-bold text-gray-800 mb-6">Your Referral Dashboard</h1>
    
    <!-- User Info Card -->
    <div class="card p-6 mb-8 flex flex-col sm:flex-row justify-between items-start sm:items-center bg-indigo-50 border-2 border-indigo-200">
        <div>
            <p class="text-lg font-medium text-gray-700">Account Owner: <span class="font-bold text-indigo-700"><?php echo htmlspecialchars($current_user); ?></span></p>
            <p class="text-md text-gray-600">Current Rank: <span class="font-semibold text-red-600"><?php echo htmlspecialchars($user_details['rank'] ?? 'Base'); ?></span></p>
        </div>
        <div class="mt-4 sm:mt-0 sm:text-right">
            <p class="text-xl font-bold text-green-700">Account Balance: $<?php echo htmlspecialchars(number_format($user_details['account_balance'] ?? 0.00, 2)); ?></p>
        </div>
    </div>

    <!-- Message Display -->
    <?php echo $message; ?>

    <!-- Tabs Navigation -->
    <div class="flex border-b border-gray-200 mb-6">
        <button id="referral-tab-btn" class="tab-button active" onclick="switchTab('referral')">
            Referral Earnings
        </button>
        <button id="promotions-tab-btn" class="tab-button" onclick="switchTab('promotions')">
            Promotions & Ranks
        </button>
    </div>

    <!-- Referral Section (Default) -->
    <div id="referral-section" class="tab-content">
        <!-- Referral Link Sharing Card -->
        <div class="card p-6 mb-8">
            <h2 class="text-2xl font-semibold text-indigo-700 mb-4">Share Your Referral Link</h2>
            <p class="text-gray-600 mb-4">Invite friends to join using your unique link and earn commissions on their first deposits!</p>
            <div class="flex flex-col sm:flex-row gap-4 items-center bg-gray-50 p-4 rounded-lg">
                <input type="text" id="referralLink" class="flex-1 px-4 py-2 border border-gray-300 rounded-lg text-sm" value="<?php echo htmlspecialchars($referral_link); ?>" readonly>
                <button onclick="copyReferralLink()" class="px-6 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 text-sm font-semibold transition duration-200">Copy Link</button>
            </div>
        </div>

        <div class="card p-6 mb-8">
            <h2 class="text-2xl font-semibold text-indigo-700 mb-4">Commission Summary</h2>
            
            <div class="p-4 bg-gray-50 rounded-lg border mb-6">
                <p class="text-sm text-gray-500">Global Commission Rate</p>
                <p class="text-2xl font-bold text-indigo-600"><?php echo htmlspecialchars(number_format($commission_rate, 2)); ?>%</p>
            </div>

            <h3 class="text-xl font-semibold text-gray-700 mb-3">Your Referred Users</h3>
            <div class="overflow-x-auto">
                <table class="min-w-full bg-white border border-gray-200 rounded-lg">
                    <thead>
                        <tr class="bg-gray-50 text-gray-600 uppercase text-xs leading-normal">
                            <th class="py-3 px-6 text-left">Username</th>
                            <th class="py-3 px-6 text-right">First Deposit ($)</th>
                            <th class="py-3 px-6 text-right">Commission ($)</th>
                            <th class="py-3 px-6 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-600 text-sm font-light">
                        <?php if (empty($referrals)): ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-100">
                                <td colspan="4" class="py-3 px-6 text-center text-gray-500">You have no recorded referrals yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($referrals as $ref): ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-100">
                                <td class="py-3 px-6 text-left font-medium text-gray-900"><?php echo htmlspecialchars($ref['downline']); ?></td>
                                <td class="py-3 px-6 text-right">$<?php echo htmlspecialchars(number_format($ref['first_deposit'], 2)); ?></td>
                                <td class="py-3 px-6 text-right font-bold text-green-600">$<?php echo htmlspecialchars(number_format($ref['commission'], 2)); ?></td>
                                <td class="py-3 px-6 text-center">
                                    <?php if ($ref['first_deposit'] > 0): ?>
                                        <?php if ($ref['claimed']): ?>
                                            <span class="text-green-600 font-semibold">Claimed</span>
                                        <?php else: ?>
                                            <a href="?claim=<?php echo urlencode($ref['downline']); ?>" 
                                               class="inline-block px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 text-sm font-semibold transition duration-200">
                                                Claim
                                            </a>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-gray-500">No deposit yet</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Promotions Section (Hidden by default) -->
    <div id="promotions-section" class="tab-content hidden">
        <div class="card p-6 mb-8">
            <h2 class="text-2xl font-semibold text-indigo-700 mb-4">Your Promotion Status</h2>
            <div class="p-4 mb-6 bg-indigo-50 border border-indigo-300 rounded-lg">
                <p class="text-lg text-indigo-800 font-medium">Your Current Rank: <span class="font-bold text-red-600"><?php echo htmlspecialchars($user_details['rank'] ?? 'Base'); ?></span></p>
            </div>
            
            <h3 class="text-xl font-semibold text-gray-700 mb-3">Available Ranks & Rewards</h3>
            <div class="space-y-4">
                <?php if (empty($all_ranks)): ?>
                    <p class="text-gray-500">No promotion ranks have been defined by the administrator yet.</p>
                <?php else: ?>
                    <?php foreach ($all_ranks as $rank): ?>
                    <div class="p-4 bg-white border rounded-lg shadow-sm <?php echo ($rank['rank_name'] === ($user_details['rank'] ?? '')) ? 'border-2 border-indigo-500 shadow-lg' : 'hover:border-indigo-300'; ?>">
                        <div class="flex justify-between items-center">
                            <h4 class="text-xl font-bold text-gray-800"><?php echo htmlspecialchars($rank['rank_name']); ?></h4>
                            <p class="text-lg font-bold text-green-600">Monthly Reward: $<?php echo htmlspecialchars(number_format($rank['reward'], 2)); ?></p>
                        </div>
                        <p class="text-sm text-gray-600 mt-2">Condition: <?php echo htmlspecialchars($rank['condition_text']); ?></p>
                        <?php if ($rank['rank_name'] === ($user_details['rank'] ?? '')): ?>
                            <p class="text-xs text-indigo-500 mt-1 font-semibold">This is your current rank.</p>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
</div>

<script>
    function switchTab(tabId) {
        const sections = ['referral-section', 'promotions-section'];
        const buttons = ['referral-tab-btn', 'promotions-tab-btn'];

        // Hide all sections and deactivate all buttons
        sections.forEach(id => {
            document.getElementById(id).classList.add('hidden');
        });
        buttons.forEach(id => {
            document.getElementById(id).classList.remove('active');
        });

        // Show the selected section and activate the corresponding button
        document.getElementById(tabId + '-section').classList.remove('hidden');
        document.getElementById(tabId + '-tab-btn').classList.add('active');
    }

    function copyReferralLink() {
        const linkInput = document.getElementById('referralLink');
        linkInput.select();
        linkInput.setSelectionRange(0, 99999); // For mobile devices
        navigator.clipboard.writeText(linkInput.value).then(function() {
            // Optional: Show a brief success message
            const button = event.target;
            const originalText = button.innerText;
            button.innerText = 'Copied!';
            setTimeout(() => {
                button.innerText = originalText;
            }, 2000);
        }, function(err) {
            console.error('Could not copy text: ', err);
        });
    }

    // Set default tab on load
    document.addEventListener('DOMContentLoaded', () => {
        switchTab('referral');
    });
</script>

</body>
</html>