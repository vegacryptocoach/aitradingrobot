<?php
// ====================================================================
// APPLY TO BE A MERCHANT
// This page allows a user to apply for merchant status.
// Eligibility is based on a minimum of 1 confirmed deposit and 3 completed withdrawals.
// ====================================================================

session_start();

// --- Redirect to login if user is not authenticated ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// --- Database Credentials ---
$servername = "localhost";
$db_user = "root"; // Using $db_user for clarity
$db_pass = "";

// Databases needed for this script
$mywebsite_dbname = "mywebsite";
$user_deposits_dbname = "user_deposits_db";

// --- Establish Database Connections ---
$conn_mywebsite = new mysqli($servername, $db_user, $db_pass, $mywebsite_dbname);
if ($conn_mywebsite->connect_error) {
    die("Connection to mywebsite failed: " . $conn_mywebsite->connect_error);
}

$conn_deposits = new mysqli($servername, $db_user, $db_pass, $user_deposits_dbname);
if ($conn_deposits->connect_error) {
    die("Connection to user_deposits_db failed: " . $conn_deposits->connect_error);
}

// --- Initialize variables ---
$user_id = $_SESSION['user_id'];
$message = "";
$user_type = 'investor'; // Default value
$deposit_count = 0;
$withdrawal_count = 0;

// ====================================================================
// 1. Fetch current user type for display (Happens before form submission)
// ====================================================================
$stmt_get_user_type = $conn_mywebsite->prepare("SELECT user_type FROM userdata WHERE id = ?");
if ($stmt_get_user_type) {
    $stmt_get_user_type->bind_param("i", $user_id);
    $stmt_get_user_type->execute();
    $result_user_type = $stmt_get_user_type->get_result();
    if ($result_user_type->num_rows > 0) {
        $user_data = $result_user_type->fetch_assoc();
        $user_type = $user_data['user_type'];
    }
    $stmt_get_user_type->close();
} else {
    error_log("Failed to prepare user type query: " . $conn_mywebsite->error);
}


// ====================================================================
// 2. Check eligibility on form submission
// ====================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['check_eligibility'])) {
    // --- Step 2a: Check for at least 1 confirmed deposit ---
    // Deposits use 'confirmed' status and 'user_deposits' table
    
    $stmt_check_deposit = $conn_deposits->prepare("SELECT COUNT(*) FROM user_deposits WHERE user_id = ? AND status = 'confirmed'");
    
    if ($stmt_check_deposit) {
        $stmt_check_deposit->bind_param("i", $user_id);
        $stmt_check_deposit->execute();
        $result_deposit = $stmt_check_deposit->get_result();
        $deposit_count = $result_deposit->fetch_row()[0];
        $stmt_check_deposit->close();
    } else {
        $message .= "Error fetching deposit count: " . $conn_deposits->error;
    }

    // --- Step 2b: Check for at least 3 completed withdrawals ---
    // FIX: Updated status check to 'succeed' as requested by the user.
    $stmt_check_withdrawal = $conn_mywebsite->prepare("SELECT COUNT(*) FROM crypto_withdrawals WHERE user_id = ? AND status = 'succeed'");
    
    if ($stmt_check_withdrawal) {
        $stmt_check_withdrawal->bind_param("i", $user_id);
        $stmt_check_withdrawal->execute();
        $result_withdrawal = $stmt_check_withdrawal->get_result();
        $withdrawal_count = $result_withdrawal->fetch_row()[0];
        $stmt_check_withdrawal->close();
    } else {
        $message .= "Error fetching withdrawal count: " . $conn_mywebsite->error;
    }
    
    // --- Step 2c: Check both conditions and update status ---
    if ($deposit_count >= 1 && $withdrawal_count >= 3) {
        // User is eligible, update their user type to merchant
        $stmt_update_user_type = $conn_mywebsite->prepare("UPDATE userdata SET user_type = 'merchant' WHERE id = ?");
        
        if ($stmt_update_user_type) {
             $stmt_update_user_type->bind_param("i", $user_id);

            if ($stmt_update_user_type->execute()) {
                // Update the user_type variable for immediate display
                $user_type = 'merchant';
                $message = "You are qualified as a merchant and can now start making money by helping our clients withdraw and deposit. Congratulations!";
            } else {
                $message = "Error updating your user type: " . $stmt_update_user_type->error;
            }
            $stmt_update_user_type->close();
        } else {
             $message = "Error preparing user type update: " . $conn_mywebsite->error;
        }

    } else {
        // User is not eligible, provide a specific message with current counts
        $message = "You are not eligible yet. Current stats: Confirmed Deposits: $deposit_count (Need 1), Succeeded Withdrawals: $withdrawal_count (Need 3).";
    }
}

// Close database connections
$conn_mywebsite->close();
$conn_deposits->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply to be a Merchant</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #03060a;
            color: #e2e8f0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 2rem;
        }
        .container {
            max-width: 600px;
            width: 100%;
        }
        .card {
            background-color: #0d1117;
            border-radius: 1.5rem;
            padding: 2.5rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }
        .btn {
            @apply w-full font-bold py-3 px-6 rounded-lg transition-colors;
        }
        .btn-primary {
            @apply bg-blue-600 hover:bg-blue-700 text-white;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <h1 class="text-3xl font-bold text-blue-400 mb-6">Apply to be a Merchant</h1>

            <?php if (!empty($message)): ?>
                <div class="p-4 mb-6 rounded-lg font-semibold
                    <?php echo strpos($message, 'qualified') !== false ? 'bg-green-600' : 'bg-red-600'; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <p class="text-xl mb-4">Your current user type is: <span class="font-bold capitalize text-white"><?php echo htmlspecialchars($user_type); ?></span></p>

            <?php if ($user_type === 'investor'): ?>
                <p class="text-md text-gray-400 mb-6">To become a merchant, you must first complete at least one **confirmed** deposit and three **succeeded** withdrawals.</p>
                <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST">
                    <button type="submit" name="check_eligibility" class="btn btn-primary">
                        Check Eligibility
                    </button>
                </form>
            <?php else: ?>
                <p class="text-md text-green-400 font-semibold mt-4">You are already a Merchant!</p>
            <?php endif; ?>

        </div>
    </div>
</body>
</html> 