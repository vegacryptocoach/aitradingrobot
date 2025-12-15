<?php
session_start();

// Redirect if not logged in
if (!isset($_SESSION['username']) || empty($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}
$current_user = $_SESSION['username'];

// Database 1: mywebsite for users
$users_server = "localhost";
$users_user = "root";
$users_pass = "";
$users_db = "mywebsite";
$users_conn = new mysqli($users_server, $users_user, $users_pass, $users_db);
if ($users_conn->connect_error) {
    die("User DB connection failed: " . $users_conn->connect_error);
}

// Database 2: admininvestments for bots (investment_plans)
$bots_server = "localhost";
$bots_user = "root";
$bots_pass = "";
$bots_db = "admininvestments";
$bots_conn = new mysqli($bots_server, $bots_user, $bots_pass, $bots_db);
if ($bots_conn->connect_error) {
    die("Bots DB connection failed: " . $bots_conn->connect_error);
}

// Create user_bots table if not exists (tracks activations and claims)
$create_user_bots = "CREATE TABLE IF NOT EXISTS user_bots (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(255) NOT NULL,
    bot_id INT NOT NULL,
    activated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_claim TIMESTAMP NULL,
    status ENUM('active', 'inactive') DEFAULT 'active',
    INDEX idx_user_bot (username, bot_id)
)";
if (!$bots_conn->query($create_user_bots)) {
    die("Error creating user_bots table: " . $bots_conn->error);
}

// Fetch user balance and total claimable
$stmt = $users_conn->prepare("SELECT account_balance FROM userdata WHERE username = ?");
$stmt->bind_param("s", $current_user);
$stmt->execute();
$result = $stmt->get_result();
$user_data = $result->fetch_assoc();
$balance = $user_data['account_balance'] ?? 0.00;
$stmt->close();

// Fetch total claimable: Sum daily profits for bots where 24h passed since last claim
$total_claimable = 0.00;
$stmt = $bots_conn->prepare("
    SELECT ip.product_cost, ip.product_daily_interest 
    FROM user_bots ub 
    JOIN investment_plans ip ON ub.bot_id = ip.id 
    WHERE ub.username = ? AND (ub.last_claim IS NULL OR TIMESTAMPDIFF(HOUR, ub.last_claim, NOW()) >= 24) AND ub.status = 'active'
");
$stmt->bind_param("s", $current_user);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $daily_profit = ($row['product_cost'] * $row['product_daily_interest'] / 100);
    $total_claimable += $daily_profit;
}
$stmt->close();

// Fetch all bots (plans)
$bots = [];
$stmt = $bots_conn->prepare("SELECT * FROM investment_plans ORDER BY id ASC");
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $daily_profit = ($row['product_cost'] * $row['product_daily_interest'] / 100);
    $monthly_income = $daily_profit * 31;
    $roi = $daily_profit * $row['investment_durations'];
    $row['daily_profit'] = $daily_profit;
    $row['monthly_income'] = $monthly_income;
    $row['roi'] = $roi;
    $bots[] = $row;
}
$stmt->close();

// Fetch user's activated bots
$user_bots = [];
$stmt = $bots_conn->prepare("
    SELECT ub.*, ip.product_name, ip.product_cost, ip.product_daily_interest, ip.investment_durations, ip.product_image 
    FROM user_bots ub 
    JOIN investment_plans ip ON ub.bot_id = ip.id 
    WHERE ub.username = ? AND ub.status = 'active' 
    ORDER BY ub.activated_at DESC
");
$stmt->bind_param("s", $current_user);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $daily_profit = ($row['product_cost'] * $row['product_daily_interest'] / 100);
    $next_claim = null;
    if ($row['last_claim']) {
        $next_claim_time = strtotime($row['last_claim']) + (24 * 3600);
        $next_claim = date('Y-m-d H:i:s', $next_claim_time);
    }
    $row['daily_profit'] = $daily_profit;
    $row['next_claim'] = $next_claim;
    $user_bots[] = $row;
}
$stmt->close();

// Handle Activation (POST)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'activate') {
    $bot_id = intval($_POST['bot_id']);
    
    // Check if already activated
    $check_stmt = $bots_conn->prepare("SELECT id FROM user_bots WHERE username = ? AND bot_id = ?");
    $check_stmt->bind_param("si", $current_user, $bot_id);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        $_SESSION['error'] = "Bot already activated!";
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
    $check_stmt->close();
    
    // Fetch bot cost
    $bot_stmt = $bots_conn->prepare("SELECT product_cost FROM investment_plans WHERE id = ?");
    $bot_stmt->bind_param("i", $bot_id);
    $bot_stmt->execute();
    $bot_row = $bot_stmt->get_result()->fetch_assoc();
    $cost = $bot_row['product_cost'] ?? 0;
    $bot_stmt->close();
    
    // Check balance
    if ($balance < $cost) {
        $_SESSION['error'] = "Insufficient balance! Required: $" . number_format($cost, 2);
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
    
    // Deduct balance
    $update_balance = $users_conn->prepare("UPDATE userdata SET account_balance = account_balance - ? WHERE username = ?");
    $update_balance->bind_param("ds", $cost, $current_user);
    if (!$update_balance->execute()) {
        $_SESSION['error'] = "Balance update failed: " . $users_conn->error;
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
    $update_balance->close();
    
    // Activate bot
    $activate_stmt = $bots_conn->prepare("INSERT INTO user_bots (username, bot_id) VALUES (?, ?)");
    $activate_stmt->bind_param("si", $current_user, $bot_id);
    if ($activate_stmt->execute()) {
        $_SESSION['success'] = "Bot activated successfully! Cost deducted: $" . number_format($cost, 2);
    } else {
        // Rollback balance if activation fails
        $rollback = $users_conn->prepare("UPDATE userdata SET account_balance = account_balance + ? WHERE username = ?");
        $rollback->bind_param("ds", $cost, $current_user);
        $rollback->execute();
        $rollback->close();
        $_SESSION['error'] = "Activation failed: " . $bots_conn->error;
    }
    $activate_stmt->close();
    
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Handle Claim (POST)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'claim') {
    $bot_id = intval($_POST['bot_id']);
    
    // Check eligibility (24h passed)
    $check_stmt = $bots_conn->prepare("
        SELECT ip.product_cost, ip.product_daily_interest 
        FROM user_bots ub JOIN investment_plans ip ON ub.bot_id = ip.id 
        WHERE ub.username = ? AND ub.bot_id = ? AND (ub.last_claim IS NULL OR TIMESTAMPDIFF(HOUR, ub.last_claim, NOW()) >= 24)
    ");
    $check_stmt->bind_param("si", $current_user, $bot_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    if ($result->num_rows == 0) {
        $_SESSION['error'] = "Not eligible for claim yet! Wait 24 hours.";
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
    $bot_row = $result->fetch_assoc();
    $daily_profit = ($bot_row['product_cost'] * $bot_row['product_daily_interest'] / 100);
    $check_stmt->close();
    
    // Add to balance
    $update_balance = $users_conn->prepare("UPDATE userdata SET account_balance = account_balance + ? WHERE username = ?");
    $update_balance->bind_param("ds", $daily_profit, $current_user);
    if (!$update_balance->execute()) {
        $_SESSION['error'] = "Balance update failed: " . $users_conn->error;
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
    $update_balance->close();
    
    // Update last_claim
    $claim_stmt = $bots_conn->prepare("UPDATE user_bots SET last_claim = NOW() WHERE username = ? AND bot_id = ?");
    $claim_stmt->bind_param("si", $current_user, $bot_id);
    if ($claim_stmt->execute()) {
        $_SESSION['success'] = "Profit claimed: $" . number_format($daily_profit, 2);
    } else {
        // Rollback balance if claim update fails
        $rollback = $users_conn->prepare("UPDATE userdata SET account_balance = account_balance - ? WHERE username = ?");
        $rollback->bind_param("ds", $daily_profit, $current_user);
        $rollback->execute();
        $rollback->close();
        $_SESSION['error'] = "Claim failed: " . $bots_conn->error;
    }
    $claim_stmt->close();
    
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Fetch messages
$success_msg = $_SESSION['success'] ?? '';
$error_msg = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

// Close connections
$users_conn->close();
$bots_conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activate AI Robots - AIProfitBots</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #1e3a8a;
            --secondary-blue: #1861d6ff;
            --success-green: #0cf6a8ff;
            --dark-bg: #170a41ff;
            --card-bg: #43041dff;
            --text-light: #f1f5f9;
            --text-muted: #79a3dcff;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: linear-gradient(135deg, var(--primary-blue), var(--red-bg)); color: var(--text-light); line-height: 1.6; }
        .container { max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        header { background: rgba(15, 23, 42, 0.95); backdrop-filter: blur(10px); padding: 1rem 0; position: fixed; width: 100%; top: 0; z-index: 1000; }
        nav { display: flex; justify-content: space-between; align-items: center; }
        .logo { font-size: 1.5rem; font-weight: bold; color: var(--success-green); }
        .nav-links { display: flex; list-style: none; gap: 2rem; }
        .nav-links a { color: var(--text-light); text-decoration: none; transition: color 0.3s; }
        .nav-links a:hover { color: var(--success-green); }
        .auth-btns { display: flex; gap: 1rem; }
        .btn { padding: 0.5rem 1rem; border-radius: 0.5rem; text-decoration: none; font-weight: 500; transition: all 0.3s; }
        .btn-primary { background: var(--success-green); color: white; }
        .btn-primary:hover { background: #059669; transform: translateY(-2px); }
        .btn-secondary { background: transparent; color: var(--text-light); border: 1px solid var(--secondary-blue); }
        .btn-secondary:hover { background: var(--secondary-blue); }
        .hero { background: url('background.jpg') center/cover; padding: 150px 0 100px; text-align: center; }
        .hero h1 { font-size: 3.5rem; margin-bottom: 1rem; background: linear-gradient(45deg, var(--success-green), white); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .hero p { font-size: 1.25rem; margin-bottom: 2rem; max-width: 600px; margin-left: auto; margin-right: auto; color: var(--text-muted); }
        .cta-btn { display: inline-block; padding: 1rem 2rem; background: var(--success-green); color: white; border-radius: 0.75rem; font-size: 1.1rem; font-weight: bold; transition: all 0.3s; text-decoration: none; }
        .cta-btn:hover { transform: translateY(-3px); box-shadow: 0 10px 20px rgba(16, 185, 129, 0.3); }
        section { padding: 80px 0; }
        .section-title { text-align: center; font-size: 2.5rem; margin-bottom: 3rem; color: var(--success-green); }
        .bots-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem; }
        .bot-card { background: var(--card-bg); border-radius: 1rem; padding: 2rem; text-align: center; transition: transform 0.3s; border: 1px solid rgba(215, 11, 11, 0.2); }
        .bot-card:hover { transform: translateY(-10px); box-shadow: 0 20px 40px rgba(149, 3, 3, 0.3); }
        .bot-image { width: 100px; height: 100px; border-radius: 50%; object-fit: cover; margin: 0 auto 1rem; display: block; }
        .bot-name { font-size: 1.5rem; font-weight: bold; margin-bottom: 0.5rem; }
        .bot-detail { color: var(--text-muted); margin-bottom: 0.25rem; }
        .profit-highlight { color: var(--success-green); font-weight: bold; font-size: 1.1rem; }
        .activate-btn, .claim-btn { display: block; margin: 1rem auto 0; padding: 0.75rem 1.5rem; border-radius: 0.5rem; font-weight: bold; transition: all 0.3s; cursor: pointer; border: none; }
        .activate-btn { background: var(--secondary-blue); color: white; }
        .activate-btn:hover:not(:disabled) { background: #2563eb; }
        .activate-btn:disabled { background: #64748b; cursor: not-allowed; }
        .claim-btn { background: var(--success-green); color: white; }
        .claim-btn:hover:not(:disabled) { background: #059669; }
        .claim-btn:disabled { background: #64748b; cursor: not-allowed; }
        .timer { color: var(--success-green); font-weight: bold; margin-top: 0.5rem; }
        .running-bots { background: linear-gradient(135deg, var(--dark-bg), var(--primary-blue)); }
        .running-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem; }
        .running-card { background: var(--dark-bg); border-radius: 1rem; padding: 1.5rem; text-align: center; }
        .running-card img { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; margin: 0 auto 1rem; }
        .how-works { background: var(--dark-bg); }
        .steps { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; }
        .step { text-align: center; padding: 2rem; background: var(--card-bg); border-radius: 1rem; }
        .step-icon { font-size: 3rem; color: var(--success-green); margin-bottom: 1rem; }
        .testimonials { background: var(--primary-blue); }
        .testimonial-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem; }
        .testimonial { background: var(--card-bg); padding: 2rem; border-radius: 1rem; text-align: center; }
        .testimonial img { width: 100px; height: 100px; border-radius: 50%; margin-bottom: 1rem; object-fit: cover; }
        .faq { background: var(--dark-bg); }
        .faq-item { background: var(--card-bg); margin-bottom: 1rem; border-radius: 0.5rem; overflow: hidden; }
        .faq-question { padding: 1rem; background: var(--secondary-blue); cursor: pointer; font-weight: bold; display: flex; justify-content: space-between; align-items: center; }
        .faq-answer { padding: 1rem; display: none; }
        .faq-answer.active { display: block; }
        footer { background: var(--primary-blue); padding: 3rem 0 1rem; color: var(--text-muted); }
        .footer-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 2rem; margin-bottom: 2rem; }
        .social-links { display: flex; gap: 1rem; }
        .social-links a { color: var(--text-light); font-size: 1.5rem; transition: color 0.3s; }
        .social-links a:hover { color: var(--success-green); }
        .alert { padding: 1rem; border-radius: 0.5rem; margin-bottom: 1rem; text-align: center; }
        .alert-success { background: rgba(16, 185, 129, 0.1); color: var(--success-green); border: 1px solid var(--success-green); }
        .alert-error { background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid #ef4444; }
        @media (max-width: 768px) { .hero h1 { font-size: 2.5rem; } .nav-links { display: none; } .auth-btns { gap: 0.5rem; } .btn { padding: 0.4rem 0.8rem; font-size: 0.9rem; } }
    </style>
</head>
<body>
    <!-- Header -->
    <header>
        <nav class="container">
            <div class="logo"><i class="fas fa-robot"></i> AIProfitBots</div>
            <ul class="nav-links">
                <li><a href="#home">Home</a></li>
                <li><a href="#bots">Bots</a></li>
                <li><a href="#how">How It Works</a></li>
                <li><a href="#testimonials">Testimonials</a></li>
                <li><a href="#faq">FAQ</a></li>
            </ul>
            <div class="auth-btns">
                <a href="dashboard.php" class="btn btn-secondary">Dashboard</a>
                <a href="logout.php" class="btn btn-primary">Logout</a>
            </div>
        </nav>
    </header>

    <!-- Messages -->
    <?php if ($success_msg): ?>
        <div class="alert alert-success container"><?php echo htmlspecialchars($success_msg); ?></div>
    <?php endif; ?>
    <?php if ($error_msg): ?>
        <div class="alert alert-error container"><?php echo htmlspecialchars($error_msg); ?></div>
    <?php endif; ?>

    <!-- Hero -->
    <section id="home" class="hero">
        <div class="container">
            <h1>Activate AI Robots & Start Earning Passive Income</h1>
            <p><bold>Harness the power of artificial intelligence to generate daily profits. Our advanced trading and investment robots work 24/7 to maximize your returns.</bold></p>
            <a href="#bots" class="cta-btn"><i class="fas fa-rocket"></i> Explore Robots & Start Earning</a>
            <div class="mt-8 flex justify-center gap-8 text-sm">
                <div>Balance: $<strong><?php echo number_format($balance, 2); ?></strong></div>
                <div>|</div>
                <div>Total Claimable: $<strong><?php echo number_format($total_claimable, 2); ?></strong></div>
            </div>
        </div>
    </section>

    <!-- Bots Showcase -->
    <section id="bots" class="py-20" style="background: var(--dark-bg);">
        <div class="container">
            <h2 class="section-title">Available AI Robots</h2>
            <div class="bots-grid">
                <?php foreach ($bots as $bot): ?>
                    <?php
                    // Check if activated
                    $activated = false;
                    $next_claim = null;
                    foreach ($user_bots as $ub) {
                        if ($ub['bot_id'] == $bot['id']) {
                            $activated = true;
                            if ($ub['last_claim']) {
                                $next_claim_time = strtotime($ub['last_claim']) + (24 * 3600);
                                $next_claim = date('Y-m-d H:i:s', $next_claim_time);
                            }
                            break;
                        }
                    }
                    ?>
                    <div class="bot-card">
                        <img src="<?php echo htmlspecialchars($bot['product_image']); ?>" alt="<?php echo htmlspecialchars($bot['product_name']); ?>" class="bot-image" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48Y2lyY2xlIGN4PSI1MCIgY3k9IjUwIiByPSI0MCIgZmlsbD0iIzNiODJmNiIvPjx0ZXh0IHg9IjUwIiB5PSI1NSIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjEyIiBmaWxsPSJ3aGl0ZSIgdGV4dC1hbmNob3I9Im1pZGRsZSI+RmFsbGJhY2sgSW1hZ2U8L3RleHQ+PC9zdmc+'">
                        <h3 class="bot-name"><?php echo htmlspecialchars($bot['product_name']); ?></h3>
                        <div class="bot-detail"><i class="fas fa-dollar-sign"></i> Robot Cost: $<?php echo number_format($bot['product_cost'], 2); ?></div>
                        <div class="bot-detail profit-highlight"><i class="fas fa-chart-line"></i> Daily Profit: $<?php echo number_format($bot['daily_profit'], 2); ?></div>
                        <div class="bot-detail profit-highlight"><i class="fas fa-calendar-alt"></i> Monthly Income: $<?php echo number_format($bot['monthly_income'], 2); ?></div>
                        <div class="bot-detail"><i class="fas fa-clock"></i> Duration: <?php echo $bot['investment_durations']; ?> days</div>
                        <div class="bot-detail profit-highlight"><i class="fas fa-percentage"></i> ROI: $<?php echo number_format($bot['roi'], 2); ?></div>
                        <?php if ($activated): ?>
                            <form method="POST" style="display: inline-block;">
                                <input type="hidden" name="action" value="claim">
                                <input type="hidden" name="bot_id" value="<?php echo $bot['id']; ?>">
                                <button type="submit" class="claim-btn" <?php echo $next_claim && strtotime($next_claim) > time() ? 'disabled' : ''; ?>>
                                    <?php if ($next_claim && strtotime($next_claim) > time()): ?>
                                        Claim in <span class="timer" id="timer-<?php echo $bot['id']; ?>"></span>
                                    <?php else: ?>
                                        <i class="fas fa-coins"></i> Claim Profit
                                    <?php endif; ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <form method="POST" style="display: inline-block;">
                                <input type="hidden" name="action" value="activate">
                                <input type="hidden" name="bot_id" value="<?php echo $bot['id']; ?>">
                                <button type="submit" class="activate-btn" <?php echo $balance < $bot['product_cost'] ? 'disabled' : ''; ?>>
                                    <?php if ($balance < $bot['product_cost']): ?>
                                        <i class="fas fa-exclamation-triangle"></i> Insufficient Balance
                                    <?php else: ?>
                                        <i class="fas fa-play"></i> Activate Now
                                    <?php endif; ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Running Bots -->
    <section class="running-bots py-20">
        <div class="container">
            <h2 class="section-title">Your Running Robots</h2>
            <?php if (empty($user_bots)): ?>
                <p class="text-center text-muted">No active robots yet. Activate one above!</p>
            <?php else: ?>
                <div class="running-grid">
                    <?php foreach ($user_bots as $ub): ?>
                        <div class="running-card">
                            <img src="<?php echo htmlspecialchars($ub['product_image']); ?>" alt="<?php echo htmlspecialchars($ub['product_name']); ?>" class="running-card img" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGNpcmNsZSBjeD0iMzAiIGN5PSIzMCIgcj0iMjUiIGZpbGw9IiMzYjgyZjYiLz48dGV4dCB4PSIzMCIgeT0iMzUiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxMCIgZmlsbD0id2hpdGUiIHRleHQtYW5jaG9yPSJtaWRkbGUiPkZhbGxiYWNrPC90ZXh0Pjwvc3ZnPg=='">
                            <h3><?php echo htmlspecialchars($ub['product_name']); ?></h3>
                            <p>Daily Profit: $<?php echo number_format($ub['daily_profit'], 2); ?></p>
                            <?php if ($ub['next_claim'] && strtotime($ub['next_claim']) > time()): ?>
                                <p class="timer" id="user-timer-<?php echo $ub['id']; ?>">Next Claim: <span></span></p>
                            <?php else: ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="action" value="claim">
                                    <input type="hidden" name="bot_id" value="<?php echo $ub['bot_id']; ?>">
                                    <button type="submit" class="claim-btn"><i class="fas fa-coins"></i> Claim Now</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- How It Works -->
    <section id="how" class="how-works py-20" style="background: linear-gradient(135deg, var(--success-green), #059669); color: white;">
        <div class="container">
            <h2 class="section-title" style="color: white;">How It Works</h2>
            <div class="steps">
                <div class="step">
                    <div class="step-icon"><i class="fas fa-search"></i></div>
                    <h3>Choose Your Robot</h3>
                    <p>Select from our range of AI-powered robots tailored to different investment levels and risk appetites.</p>
                </div>
                <div class="step">
                    <div class="step-icon"><i class="fas fa-cog"></i></div>
                    <h3>Activate & Configure</h3>
                    <p>Fund your account and activate your chosen robot with a few clicks. No technical setup required.</p>
                </div>
                <div class="step">
                    <div class="step-icon"><i class="fas fa-chart-line"></i></div>
                    <h3>Start Earning</h3>
                    <p>Sit back as your robot generates daily profits. Claim earnings every 24 hours effortlessly.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Testimonials -->
    <section id="testimonials" class="testimonials py-20">
        <div class="container">
            <h2 class="section-title">Success Stories</h2>
            <div class="testimonial-grid">
                <div class="testimonial">
                    <img src="1000_F_134667491_s18pZO9nfzwxeiPhaNrMit7q5SnI9j2r.jpg" alt="Michael Johnson" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGNpcmNsZSBjeD0iNDAiIGN5PSI0MCIgcj0iNDAiIGZpbGw9IiMzYjgyZjYiLz48dGV4dCB4PSI0MCIgeT0iNDUiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxMiIgZmlsbD0id2hpdGUiIHRleHQtYW5jaG9yPSJtaWRkbGUiPk1pY2hhZWw8L3RleHQ+PC9zdmc+'">
                    <h4>Michael Johnson</h4>
                    <p class="text-muted">"Investor"</p>
                    <p>"AIProfitBots transformed my portfolio. The robots handle everything, and I've seen consistent 15% monthly returns!"</p>
                </div>
                <div class="testimonial">
                    <img src="OIP.jpeg" alt="Sarah Roberts" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGNpcmNsZSBjeD0iNDAiIGN5PSI0MCIgcj0iNDAiIGZpbGw9IiMzYjgyZjYiLz48dGV4dCB4PSI0MCIgeT0iNDUiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxMiIgZmlsbD0id2hpdGUiIHRleHQtYW5jaG9yPSJtaWRkbGUiPlNhcmFoPC90ZXh0Pjwvc3ZnPg=='">
                    <h4>Sarah Roberts</h4>
                    <p class="text-muted">"Financial Advisor"</p>
                    <p>"As an advisor, I recommend these robots to clients. Reliable, transparent, and truly passive income."</p>
                </div>
                <div class="testimonial">
                    <img src="analytic11.jpg" alt="David Thompson" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iODAiIGhlaWdodD0iODAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGNpcmNsZSBjeD0iNDAiIGN5PSI0MCIgcj0iNDAiIGZpbGw9IiMzYjgyZjYiLz48dGV4dCB4PSI0MCIgeT0iNDUiIGZvbnQtZmFtaWx5PSJBcmlhbCIgZm9udC1zaXplPSIxMiIgZmlsbD0id2hpdGUiIHRleHQtYW5jaG9yPSJtaWRkbGUiPkRhdmlkPC90ZXh0Pjwvc3ZnPg=='">
                    <h4>David Thompson</h4>
                    <p class="text-muted">"Business Owner"</p>
                    <p>"Started with one robot, now running three. The daily claims make cash flow effortless for my business."</p>
                </div>
            </div>
        </div>
    </section>

    <!-- FAQ -->
    <section id="faq" class="faq py-20">
        <div class="container">
            <h2 class="section-title">Frequently Asked Questions</h2>
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span>How do the earnings work?</span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="faq-answer">
                    <p>Robots generate daily profits based on your investment amount and selected risk level. Profits are claimable every 24 hours.</p>
                </div>
            </div>
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span>Is there any risk involved?</span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="faq-answer">
                    <p>All investments carry some risk. Our robots use advanced AI to minimize losses, but past performance isn't a guarantee of future results.</p>
                </div>
            </div>
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span>Do I need technical knowledge?</span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="faq-answer">
                    <p>No! Our platform is user-friendly. Activate robots with a click—no coding or trading experience required.</p>
                </div>
            </div>
            <div class="faq-item">
                <div class="faq-question" onclick="toggleFaq(this)">
                    <span>Can I run multiple robots?</span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div class="faq-answer">
                    <p>Yes! Diversify your portfolio by activating multiple robots to spread risk and maximize returns.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-grid">
                <div>
                    <h4>AIProfitBots</h4>
                    <p>Empowering investors with AI-driven passive income.</p>
                </div>
                <div>
                    <h5>Quick Links</h5>
                    <ul style="list-style: none;">
                        <li><a href="#home" style="color: var(--text-muted);">Home</a></li>
                        <li><a href="#bots" style="color: var(--text-muted);">Bots</a></li>
                        <li><a href="#faq" style="color: var(--text-muted);">FAQ</a></li>
                    </ul>
                </div>
                <div>
                    <h5>Support</h5>
                    <p>Email: support@aiprofitbots.com</p>
                    <p>Phone: +1 (555) 123-4567</p>
                </div>
                <div>
                    <h5>Follow Us</h5>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-facebook"></i></a>
                        <a href="#"><i class="fab fa-linkedin"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                    </div>
                </div>
            </div>
            <div style="text-align: center; border-top: 1px solid var(--text-muted); padding-top: 1rem; margin-top: 2rem;">
                <p>&copy; 2025 AIProfitBots. All rights reserved. | <a href="#" style="color: var(--text-muted);">Privacy Policy</a> | <a href="#" style="color: var(--text-muted);">Terms of Service</a></p>
            </div>
        </div>
    </footer>

    <script>
        // Smooth scrolling
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({ behavior: 'smooth' });
            });
        });

        // FAQ Toggle
        function toggleFaq(element) {
            const answer = element.nextElementSibling;
            const icon = element.querySelector('i');
            answer.classList.toggle('active');
            icon.style.transform = answer.classList.contains('active') ? 'rotate(180deg)' : 'rotate(0deg)';
        }

        // Timers for claims
        function updateTimer(botId, nextClaim) {
            const timerEl = document.getElementById('timer-' + botId);
            if (!timerEl) return;
            const endTime = new Date(nextClaim).getTime();
            const interval = setInterval(() => {
                const now = new Date().getTime();
                const distance = endTime - now;
                if (distance < 0) {
                    clearInterval(interval);
                    timerEl.innerHTML = 'Claim Now';
                    return;
                }
                const hours = Math.floor(distance / (1000 * 60 * 60));
                const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((distance % (1000 * 60)) / 1000);
                timerEl.innerHTML = `${hours}h ${minutes}m ${seconds}s`;
            }, 1000);
        }

        // Init timers for bots (only if activated and timer needed)
        <?php foreach ($bots as $bot): ?>
            <?php if ($activated && $next_claim && strtotime($next_claim) > time()): ?>
                updateTimer(<?php echo $bot['id']; ?>, '<?php echo $next_claim; ?>');
            <?php endif; ?>
        <?php endforeach; ?>

        // User bots timers
        <?php foreach ($user_bots as $ub): ?>
            <?php if ($ub['next_claim'] && strtotime($ub['next_claim']) > time()): ?>
                updateTimer('user-<?php echo $ub['id']; ?>', '<?php echo $ub['next_claim']; ?>');
            <?php endif; ?>
        <?php endforeach; ?>
    </script>
</body>
</html>