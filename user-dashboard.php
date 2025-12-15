<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$id = $_SESSION['user_id'];


// === CONNECT TO DATABASES ===
try {
    // Main website database (mywebsite)
    $pdo_main = new PDO("mysql:host=localhost;dbname=mywebsite", "root", "");
    $pdo_main->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // USDT Price database
    $pdo_price = new PDO("mysql:host=localhost;dbname=usdtprice", "root", "");
    $pdo_price->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    // In a professional app, log this error, don't die() publicly.
    // die("Connection failed: " . $e->getMessage()); 
}

// === FETCH USER DATA ===
try {
    $stmt = $pdo_main->prepare("SELECT * FROM userdata WHERE id = ?");
    $stmt->execute([$id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle query error
    $user = false;
}


if (!$user) {
    session_destroy();
    header("Location: login.php");
    exit();
}

$username = $user['username'];
$email = $user['email'];
$country = $user['country'];
$usd_balance = (float)$user['account_balance'];
$user_type = $user['user_type']; // investor or junior_broker etc.

// === GET USER'S COUNTRY USDT PRICE ===
try {
    $stmt_price = $pdo_price->prepare("SELECT usdt_price, currency_symbol FROM usdt_prices WHERE country = ? LIMIT 1");
    $stmt_price->execute([$country]);
    $price_row = $stmt_price->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle query error
    $price_row = null;
}

$local_price_per_usdt = $price_row ? (float)$price_row['usdt_price'] : 1; // fallback
$currency_symbol = $price_row ? $price_row['currency_symbol'] : '$';

$local_balance = round($usd_balance * $local_price_per_usdt, 2);

// === FETCH ACHIEVEMENTS & TRADING PROFITS IMAGES (uploaded by admin) ===
try {
    $achievements = $pdo_main->query("SELECT image_path, caption FROM achievements ORDER BY id DESC LIMIT 10")->fetchAll();
    $profits = $pdo_main->query("SELECT image_path, caption FROM trading_profits ORDER BY id DESC LIMIT 10")->fetchAll();
} catch (PDOException $e) {
    // Handle query error
    $achievements = [];
    $profits = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($username); ?> - Dashboard | Billionaire Trade</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* ========================================================= */
        /* PROFESSIONAL CSS REVISIONS */
        /* ========================================================= */

        /* 1. Base & Background (Dark, professional theme) */
        body { 
            font-family: 'Inter', sans-serif; /* Using Inter for a modern look */
            /* Subtle, darker background gradient for seriousness */
            background: linear-gradient(135deg, #0a0e14 0%, #171d24 100%); 
            color: #e5e7eb; /* Off-white for better readability */
            padding-bottom: 7rem; /* Space for the fixed bottom nav */
        }

        /* 2. Custom Card Styles (Removing float for stability) */
        .floating-card {
            box-shadow: 0 4px 12px rgba(0,0,0,0.5); /* Simpler, darker shadow */
            border: 1px solid rgba(59, 130, 246, 0.2); /* Subtle blue border for definition */
            transition: box-shadow 0.3s, transform 0.3s;
            transform: translateY(0); /* Ensure no floating animation start state */
        }
        .floating-card:hover { 
            transform: translateY(-2px); /* Slight lift on hover for interaction */
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.15); /* Controlled hover shadow */
        }
        
        /* 3. Button Glow (Refining the glow effect for professionalism) */
        .btn-glow {
            box-shadow: 0 0 10px rgba(59, 130, 246, 0.4); 
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .btn-glow:hover { 
            box-shadow: 0 0 15px rgba(59, 130, 246, 0.7); 
            transform: translateY(-1px); 
        }

        /* 4. Header Enhancements (Improving Balance section hierarchy) */
        .balance-primary {
            font-size: 2.5rem; /* Larger font */
            font-weight: 800; /* Extra bold */
            color: #3b82f6; /* A clean, solid blue (Tailwind blue-500) */
            line-height: 1;
        }
        .balance-secondary {
            font-size: 1.125rem;
            color: #6b7280; /* Gray for less dominance */
            margin-top: 0.1rem;
        }
        
        /* 5. Card Gradient Refinements */
        .ach-card {
            background-image: linear-gradient(to bottom right, rgba(29, 39, 69, 0.8), rgba(40, 30, 70, 0.8));
        }
        .profit-card {
            background-image: linear-gradient(to bottom right, rgba(20, 94, 102, 0.2), rgba(20, 83, 136, 0.2));
            background-color: #1f2937; /* Base dark color for consistency */
        }
        
        /* Modal Backdrop */
        .modal-backdrop {
            background-color: rgba(0, 0, 0, 0.8);
        }

        /* 6. Custom Scrollbar for horizontal scrolling (Webkit) */
        .horizontal-scroll {
            /* For the scrolling sections */
            overflow-x: auto;
            white-space: nowrap; /* Prevent items from wrapping */
            padding-bottom: 1rem; /* Space for the scrollbar */
            scroll-snap-type: x mandatory; /* Snap points for better experience */
        }
        .horizontal-scroll > div {
            scroll-snap-align: start; /* Snap cards to the start of the view */
        }
        .horizontal-scroll::-webkit-scrollbar {
            height: 8px;
        }
        .horizontal-scroll::-webkit-scrollbar-track {
            background: #1f2937; /* Dark track */
            border-radius: 4px;
        }
        .horizontal-scroll::-webkit-scrollbar-thumb {
            background: #3b82f6; /* Blue thumb */
            border-radius: 4px;
        }
    </style>
</head>
<body class="min-h-screen text-gray-100">

    <!-- Header -->
    <header class="bg-black/60 backdrop-blur-sm border-b border-blue-500/30 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-6 py-4 flex flex-col sm:flex-row items-center justify-between">
            
            <!-- Logo/Title -->
            <h1 class="text-3xl font-extrabold text-white tracking-wider mb-4 sm:mb-0">
                <span class="text-blue-500">Billionaire</span> Trade
            </h1>
            
            <!-- Earn More as Merchant Button (Subtler look) -->
            <button onclick="openMerchantModal()" class="bg-blue-600 hover:bg-blue-700 px-5 py-2 rounded-lg font-semibold text-sm btn-glow mb-4 sm:mb-0">
                <i class="fas fa-handshake mr-2"></i> earn More as Merchant
            </button>


            <!-- Balance Section -->
            <div class="text-center sm:text-right">
                <div class="text-sm text-gray-400">Welcome, <span class="font-semibold text-white"><?php echo htmlspecialchars($username); ?></span></div>
                <!-- Applying new classes for stronger visual hierarchy -->
                <div class="balance-primary"><?php echo number_format($local_balance, 2); ?> <span class="text-xl"><?php echo $currency_symbol; ?></span></div>
                <div class="balance-secondary">$<?php echo number_format($usd_balance, 2); ?> USD</div>
                <div class="mt-3 flex gap-3 justify-center sm:justify-end">
                    <!-- Changed buttons to use modal functions -->
                    <button onclick="openDepositModal()" class="bg-green-600 hover:bg-green-700 px-4 py-2 rounded-lg font-medium text-sm transition">Deposit</button>
                    <button onclick="openWithdrawModal()" class="bg-red-600 hover:bg-red-700 px-4 py-2 rounded-lg font-medium text-sm transition">Withdraw</button>
                    <a href="cryptowithdraw-history.php" class="text-blue-400 hover:text-blue-300 transition text-sm self-center hover:underline">History</a>
                </div>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-6 py-12">
        
        <!-- USER REVIEW AND LUXURY CARD -->
        <section class="mb-16">
            <div class="flex flex-col lg:flex-row gap-6 bg-gray-900/60 p-8 rounded-xl shadow-2xl border border-blue-500/30">
                
                <!-- User Profile and Review -->
                <div class="lg:w-1/2 flex flex-col justify-center">
                    <div class="flex items-center mb-4">
                        <img src="https://placehold.co/80x80/2563eb/ffffff?text=<?php echo substr($username, 0, 1); ?>" alt="User Avatar" class="w-16 h-16 rounded-full object-cover border-4 border-blue-500 mr-4">
                        <div>
                            <p class="text-2xl font-bold text-white"><?php echo htmlspecialchars($username); ?></p>
                            <p class="text-blue-400 font-medium"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $user_type))); ?></p>
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <i class="fas fa-quote-left text-blue-500 text-3xl mr-2 align-top"></i>
                        <p class="italic text-lg text-gray-300 inline-block w-3/4">"The platform execution speed is phenomenal. I've been with Billionaire Trade for a year and have achieved consistent results. Highly recommended for serious investors."</p>
                        <i class="fas fa-quote-right text-blue-500 text-3xl ml-2 align-bottom"></i>
                    </div>
                    
                    <div class="text-yellow-500 text-lg">
                        <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star-half-alt"></i> (4.5/5 Stars)
                    </div>
                </div>
                
                <!-- Lamborghini Image -->
                <div class="lg:w-1/2 flex items-center justify-center bg-black/50 p-4 rounded-lg">
                    <!-- Placeholder for Lamborghini image -->
                    <img src="https://placehold.co/500x300/100e1f/f7be2e?text=DREAM+ASSET+(Lamborghini)" alt="Dream Asset" class="w-full h-auto object-contain rounded-lg shadow-xl border border-yellow-500/50">
                </div>
            </div>
        </section>


        <!-- ACHIEVEMENTS: Horizontal scrolling for individual images -->
        <section class="mb-16">
            <h2 class="text-3xl font-bold mb-8 text-center text-white border-b-2 border-blue-500/20 pb-3">
                <i class="fas fa-trophy mr-3 text-yellow-500"></i> Performance Milestones
            </h2>
            <!-- Applied horizontal-scroll class for custom scrollbar and overflow-x-auto -->
            <div class="horizontal-scroll flex gap-6 bg-gray-900/40 rounded-xl border border-gray-700 p-4">
                <?php foreach ($achievements as $ach): ?>
                    <!-- Card width set to nearly full width for mobile, requiring scroll -->
                    <div class="flex-shrink-0 floating-card ach-card backdrop-blur rounded-xl w-[calc(100vw-72px)] sm:w-80 md:w-96 text-center p-4">
                        <img src="<?php echo htmlspecialchars($ach['image_path']); ?>" alt="Milestone" onerror="this.onerror=null;this.src='https://placehold.co/320x160/1e293b/a5b4fc?text=Achievement+Image';" class="w-full h-40 object-cover rounded-lg mb-3 border border-blue-500/50">
                        <p class="text-sm text-gray-300 font-medium"><?php echo htmlspecialchars($ach['caption']); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- TRADING PROFITS: Horizontal scrolling for individual images -->
        <section class="mb-16">
            <h2 class="text-3xl font-bold mb-8 text-center text-white border-b-2 border-green-500/20 pb-3">
                <i class="fas fa-chart-area mr-3 text-green-500"></i> Verified Trading Insights
            </h2>
            <!-- Applied horizontal-scroll class for custom scrollbar and overflow-x-auto -->
            <div class="horizontal-scroll flex gap-5">
                <?php foreach ($profits as $profit): ?>
                    <!-- Card width set to nearly full width for mobile, requiring scroll -->
                    <div class="flex-shrink-0 floating-card profit-card backdrop-blur rounded-xl overflow-hidden shadow-lg border border-teal-500/20 w-[calc(100vw-72px)] sm:w-80 md:w-96">
                        <img src="<?php echo htmlspecialchars($profit['image_path']); ?>" alt="Profit" onerror="this.onerror=null;this.src='https://placehold.co/300x200/1f2937/10b981?text=Trading+Profit';" class="w-full h-48 object-cover">
                        <div class="p-4 text-center">
                            <p class="text-sm text-gray-300 font-medium"><?php echo htmlspecialchars($profit['caption']); ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        
        <!-- Call to Action (Improved styling) -->
        <div class="text-center py-16 bg-blue-900/20 rounded-xl border border-blue-500/50 shadow-2xl">
            <h3 class="text-4xl font-extrabold mb-4 text-white">Unlock Your Potential.</h3>
            <p class="text-xl text-gray-300 mb-8">Activate your premium trading tools and start generating profits now!</p>
            <a href="activate-bot.php" class="inline-block bg-gradient-to-r from-blue-600 to-indigo-700 text-white px-10 py-4 rounded-full text-xl font-bold btn-glow hover:shadow-blue-500/80 transform hover:scale-[1.02] transition">
                <i class="fas fa-robot mr-3"></i> Activate Advanced Tools
            </a>
        </div>
    </main>

    <!-- Bottom Navigation -->
    <div class="fixed bottom-0 left-0 right-0 bg-black/80 backdrop-blur-lg border-t border-blue-500/30 py-4 z-40">
        <div class="max-w-4xl mx-auto flex justify-around text-center">
            <a href="p2p.php" class="text-blue-400 hover:text-white transition">
                <i class="fas fa-exchange-alt text-2xl"></i><br><span class="text-xs">P2P Trade</span>
            </a>
            <a href="refferals.php" class="text-yellow-400 hover:text-white transition">
                <i class="fas fa-user-friends text-2xl"></i><br><span class="text-xs">Refer & Earn</span>
            </a>
            <a href="user-profile.php" class="text-purple-400 hover:text-white transition">
                <i class="fas fa-user-circle text-2xl"></i><br><span class="text-xs">Profile</span>
            </a>
        </div>
    </div>
    
    <!-- Custom Modal Structure -->
    <div id="customModal" class="fixed inset-0 hidden items-center justify-center z-50 modal-backdrop">
        <div class="bg-gray-800 p-6 rounded-xl shadow-2xl w-full max-w-sm mx-4 border border-blue-500/50 transform transition-all duration-300 scale-95 opacity-0" id="modalContent">
            <h3 id="modalTitle" class="text-xl font-bold mb-4 text-white"></h3>
            <p id="modalMessage" class="text-gray-300 mb-6"></p>
            <div id="modalButtons" class="flex justify-end space-x-3">
                <!-- Buttons will be injected here -->
            </div>
        </div>
    </div>

    <!-- JavaScript for Modal Logic (Replaces confirm/alert) -->
    <script>
        const modal = document.getElementById('customModal');
        const modalContent = document.getElementById('modalContent');
        const modalTitle = document.getElementById('modalTitle');
        const modalMessage = document.getElementById('modalMessage');
        const modalButtons = document.getElementById('modalButtons');

        function closeModal() {
            modalContent.classList.remove('scale-100', 'opacity-100');
            modalContent.classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                modal.classList.add('hidden');
            }, 300);
        }

        function openModal(title, message, buttons) {
            modalTitle.textContent = title;
            modalMessage.textContent = message;
            modalButtons.innerHTML = ''; 

            buttons.forEach(btn => {
                const buttonElement = document.createElement('button');
                buttonElement.textContent = btn.text;
                buttonElement.className = btn.className;
                buttonElement.onclick = () => {
                    closeModal();
                    if (btn.action) {
                        btn.action();
                    }
                };
                modalButtons.appendChild(buttonElement);
            });

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            // Animate in
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 50); 
        }

        // 1. Withdraw Modal
        function openWithdrawModal() {
            const title = "Choose Withdrawal Method";
            const message = "How would you like to receive your funds?";
            const buttons = [
                {
                    text: "P2P",
                    className: "bg-gray-600 hover:bg-gray-700 text-white font-medium py-2 px-4 rounded-lg transition",
                    action: () => { window.location.href = "p2p.php"; }
                },
                {
                    text: "Crypto Transfer",
                    className: "bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg transition",
                    action: () => { window.location.href = "cryptowithdraw.php"; }
                }
            ];
            openModal(title, message, buttons);
        }

        // 2. Deposit Modal
        function openDepositModal() {
            const title = "Choose Deposit Method";
            const message = "How would you like to fund your account?";
            const buttons = [
                {
                    text: "Buy via P2P",
                    className: "bg-gray-600 hover:bg-gray-700 text-white font-medium py-2 px-4 rounded-lg transition",
                    action: () => { window.location.href = "p2p.php"; }
                },
                {
                    text: "Crypto Deposit",
                    className: "bg-green-600 hover:bg-green-700 text-white font-medium py-2 px-4 rounded-lg transition",
                    action: () => { window.location.href = "cryptodeposit.php"; }
                }
            ];
            openModal(title, message, buttons);
        }

        // 3. Merchant Modal
        function openMerchantModal() {
            const title = "Merchant Application Requirements";
            const message = "To become a merchant, you must meet the following criteria: • Have at least $500 balance • Complete KYC verification • Agree to the merchant terms and conditions.";
            
            // Check if user has $500 balance (simulated client-side check)
            const userHasBalance = <?php echo ($usd_balance >= 500) ? 'true' : 'false'; ?>;

            if (!userHasBalance) {
                // If user doesn't meet the min balance (optional simplified feedback)
                const balanceTitle = "Minimum Balance Required";
                const balanceMessage = "You need a minimum balance of $500 USD to apply as a merchant.";
                 const balanceButtons = [
                    {
                        text: "Close",
                        className: "bg-gray-600 hover:bg-gray-700 text-white font-medium py-2 px-4 rounded-lg transition",
                        action: () => {}
                    },
                ];
                openModal(balanceTitle, balanceMessage, balanceButtons);
                return;
            }

            const buttons = [
                {
                    text: "Cancel",
                    className: "bg-gray-600 hover:bg-gray-700 text-white font-medium py-2 px-4 rounded-lg transition",
                    action: () => {}
                },
                {
                    text: "Agree & Apply",
                    className: "bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg transition",
                    action: () => { window.location.href = "apply-to-be-merchant.php"; }
                }
            ];
            openModal(title, message, buttons);
        }
    </script>
</body>
</html>