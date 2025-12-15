<?php
// Start a PHP session to manage user login state and messages
session_start();

// --- Database Configuration ---
// !!! IMPORTANT: Replace these with your actual database credentials !!!
$servername = "localhost";
$db_username = "root";
$db_password = "";
$dbname = "mywebsite";

// Initialize variables for messages
$error_message = "";
$success_message = "";

// Check if there are any messages from previous redirects (e.g., from signup)
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // Clear the message after displaying
}
if (isset($_SESSION['error_message'])) {
    $error_message = $_SESSION['error_message'];
    unset($_SESSION['error_message']); // Clear the message after displaying
}

// Check if the login form was submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Create database connection
    $conn = new mysqli($servername, $db_username, $db_password, $dbname);

    // Check connection
    if ($conn->connect_error) {
        error_log("Database Connection Failed: " . $conn->connect_error);
        $error_message = "Could not connect to the database. Please try again later.";
    } else {
        // Sanitize input
        $identifier = filter_var($_POST['identifier'] ?? '', FILTER_SANITIZE_STRING); // Can be email or username
        $password = $_POST['password'] ?? ''; // Raw password for verification

        if (empty($identifier) || empty($password)) {
            $error_message = "Please enter your email/username and password.";
        } else {
            // Prepared statement to fetch user by email OR username and get the password hash
            $stmt = $conn->prepare("SELECT id, username, password_hash FROM userdata WHERE email = ? OR username = ? LIMIT 1");
            $stmt->bind_param("ss", $identifier, $identifier);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                // CORE CHANGE: Verify the password against the stored hash
                if (password_verify($password, $user['password_hash'])) {
                    // Password is correct, set session variables
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['is_logged_in'] = true;

                    // Redirect to user dashboard
                    header("Location: user-dashboard.php");
                    exit();
                } else {
                    // Incorrect password
                    $error_message = "Incorrect password. Please try again.";
                }
            } else {
                // User not found, prompt to sign up
                $error_message = "User not found. Please sign up.";
                // You can optionally redirect to signup: header("Location: signup.php"); exit();
            }
            $stmt->close();
        }
        $conn->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In</title>
    <!-- Load Tailwind CSS from CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Ensure the body uses the Inter font for better typography */
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
</head>
<!-- 
    The background image is added via inline style here.
    It includes a fallback color and ensures the image covers the whole viewport.
-->
<body 
    class="flex items-center justify-center min-h-screen p-5"
    style="
        /* Fallback color if image fails to load */
        background-color: #1a202c; 
        /* Set background image properties */
        background-image: url('laugh-and-get-rich-day-1.avif');
        background-size: cover; 
        background-position: center; 
        background-repeat: no-repeat; 
        background-attachment: fixed;
    "
>

    <!-- Added bg-opacity-95 to make the card slightly transparent -->
    <div class="max-w-lg w-full p-8 bg-gray-800 rounded-2xl shadow-2xl text-white border border-gray-700 bg-opacity-95">
        <h2 class="text-3xl font-bold text-center mb-2 text-green-400">Sign In</h2>
        <p class="text-center text-gray-400 mb-8">Access your account</p>

        <!-- Display Messages -->
        <?php if (!empty($error_message)): ?>
            <div class="bg-red-600/20 text-red-300 p-3 rounded-lg mb-4 text-center border border-red-500">
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="bg-green-600/20 text-green-300 p-3 rounded-lg mb-4 text-center border border-green-500">
                <?php echo $success_message; ?>
            </div>
        <?php endif; ?>
        <!-- End Display Messages -->


        <form action="login.php" method="POST" class="space-y-6">
            <div>
                <label for="identifier" class="block text-sm font-medium text-gray-300 mb-2">Email or Username</label>
                <input type="text" id="identifier" name="identifier" placeholder="Enter email or username" 
                    class="w-full p-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-green-500 focus:border-green-500 text-white placeholder-gray-400" 
                    required value="<?php echo htmlspecialchars($_POST['identifier'] ?? ''); ?>">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-gray-300 mb-2">Password</label>
                <input type="password" id="password" name="password" placeholder="Enter your password" 
                    class="w-full p-3 bg-gray-700 border border-gray-600 rounded-xl focus:ring-green-500 focus:border-green-500 text-white placeholder-gray-400" 
                    required>
            </div>

            <button type="submit" class="w-full py-3 bg-green-600 text-white font-semibold rounded-xl hover:bg-green-700 transition duration-200 shadow-md hover:shadow-lg">
                Sign In
            </button>
        </form>

        <p class="text-center text-gray-400 mt-6 text-sm">
            Don't have an account? 
            <a href="signup.php" class="text-green-400 hover:text-green-300 font-medium transition duration-200">Sign up here</a>
        </p>
    </div>
</body>
</html>
