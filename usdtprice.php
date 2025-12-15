<?php
// ====================================================================
// USDT Price Configuration for P2P System
// Admin interface to set USDT Buy/Sell prices per country/currency.
// ====================================================================

session_start();

// --- MODIFIED AUTHENTICATION CHECK (Aligned with admin-dashboard.php) ---
// Must be logged in as an admin AND still have a valid user_id to proceed 
// to the internal authorization (DB check for is_admin = 1).
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true || !isset($_SESSION['user_id'])) {
    session_destroy();
    // Redirecting to admin.php as per the admin-dashboard.php standard
    header("Location: admin.php");
    exit();
}


// --- Database Credentials (Cleaned up for parsing stability) ---
$servername = "localhost";
$db_user = "root";     // <-- FIX: Replace 'root' with your actual database username
$db_pass = "";         // <-- FIX: Replace '' with your actual database password
$mywebsite_dbname = "mywebsite";

// --- Establish Database Connection ---
$conn = new mysqli($servername, $db_user, $db_pass, $mywebsite_dbname);
if ($conn->connect_error) {
    die("Connection to mywebsite database failed: [Error Code " . $conn->connect_errno . "] " . $conn->connect_error . ". **Please check the database credentials (\$db_user and \$db_pass) in the code block above.**");
}

// ====================================================================
// 1. Setup and Security Check (Admin Only)
// ====================================================================

// Since the authentication check passed, we can safely use user_id
$user_id = $_SESSION['user_id'];
$is_admin = 0; // Default: 0 (Not Admin)
$access_denied = false;
$message = "";

// State variables for form pre-filling
$edit_country_id = 0; // New variable to hold ID when editing
$edit_country_name = '';
$edit_currency_symbol = '';
$edit_usdt_buy_price = '';
$edit_usdt_sell_price = '';
$edit_mode = false;

// Fetch 'is_admin' flag for access control (This is the secondary, database authorization check)
$stmt_get_is_admin = $conn->prepare("SELECT is_admin FROM userdata WHERE id = ?");
if ($stmt_get_is_admin) {
    $stmt_get_is_admin->bind_param("i", $user_id);
    $stmt_get_is_admin->execute();
    $result_is_admin = $stmt_get_is_admin->get_result();
    if ($result_is_admin->num_rows > 0) {
        $user_data = $result_is_admin->fetch_assoc();
        $is_admin = (int)$user_data['is_admin']; // 1 for admin, 0 otherwise
    }
    $stmt_get_is_admin->close();
}

// Access Control Check - RESTRICTED TO is_admin = 1 ONLY
if ($is_admin !== 1) {
    $access_denied = true;
    $message = "🚫 Access Denied: This page is restricted to Admin users only. Your current admin status (<code class='bg-red-900/50 p-1 rounded'>is_admin</code>) is: <span class='uppercase font-bold text-red-300'>$is_admin</span>. (Expected: 1).";
}


// ====================================================================
// 2. Main Logic runs ONLY IF access is granted
// ====================================================================
if (!$access_denied) {
    
    // --- 2a. Ensure the Price Table Exists ---
    // IMPORTANT: country_name is UNIQUE, which enables the UPSERT logic below.
    $sql_create_table = "CREATE TABLE IF NOT EXISTS usdt_prices_by_country (
        country_id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        country_name VARCHAR(100) NOT NULL UNIQUE,
        currency_symbol VARCHAR(10) NOT NULL,
        usdt_buy_price DECIMAL(10, 4) NOT NULL,
        usdt_sell_price DECIMAL(10, 4) NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    if (!$conn->query($sql_create_table)) {
        die("Error creating table: " . $conn->error);
    }

    // ====================================================================
    // 3. Handle Form Submission (Insert or Update Price)
    // ====================================================================
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['set_price'])) {
        // Sanitize and validate inputs
        $country_name = trim(htmlspecialchars($_POST['country_name']));
        $currency_symbol = trim(htmlspecialchars($_POST['currency_symbol']));
        $usdt_buy_price = (float)htmlspecialchars($_POST['usdt_buy_price']);
        $usdt_sell_price = (float)htmlspecialchars($_POST['usdt_sell_price']);
        $posted_country_id = isset($_POST['country_id']) ? (int)$_POST['country_id'] : 0; // Check for ID to determine UPDATE vs INSERT

        if (empty($country_name) || empty($currency_symbol) || $usdt_buy_price <= 0 || $usdt_sell_price <= 0) {
            $message = "⚠️ Please fill in all fields with valid positive numbers.";
        } else {
            if ($posted_country_id > 0) {
                // UPDATE existing record using the primary key (country_id)
                $sql_upsert = "UPDATE usdt_prices_by_country 
                               SET country_name = ?, currency_symbol = ?, usdt_buy_price = ?, usdt_sell_price = ?
                               WHERE country_id = ?";
                $stmt = $conn->prepare($sql_upsert);
                if ($stmt) {
                    // Note: 'i' for integer type country_id
                    $stmt->bind_param("ssddi", $country_name, $currency_symbol, $usdt_buy_price, $usdt_sell_price, $posted_country_id);
                }
            } else {
                // INSERT new record (using UNIQUE index on country_name for UPSERT logic)
                $sql_upsert = "INSERT INTO usdt_prices_by_country (country_name, currency_symbol, usdt_buy_price, usdt_sell_price) 
                               VALUES (?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE 
                               currency_symbol = VALUES(currency_symbol), 
                               usdt_buy_price = VALUES(usdt_buy_price), 
                               usdt_sell_price = VALUES(usdt_sell_price)";
                $stmt = $conn->prepare($sql_upsert);
                if ($stmt) {
                    $stmt->bind_param("ssdd", $country_name, $currency_symbol, $usdt_buy_price, $usdt_sell_price);
                }
            }
            
            if ($stmt) {
                if ($stmt->execute()) {
                    $message = "✅ Price configuration for " . $country_name . " updated successfully!";
                } else {
                    // Check if the error is due to violating the UNIQUE constraint on country_name (only possible during INSERT)
                    if ($stmt->errno === 1062 && $posted_country_id === 0) {
                         $message = "❌ Error: A configuration for **" . $country_name . "** already exists. Please use the 'Update' button on the table below to edit it.";
                    } else {
                        $message = "❌ Database error: " . $stmt->error;
                    }
                }
                $stmt->close();
            } else {
                $message = "❌ SQL preparation error: " . $conn->error;
            }
        }
    }

    // ====================================================================
    // 4. Handle Edit Request (Populate Form)
    // ====================================================================
    if (isset($_GET['edit_id']) && is_numeric($_GET['edit_id'])) {
        $edit_country_id = (int)$_GET['edit_id'];
        $stmt_edit = $conn->prepare("SELECT country_name, currency_symbol, usdt_buy_price, usdt_sell_price FROM usdt_prices_by_country WHERE country_id = ?");
        
        if ($stmt_edit) {
            $stmt_edit->bind_param("i", $edit_country_id);
            $stmt_edit->execute();
            $result_edit = $stmt_edit->get_result();
            
            if ($result_edit->num_rows === 1) {
                $edit_data = $result_edit->fetch_assoc();
                $edit_country_name = htmlspecialchars($edit_data['country_name']);
                $edit_currency_symbol = htmlspecialchars($edit_data['currency_symbol']);
                $edit_usdt_buy_price = htmlspecialchars($edit_data['usdt_buy_price']);
                $edit_usdt_sell_price = htmlspecialchars($edit_data['usdt_sell_price']);
                $edit_mode = true;
                $message = "✏️ Editing price for **" . $edit_country_name . "**. Modify the values and click 'Update Configuration'.";
            }
            $stmt_edit->close();
        }
    }


    // ====================================================================
    // 5. Fetch All Prices
    // ====================================================================
    $price_entries = [];
    $sql_fetch = "SELECT country_id, country_name, currency_symbol, usdt_buy_price, usdt_sell_price, updated_at FROM usdt_prices_by_country ORDER BY country_name ASC";
    $result = $conn->query($sql_fetch);

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $price_entries[] = $row;
        }
    }
} // End of if (!$access_denied) block

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - USDT Price Config</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #03060a;
            color: #e2e8f0;
            padding: 2rem;
        }
        .container {
            max-width: 900px;
            width: 100%;
            margin: auto;
        }
        .card {
            background-color: #0d1117;
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .input-field {
            @apply w-full p-3 mb-4 bg-gray-800 border border-gray-700 rounded-lg text-white placeholder-gray-500 focus:ring-blue-500 focus:border-blue-500 transition duration-200;
        }
        .btn-submit {
            @apply w-full font-bold py-3 px-6 rounded-lg transition-colors text-white;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1 class="text-4xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-blue-400 to-indigo-500 mb-8 text-center">
            USDT Price Configuration (Admin Only)
        </h1>

        <?php if (!empty($message)): ?>
            <div class="p-4 mb-6 rounded-lg font-semibold text-sm
                <?php echo $access_denied ? 'bg-red-800 border border-red-600' : (strpos($message, '✅') !== false ? 'bg-green-600' : (strpos($message, '✏️') !== false ? 'bg-blue-800 border border-blue-600' : 'bg-red-600')); ?>">
                <?php echo $message; // $message may contain HTML tags if access is denied ?>
            </div>
        <?php endif; ?>

        <?php if (!$access_denied): ?>
            <!-- Price Setting Card -->
            <div class="card mb-10">
                <h2 class="text-2xl font-semibold text-white mb-6 border-b border-gray-700 pb-3">
                    <?php echo $edit_mode ? 'Edit Existing Price' : 'Set New Price'; ?>
                </h2>
                
                <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST">
                    <input type="hidden" name="set_price" value="1">
                    
                    <?php if ($edit_mode): ?>
                         <!-- Pass the primary key for update operation -->
                        <input type="hidden" name="country_id" value="<?php echo $edit_country_id; ?>">
                    <?php endif; ?>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Country Name -->
                        <div>
                      <!-- Country Name Dropdown (Same as signup.php) -->
<div>
    <label for="country_name" class="block text-sm font-medium text-gray-400 mb-1">Country</label>
    <select id="country_name" name="country_name" class="input-field" required>
        <option value="">-- Select Country --</option>
        <option value="Afghanistan" <?= $edit_country_name == 'Afghanistan' ? 'selected' : '' ?>>Afghanistan</option>
        <option value="Albania" <?= $edit_country_name == 'Albania' ? 'selected' : '' ?>>Albania</option>
        <option value="Algeria" <?= $edit_country_name == 'Algeria' ? 'selected' : '' ?>>Algeria</option>
        <option value="Andorra" <?= $edit_country_name == 'Andorra' ? 'selected' : '' ?>>Andorra</option>
        <option value="Angola" <?= $edit_country_name == 'Angola' ? 'selected' : '' ?>>Angola</option>
        <option value="Argentina" <?= $edit_country_name == 'Argentina' ? 'selected' : '' ?>>Argentina</option>
        <option value="Armenia" <?= $edit_country_name == 'Armenia' ? 'selected' : '' ?>>Armenia</option>
        <option value="Australia" <?= $edit_country_name == 'Australia' ? 'selected' : '' ?>>Australia</option>
        <option value="Austria" <?= $edit_country_name == 'Austria' ? 'selected' : '' ?>>Austria</option>
        <option value="Azerbaijan" <?= $edit_country_name == 'Azerbaijan' ? 'selected' : '' ?>>Azerbaijan</option>
        <option value="Bahamas" <?= $edit_country_name == 'Bahamas' ? 'selected' : '' ?>>Bahamas</option>
        <option value="Bahrain" <?= $edit_country_name == 'Bahrain' ? 'selected' : '' ?>>Bahrain</option>
        <option value="Bangladesh" <?= $edit_country_name == 'Bangladesh' ? 'selected' : '' ?>>Bangladesh</option>
        <option value="Barbados" <?= $edit_country_name == 'Barbados' ? 'selected' : '' ?>>Barbados</option>
        <option value="Belarus" <?= $edit_country_name == 'Belarus' ? 'selected' : '' ?>>Belarus</option>
        <option value="Belgium" <?= $edit_country_name == 'Belgium' ? 'selected' : '' ?>>Belgium</option>
        <option value="Belize" <?= $edit_country_name == 'Belize' ? 'selected' : '' ?>>Belize</option>
        <option value="Benin" <?= $edit_country_name == 'Benin' ? 'selected' : '' ?>>Benin</option>
        <option value="Bhutan" <?= $edit_country_name == 'Bhutan' ? 'selected' : '' ?>>Bhutan</option>
        <option value="Bolivia" <?= $edit_country_name == 'Bolivia' ? 'selected' : '' ?>>Bolivia</option>
        <option value="Bosnia and Herzegovina" <?= $edit_country_name == 'Bosnia and Herzegovina' ? 'selected' : '' ?>>Bosnia and Herzegovina</option>
        <option value="Botswana" <?= $edit_country_name == 'Botswana' ? 'selected' : '' ?>>Botswana</option>
        <option value="Brazil" <?= $edit_country_name == 'Brazil' ? 'selected' : '' ?>>Brazil</option>
        <option value="Brunei Darussalam" <?= $edit_country_name == 'Brunei Darussalam' ? 'selected' : '' ?>>Brunei Darussalam</option>
        <option value="Bulgaria" <?= $edit_country_name == 'Bulgaria' ? 'selected' : '' ?>>Bulgaria</option>
        <option value="Burkina Faso" <?= $edit_country_name == 'Burkina Faso' ? 'selected' : '' ?>>Burkina Faso</option>
        <option value="Burundi" <?= $edit_country_name == 'Burundi' ? 'selected' : '' ?>>Burundi</option>
        <option value="Cabo Verde" <?= $edit_country_name == 'Cabo Verde' ? 'selected' : '' ?>>Cabo Verde</option>
        <option value="Cambodia" <?= $edit_country_name == 'Cambodia' ? 'selected' : '' ?>>Cambodia</option>
        <option value="Cameroon" <?= $edit_country_name == 'Cameroon' ? 'selected' : '' ?>>Cameroon</option>
        <option value="Central African Republic" <?= $edit_country_name == 'Central African Republic' ? 'selected' : '' ?>>Central African Republic</option>
        <option value="Chad" <?= $edit_country_name == 'Chad' ? 'selected' : '' ?>>Chad</option>
        <option value="Chile" <?= $edit_country_name == 'Chile' ? 'selected' : '' ?>>Chile</option>
        <option value="China" <?= $edit_country_name == 'China' ? 'selected' : '' ?>>China</option>
        <option value="Colombia" <?= $edit_country_name == 'Colombia' ? 'selected' : '' ?>>Colombia</option>
        <option value="Comoros" <?= $edit_country_name == 'Comoros' ? 'selected' : '' ?>>Comoros</option>
        <option value="Congo, Democratic Republic of the" <?= $edit_country_name == 'Congo, Democratic Republic of the' ? 'selected' : '' ?>>Congo, Democratic Republic of the</option>
        <option value="Congo, Republic of the" <?= $edit_country_name == 'Congo, Republic of the' ? 'selected' : '' ?>>Congo, Republic of the</option>
        <option value="Costa Rica" <?= $edit_country_name == 'Costa Rica' ? 'selected' : '' ?>>Costa Rica</option>
        <option value="Croatia" <?= $edit_country_name == 'Croatia' ? 'selected' : '' ?>>Croatia</option>
        <option value="Cuba" <?= $edit_country_name == 'Cuba' ? 'selected' : '' ?>>Cuba</option>
        <option value="Cyprus" <?= $edit_country_name == 'Cyprus' ? 'selected' : '' ?>>Cyprus</option>
        <option value="Czechia" <?= $edit_country_name == 'Czechia' ? 'selected' : '' ?>>Czechia</option>
        <option value="Denmark" <?= $edit_country_name == 'Denmark' ? 'selected' : '' ?>>Denmark</option>
        <option value="Djibouti" <?= $edit_country_name == 'Djibouti' ? 'selected' : '' ?>>Djibouti</option>
        <option value="Dominica" <?= $edit_country_name == 'Dominica' ? 'selected' : '' ?>>Dominica</option>
        <option value="Dominican Republic" <?= $edit_country_name == 'Dominican Republic' ? 'selected' : '' ?>>Dominican Republic</option>
        <option value="Ecuador" <?= $edit_country_name == 'Ecuador' ? 'selected' : '' ?>>Ecuador</option>
        <option value="Egypt" <?= $edit_country_name == 'Egypt' ? 'selected' : '' ?>>Egypt</option>
        <option value="El Salvador" <?= $edit_country_name == 'El Salvador' ? 'selected' : '' ?>>El Salvador</option>
        <option value="Equatorial Guinea" <?= $edit_country_name == 'Equatorial Guinea' ? 'selected' : '' ?>>Equatorial Guinea</option>
        <option value="Eritrea" <?= $edit_country_name == 'Eritrea' ? 'selected' : '' ?>>Eritrea</option>
        <option value="Estonia" <?= $edit_country_name == 'Estonia' ? 'selected' : '' ?>>Estonia</option>
        <option value="Ethiopia" <?= $edit_country_name == 'Ethiopia' ? 'selected' : '' ?>>Ethiopia</option>
        <option value="Fiji" <?= $edit_country_name == 'Fiji' ? 'selected' : '' ?>>Fiji</option>
        <option value="Finland" <?= $edit_country_name == 'Finland' ? 'selected' : '' ?>>Finland</option>
        <option value="France" <?= $edit_country_name == 'France' ? 'selected' : '' ?>>France</option>
        <option value="Gabon" <?= $edit_country_name == 'Gabon' ? 'selected' : '' ?>>Gabon</option>
        <option value="Gambia" <?= $edit_country_name == 'Gambia' ? 'selected' : '' ?>>Gambia</option>
        <option value="Georgia" <?= $edit_country_name == 'Georgia' ? 'selected' : '' ?>>Georgia</option>
        <option value="Germany" <?= $edit_country_name == 'Germany' ? 'selected' : '' ?>>Germany</option>
        <option value="Ghana" <?= $edit_country_name == 'Ghana' ? 'selected' : '' ?>>Ghana</option>
        <option value="Greece" <?= $edit_country_name == 'Greece' ? 'selected' : '' ?>>Greece</option>
        <option value="Grenada" <?= $edit_country_name == 'Grenada' ? 'selected' : '' ?>>Grenada</option>
        <option value="Guatemala" <?= $edit_country_name == 'Guatemala' ? 'selected' : '' ?>>Guatemala</option>
        <option value="Guinea" <?= $edit_country_name == 'Guinea' ? 'selected' : '' ?>>Guinea</option>
        <option value="Guinea-Bissau" <?= $edit_country_name == 'Guinea-Bissau' ? 'selected' : '' ?>>Guinea-Bissau</option>
        <option value="Guyana" <?= $edit_country_name == 'Guyana' ? 'selected' : '' ?>>Guyana</option>
        <option value="Haiti" <?= $edit_country_name == 'Haiti' ? 'selected' : '' ?>>Haiti</option>
        <option value="Honduras" <?= $edit_country_name == 'Honduras' ? 'selected' : '' ?>>Honduras</option>
        <option value="Hungary" <?= $edit_country_name == 'Hungary' ? 'selected' : '' ?>>Hungary</option>
        <option value="Iceland" <?= $edit_country_name == 'Iceland' ? 'selected' : '' ?>>Iceland</option>
        <option value="India" <?= $edit_country_name == 'India' ? 'selected' : '' ?>>India</option>
        <option value="Indonesia" <?= $edit_country_name == 'Indonesia' ? 'selected' : '' ?>>Indonesia</option>
        <option value="Iran" <?= $edit_country_name == 'Iran' ? 'selected' : '' ?>>Iran</option>
        <option value="Iraq" <?= $edit_country_name == 'Iraq' ? 'selected' : '' ?>>Iraq</option>
        <option value="Ireland" <?= $edit_country_name == 'Ireland' ? 'selected' : '' ?>>Ireland</option>
        <option value="Israel" <?= $edit_country_name == 'Israel' ? 'selected' : '' ?>>Israel</option>
        <option value="Italy" <?= $edit_country_name == 'Italy' ? 'selected' : '' ?>>Italy</option>
        <option value="Jamaica" <?= $edit_country_name == 'Jamaica' ? 'selected' : '' ?>>Jamaica</option>
        <option value="Japan" <?= $edit_country_name == 'Japan' ? 'selected' : '' ?>>Japan</option>
        <option value="Jordan" <?= $edit_country_name == 'Jordan' ? 'selected' : '' ?>>Jordan</option>
        <option value="Kazakhstan" <?= $edit_country_name == 'Kazakhstan' ? 'selected' : '' ?>>Kazakhstan</option>
        <option value="Kenya" <?= $edit_country_name == 'Kenya' ? 'selected' : '' ?>>Kenya</option>
        <option value="Kiribati" <?= $edit_country_name == 'Kiribati' ? 'selected' : '' ?>>Kiribati</option>
        <option value="Korea, Democratic People's Republic of" <?= $edit_country_name == "Korea, Democratic People's Republic of" ? 'selected' : '' ?>>Korea, Democratic People's Republic of</option>
        <option value="Korea, Republic of" <?= $edit_country_name == 'Korea, Republic of' ? 'selected' : '' ?>>Korea, Republic of</option>
        <option value="Kuwait" <?= $edit_country_name == 'Kuwait' ? 'selected' : '' ?>>Kuwait</option>
        <option value="Kyrgyzstan" <?= $edit_country_name == 'Kyrgyzstan' ? 'selected' : '' ?>>Kyrgyzstan</option>
        <option value="Lao People's Democratic Republic" <?= $edit_country_name == "Lao People's Democratic Republic" ? 'selected' : '' ?>>Lao People's Democratic Republic</option>
        <option value="Latvia" <?= $edit_country_name == 'Latvia' ? 'selected' : '' ?>>Latvia</option>
        <option value="Lebanon" <?= $edit_country_name == 'Lebanon' ? 'selected' : '' ?>>Lebanon</option>
        <option value="Lesotho" <?= $edit_country_name == 'Lesotho' ? 'selected' : '' ?>>Lesotho</option>
        <option value="Liberia" <?= $edit_country_name == 'Liberia' ? 'selected' : '' ?>>Liberia</option>
        <option value="Libya" <?= $edit_country_name == 'Libya' ? 'selected' : '' ?>>Libya</option>
        <option value="Liechtenstein" <?= $edit_country_name == 'Liechtenstein' ? 'selected' : '' ?>>Liechtenstein</option>
        <option value="Lithuania" <?= $edit_country_name == 'Lithuania' ? 'selected' : '' ?>>Lithuania</option>
        <option value="Luxembourg" <?= $edit_country_name == 'Luxembourg' ? 'selected' : '' ?>>Luxembourg</option>
        <option value="Madagascar" <?= $edit_country_name == 'Madagascar' ? 'selected' : '' ?>>Madagascar</option>
        <option value="Malawi" <?= $edit_country_name == 'Malawi' ? 'selected' : '' ?>>Malawi</option>
        <option value="Malaysia" <?= $edit_country_name == 'Malaysia' ? 'selected' : '' ?>>Malaysia</option>
        <option value="Maldives" <?= $edit_country_name == 'Maldives' ? 'selected' : '' ?>>Maldives</option>
        <option value="Mali" <?= $edit_country_name == 'Mali' ? 'selected' : '' ?>>Mali</option>
        <option value="Malta" <?= $edit_country_name == 'Malta' ? 'selected' : '' ?>>Malta</option>
        <option value="Marshall Islands" <?= $edit_country_name == 'Marshall Islands' ? 'selected' : '' ?>>Marshall Islands</option>
        <option value="Mauritania" <?= $edit_country_name == 'Mauritania' ? 'selected' : '' ?>>Mauritania</option>
        <option value="Mauritius" <?= $edit_country_name == 'Mauritius' ? 'selected' : '' ?>>Mauritius</option>
        <option value="Mexico" <?= $edit_country_name == 'Mexico' ? 'selected' : '' ?>>Mexico</option>
        <option value="Micronesia (Federated States of)" <?= $edit_country_name == 'Micronesia (Federated States of)' ? 'selected' : '' ?>>Micronesia (Federated States of)</option>
        <option value="Moldova, Republic of" <?= $edit_country_name == 'Moldova, Republic of' ? 'selected' : '' ?>>Moldova, Republic of</option>
        <option value="Monaco" <?= $edit_country_name == 'Monaco' ? 'selected' : '' ?>>Monaco</option>
        <option value="Mongolia" <?= $edit_country_name == 'Mongolia' ? 'selected' : '' ?>>Mongolia</option>
        <option value="Montenegro" <?= $edit_country_name == 'Montenegro' ? 'selected' : '' ?>>Montenegro</option>
        <option value="Morocco" <?= $edit_country_name == 'Morocco' ? 'selected' : '' ?>>Morocco</option>
        <option value="Mozambique" <?= $edit_country_name == 'Mozambique' ? 'selected' : '' ?>>Mozambique</option>
        <option value="Myanmar" <?= $edit_country_name == 'Myanmar' ? 'selected' : '' ?>>Myanmar</option>
        <option value="Namibia" <?= $edit_country_name == 'Namibia' ? 'selected' : '' ?>>Namibia</option>
        <option value="Nauru" <?= $edit_country_name == 'Nauru' ? 'selected' : '' ?>>Nauru</option>
        <option value="Nepal" <?= $edit_country_name == 'Nepal' ? 'selected' : '' ?>>Nepal</option>
        <option value="Netherlands" <?= $edit_country_name == 'Netherlands' ? 'selected' : '' ?>>Netherlands</option>
        <option value="New Zealand" <?= $edit_country_name == 'New Zealand' ? 'selected' : '' ?>>New Zealand</option>
        <option value="Nicaragua" <?= $edit_country_name == 'Nicaragua' ? 'selected' : '' ?>>Nicaragua</option>
        <option value="Niger" <?= $edit_country_name == 'Niger' ? 'selected' : '' ?>>Niger</option>
        <option value="Nigeria" <?= $edit_country_name == 'Nigeria' ? 'selected' : '' ?>>Nigeria</option>
        <option value="Norway" <?= $edit_country_name == 'Norway' ? 'selected' : '' ?>>Norway</option>
        <option value="Oman" <?= $edit_country_name == 'Oman' ? 'selected' : '' ?>>Oman</option>
        <option value="Pakistan" <?= $edit_country_name == 'Pakistan' ? 'selected' : '' ?>>Pakistan</option>
        <option value="Palau" <?= $edit_country_name == 'Palau' ? 'selected' : '' ?>>Palau</option>
        <option value="Panama" <?= $edit_country_name == 'Panama' ? 'selected' : '' ?>>Panama</option>
        <option value="Papua New Guinea" <?= $edit_country_name == 'Papua New Guinea' ? 'selected' : '' ?>>Papua New Guinea</option>
        <option value="Paraguay" <?= $edit_country_name == 'Paraguay' ? 'selected' : '' ?>>Paraguay</option>
        <option value="Peru" <?= $edit_country_name == 'Peru' ? 'selected' : '' ?>>Peru</option>
        <option value="Philippines" <?= $edit_country_name == 'Philippines' ? 'selected' : '' ?>>Philippines</option>
        <option value="Poland" <?= $edit_country_name == 'Poland' ? 'selected' : '' ?>>Poland</option>
        <option value="Portugal" <?= $edit_country_name == 'Portugal' ? 'selected' : '' ?>>Portugal</option>
        <option value="Qatar" <?= $edit_country_name == 'Qatar' ? 'selected' : '' ?>>Qatar</option>
        <option value="Romania" <?= $edit_country_name == 'Romania' ? 'selected' : '' ?>>Romania</option>
        <option value="Russian Federation" <?= $edit_country_name == 'Russian Federation' ? 'selected' : '' ?>>Russian Federation</option>
        <option value="Rwanda" <?= $edit_country_name == 'Rwanda' ? 'selected' : '' ?>>Rwanda</option>
        <option value="Saint Kitts and Nevis" <?= $edit_country_name == 'Saint Kitts and Nevis' ? 'selected' : '' ?>>Saint Kitts and Nevis</option>
        <option value="Saint Lucia" <?= $edit_country_name == 'Saint Lucia' ? 'selected' : '' ?>>Saint Lucia</option>
        <option value="Saint Vincent and the Grenadines" <?= $edit_country_name == 'Saint Vincent and the Grenadines' ? 'selected' : '' ?>>Saint Vincent and the Grenadines</option>
        <option value="Samoa" <?= $edit_country_name == 'Samoa' ? 'selected' : '' ?>>Samoa</option>
        <option value="San Marino" <?= $edit_country_name == 'San Marino' ? 'selected' : '' ?>>San Marino</option>
        <option value="Sao Tome and Principe" <?= $edit_country_name == 'Sao Tome and Principe' ? 'selected' : '' ?>>Sao Tome and Principe</option>
        <option value="Saudi Arabia" <?= $edit_country_name == 'Saudi Arabia' ? 'selected' : '' ?>>Saudi Arabia</option>
        <option value="Senegal" <?= $edit_country_name == 'Senegal' ? 'selected' : '' ?>>Senegal</option>
        <option value="Serbia" <?= $edit_country_name == 'Serbia' ? 'selected' : '' ?>>Serbia</option>
        <option value="Seychelles" <?= $edit_country_name == 'Seychelles' ? 'selected' : '' ?>>Seychelles</option>
        <option value="Sierra Leone" <?= $edit_country_name == 'Sierra Leone' ? 'selected' : '' ?>>Sierra Leone</option>
        <option value="Singapore" <?= $edit_country_name == 'Singapore' ? 'selected' : '' ?>>Singapore</option>
        <option value="Slovakia" <?= $edit_country_name == 'Slovakia' ? 'selected' : '' ?>>Slovakia</option>
        <option value="Slovenia" <?= $edit_country_name == 'Slovenia' ? 'selected' : '' ?>>Slovenia</option>
        <option value="Solomon Islands" <?= $edit_country_name == 'Solomon Islands' ? 'selected' : '' ?>>Solomon Islands</option>
        <option value="Somalia" <?= $edit_country_name == 'Somalia' ? 'selected' : '' ?>>Somalia</option>
        <option value="South Africa" <?= $edit_country_name == 'South Africa' ? 'selected' : '' ?>>South Africa</option>
        <option value="South Sudan" <?= $edit_country_name == 'South Sudan' ? 'selected' : '' ?>>South Sudan</option>
        <option value="Spain" <?= $edit_country_name == 'Spain' ? 'selected' : '' ?>>Spain</option>
        <option value="Sri Lanka" <?= $edit_country_name == 'Sri Lanka' ? 'selected' : '' ?>>Sri Lanka</option>
        <option value="Sudan" <?= $edit_country_name == 'Sudan' ? 'selected' : '' ?>>Sudan</option>
        <option value="Suriname" <?= $edit_country_name == 'Suriname' ? 'selected' : '' ?>>Suriname</option>
        <option value="Sweden" <?= $edit_country_name == 'Sweden' ? 'selected' : '' ?>>Sweden</option>
        <option value="Switzerland" <?= $edit_country_name == 'Switzerland' ? 'selected' : '' ?>>Switzerland</option>
        <option value="Syrian Arab Republic" <?= $edit_country_name == 'Syrian Arab Republic' ? 'selected' : '' ?>>Syrian Arab Republic</option>
        <option value="Taiwan" <?= $edit_country_name == 'Taiwan' ? 'selected' : '' ?>>Taiwan</option>
        <option value="Tajikistan" <?= $edit_country_name == 'Tajikistan' ? 'selected' : '' ?>>Tajikistan</option>
        <option value="Tanzania, United Republic of" <?= $edit_country_name == 'Tanzania, United Republic of' ? 'selected' : '' ?>>Tanzania, United Republic of</option>
        <option value="Thailand" <?= $edit_country_name == 'Thailand' ? 'selected' : '' ?>>Thailand</option>
        <option value="Timor-Leste" <?= $edit_country_name == 'Timor-Leste' ? 'selected' : '' ?>>Timor-Leste</option>
        <option value="Togo" <?= $edit_country_name == 'Togo' ? 'selected' : '' ?>>Togo</option>
        <option value="Tonga" <?= $edit_country_name == 'Tonga' ? 'selected' : '' ?>>Tonga</option>
        <option value="Trinidad and Tobago" <?= $edit_country_name == 'Trinidad and Tobago' ? 'selected' : '' ?>>Trinidad and Tobago</option>
        <option value="Tunisia" <?= $edit_country_name == 'Tunisia' ? 'selected' : '' ?>>Tunisia</option>
        <option value="Turkey" <?= $edit_country_name == 'Turkey' ? 'selected' : '' ?>>Turkey</option>
        <option value="Turkmenistan" <?= $edit_country_name == 'Turkmenistan' ? 'selected' : '' ?>>Turkmenistan</option>
        <option value="Tuvalu" <?= $edit_country_name == 'Tuvalu' ? 'selected' : '' ?>>Tuvalu</option>
        <option value="Uganda" <?= $edit_country_name == 'Uganda' ? 'selected' : '' ?>>Uganda</option>
        <option value="Ukraine" <?= $edit_country_name == 'Ukraine' ? 'selected' : '' ?>>Ukraine</option>
        <option value="United Arab Emirates" <?= $edit_country_name == 'United Arab Emirates' ? 'selected' : '' ?>>United Arab Emirates</option>
        <option value="United Kingdom" <?= $edit_country_name == 'United Kingdom' ? 'selected' : '' ?>>United Kingdom</option>
        <option value="United States of America" <?= $edit_country_name == 'United States of America' ? 'selected' : '' ?>>United States of America</option>
        <option value="Uruguay" <?= $edit_country_name == 'Uruguay' ? 'selected' : '' ?>>Uruguay</option>
        <option value="Uzbekistan" <?= $edit_country_name == 'Uzbekistan' ? 'selected' : '' ?>>Uzbekistan</option>
        <option value="Vanuatu" <?= $edit_country_name == 'Vanuatu' ? 'selected' : '' ?>>Vanuatu</option>
        <option value="Venezuela" <?= $edit_country_name == 'Venezuela' ? 'selected' : '' ?>>Venezuela</option>
        <option value="Viet Nam" <?= $edit_country_name == 'Viet Nam' ? 'selected' : '' ?>>Viet Nam</option>
        <option value="Yemen" <?= $edit_country_name == 'Yemen' ? 'selected' : '' ?>>Yemen</option>
        <option value="Zambia" <?= $edit_country_name == 'Zambia' ? 'selected' : '' ?>>Zambia</option>
        <option value="Zimbabwe" <?= $edit_country_name == 'Zimbabwe' ? 'selected' : '' ?>>Zimbabwe</option>
    </select>

</div>
                        
                        <!-- Currency Symbol -->
                        <div>
                            <label for="currency_symbol" class="block text-sm font-medium text-gray-400 mb-1">Currency Symbol (e.g., ₦, KES, R)</label>
                            <input type="text" id="currency_symbol" name="currency_symbol" class="input-field" 
                                placeholder="Enter Currency Symbol" required maxlength="10"
                                value="<?php echo $edit_currency_symbol; ?>">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- USDT Buy Price (What Platform Buys FROM User) -->
                        <div>
                            <label for="usdt_buy_price" class="block text-sm font-medium text-gray-400 mb-1">USDT Buy Price (Currency per 1 USDT)</label>
                            <input type="number" step="0.0001" min="0.01" id="usdt_buy_price" name="usdt_buy_price" class="input-field" 
                                placeholder="e.g., 500.00" required
                                value="<?php echo $edit_usdt_buy_price; ?>">
                            <p class="text-xs text-gray-500 -mt-3 mb-4">This is the price the platform/admin pays when a user **sells** USDT.</p>
                        </div>

                        <!-- USDT Sell Price (What Platform Sells TO User) -->
                        <div>
                            <label for="usdt_sell_price" class="block text-sm font-medium text-gray-400 mb-1">USDT Sell Price (Currency per 1 USDT)</label>
                            <input type="number" step="0.0001" min="0.01" id="usdt_sell_price" name="usdt_sell_price" class="input-field" 
                                placeholder="e.g., 505.00" required
                                value="<?php echo $edit_usdt_sell_price; ?>">
                            <p class="text-xs text-gray-500 -mt-3 mb-4">This is the price the platform/admin charges when a user **buys** USDT.</p>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-submit mt-4 <?php echo $edit_mode ? 'bg-blue-600 hover:bg-blue-700' : 'bg-green-600 hover:bg-green-700'; ?>">
                        <?php echo $edit_mode ? 'Update Configuration' : 'Save New Configuration'; ?>
                    </button>
                    
                    <?php if ($edit_mode): ?>
                         <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="block text-center mt-2 py-3 px-6 rounded-lg transition-colors bg-gray-600 hover:bg-gray-700 text-white font-bold">Cancel Edit</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Current Price List Card -->
            <div class="card">
                <h2 class="text-2xl font-semibold text-white mb-6 border-b border-gray-700 pb-3">Current Price List</h2>
                
                <?php if (empty($price_entries)): ?>
                    <p class="text-center text-gray-500 py-6">No price configurations found.</p>
                <?php else: ?>
                    <div class="overflow-x-auto rounded-lg border border-gray-700">
                        <table class="min-w-full divide-y divide-gray-700">
                            <thead class="bg-gray-800">
                                <tr>
                                    <th class="py-3 px-4 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Country</th>
                                    <th class="py-3 px-4 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Symbol</th>
                                    <th class="py-3 px-4 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Sell Price (User Buys)</th>
                                    <th class="py-3 px-4 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Buy Price (User Sells)</th>
                                    <th class="py-3 px-4 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Updated</th>
                                    <th class="py-3 px-4 text-left text-xs font-medium text-gray-400 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-800 bg-gray-900">
                                <?php foreach ($price_entries as $entry): ?>
                                    <tr class="hover:bg-gray-800 transition duration-150">
                                        <td class="py-3 px-4 whitespace-nowrap font-medium text-white"><?php echo htmlspecialchars($entry['country_name']); ?></td>
                                        <td class="py-3 px-4 whitespace-nowrap text-yellow-400 font-bold"><?php echo htmlspecialchars($entry['currency_symbol']); ?></td>
                                        <td class="py-3 px-4 whitespace-nowrap text-green-400 font-mono"><?php echo htmlspecialchars($entry['currency_symbol'] . number_format($entry['usdt_sell_price'], 4)); ?></td>
                                        <td class="py-3 px-4 whitespace-nowrap text-red-400 font-mono"><?php echo htmlspecialchars($entry['currency_symbol'] . number_format($entry['usdt_buy_price'], 4)); ?></td>
                                        <td class="py-3 px-4 whitespace-nowrap text-xs text-gray-500"><?php echo date('Y-m-d H:i', strtotime($entry['updated_at'])); ?></td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            <a href="?edit_id=<?php echo $entry['country_id']; ?>" 
                                               class="text-xs bg-indigo-600 hover:bg-indigo-700 text-white font-semibold py-1 px-3 rounded-full transition">
                                                   Update
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>