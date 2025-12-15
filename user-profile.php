<?php
// ====================================================================
// USER PROFILE MANAGEMENT
// This file handles displaying user information, including read-only
// data like username and country, and allows for updates to the password.
// ====================================================================

session_start();

// --- Redirect to login if user is not authenticated ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// --- Database Credentials ---
$servername = "localhost";
$username = "root";
$password = "";
$mywebsite_dbname = "mywebsite";
$usdtprice_dbname = "usdtprice";

// --- Establish Database Connections ---
$conn = new mysqli($servername, $username, $password, $mywebsite_dbname);
if ($conn->connect_error) {
    die("Connection to mywebsite failed: " . $conn->connect_error);
}

$conn_usdt = new mysqli($servername, $username, $password, $usdtprice_dbname);
if ($conn_usdt->connect_error) {
    die("Connection to usdtprice failed: " . $conn_usdt->connect_error);
}

// --- Initialize variables ---
$user_id = $_SESSION['user_id'];
$message = '';

// ====================================================================
// Handle form submissions
// ====================================================================

// Handle password change
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['change_password'])) {
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if ($new_password === $confirm_password) {
        $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("UPDATE userdata SET password_hash = ? WHERE id = ?");
        $stmt->bind_param("si", $password_hash, $user_id);
        if ($stmt->execute()) {
            $message = "Password changed successfully!";
        } else {
            $message = "Error changing password: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $message = "New password and confirm password do not match.";
    }
}

// ====================================================================
// Fetch and display user data
// ====================================================================
// Fetch all user data
$stmt = $conn->prepare("SELECT username, user_type, country, `counsellor_username`, account_balance FROM userdata WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$user = $result->fetch_assoc();
$stmt->close();

// Check if user exists before accessing data
if ($user) {
    $counsellor_username = htmlspecialchars($user['counsellor_username']);
    $account_balance = $user['account_balance'];

    // Get USDT price for the user's country
    $usdt_price = 0;
    $currency_symbol = "USD"; // Default currency symbol
    if (!empty($user['country'])) {
        $stmt_usdt = $conn_usdt->prepare("SELECT usdt_price, currency_symbol FROM usdt_prices WHERE country = ?");
        $stmt_usdt->bind_param("s", $user['country']);
        $stmt_usdt->execute();
        $result_usdt = $stmt_usdt->get_result();
        if ($result_usdt->num_rows > 0) {
            $price_data = $result_usdt->fetch_assoc();
            $usdt_price = $price_data['usdt_price'];
            $currency_symbol = $price_data['currency_symbol'];
        }
        $stmt_usdt->close();
    }

    // Calculate total balance in local currency
    $total_balance_local = $account_balance * $usdt_price;
} else {
    // Handle the case where the user ID is not found
    $counsellor_username = 'N/A';
    $account_balance = 0;
    $total_balance_local = 0;
    $currency_symbol = 'USD';
}


// Close connections
$conn->close();
$conn_usdt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Profile</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0d1117;
            color: #e2e8f0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 10vh;
            padding: 2rem;
        }
        .card {
            background-color: #161b22;
            border-radius: 1.5rem;
            padding: 2.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
            max-width: 600px;
            width: 100%;
        }
        .form-group {
            margin-bottom: 1.5rem;
        }
        .label {
            @apply block text-sm font-semibold mb-2;
        }
        .input {
            @apply w-full p-3 rounded-lg bg-gray-800 border border-gray-700 focus:outline-none focus:border-blue-500 transition-colors;
        }
        .btn {
            @apply w-full font-bold py-3 px-6 rounded-lg transition-colors;
        }
        .btn-primary {
            @apply bg-blue-600 hover:bg-blue-700 text-white;
        }
        .info-card {
            background-color: #0d1117;
            border-radius: 1rem;
            padding: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
            margin-top: 1.5rem;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1 class="text-4xl font-extrabold text-blue-400 mb-6 text-center">User Profile</h1>

        <?php if (!empty($message)): ?>
            <div class="bg-blue-500 text-white p-4 rounded-lg mb-6 text-center font-semibold">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Basic User Information -->
        <div class="info-card">
            <h2 class="text-2xl font-bold mb-4 text-blue-300">Account Details</h2>
            <div class="space-y-4">
                <p><strong>User ID:</strong> <?php echo htmlspecialchars($user_id); ?></p>
                <p><strong>Username:</strong> <?php echo htmlspecialchars($user['username']); ?></p>
                <p><strong>User Type:</strong> <span class="capitalize font-bold text-green-400"><?php echo htmlspecialchars($user['user_type']); ?></span></p>
                <p><strong>Country:</strong> <?php echo htmlspecialchars($user['country']); ?></p>
                <p><strong>Counsellor:</strong> <?php echo htmlspecialchars($counsellor_username); ?></p>
                <p><strong>Total Balance:</strong> <?php echo number_format($account_balance, 2) . " USDT"; ?></p>
                <p><strong>Balance in Local Currency:</strong> <?php echo number_format($total_balance_local, 2) . " " . $currency_symbol; ?></p>
            </div>
        </div>

        <!-- Change Password Form -->
        <div class="info-card">
            <h2 class="text-2xl font-bold mb-4 text-blue-300">Change Password</h2>
            <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST">
                <div class="form-group">
                    <label for="new_password" class="label">Enter New Password</label>
                    <input type="password" id="new_password" name="new_password" class="input" required>
                </div>
                <div class="form-group">
                    <label for="confirm_password" class="label">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="input" required>
                </div>
                <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
            </form>
        </div>
    </div>
</body>
</html>
