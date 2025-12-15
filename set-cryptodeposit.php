<?php
// ====================================================================
// PHP Backend Logic: Database Connection & CRUD Operations
// ===================================================================
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// --- Database Credentials ---
$servername = "localhost";
$username = "root"; // Your MySQL username
$password = "";     // Your MySQL password
$dbname = "cryptodepositneed"; // Replace with your database name

// --- Establish Database Connection ---
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    // If connection fails, stop execution and show an error message
    die("Connection failed: " . $conn->connect_error);
}

// --- Create `crypto_deposits` table if it doesn't exist ---
// This table will store network names and wallet addresses.
$sql_create_table = "CREATE TABLE IF NOT EXISTS crypto_deposits (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    network_name VARCHAR(255) NOT NULL,
    wallet_address VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";
if (!$conn->query($sql_create_table)) {
    die("Error creating table: " . $conn->error);
}

// --- Handle Form Submissions ---
$message = "";

// Check if a form has been submitted via POST method
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and validate input
    $network_name = $conn->real_escape_string($_POST['network_name']);
    $wallet_address = $conn->real_escape_string($_POST['wallet_address']);

    // Check if the entry already exists to prevent duplicates
    $sql_check = "SELECT id FROM crypto_deposits WHERE network_name = '$network_name' AND wallet_address = '$wallet_address'";
    $result_check = $conn->query($sql_check);

    if ($result_check->num_rows > 0) {
        $message = "This network and wallet address combination already exists.";
    } else {
        // Prepare and execute the SQL query to insert new data
        $sql = "INSERT INTO crypto_deposits (network_name, wallet_address) VALUES (?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $network_name, $wallet_address);
        
        if ($stmt->execute()) {
            $message = "New deposit network and address saved successfully!";
        } else {
            $message = "Error: " . $stmt->error;
        }
        $stmt->close();
    }
}

// --- Handle Delete Request ---
if (isset($_GET['delete_id'])) {
    $id = $conn->real_escape_string($_GET['delete_id']);
    $sql = "DELETE FROM crypto_deposits WHERE id = '$id'";
    if ($conn->query($sql) === TRUE) {
        $message = "Deposit entry deleted successfully!";
        header("Location: set-cryptodeposit.php"); // Redirect to refresh the page
        exit();
    } else {
        $message = "Error deleting record: " . $conn->error;
    }
}

// --- Fetch all crypto deposit data for display ---
$deposits = [];
$sql = "SELECT * FROM crypto_deposits ORDER BY created_at DESC";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        $deposits[] = $row;
    }
}

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set Crypto Deposit</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Custom styles for Inter font and a sleek dark theme */
        body {
            font-family: 'Inter', sans-serif;
            background-color: #03060a; /* Dark background */
            color: #e2e8f0; /* Light text color */
            padding: 2rem;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
        }
        .form-container {
            background-color: #0d1117; /* Slightly lighter dark background for the form */
            border-radius: 1rem;
            padding: 2rem;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.4);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        .input-field {
            @apply w-full p-3 mb-4 bg-gray-800 border border-gray-700 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-green-500 transition-colors duration-300;
        }
        .btn-submit {
            @apply w-full bg-green-500 hover:bg-green-600 text-white font-bold py-3 px-4 rounded-lg transition duration-300;
        }
        .btn-delete {
            @apply bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-md transition duration-300;
        }
        .table-row-hover:hover {
            background-color: rgba(255, 255, 255, 0.05);
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Message for success or error -->
        <?php if (!empty($message)): ?>
            <div class="bg-green-500 text-white p-4 rounded-md mb-6 text-center">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- ====================================================================
        Admin Form Section
        ==================================================================== -->
        <div class="form-container mb-12">
            <h2 class="text-2xl font-bold text-green-400 mb-6 text-center">Set Crypto Deposit Information</h2>

            <form action="set-cryptodeposit.php" method="post">
                <div class="mb-4">
                    <label for="network_name" class="block text-sm font-semibold text-gray-300 mb-2">Network Name</label>
                    <input type="text" id="network_name" name="network_name" 
                           class="input-field" placeholder="e.g., TRC20" required>
                </div>

                <div class="mb-6">
                    <label for="wallet_address" class="block text-sm font-semibold text-gray-300 mb-2">Wallet Address</label>
                    <input type="text" id="wallet_address" name="wallet_address" 
                           class="input-field" placeholder="Enter wallet address" required>
                </div>

                <button type="submit" class="btn-submit">
                    Save Deposit Details
                </button>
            </form>
        </div>

        <!-- ====================================================================
        Display Deposit Data Section
        ==================================================================== -->
        <h2 class="text-2xl font-bold text-green-400 mb-6 text-center">Existing Deposit Networks</h2>
        
        <?php if (!empty($deposits)): ?>
            <div class="bg-gray-900 bg-opacity-70 rounded-lg shadow-lg overflow-x-auto">
                <table class="min-w-full text-left">
                    <thead>
                        <tr>
                            <th class="p-4 font-semibold text-gray-300">Network</th>
                            <th class="p-4 font-semibold text-gray-300">Wallet Address</th>
                            <th class="p-4 font-semibold text-gray-300">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($deposits as $deposit): ?>
                            <tr class="border-b border-gray-700 table-row-hover">
                                <td class="p-4 font-medium"><?php echo htmlspecialchars($deposit['network_name']); ?></td>
                                <td class="p-4 break-all"><?php echo htmlspecialchars($deposit['wallet_address']); ?></td>
                                <td class="p-4">
                                    <a href="set-cryptodeposit.php?delete_id=<?php echo $deposit['id']; ?>" class="btn-delete" onclick="return confirm('Are you sure you want to delete this entry?');">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-center text-gray-400">No deposit networks have been set yet.</p>
        <?php endif; ?>
    </div>

    <!-- JavaScript to handle `confirm` dialog, which may not be visible in all environments -->
    <script>
        window.confirm = function(message) {
            return window.parent.confirm(message);
        };
    </script>
</body>
</html>
