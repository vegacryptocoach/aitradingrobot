<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);// Redirect already logged-in admins to the dashboard
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header("Location: admin-dashboard.php");
    exit();
}$error = "";try {
    // Database connection details (matching the dashboard file)
    $pdo = new PDO("mysql:host=localhost;dbname=mywebsite", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    // Use a generic error message for the user, log the detailed message
    $error = "A database error occurred. Please try again later.";
    // In a real application, you would log $e->getMessage() securely.
}if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === "") {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';if (empty($username) || empty($password)) {
    $error = "Please enter both username and password.";
} else {
    // Use prepared statement to fetch the admin user
    // FIX APPLIED: Changed 'user_password_column' to the correct column name 'password_hash' 
    // as seen in the database screenshot, and aliased it as 'password'.
    $stmt = $pdo->prepare("SELECT id, password_hash AS password FROM userdata WHERE username = ? AND is_admin = 1");
    $stmt->execute([$username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin && password_verify($password, $admin['password'])) {
        // Login successful
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['user_id'] = $admin['id']; // CRITICAL for admin-dashboard.php
        
        // Regenerate session ID for security
        session_regenerate_id(true);

        header("Location: admin-dashboard.php");
        exit();
    } else {
        // Login failed
        $error = "Invalid credentials or user is not an admin.";
    }
}}
?>
<!DOCTYPE html><html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Billionaire Trade</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { 
            background: #0f172a; 
            color: white; 
            font-family: 'Segoe UI', sans-serif; 
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }
    </style>
</head>
<body>

<div class="max-w-md w-full p-8 space-y-8 bg-gray-800 rounded-3xl shadow-2xl border border-cyan-500/30">
    <div class="text-center">
        <h2 class="text-4xl font-extrabold text-cyan-400 tracking-tight">
            ADMIN LOGIN
        </h2>
        <p class="mt-2 text-sm text-gray-400">
            Access the Billionaire Trade Management Panel
        </p>
    </div>

    <?php if ($error): ?>
        <div class="bg-red-600 p-3 rounded text-center font-semibold"><?=$error?></div>
    <?php endif; ?>

    <form class="mt-8 space-y-6" method="POST">
        <input type="hidden" name="remember" value="true">
        <div class="rounded-md shadow-sm space-y-4">
            <div>
                <label for="username" class="sr-only">Username</label>
                <input id="username" name="username" type="text" autocomplete="username" required
                       class="appearance-none relative block w-full px-4 py-3 border border-gray-700 placeholder-gray-500 text-white rounded-lg bg-gray-900 focus:outline-none focus:ring-cyan-500 focus:border-cyan-500 focus:z-10 sm:text-sm"
                       placeholder="Username">
            </div>
            <div>
                <label for="password" class="sr-only">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required
                       class="appearance-none relative block w-full px-4 py-3 border border-gray-700 placeholder-gray-500 text-white rounded-lg bg-gray-900 focus:outline-none focus:ring-cyan-500 focus:border-cyan-500 focus:z-10 sm:text-sm"
                       placeholder="Password">
            </div>
        </div>

        <div>
            <button type="submit"
                    class="group relative w-full flex justify-center py-3 px-4 border border-transparent text-sm font-medium rounded-lg text-white bg-gradient-to-r from-cyan-600 to-blue-600 hover:from-cyan-700 hover:to-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-cyan-500 transition duration-150 ease-in-out shadow-lg transform hover:scale-[1.02]">
                <span class="absolute left-0 inset-y-0 flex items-center pl-3">
                    <i class="fas fa-lock h-5 w-5 text-cyan-200 group-hover:text-white" aria-hidden="true"></i>
                </span>
                Sign In
            </button>
        </div>
    </form>
</div></body>
</html>

