<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// === SECURITY: Match admin.php login logic exactly ===
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true || !isset($_SESSION['user_id'])) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

session_regenerate_id(true); // Enhance security

try {
    $pdo = new PDO("mysql:host=localhost;dbname=mywebsite", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Exception $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Validate admin user
$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT username, email, system_email, smtp_host, smtp_port, smtp_user, smtp_pass FROM userdata WHERE id = ? AND is_admin = 1");
$stmt->execute([$user_id]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// Load PHPMailer
require_once 'phpmailer/src/Exception.php';
require_once 'phpmailer/src/PHPMailer.php';
require_once 'phpmailer/src/SMTP.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$message = $error = "";

// ==================== SAVE PERSONAL EMAIL ====================
if (isset($_POST['save_personal_email'])) {
    $email = filter_var(trim($_POST['personal_email']), FILTER_VALIDATE_EMAIL);
    if ($email) {
        $pdo->prepare("UPDATE userdata SET email = ? WHERE id = ?")->execute([$email, $user_id]);
        $admin['email'] = $email;
        $message = "Personal email saved!";
    } else {
        $error = "Invalid email address!";
    }
}
// ==================== SEND OTP TO CURRENT EMAIL FOR CHANGE ====================
if (isset($_POST['send_email_otp']) && !empty($admin['email']) && !empty($admin['smtp_host'])) {
    $otp = rand(100000, 999999);
    $_SESSION['email_otp'] = $otp;
    $_SESSION['email_otp_time'] = time();
    $_SESSION['email_otp_sent'] = true;

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $admin['smtp_host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $admin['smtp_user'];
        $mail->Password   = $admin['smtp_pass'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $admin['smtp_port'];

        $mail->setFrom($admin['system_email'] ?: $admin['smtp_user'], 'Billionaire Trade');
        $mail->addAddress($admin['email']);
        $mail->isHTML(true);
        $mail->Subject = "Verify Email Change - OTP";
        $mail->Body    = "<h2 style='color:#00ff99'>Your Email Change OTP: <b style='font-size:2em'>$otp</b></h2><p>Valid for 5 minutes. Use this to change your personal email.</p>";

        $mail->send();
        $message = "OTP sent to your current email!";
    } catch (Exception $e) {
        $error = "Failed to send OTP: " . $mail->ErrorInfo;
        unset($_SESSION['email_otp_sent']);
    }
}

// ==================== VERIFY EMAIL CHANGE OTP ====================
if (isset($_POST['verify_email_otp'])) {
    if ((time() - ($_SESSION['email_otp_time'] ?? 0)) > 300) {
        $error = "OTP expired!";
        unset($_SESSION['email_otp'], $_SESSION['email_otp_time'], $_SESSION['email_otp_sent'], $_SESSION['email_otp_verified']);
    } elseif ($_POST['email_otp'] == ($_SESSION['email_otp'] ?? '')) {
        $_SESSION['email_otp_verified'] = true;
        $message = "OTP verified! Now enter your new email.";
    } else {
        $error = "Wrong OTP!";
    }
}

// ==================== SAVE NEW EMAIL AFTER OTP ====================
if (isset($_POST['save_new_email']) && ($_SESSION['email_otp_verified'] ?? false)) {
    $new_email = filter_var(trim($_POST['new_personal_email']), FILTER_VALIDATE_EMAIL);
    if ($new_email) {
        $pdo->prepare("UPDATE userdata SET email = ? WHERE id = ?")->execute([$new_email, $user_id]);
        $admin['email'] = $new_email;
        $message = "Personal email updated successfully!";

        // Clear all email OTP sessions
        unset($_SESSION['email_otp'], $_SESSION['email_otp_time'], $_SESSION['email_otp_sent'], $_SESSION['email_otp_verified']);
    } else {
        $error = "Invalid new email address!";
    }
}

// ==================== SET SYSTEM EMAIL (SMTP) ====================
if (isset($_POST['set_system_email'])) {
    $system_email = trim($_POST['system_email']);
    $smtp_host    = trim($_POST['smtp_host']);
    $smtp_port    = (int)$_POST['smtp_port'];
    $smtp_user    = trim($_POST['smtp_user']);
    $smtp_pass    = $_POST['smtp_pass'];

    $pdo->prepare("UPDATE userdata SET system_email=?, smtp_host=?, smtp_port=?, smtp_user=?, smtp_pass=? WHERE id=?")
        ->execute([$system_email, $smtp_host, $smtp_port, $smtp_user, $smtp_pass, $user_id]);
    $admin['system_email'] = $system_email;
    $admin['smtp_host'] = $smtp_host;
    $admin['smtp_port'] = $smtp_port;
    $admin['smtp_user'] = $smtp_user;
    $admin['smtp_pass'] = $smtp_pass;
    $message = "SMTP settings saved successfully!";
}

// ==================== SEND OTP ====================
if (isset($_POST['send_otp']) && !empty($admin['email']) && !empty($admin['smtp_host'])) {
    $otp = rand(100000, 999999);
    $_SESSION['otp'] = $otp;
    $_SESSION['otp_time'] = time();

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $admin['smtp_host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $admin['smtp_user'];
        $mail->Password   = $admin['smtp_pass'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $admin['smtp_port'];

        $mail->setFrom($admin['system_email'] ?: $admin['smtp_user'], 'Billionaire Trade');
        $mail->addAddress($admin['email']);
        $mail->isHTML(true);
        $mail->Subject = "Your Admin OTP Code";
        $mail->Body    = "<h2 style='color:#00ff99'>Your OTP: <b style='font-size:2em'>$otp</b></h2><p>Valid for 5 minutes only.</p>";

        $mail->send();
        $message = "OTP sent to your personal email!";
    } catch (Exception $e) {
        $error = "Failed to send email: " . $mail->ErrorInfo;
    }
}

// ==================== VERIFY OTP ====================
if (isset($_POST['verify_otp'])) {
    if ((time() - ($_SESSION['otp_time'] ?? 0)) > 300) {
        $error = "OTP has expired!";
        unset($_SESSION['otp'], $_SESSION['otp_time']);
    } elseif (isset($_SESSION['otp']) && $_POST['otp'] == $_SESSION['otp']) {
        $_SESSION['otp_verified'] = true;
        $message = "OTP verified successfully!";
    } else {
        $error = "Invalid OTP!";
    }
}

// ==================== CHANGE PASSWORD ====================
if (isset($_POST['change_password']) && ($_SESSION['otp_verified'] ?? false)) {
    $new = $_POST['new_password'];
    $confirm = $_POST['confirm_password'];
    if ($new === $confirm && strlen($new) >= 8) {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE userdata SET password_hash = ? WHERE id = ?")->execute([$hash, $user_id]);
        unset($_SESSION['otp'], $_SESSION['otp_verified'], $_SESSION['otp_time']);
        $message = "Password changed successfully!";
    } else {
        $error = "Passwords do not match or are too short (min 8 characters)!";
    }
}

// ==================== UPLOAD PROOFS ====================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['image'])) {
    $target_dir = "uploads/proofs/";
    if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);

    $file = $_FILES['image'];
    $caption = trim($_POST['caption'] ?? '');
    $type = $_POST['upload_type']; // 'achievement' or 'profit'

    $fileName = time() . "_" . basename($file["name"]);
    $target_file = $target_dir . $fileName;

    $allowed = ['jpg','jpeg','png','gif','webp'];
    $ext = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));

    if (in_array($ext, $allowed) && $file["size"] < 5000000) {
        if (move_uploaded_file($file["tmp_name"], $target_file)) {
            $table = $type === 'achievement' ? 'achievements' : 'trading_profits';
            $pdo->prepare("INSERT INTO $table (image_path, caption, proof_type, uploaded_at) 
                           VALUES (?, ?, ?, NOW())")
                ->execute([$target_file, $caption, $type]);
            $message = "Proof uploaded successfully!";
        } else {
            $error = "Failed to upload file.";
        }
    } else {
        $error = "Invalid file type or too large (max 5MB).";
    }
}

// ==================== DELETE PROOF ====================
if (isset($_GET['delete']) && isset($_GET['type'])) {
    $id = (int)$_GET['delete'];
    $type = $_GET['type'];
    $table = $type === 'achievement' ? 'achievements' : 'trading_profits';

    $stmt = $pdo->prepare("SELECT image_path FROM $table WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if ($row && file_exists($row['image_path'])) {
        unlink($row['image_path']);
    }

    $pdo->prepare("DELETE FROM $table WHERE id = ?")->execute([$id]);
    $message = "Proof deleted successfully!";
    header("Location: admin-dashboard.php");
    exit();
}

// Load all proofs
$achievements = $pdo->query("SELECT id, image_path, caption, 'achievement' as proof_type FROM achievements ORDER BY uploaded_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$profits = $pdo->query("SELECT id, image_path, caption, 'profit' as proof_type FROM trading_profits ORDER BY uploaded_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$all_proofs = array_merge($achievements, $profits);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Billionaire Trade</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { background: #0f172a; color: white; font-family: 'Segoe UI', sans-serif; }
        .sidebar { background: linear-gradient(to bottom, #1e293b, #0f172a); }
        dialog { background: #1e293b; border: 1px solid #06b6d4; border-radius: 1.5rem; color: white; }
        .delete-btn { background: #dc2626; }
        .delete-btn:hover { background: #b91c1c; transform: scale(1.05); }
    </style>
</head>
<body class="flex min-h-screen">

    <!-- Sidebar -->
    <div class="w-80 sidebar fixed h-full p-8 overflow-y-auto">
        <h1 class="text-3xl font-bold text-cyan-400 text-center mb-4">ADMIN PANEL</h1>
        <p class="text-center text-gray-400 mb-10">Welcome, <strong><?= htmlspecialchars($admin['username']) ?></strong></p>

        <nav class="space-y-3">
            <a href="usdtprice.php" class="block py-3 px-6 rounded hover:bg-blue-900/50 transition">Update USDT Prices</a>
            <a href="set-cryptodeposit.php" class="block py-3 px-6 rounded hover:bg-green-900/50 transition">Set Crypto Deposit</a>
            <a href="set-cryptowithdraw.php" class="block py-3 px-6 rounded hover:bg-red-900/50 transition">Set Crypto Withdraw</a>
            <a href="manage-user.php" class="block py-3 px-6 rounded hover:bg-purple-900/50 transition">Manage Users</a>
            <a href="manage-platform.php" class="block py-3 px-6 rounded hover:bg-orange-900/50 transition">Platform Settings</a>
            <a href="manage-cryptodeposit.php" class="block py-3 px-6 rounded hover:bg-teal-900/50 transition">Confirm Deposits</a>
            <a href="manage-cryptowithdraw.php" class="block py-3 px-6 rounded hover:bg-yellow-900/50 transition">Approve Withdrawals</a>
            <a href="manage-ranks.php" class="block py-3 px-6 rounded hover:bg-pink-900/50 transition">Manage Ranks</a>
            <a href="manage-p2p.php" class="block py-3 px-6 rounded hover:bg-pink-900/50 transition">Manage p2p system</a>
        </nav>

        <hr class="my-8 border-gray-700">

        <button onclick="document.getElementById('emailModal').showModal()" class="w-full py-3 rounded bg-gradient-to-r from-indigo-600 to-purple-600 font-bold mb-3 hover:opacity-90 transition">Set Personal Email</button>
        <button onclick="document.getElementById('systemEmailModal').showModal()" class="w-full py-3 rounded bg-gradient-to-r from-teal-600 to-cyan-600 font-bold mb-3 hover:opacity-90 transition">Set System Email (SMTP)</button>
        <button onclick="document.getElementById('passModal').showModal()" class="w-full py-3 rounded bg-gradient-to-r from-red-600 to-orange-600 font-bold mb-3 hover:opacity-90 transition">Change Password</button>

        <a href="logout.php" class="block text-center py-3 mt-10 rounded bg-red-700 hover:bg-red-800 transition font-bold">Logout</a>
    </div>

    <!-- Main Content -->
    <div class="ml-80 p-10 w-full">
        <h1 class="text-4xl font-bold text-center mb-10 bg-gradient-to-r from-cyan-400 to-blue-500 bg-clip-text text-transparent">
            Upload & Manage Proofs
        </h1>

        <?php if($message): ?><div class="bg-green-800/80 p-4 rounded-lg text-center mb-6"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <?php if($error): ?><div class="bg-red-800/80 p-4 rounded-lg text-center mb-6"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <!-- Upload Forms -->
        <div class="grid lg:grid-cols-2 gap-10 mb-16">
            <div class="bg-gradient-to-br from-blue-900/40 to-cyan-900/40 rounded-2xl p-8 border border-cyan-500/30 shadow-2xl">
                <h2 class="text-2xl mb-6 text-cyan-400 font-bold">Member Achievements</h2>
                <form method="POST" enctype="multipart/form-data" class="space-y-5">
                    <input type="hidden" name="upload_type" value="achievement">
                    <input type="file" name="image" required accept="image/*" class="w-full p-4 bg-gray-900/50 rounded-lg border border-gray-700 focus:border-cyan-500">
                    <input type="text" name="caption" placeholder="Caption (e.g. John made $100K this week)" class="w-full p-4 bg-gray-900/50 rounded-lg border border-gray-700 focus:border-cyan-500">
                    <button type="submit" class="w-full bg-gradient-to-r from-cyan-500 to-blue-600 py-4 rounded-xl font-bold hover:scale-105 transition shadow-lg">Upload Achievement</button>
                </form>
            </div>

            <div class="bg-gradient-to-br from-purple-900/40 to-pink-900/40 rounded-2xl p-8 border border-purple-500/30 shadow-2xl">
                <h2 class="text-2xl mb-6 text-purple-400 font-bold">Trading Profit Proofs</h2>
                <form method="POST" enctype="multipart/form-data" class="space-y-5">
                    <input type="hidden" name="upload_type" value="profit">
                    <input type="file" name="image" required accept="image/*" class="w-full p-4 bg-gray-900/50 rounded-lg border border-gray-700 focus:border-purple-500">
                    <input type="text" name="caption" placeholder="Caption (e.g. +$87,320 in 48h)" class="w-full p-4 bg-gray-900/50 rounded-lg border border-gray-700 focus:border-purple-500">
                    <button type="submit" class="w-full bg-gradient-to-r from-purple-600 to-pink-600 py-4 rounded-xl font-bold hover:scale-105 transition shadow-lg">Upload Profit Proof</button>
                </form>
            </div>
        </div>

        <!-- Gallery -->
        <h2 class="text-3xl text-center mb-8 text-white">Uploaded Proofs (Hover → Delete)</h2>
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-6">
            <?php foreach ($all_proofs as $item): ?>
                <div class="relative group rounded-xl overflow-hidden border border-gray-700 shadow-2xl">
                    <img src="<?= htmlspecialchars($item['image_path']) ?>" alt="Proof" class="w-full h-64 object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-black via-transparent to-transparent opacity-0 group-hover:opacity-100 transition duration-300 flex flex-col justify-end p-4">
                        <p class="text-sm text-center mb-4"><?= htmlspecialchars($item['caption'] ?? 'No caption') ?></p>
                        <a href="?delete=<?= $item['id'] ?>&type=<?= $item['proof_type'] ?>"
                           onclick="return confirm('Permanently delete this proof?')"
                           class="delete-btn text-white py-2 rounded text-center font-bold shadow-lg hover:shadow-xl">
                            <i class="fas fa-trash mr-2"></i> Delete
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (empty($all_proofs)): ?>
            <p class="text-center text-gray-500 mt-20 text-xl">No proofs uploaded yet.</p>
        <?php endif; ?>
    </div>

    <!-- Modals (same as your code) -->
    <!-- Personal Email Modal -->
    <!-- PERSONAL EMAIL MODAL - NOW WITH OTP VERIFICATION -->
<dialog id="emailModal" class="rounded-2xl p-10 max-w-md">
    <h3 class="text-2xl mb-6 text-cyan-400 font-bold">Set Personal Email</h3>

    <?php if ($message && strpos($message, 'email') !== false): ?>
        <p class="text-green-400 mb-4 text-center font-bold"><?= $message ?></p>
    <?php endif; ?>
    <?php if ($error): ?>
        <p class="text-red-400 mb-4 text-center"><?= $error ?></p>
    <?php endif; ?>

    <!-- Case 1: No email set yet (first time) - Allow direct save -->
    <?php if (empty($admin['email'])): ?>
        <p class="text-gray-300 mb-6 text-center">Set your personal email to receive OTPs for password changes.</p>
        <form method="POST" class="space-y-5">
            <input type="email" name="personal_email" placeholder="your-email@example.com" 
                   class="w-full p-4 bg-gray-900 rounded border border-gray-700 focus:border-cyan-500" required>
            <button name="save_personal_email" class="w-full bg-green-600 py-4 rounded font-bold hover:bg-green-700 transition shadow-lg">
                Save Email (No OTP Needed First Time)
            </button>
        </form>

    <!-- Case 2: Email already exists - Require OTP to old email before changing -->
    <?php elseif (!isset($_SESSION['email_otp_sent'])): ?>
        <p class="text-gray-300 mb-4 text-center">Current email:</p>
        <p class="text-cyan-400 font-bold text-center mb-6"><?= htmlspecialchars($admin['email']) ?></p>
        <p class="text-yellow-400 mb-6 text-center">To change it, we will send an OTP to your current email for security.</p>

        <form method="POST" class="text-center">
            <button name="send_email_otp" class="w-full bg-purple-600 py-4 rounded font-bold hover:bg-purple-700 transition shadow-lg">
                Send OTP to Current Email
            </button>
        </form>

    <!-- Case 3: OTP sent - Show verification -->
    <?php elseif (!isset($_SESSION['email_otp_verified'])): ?>
        <p class="text-gray-300 mb-4 text-center">Enter the 6-digit OTP sent to:</p>
        <p class="text-cyan-400 font-bold text-center mb-6"><?= htmlspecialchars($admin['email']) ?></p>

        <form method="POST" class="space-y-5">
            <input type="text" name="email_otp" placeholder="Enter 6-digit OTP" maxlength="6" inputmode="numeric"
                   class="w-full p-4 bg-gray-900 rounded border border-gray-700 text-center text-2xl tracking-widest focus:border-yellow-500" required>
            <button name="verify_email_otp" class="w-full bg-yellow-600 py-4 rounded font-bold hover:bg-yellow-700 transition shadow-lg">
                Verify OTP
            </button>
        </form>

    <!-- Case 4: OTP verified - Allow entering new email -->
    <?php else: ?>
        <p class="text-green-400 mb-6 text-center font-bold">OTP Verified! Now enter your new email.</p>

        <form method="POST" class="space-y-5">
            <input type="email" name="new_personal_email" placeholder="New email address" 
                   class="w-full p-4 bg-gray-900 rounded border border-gray-700 focus:border-green-500" required>
            <button name="save_new_email" class="w-full bg-green-600 py-4 rounded font-bold hover:bg-green-700 transition shadow-lg">
                Save New Email
            </button>
        </form>
    <?php endif; ?>

    <button onclick="this.closest('dialog').close()" class="mt-8 text-red-400 text-center w-full">
        Close
    </button>
</dialog>
    <!-- System Email Modal -->
    <dialog id="systemEmailModal" class="rounded-2xl p-10 max-w-lg">
        <h3 class="text-2xl mb-6 text-teal-400">Set System Email (SMTP)</h3>
        <form method="POST" class="space-y-4">
            <input type="email" name="system_email" placeholder="no-reply@site.com" value="<?= htmlspecialchars($admin['system_email'] ?? '') ?>" class="w-full p-3 bg-gray-900 rounded border">
            <input type="text" name="smtp_host" placeholder="smtp.gmail.com" value="<?= htmlspecialchars($admin['smtp_host'] ?? '') ?>" class="w-full p-3 bg-gray-900 rounded border">
            <input type="number" name="smtp_port" value="<?= $admin['smtp_port'] ?? '587' ?>" class="w-full p-3 bg-gray-900 rounded border">
            <input type="text" name="smtp_user" placeholder="your@gmail.com" value="<?= htmlspecialchars($admin['smtp_user'] ?? '') ?>" class="w-full p-3 bg-gray-900 rounded border">
            <input type="password" name="smtp_pass" placeholder="App Password" value="<?= htmlspecialchars($admin['smtp_pass'] ?? '') ?>" class="w-full p-3 bg-gray-900 rounded border">
            <button name="set_system_email" class="w-full bg-teal-600 py-3 rounded font-bold hover:bg-teal-700">Save SMTP Settings</button>
        </form>
        <button onclick="this.closest('dialog').close()" class="mt-4 text-red-400">Close</button>
    </dialog>

    <!-- Change Password Modal -->
   <!-- Change Password Modal - FIXED LOGIC ORDER -->
<dialog id="passModal" class="rounded-2xl p-10 max-w-md">
    <h3 class="text-2xl mb-6 text-red-400 font-bold">Change Admin Password</h3>

    <?php if ($message && strpos($message, 'changed') !== false): ?>
        <p class="text-green-400 mb-4 text-center font-bold"><?= $message ?></p>
    <?php endif; ?>

    <?php if ($error): ?>
        <p class="text-red-400 mb-4 text-center"><?= $error ?></p>
    <?php endif; ?>

    <!-- Step 1: Must have personal email set -->
    <?php if (empty($admin['email'])): ?>
        <p class="text-yellow-400 mb-6 text-center">You must set a personal email first to receive the OTP.</p>
        <button onclick="document.getElementById('emailModal').showModal(); this.closest('dialog').close()"
                class="w-full bg-yellow-600 py-3 rounded font-bold hover:bg-yellow-700 transition">
            Set Personal Email First
        </button>

    <!-- Step 2: Show "Send OTP" button if no OTP has been sent yet -->
    <?php elseif (!isset($_SESSION['otp']) || (isset($_SESSION['otp_time']) && (time() - $_SESSION['otp_time'] > 300))): ?>
        <?php 
            // Clear expired OTP
            if (isset($_SESSION['otp_time']) && (time() - $_SESSION['otp_time'] > 300)) {
                unset($_SESSION['otp'], $_SESSION['otp_time'], $_SESSION['otp_verified']);
            }
        ?>
        <p class="text-gray-300 mb-6 text-center">Click below to send a 6-digit OTP to:</p>
        <p class="text-cyan-400 font-bold text-center mb-8"><?= htmlspecialchars($admin['email']) ?></p>
        
        <form method="POST" class="text-center">
            <button name="send_otp" class="w-full bg-purple-600 py-4 rounded font-bold hover:bg-purple-700 transition shadow-lg">
                Send OTP to Email
            </button>
        </form>

    <!-- Step 3: Show OTP input if OTP was sent but not verified -->
    <?php elseif (isset($_SESSION['otp']) && empty($_SESSION['otp_verified'])): ?>
        <p class="text-gray-300 mb-4 text-center">Enter the 6-digit OTP sent to:</p>
        <p class="text-cyan-400 font-bold text-center mb-6"><?= htmlspecialchars($admin['email']) ?></p>

        <form method="POST" class="space-y-5">
            <input type="text" name="otp" placeholder="Enter 6-digit OTP" maxlength="6" inputmode="numeric"
                   class="w-full p-4 bg-gray-900 rounded border border-gray-700 text-center text-2xl tracking-widest focus:border-yellow-500 focus:outline-none"
                   required autocomplete="off">
            <button name="verify_otp" class="w-full bg-yellow-600 py-4 rounded font-bold hover:bg-yellow-700 transition shadow-lg">
                Verify OTP
            </button>
        </form>

    <!-- Step 4: Show new password fields after OTP verified -->
    <?php else: ?>
        <p class="text-green-400 mb-6 text-center font-bold">OTP Verified! Now set your new password.</p>

        <form method="POST" class="space-y-5">
            <input type="password" name="new_password" placeholder="New Password (min 8 characters)" minlength="8"
                   class="w-full p-4 bg-gray-900 rounded border border-gray-700 focus:border-green-500" required>
            <input type="password" name="confirm_password" placeholder="Confirm New Password"
                   class="w-full p-4 bg-gray-900 rounded border border-gray-700 focus:border-green-500" required>
            <button name="change_password" class="w-full bg-green-600 py-4 rounded font-bold hover:bg-green-700 transition shadow-lg">
                Change Password
            </button>
        </form>
    <?php endif; ?>

    <button onclick="this.closest('dialog').close()" class="mt-8 text-red-400 text-center w-full">
        Close
    </button>
</dialog>

</body>
</html>