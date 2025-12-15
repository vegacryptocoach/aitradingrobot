<?php
session_start(); // Start session for messages

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// ====================================================================
// PHP Backend Logic: Database Connection & CRUD Operations
// ====================================================================

// --- Database Credentials ---
// NOTE: You MUST update these with your actual MySQL database details.
$servername = "localhost";
$username = "root"; // Your MySQL username
$password = "";     // Your MySQL password
$dbname = "admininvestments"; // Replace with your database name

// --- Establish Database Connection ---
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    // If connection fails, stop execution and show an error message
    die("Connection failed: " . $conn->connect_error);
}

// --- Create `investment_plans` table if it doesn't exist ---
// This table now includes 'product_daily_interest', 'investment_durations', and 'product_description'
$sql_create_table = "CREATE TABLE IF NOT EXISTS investment_plans (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_name VARCHAR(255) NOT NULL,
    product_cost DECIMAL(10, 2) NOT NULL,
    product_daily_interest INT(11) NOT NULL,
    investment_durations VARCHAR(255) NOT NULL,
    product_description TEXT,
    product_image VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
)";
if (!$conn->query($sql_create_table)) {
    die("Error creating table: " . $conn->error);
}

// Initialize message
$message = "";
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}

// --- Handle Form Submissions ---
$edit_plan = null; // Variable to hold data of the plan being edited

// Check if a form has been submitted via POST method
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and validate input
    $product_name = $conn->real_escape_string($_POST['product_name']);
    $product_cost = $conn->real_escape_string($_POST['product_cost']);
    $product_daily_interest = $conn->real_escape_string($_POST['product_daily_interest']);
    $investment_durations = $conn->real_escape_string($_POST['investment_durations']);
    $product_description = $conn->real_escape_string($_POST['product_description'] ?? '');
    
    // File upload handling
    $target_dir = "uploads/";
    // Ensure the `uploads` directory exists
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }
    $product_image = "";

    // Check if a file was uploaded
    if (isset($_FILES["product-image"]) && $_FILES["product-image"]["error"] == 0) {
        $target_file = $target_dir . basename($_FILES["product-image"]["name"]);
        $imageFileType = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

        // Allow certain file formats
        $allowed_extensions = array("jpg", "jpeg", "png", "gif");
        if (in_array($imageFileType, $allowed_extensions)) {
            // Move the uploaded file to the target directory
            if (move_uploaded_file($_FILES["product-image"]["tmp_name"], $target_file)) {
                $product_image = $target_file;
            } else {
                $_SESSION['message'] = "Sorry, there was an error uploading your file.";
                header("Location: " . $_SERVER['PHP_SELF']);
                exit();
            }
        } else {
            $_SESSION['message'] = "Sorry, only JPG, JPEG, PNG & GIF files are allowed.";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }
    }

    // Check if we are updating an existing plan or adding a new one
    if (isset($_POST['id']) && !empty($_POST['id'])) {
        // --- Update existing plan ---
        $id = $conn->real_escape_string($_POST['id']);
        if (empty($product_image)) {
            // If no new image is uploaded, keep the old one
            $sql = "UPDATE investment_plans SET product_name='$product_name', product_cost='$product_cost', product_daily_interest='$product_daily_interest', investment_durations='$investment_durations', product_description='$product_description' WHERE id='$id'";
        } else {
            // If a new image is uploaded, update the image path as well
            $sql = "UPDATE investment_plans SET product_name='$product_name', product_cost='$product_cost', product_daily_interest='$product_daily_interest', investment_durations='$investment_durations', product_description='$product_description', product_image='$product_image' WHERE id='$id'";
        }
        
        if ($conn->query($sql) === TRUE) {
            $_SESSION['message'] = "Investment plan updated successfully!";
        } else {
            $_SESSION['message'] = "Error updating record: " . $conn->error;
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();

    } else {
        // --- Insert new plan ---
        $sql = "INSERT INTO investment_plans (product_name, product_cost, product_daily_interest, investment_durations, product_description, product_image) VALUES ('$product_name', '$product_cost', '$product_daily_interest', '$investment_durations', '$product_description', '$product_image')";

        if ($conn->query($sql) === TRUE) {
            $_SESSION['message'] = "New investment plan uploaded successfully!";
        } else {
            $_SESSION['message'] = "Error: " . $sql . "<br>" . $conn->error;
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
}

// --- Handle Delete Request ---
if (isset($_GET['delete_id'])) {
    $id = $conn->real_escape_string($_GET['delete_id']);
    $sql = "DELETE FROM investment_plans WHERE id='$id'";
    if ($conn->query($sql) === TRUE) {
        $_SESSION['message'] = "Investment plan deleted successfully!";
    } else {
        $_SESSION['message'] = "Error deleting record: " . $conn->error;
    }
    header("Location: " . $_SERVER['PHP_SELF']); // Redirect to refresh the page
    exit();
}

// --- Handle Edit Request ---
if (isset($_GET['edit_id'])) {
    $id = $conn->real_escape_string($_GET['edit_id']);
    $sql = "SELECT * FROM investment_plans WHERE id='$id'";
    $result = $conn->query($sql);
    if ($result->num_rows > 0) {
        $edit_plan = $result->fetch_assoc();
    }
}

// --- Fetch all investment plans for display ---
$plans = [];
$sql = "SELECT * FROM investment_plans ORDER BY created_at DESC";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    while($row = $result->fetch_assoc()) {
        // Calculate monthly income: (cost * daily_interest / 100) * 31
        $daily_earnings = ($row['product_cost'] * $row['product_daily_interest'] / 100);
        $row['monthly_income'] = $daily_earnings * 31;
        $plans[] = $row;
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
    <title>Manage Investment Plans</title>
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
            max-width: 1200px;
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
        .textarea-field {
            @apply w-full p-3 mb-4 bg-gray-800 border border-gray-700 rounded-md text-white focus:outline-none focus:ring-2 focus:ring-green-500 transition-colors duration-300 h-32 resize-vertical;
        }
        .btn-submit {
            @apply w-full bg-green-500 hover:bg-green-600 text-white font-bold py-3 px-4 rounded-lg transition duration-300;
        }
        .btn-delete {
            @apply bg-red-600 hover:bg-red-700 text-white font-bold py-2 px-4 rounded-md transition duration-300;
        }
        .btn-edit {
            @apply bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-md transition duration-300;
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
        Display Investment Plans Section
        ==================================================================== -->
        <h1 class="text-3xl font-bold text-green-400 mb-8 text-center">Existing Investment Plans</h1>
        
        <?php if (!empty($plans)): ?>
            <div class="bg-gray-900 bg-opacity-70 rounded-lg shadow-lg overflow-x-auto mb-12">
                <table class="min-w-full text-left">
                    <thead>
                        <tr>
                            <th class="p-4 font-semibold text-gray-300">Image</th>
                            <th class="p-4 font-semibold text-gray-300">Name</th>
                            <th class="p-4 font-semibold text-gray-300">Cost ($)</th>
                            <th class="p-4 font-semibold text-gray-300">Daily Interest (%)</th>
                            <th class="p-4 font-semibold text-gray-300">Monthly Income ($)</th>
                            <th class="p-4 font-semibold text-gray-300">Durations (Days)</th>
                            <th class="p-4 font-semibold text-gray-300">Description</th>
                            <th class="p-4 font-semibold text-gray-300">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($plans as $plan): ?>
                            <tr class="border-b border-gray-700 table-row-hover">
                                <td class="p-4">
                                    <img src="<?php echo htmlspecialchars($plan['product_image']); ?>" alt="<?php echo htmlspecialchars($plan['product_name']); ?>" class="w-16 h-16 object-cover rounded-md">
                                </td>
                                <td class="p-4 font-medium"><?php echo htmlspecialchars($plan['product_name']); ?></td>
                                <td class="p-4"><?php echo htmlspecialchars($plan['product_cost']); ?></td>
                                <td class="p-4"><?php echo htmlspecialchars($plan['product_daily_interest']); ?>%</td>
                                <td class="p-4 font-bold text-green-400">$<?php echo number_format($plan['monthly_income'], 2); ?></td>
                                <td class="p-4"><?php echo htmlspecialchars($plan['investment_durations']); ?> days</td>
                                <td class="p-4 max-w-xs">
                                    <?php 
                                    $description = strlen($plan['product_description']) > 100 ? substr($plan['product_description'], 0, 100) . '...' : $plan['product_description'];
                                    echo htmlspecialchars($description); 
                                    ?>
                                </td>
                                <td class="p-4">
                                    <a href="<?php echo $_SERVER['PHP_SELF']; ?>?edit_id=<?php echo $plan['id']; ?>" class="btn-edit mr-2">Edit</a>
                                    <a href="<?php echo $_SERVER['PHP_SELF']; ?>?delete_id=<?php echo $plan['id']; ?>" class="btn-delete" onclick="return confirm('Are you sure you want to delete this plan?');">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-center text-gray-400 mb-12">No investment plans have been added yet.</p>
        <?php endif; ?>

        <!-- ====================================================================
        Admin Form Section
        ==================================================================== -->
        <div class="form-container">
            <h2 class="text-2xl font-bold text-green-400 mb-6 text-center">
                <?php echo $edit_plan ? 'Edit Investment Plan' : 'Upload New Investment Plan'; ?>
            </h2>

            <form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post" enctype="multipart/form-data">
                <!-- Hidden input for ID if editing -->
                <?php if ($edit_plan): ?>
                    <input type="hidden" name="id" value="<?php echo htmlspecialchars($edit_plan['id']); ?>">
                <?php endif; ?>

                <div class="mb-4">
                    <label for="product_name" class="block text-sm font-semibold text-gray-300 mb-2">Product Name</label>
                    <input type="text" id="product_name" name="product_name" 
                           class="input-field" placeholder="e.g., Premium Plan" 
                           value="<?php echo $edit_plan ? htmlspecialchars($edit_plan['product_name']) : ''; ?>" required>
                </div>

                <div class="mb-4">
                    <label for="product_cost" class="block text-sm font-semibold text-gray-300 mb-2">Product Cost ($)</label>
                    <input type="number" id="product_cost" name="product_cost" 
                           class="input-field" placeholder="e.g., 500" 
                           value="<?php echo $edit_plan ? htmlspecialchars($edit_plan['product_cost']) : ''; ?>" required>
                </div>

                <div class="mb-4">
                    <label for="product_daily_interest" class="block text-sm font-semibold text-gray-300 mb-2">Daily Interest (%)</label>
                    <input type="number" id="product_daily_interest" name="product_daily_interest" 
                           class="input-field" placeholder="e.g., 10" 
                           value="<?php echo $edit_plan ? htmlspecialchars($edit_plan['product_daily_interest']) : ''; ?>" required>
                </div>

                <div class="mb-4">
                    <label for="investment_durations" class="block text-sm font-semibold text-gray-300 mb-2">Investment Duration (Days)</label>
                    <input type="number" id="investment_durations" name="investment_durations" 
                           class="input-field" placeholder="e.g., 30" 
                           value="<?php echo $edit_plan ? htmlspecialchars($edit_plan['investment_durations']) : ''; ?>" required>
                </div>

                <div class="mb-4">
                    <label for="product_description" class="block text-sm font-semibold text-gray-300 mb-2">Product Description</label>
                    <textarea id="product_description" name="product_description" 
                              class="textarea-field" placeholder="Enter detailed product description..."><?php echo $edit_plan ? htmlspecialchars($edit_plan['product_description']) : ''; ?></textarea>
                </div>

                <div class="mb-6">
                    <label for="product_image" class="block text-sm font-semibold text-gray-300 mb-2">Product Image</label>
                    <input type="file" id="product_image" name="product-image" 
                           class="input-field p-2" 
                           <?php echo $edit_plan ? '' : 'required'; ?>>
                    <?php if ($edit_plan): ?>
                        <p class="text-xs text-gray-500 mt-1">Leave blank to keep the current image.</p>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-submit">
                    <?php echo $edit_plan ? 'Update Plan' : 'Upload Plan'; ?>
                </button>
            </form>
        </div>

    </div>

    <!-- JavaScript to handle `confirm` dialog, which may not be visible in all environments -->
    <script>
        window.confirm = function(message) {
            return window.parent.confirm(message);
        };
    </script>
</body>
</html>