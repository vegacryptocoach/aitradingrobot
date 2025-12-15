<?php
// ====================================================================
// VERIFY SIGNUP
// This file handles the final step of user registration. It receives
// user data from the signup form, validates it, and inserts a new
// user into the 'userdata' table.
//
// FIXES APPLIED:
// 1. All $_POST variables are safely retrieved using ?? '' to prevent 
//    "Undefined array key" warnings and ensure non-NULL values for the database.
// 2. The user_type is hardcoded to 'investor' as it is no longer 
//    obtained from the signup form.
// ====================================================================

session_start();

// Redirect to signup page if no POST data is submitted
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: signup.php");
    exit();
}

// --- Database Credentials ---
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "mywebsite";

// --- Establish Database Connection ---
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    // We use die() here because we cannot proceed without a database connection
    die("Connection failed: " . $conn->connect_error);
}

// ====================================================================
// Retrieve and safely initialize form data
// (Uses ?? '' to prevent 'Undefined array key' errors and ensure string values)
// ====================================================================
$email = $_POST['email'] ?? '';
$username = $_POST['username'] ?? '';
$whatsapp_number = $_POST['whatsapp_number'] ?? ''; // FIX: Now safely initialized
$country = $_POST['country'] ?? '';
$password = $_POST['password'] ?? '';

// ====================================================================
// Set default user type and handle counsellor username
// ====================================================================
// FIX: user_type is set to a default value 'investor' instead of reading from POST
$user_type = 'investor'; 

$counsellor_username = 'N.A';

// Check if counsellor username was submitted and validate it if it was
if (!empty($_POST['counsellor_username'])) {
    $counsellor_username = $_POST['counsellor_username'];
    
    // Validate if the submitted counsellor username exists
    $stmt = $conn->prepare("SELECT id FROM userdata WHERE username = ?");
    $stmt->bind_param("s", $counsellor_username);
    $stmt->execute();
    $stmt->store_result();
    
    if ($stmt->num_rows === 0) {
        echo "Counsellor username does not exist.";
        $stmt->close();
        $conn->close();
        exit();
    }
    $stmt->close();
}


// ====================================================================
// Pre-insertion Validation (Required fields check)
// ====================================================================
if (empty($email) || empty($username) || empty($password)) {
    echo "Error: Email, username, and password are required fields.";
    $conn->close();
    exit();
}


// Check if username and email already exist in the database
$stmt = $conn->prepare("SELECT id FROM userdata WHERE username = ? OR email = ?");
$stmt->bind_param("ss", $username, $email);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    echo "Username or email already taken.";
    $stmt->close();
    $conn->close();
    exit();
}
$stmt->close();


// ====================================================================
// Hash password and insert new user into the database
// ====================================================================
$password_hash = password_hash($password, PASSWORD_DEFAULT);
$account_balance = 0.00; // Initialize account balance to 0

$sql = "INSERT INTO userdata (email, username, whatsapp_number, country, `counsellor_username`, password_hash, account_balance, user_type, date_joined) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";

$stmt = $conn->prepare($sql);
// 'ssssssds' corresponds to: s(email), s(username), s(whatsapp_number), s(country), s(counsellor_username), s(password_hash), d(account_balance - double), s(user_type)
$stmt->bind_param("ssssssds", $email, $username, $whatsapp_number, $country, $counsellor_username, $password_hash, $account_balance, $user_type);

if ($stmt->execute()) { // FIX: The Fatal Error on this line is resolved because $whatsapp_number is now a safe string ('') or the submitted number.
    echo "Account created successfully! You will be redirected to the login page shortly.";
    echo "<script>
            setTimeout(function() {
                window.location.href = 'login.php';
            }, 3000);
          </script>";
} else {
    echo "Error inserting user: " . $stmt->error;
}

$stmt->close();
$conn->close();
?>
