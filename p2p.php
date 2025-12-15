<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

$conn = new mysqli("localhost", "root", "", "mywebsite");
if ($conn->connect_error) die("DB Error");

$stmt = $conn->prepare("SELECT username, country, user_type, account_balance FROM userdata WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$is_merchant = ($user['user_type'] === 'merchant');
$has_min_balance = ($user['account_balance'] >= 100);

$payment_stmt = $conn->prepare("SELECT * FROM p2p_user_payments WHERE user_id = ?");
$payment_stmt->bind_param("i", $user_id);
$payment_stmt->execute();
$user_payment = $payment_stmt->get_result()->fetch_assoc();
$payment_stmt->close();
$has_payment_setup = ($user_payment !== null);

$prices = [];
$price_query = $conn->query("SELECT country_name, currency_symbol, usdt_buy_price, usdt_sell_price FROM usdt_prices_by_country");
while ($row = $price_query->fetch_assoc()) {
    $prices[$row['country_name']] = $row;
}
$user_price = $prices[$user['country']] ?? null;

$fees = $conn->query("SELECT merchant_sell_fee_percent, user_sell_fee_percent FROM p2p_fees WHERE id = 1")->fetch_assoc() ?? ['merchant_sell_fee_percent' => 0, 'user_sell_fee_percent' => 1];

$offers = $conn->query("
    SELECT o.*, u.username AS merchant_name, p.full_name AS merchant_full_name, p.payment_type AS merchant_payment_type, 
           p.mobile_provider, p.mobile_number, p.bank_name, p.bank_account_number
    FROM p2p_offers o 
    JOIN userdata u ON o.user_id = u.id 
    JOIN p2p_user_payments p ON u.id = p.user_id
    WHERE o.status = 'active' AND o.amount > 0 
      AND u.user_type = 'merchant'
      AND o.country = '" . $conn->real_escape_string($user['country']) . "'
")->fetch_all(MYSQLI_ASSOC);

$has_active_trade = $conn->query("SELECT 1 FROM p2p_orders WHERE (buyer_id = $user_id OR seller_id = $user_id) AND status IN ('pending', 'paid') LIMIT 1")->num_rows > 0;

$trades = $conn->query("
    SELECT o.*, u1.username AS counterparty,
           CASE WHEN o.buyer_id = $user_id THEN 'buyer' ELSE 'seller' END AS my_role,
           d.id AS dispute_id
    FROM p2p_orders o
    JOIN userdata u1 ON (o.buyer_id = u1.id OR o.seller_id = u1.id)
    LEFT JOIN p2p_disputes d ON o.id = d.order_id
    WHERE (o.buyer_id = $user_id OR o.seller_id = $user_id) AND u1.id != $user_id
      AND o.status IN ('pending', 'paid', 'disputed')
")->fetch_all(MYSQLI_ASSOC);

$message = "";

// === All Handlers (Create Offer, Accept, Mark Paid, Release, Dispute, Send Message) ===
// (Same as your last working version — kept intact for functionality)

// Handle Create Offer
if (isset($_POST['create_offer']) && $is_merchant && $has_min_balance && $has_payment_setup) {
    $type = $_POST['type'];
    $amount = floatval($_POST['amount']);
    $selected_payment = $_POST['selected_payment'];

    if ($amount <= 0 || $amount > $user['account_balance']) {
        $message = "Invalid amount.";
    } elseif (!$user_price) {
        $message = "Price not configured.";
    } else {
        $price = ($type == 'sell') ? $user_price['usdt_sell_price'] : $user_price['usdt_buy_price'];
        $payment_method = $selected_payment;

        $stmt = $conn->prepare("INSERT INTO p2p_offers (user_id, type, amount, price, country, payment_method) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isdsss", $user_id, $type, $amount, $price, $user['country'], $payment_method);
        $stmt->execute();
        $message = "Offer posted!";
        $stmt->close();
    }
}

// Handle Accept Offer
if (isset($_POST['accept_offer']) && $has_payment_setup && !$has_active_trade) {
    $offer_id = intval($_POST['offer_id']);
    $amount = floatval($_POST['trade_amount']);

    $stmt = $conn->prepare("SELECT o.*, u.user_type FROM p2p_offers o JOIN userdata u ON o.user_id = u.id WHERE o.id = ? AND o.status = 'active' AND o.amount >= ?");
    $stmt->bind_param("id", $offer_id, $amount);
    $stmt->execute();
    $offer = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($offer && $offer['user_id'] != $user_id) {
        $conn->autocommit(false);
        try {
            $buyer_id = ($offer['type'] == 'sell') ? $user_id : $offer['user_id'];
            $seller_id = ($offer['type'] == 'sell') ? $offer['user_id'] : $user_id;
            $total_fiat = $amount * $offer['price'];

            $conn->query("INSERT INTO p2p_orders (offer_id, buyer_id, seller_id, amount, total_fiat, status) VALUES ($offer_id, $buyer_id, $seller_id, $amount, $total_fiat, 'pending')");

            $new_amount = $offer['amount'] - $amount;
            $conn->query("UPDATE p2p_offers SET amount = $new_amount" . ($new_amount <= 0 ? ", status = 'inactive'" : "") . " WHERE id = $offer_id");

            $conn->commit();
            $message = "Order created successfully!";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "Order failed.";
        }
        $conn->autocommit(true);
    }
}

// Handle Mark as Paid with proof upload
if (isset($_POST['confirm_paid']) && isset($_FILES['payment_proof'])) {
    $order_id = intval($_POST['order_id']);
    $proof_path = null;

    if ($_FILES['payment_proof']['error'] == 0) {
        $upload_dir = "uploads/proofs/";
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        $proof_path = $upload_dir . time() . "_" . basename($_FILES['payment_proof']['name']);
        move_uploaded_file($_FILES['payment_proof']['tmp_name'], $proof_path);
    }

    $stmt = $conn->prepare("UPDATE p2p_orders SET status = 'paid', paid_at = NOW(), payment_proof = ? WHERE id = ? AND buyer_id = ? AND status = 'pending'");
    $stmt->bind_param("sii", $proof_path, $order_id, $user_id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $message = "Payment marked and proof uploaded!";
    }
    $stmt->close();
}

// Handle Release USDT (fee deducted from seller)
if (isset($_POST['confirm_release'])) {
    $order_id = intval($_POST['order_id']);
    
    $stmt = $conn->prepare("
        SELECT o.*, 
               s.account_balance AS seller_balance, 
               s.user_type AS seller_type,
               b.account_balance AS buyer_balance 
        FROM p2p_orders o 
        JOIN userdata s ON o.seller_id = s.id 
        JOIN userdata b ON o.buyer_id = b.id 
        WHERE o.id = ? AND o.seller_id = ? AND o.status = 'paid'
    ");
    $stmt->bind_param("ii", $order_id, $user_id);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($order) {
        $fee_percent = ($order['seller_type'] === 'merchant') ? $fees['merchant_sell_fee_percent'] : $fees['user_sell_fee_percent'];
        $fee = $order['amount'] * ($fee_percent / 100);
        $total_deduct_from_seller = $order['amount'] + $fee;
        $add_to_buyer = $order['amount'];

        if ($order['seller_balance'] < $total_deduct_from_seller) {
            $message = "Insufficient balance to cover USDT + fee.";
        } else {
            $conn->autocommit(false);
            try {
                $conn->query("UPDATE userdata SET account_balance = account_balance - $total_deduct_from_seller WHERE id = {$order['seller_id']}");
                $conn->query("UPDATE userdata SET account_balance = account_balance + $add_to_buyer WHERE id = {$order['buyer_id']}");
                $conn->query("UPDATE p2p_orders SET status = 'released', fee = $fee, released_at = NOW() WHERE id = $order_id");
                $conn->commit();
                $message = "USDT released! Buyer received $add_to_buyer USDT. Fee ($fee) deducted from seller.";
            } catch (Exception $e) {
                $conn->rollback();
                $message = "Release failed.";
            }
            $conn->autocommit(true);
        }
    }
}

// Handle Open Dispute and Send Message (same as before)
if (isset($_POST['open_dispute'])) {
    $order_id = intval($_POST['order_id']);
    $reason = trim($_POST['dispute_reason']);
    if (!empty($reason)) {
        $check = $conn->prepare("SELECT id FROM p2p_orders WHERE id = ? AND status = 'paid' AND (buyer_id = ? OR seller_id = ?)");
        $check->bind_param("iii", $order_id, $user_id, $user_id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO p2p_disputes (order_id, raised_by, reason) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $order_id, $user_id, $reason);
            $stmt->execute();
            $stmt->close();
            $conn->query("UPDATE p2p_orders SET status = 'disputed' WHERE id = $order_id");
            $message = "Dispute opened.";
        }
        $check->close();
    }
}

// Handle Send Message
if (isset($_POST['send_message'])) {
    $order_id = intval($_POST['order_id']);
    $msg = trim($_POST['message']);
    if (!empty($msg)) {
        $check = $conn->prepare("SELECT id FROM p2p_orders WHERE id = ? AND (buyer_id = ? OR seller_id = ?)");
        $check->bind_param("iii", $order_id, $user_id, $user_id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $stmt = $conn->prepare("INSERT INTO p2p_messages (order_id, sender_id, message) VALUES (?, ?, ?)");
            $stmt->bind_param("iis", $order_id, $user_id, $msg);
            $stmt->execute();
            $stmt->close();
        }
        $check->close();
    }
    header("Location: p2p.php#trade-$order_id");
    exit();
}

// Load chat
if (isset($_GET['load_chat'])) {
    $order_id = intval($_GET['load_chat']);
    $stmt = $conn->prepare("SELECT m.*, u.username FROM p2p_messages m JOIN userdata u ON m.sender_id = u.id WHERE m.order_id = ? ORDER BY m.created_at ASC");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($msg = $result->fetch_assoc()):
        $is_mine = ($msg['sender_id'] == $user_id);
    ?>
        <div class="flex <?= $is_mine ? 'justify-end' : 'justify-start' ?> mb-6">
            <div class="max-w-md px-6 py-4 rounded-3xl <?= $is_mine ? 'bg-gradient-to-r from-cyan-600 to-blue-600' : 'bg-gradient-to-r from-purple-600 to-pink-600' ?>">
                <p class="font-bold text-sm"><?= $is_mine ? 'You' : htmlspecialchars($msg['username']) ?></p>
                <p class="mt-2"><?= nl2br(htmlspecialchars($msg['message'])) ?></p>
                <p class="text-xs opacity-70 mt-3 text-right"><?= date('H:i', strtotime($msg['created_at'])) ?></p>
            </div>
        </div>
    <?php endwhile;
    $stmt->close();
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>P2P USDT Trading</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body { background: linear-gradient(135deg, #0a0e17 0%, #1a2332 100%); color: #e2e8f0; min-height: 100vh; }
        .glass { background: rgba(15, 23, 42, 0.8); backdrop-filter: blur(16px); border-radius: 1.5rem; border: 1px solid rgba(148, 163, 184, 0.2); box-shadow: 0 20px 40px rgba(0,0,0,0.6); }
        .btn-green { @apply bg-gradient-to-r from-green-500 to-emerald-600 hover:from-green-600 hover:to-emerald-700 font-bold py-5 px-10 rounded-xl shadow-2xl transition transform hover:scale-105; }
        .btn-red { @apply bg-gradient-to-r from-red-500 to-pink-600 hover:from-red-600 hover:to-pink-700 font-bold py-5 px-10 rounded-xl shadow-2xl transition transform hover:scale-105; }
        .btn-yellow { @apply bg-gradient-to-r from-yellow-500 to-amber-600 hover:from-yellow-600 hover:to-amber-700 font-bold py-5 px-10 rounded-xl shadow-2xl transition transform hover:scale-105; }
        .badge-merchant { @apply bg-gradient-to-r from-purple-600 to-indigo-600 px-6 py-3 rounded-full font-bold text-lg shadow-lg; }
        .tab-btn { @apply px-6 py-4 text-lg md:text-xl font-bold rounded-xl transition; }
        .tab-active { @apply bg-gradient-to-r from-cyan-600 to-purple-600 text-white; }
        .tab-inactive { @apply bg-slate-700 hover:bg-slate-600 text-gray-300; }
    </style>
</head>
<body class="p-4 md:p-8 lg:p-12">
    <div class="max-w-7xl mx-auto">

        <!-- Header -->
        <div class="glass p-6 md:p-10 mb-8 text-center rounded-3xl">
            <h1 class="text-4xl md:text-5xl lg:text-6xl font-extrabold bg-gradient-to-r from-cyan-400 to-purple-600 bg-clip-text text-transparent mb-6">
                P2P USDT Trading
            </h1>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm md:text-lg">
                <div class="bg-slate-800/50 p-4 rounded-2xl"><strong>Welcome:</strong><br class="md:hidden"> <?= htmlspecialchars($user['username']) ?></div>
                <div class="bg-slate-800/50 p-4 rounded-2xl"><strong>Balance:</strong><br class="md:hidden"> <span class="text-green-400 text-xl md:text-2xl font-bold">$<?= number_format($user['account_balance'], 2) ?></span></div>
                <div class="bg-slate-800/50 p-4 rounded-2xl"><strong>Role:</strong><br class="md:hidden"> <?= $is_merchant ? '<span class="badge-merchant text-sm md:text-base">MERCHANT</span>' : 'Trader' ?></div>
                <div class="bg-slate-800/50 p-4 rounded-2xl"><strong>Country:</strong><br class="md:hidden"> <?= htmlspecialchars($user['country']) ?></div>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="glass p-6 mb-8 text-center text-xl md:text-2xl font-bold rounded-2xl <?= str_contains($message, 'success') ? 'text-green-400 border-2 border-green-500' : 'text-red-400 border-2 border-red-500' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Top Tabs -->
        <div class="glass p-4 mb-8 rounded-3xl flex flex-wrap justify-center gap-4">
            <?php if ($is_merchant): ?>
                <button onclick="openTab('create-offer')" class="tab-btn tab-inactive">
                    Create Offer
                </button>
            <?php endif; ?>
            <button onclick="openTab('active-trades')" class="tab-btn tab-inactive">
                Active Trades
            </button>
        </div>

        <?php if ($has_payment_setup): ?>

            <!-- Create Offer (Hidden by default) -->
            <div id="create-offer" class="hidden">
                <!-- Full Create Offer Form -->
                <div class="glass p-8 md:p-10 rounded-3xl">
                    <h2 class="text-3xl md:text-4xl font-bold text-center text-cyan-400 mb-8">CREATE OFFER</h2>
                    <?php if (!$is_merchant): ?>
                        <div class="text-center text-red-400 text-2xl font-bold bg-red-900/50 p-12 rounded-2xl uppercase">
                            Only Merchants Can Create Offers
                        </div>
                    <?php elseif (!$has_min_balance): ?>
                        <div class="text-center text-yellow-400 text-2xl font-bold bg-yellow-900/50 p-12 rounded-2xl uppercase">
                            Minimum $100 Balance Required
                        </div>
                    <?php else: ?>
                        <form method="POST" class="max-w-4xl mx-auto">
                            <!-- Full form with payment icons -->
                            <!-- (Include your complete create offer form here) -->
                             <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-10">
                <!-- Offer Type -->
                <div>
                    <label class="block text-gray-300 text-xl font-bold uppercase mb-4">Offer Type</label>
                    <select name="type" class="w-full p-6 rounded-xl bg-slate-800 border-2 border-gray-600 text-2xl font-bold focus:border-cyan-500 transition" required>
                        <option value="sell">SELL USDT</option>
                        <option value="buy">BUY USDT</option>
                    </select>
                </div>

                <!-- Amount -->
                <div>
                    <label class="block text-gray-300 text-xl font-bold uppercase mb-4">Amount (USDT)</label>
                    <input type="number" step="0.01" name="amount" min="10" max="<?= $user['account_balance'] ?>" 
                           placeholder="e.g. 500.00" required 
                           class="w-full p-6 rounded-xl bg-slate-800 border-2 border-gray-600 text-2xl font-bold focus:border-cyan-500 transition">
                </div>
            </div>

            <!-- Payment Method Selection with Icons -->
            <div class="mb-10">
                <label class="block text-gray-300 text-xl font-bold uppercase mb-6 text-center">Your Payment Method</label>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 max-w-3xl mx-auto">
                    <?php if ($user_payment['payment_type'] == 'mobile_money'): ?>
                        <?php 
                        $providers = [
                            'MTN' => ['icon' => 'fa-mobile-alt', 'color' => 'text-yellow-400'],
                            'LUMICASH' => ['icon' => 'fa-coins', 'color' => 'text-green-400'],
                            'TIGO' => ['icon' => 'fa-sim-card', 'color' => 'text-blue-400'],
                            'AIRTEL_MONEY' => ['icon' => 'fa-wind', 'color' => 'text-red-400'],
                            'OTHER' => ['icon' => 'fa-question-circle', 'color' => 'text-gray-400']
                        ];
                        $prov = strtoupper($user_payment['mobile_provider']);
                        $icon = $providers[$prov]['icon'] ?? 'fa-mobile-alt';
                        $color = $providers[$prov]['color'] ?? 'text-gray-400';
                        ?>
                        <label class="glass p-8 rounded-2xl border-4 border-cyan-500 cursor-pointer">
                            <input type="radio" name="selected_payment" value="mobile_<?= strtolower($prov) ?>" checked class="hidden">
                            <div class="flex items-center gap-8">
                                <i class="fas <?= $icon ?> text-6xl <?= $color ?>"></i>
                                <div class="text-left">
                                    <p class="text-2xl font-extrabold uppercase"><?= $prov ?> MOBILE MONEY</p>
                                    <p class="text-xl font-bold mt-2"><?= htmlspecialchars($user_payment['mobile_number']) ?></p>
                                    <p class="text-lg opacity-80 mt-1">Name: <?= htmlspecialchars($user_payment['full_name']) ?></p>
                                </div>
                            </div>
                        </label>
                    <?php elseif ($user_payment['payment_type'] == 'bank'): ?>
                        <label class="glass p-8 rounded-2xl border-4 border-cyan-500 cursor-pointer col-span-full">
                            <input type="radio" name="selected_payment" value="bank" checked class="hidden">
                            <div class="flex items-center gap-8">
                                <i class="fas fa-university text-6xl text-indigo-400"></i>
                                <div class="text-left">
                                    <p class="text-2xl font-extrabold uppercase">BANK TRANSFER</p>
                                    <p class="text-xl font-bold mt-2"><?= htmlspecialchars($user_payment['bank_name']) ?></p>
                                    <p class="text-xl font-bold">Acc: <?= htmlspecialchars($user_payment['bank_account_number']) ?></p>
                                    <p class="text-lg opacity-80 mt-1">Name: <?= htmlspecialchars($user_payment['full_name']) ?></p>
                                </div>
                            </div>
                        </label>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Submit Button -->
            <div class="text-center">
                <button name="create_offer" class="px-24 py-8 text-4xl font-extrabold rounded-2xl btn-green shadow-2xl uppercase tracking-wider">
                    <i class="fas fa-bullhorn mr-6"></i> Post Offer
                </button>
            </div>


                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Live Offers -->
          <!-- Live Offers -->
<div id="live-offers" class="mb-12">
    <!-- Titles in Parallel -->
    <div class="glass p-4 mb-8 rounded-3xl flex flex-col md:flex-row justify-center gap-6">
        <h2 onclick="showOffers('buy')" id="tab-buy-title" class="text-4xl md:text-5xl font-extrabold text-center text-green-400 cursor-pointer uppercase tracking-wider py-6 px-12 rounded-2xl bg-green-900/50 shadow-2xl flex-1 text-center transition transform hover:scale-105">
            BUY USDT
        </h2>
        <h2 onclick="showOffers('sell')" id="tab-sell-title" class="text-4xl md:text-5xl font-extrabold text-center text-red-400 cursor-pointer uppercase tracking-wider py-6 px-12 rounded-2xl bg-red-900/30 shadow-2xl flex-1 text-center transition transform hover:scale-105">
            SELL USDT
        </h2>
    </div>

    <!-- BUY USDT Offers (Default Visible) -->
    <div id="buy-offers" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8 mb-16">
        <?php 
        $sell_offers = array_filter($offers, fn($o) => $o['type'] == 'sell');
        usort($sell_offers, fn($a, $b) => $b['amount'] <=> $a['amount']);
        if (empty($sell_offers)): ?>
            <p class="text-center text-gray-400 text-2xl col-span-full py-16">No sell offers available.</p>
        <?php else: foreach ($sell_offers as $offer): 
            $symbol = $prices[$offer['country']]['currency_symbol'] ?? '';
            $is_own = ($offer['user_id'] == $user_id);
        ?>
            <div class="glass p-6 md:p-8 rounded-2xl border-4 border-green-500">
                <div class="text-center mb-4">
                    <p class="text-2xl md:text-3xl font-extrabold uppercase"><?= htmlspecialchars($offer['merchant_name']) ?></p>
                    <span class="badge-merchant text-sm md:text-base mt-2 inline-block">MERCHANT</span>
                </div>
                <div class="space-y-3 text-lg md:text-xl font-bold uppercase text-center">
                    <p>TYPE: <span class="text-green-400">SELLING USDT</span></p>
                    <p>PRICE: <?= $symbol ?><?= number_format($offer['price'], 4) ?></p>
                    <p>AVAILABLE: <?= number_format($offer['amount'], 2) ?> USDT</p>
                    <p>PAYMENT: <?= strtoupper($offer['payment_method']) ?></p>
                </div>
                <?php if (!$is_own && !$has_active_trade): ?>
                    <button onclick="openBuyModal(<?= $offer['id'] ?>, 'sell', <?= $offer['price'] ?>, <?= $offer['amount'] ?>, '<?= addslashes($offer['merchant_full_name']) ?>', '<?= $offer['merchant_payment_type'] ?>', '<?= addslashes($offer['mobile_provider'] ?? '') ?>', '<?= addslashes($offer['mobile_number'] ?? '') ?>', '<?= addslashes($offer['bank_name'] ?? '') ?>', '<?= addslashes($offer['bank_account_number'] ?? '') ?>')" class="w-full mt-6 py-5 rounded-xl font-bold text-2xl md:text-3xl btn-green shadow-2xl">
                        BUY USDT
                    </button>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- SELL USDT Offers (Hidden by default) -->
    <div id="sell-offers" class="hidden grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8 mb-16">
        <?php 
        $buy_offers = array_filter($offers, fn($o) => $o['type'] == 'buy');
        usort($buy_offers, fn($a, $b) => $b['amount'] <=> $a['amount']);
        if (empty($buy_offers)): ?>
            <p class="text-center text-gray-400 text-2xl col-span-full py-16">No buy offers available.</p>
        <?php else: foreach ($buy_offers as $offer): 
            $symbol = $prices[$offer['country']]['currency_symbol'] ?? '';
            $is_own = ($offer['user_id'] == $user_id);
        ?>
            <div class="glass p-6 md:p-8 rounded-2xl border-4 border-red-500">
                <div class="text-center mb-4">
                    <p class="text-2xl md:text-3xl font-extrabold uppercase"><?= htmlspecialchars($offer['merchant_name']) ?></p>
                    <span class="badge-merchant text-sm md:text-base mt-2 inline-block">MERCHANT</span>
                </div>
                <div class="space-y-3 text-lg md:text-xl font-bold uppercase text-center">
                    <p>TYPE: <span class="text-red-400">BUYING USDT</span></p>
                    <p>PRICE: <?= $symbol ?><?= number_format($offer['price'], 4) ?></p>
                    <p>AVAILABLE: <?= number_format($offer['amount'], 2) ?> USDT</p>
                    <p>PAYMENT: <?= strtoupper($offer['payment_method']) ?></p>
                </div>
                <?php if (!$is_own && !$has_active_trade): ?>
                    <button onclick="openBuyModal(<?= $offer['id'] ?>, 'buy', <?= $offer['price'] ?>, <?= $offer['amount'] ?>, '<?= addslashes($offer['merchant_full_name']) ?>', '<?= $offer['merchant_payment_type'] ?>', '<?= addslashes($offer['mobile_provider'] ?? '') ?>', '<?= addslashes($offer['mobile_number'] ?? '') ?>', '<?= addslashes($offer['bank_name'] ?? '') ?>', '<?= addslashes($offer['bank_account_number'] ?? '') ?>')" class="w-full mt-6 py-5 rounded-xl font-bold text-2xl md:text-3xl btn-red shadow-2xl">
                        SELL USDT
                    </button>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>

            <!-- Active Trades (Hidden by default) -->
            <div id="active-trades" class="hidden">
                <div class="glass p-8 md:p-10 rounded-3xl">
                    <h2 class="text-3xl md:text-4xl font-bold text-center text-orange-400 mb-8">Active Trades</h2>
                    <!-- Full Active Trades section with chat, buttons, etc. -->
                    <!-- (Same as your previous version) -->
                        <?php if (empty($trades)): ?>
                    <p class="text-center text-gray-400 text-2xl py-16">No active trades.</p>
                <?php else: ?>
                    <div class="space-y-12">
                        <?php foreach ($trades as $trade): ?>
                            <div id="trade-<?= $trade['id'] ?>" class="glass p-8 border-2 <?= $trade['status'] == 'disputed' ? 'border-red-500' : 'border-cyan-500' ?> rounded-2xl">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                                    <div>
                                        <h3 class="text-2xl font-bold mb-4">Trade #<?= $trade['id'] ?></h3>
                                        <p><strong>Counterparty:</strong> <?= htmlspecialchars($trade['counterparty']) ?></p>
                                        <p><strong>Amount:</strong> <span class="text-green-400 font-bold"><?= number_format($trade['amount'], 2) ?> USDT</span></p>
                                        <p><strong>Status:</strong> <span class="font-bold text-yellow-400"><?= ucfirst($trade['status']) ?></span></p>

                                        <div class="mt-8 space-y-4">
                                            <?php if ($trade['my_role'] == 'buyer' && $trade['status'] == 'pending'): ?>
                                                <button onclick="openPaidModal(<?= $trade['id'] ?>)" class="w-full py-5 rounded-xl font-bold text-3xl btn-green shadow-2xl">
                                                    Mark as Paid
                                                </button>
                                            <?php endif; ?>

                                            <?php if ($trade['my_role'] == 'seller' && $trade['status'] == 'paid'): ?>
                                                <button onclick="openReleaseModal(<?= $trade['id'] ?>)" class="w-full py-5 rounded-xl font-bold text-3xl btn-yellow shadow-2xl">
                                                    Release USDT
                                                </button>
                                            <?php endif; ?>

                                            <?php if ($trade['status'] == 'paid' && !$trade['dispute_id']): ?>
                                                <button onclick="openDisputeModal(<?= $trade['id'] ?>)" class="w-full py-5 rounded-xl font-bold text-3xl btn-red shadow-2xl">
                                                    Open Dispute
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div>
                                        <h4 class="text-xl font-bold mb-4 text-cyan-300">Chat</h4>
                                        <div id="messages-<?= $trade['id'] ?>" class="h-96 overflow-y-auto bg-slate-900/50 rounded-xl p-6 mb-4 flex flex-col space-y-4">
                                            <!-- Loaded by JS -->
                                        </div>
                                        <div class="flex gap-4">
                                            <input type="text" id="input-<?= $trade['id'] ?>" placeholder="Type message..." class="flex-1 p-4 rounded-xl bg-slate-800 border border-gray-600">
                                            <button onclick="sendMessage(<?= $trade['id'] ?>)" class="px-8 py-4 rounded-xl btn-primary font-bold">
                                                Send
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if (!$has_payment_setup): ?>
                </div>
            </div>

        <?php endif; ?>

    </div>

    <!-- All Modals (Buy, Release, Paid, Dispute) and JavaScript -->
    <!-- (Keep your full modals and script from previous version) -->

      <!-- Buy Modals -->
    <div id="buyModal" class="fixed inset-0 bg-black/90 hidden flex items-center justify-center z-50 p-4">
        <div class="glass p-10 max-w-4xl w-full rounded-3xl">
            <div id="buyStep1" class="space-y-8">
                <h3 class="text-3xl font-bold text-center text-cyan-400 mb-8">Select Payment Method</h3>
                <div id="paymentOptions" class="grid grid-cols-1 md:grid-cols-2 gap-6"></div>
                <div class="text-center mt-8">
                    <button onclick="nextBuyStep()" class="px-20 py-6 text-3xl font-bold rounded-2xl btn-green shadow-2xl">
                        Next
                    </button>
                </div>
            </div>

            <div id="buyStep2" class="hidden space-y-8">
                <h3 class="text-3xl font-bold text-center text-cyan-400 mb-8">Enter Amount</h3>
                <div id="offerSummary" class="text-center text-2xl font-bold uppercase mb-8"></div>
                <input type="number" step="0.01" id="buyAmount" placeholder="USDT Amount" class="w-full p-6 rounded-xl bg-slate-800 border border-gray-600 text-2xl text-center">
                <p class="text-center text-3xl font-bold text-yellow-400 mt-6" id="fiatTotal"></p>
                <div class="text-center mt-8">
                    <button onclick="showBuyConfirm()" class="px-20 py-6 text-3xl font-bold rounded-2xl btn-yellow shadow-2xl">
                        Order Now
                    </button>
                </div>
            </div>

            <div id="buyStep3" class="hidden space-y-8">
                <h3 class="text-3xl font-bold text-center text-cyan-400 mb-8">Confirm Order</h3>
                <div id="finalDetails" class="space-y-6 text-2xl font-bold uppercase text-center mb-10"></div>
                <div class="text-center">
                    <button onclick="submitBuyOrder()" class="px-20 py-6 text-3xl font-bold rounded-2xl btn-yellow shadow-2xl">
                        Confirm Order
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Release Modal -->
    <div id="releaseModal" class="fixed inset-0 bg-black/90 hidden flex items-center justify-center z-50 p-4">
        <div class="glass p-10 max-w-2xl w-full rounded-3xl">
            <h3 class="text-3xl font-bold text-center text-yellow-400 mb-8">Confirm Release</h3>
            <p class="text-center text-xl mb-8">Are you sure? This action is irreversible.</p>
            <form method="POST">
                <input type="hidden" name="order_id" id="releaseOrderId">
                <div class="flex gap-6">
                    <button name="confirm_release" class="flex-1 py-6 text-3xl font-bold rounded-2xl btn-yellow">
                        Yes, Release
                    </button>
                    <button type="button" onclick="document.getElementById('releaseModal').classList.add('hidden')" class="flex-1 py-6 text-3xl font-bold rounded-2xl bg-gray-600">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Paid Modal -->
    <div id="paidModal" class="fixed inset-0 bg-black/90 hidden flex items-center justify-center z-50 p-4">
        <div class="glass p-10 max-w-2xl w-full rounded-3xl">
            <h3 class="text-3xl font-bold text-center text-green-400 mb-8">Confirm Payment</h3>
            <p class="text-center text-xl mb-8">Have you sent the payment?</p>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="order_id" id="paidOrderId">
                <div class="mb-8">
                    <label class="block text-xl mb-3">Upload Proof (required)</label>
                    <input type="file" name="payment_proof" accept="image/*" required class="w-full p-4 rounded-xl bg-slate-800 border border-gray-600">
                </div>
                <div class="flex gap-6">
                    <button name="confirm_paid" class="flex-1 py-6 text-3xl font-bold rounded-2xl btn-green">
                        Yes, Mark as Paid
                    </button>
                    <button type="button" onclick="document.getElementById('paidModal').classList.add('hidden')" class="flex-1 py-6 text-3xl font-bold rounded-2xl bg-gray-600">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Dispute Modal -->
    <div id="disputeModal" class="fixed inset-0 bg-black/80 hidden flex items-center justify-center z-50 p-4">
        <div class="glass p-10 max-w-2xl w-full rounded-3xl">
            <h3 class="text-3xl font-bold text-center text-red-400 mb-8">Open Dispute</h3>
            <form method="POST">
                <input type="hidden" name="order_id" id="disputeOrderId">
                <textarea name="dispute_reason" required placeholder="Explain the issue..." class="w-full p-5 rounded-xl bg-slate-800 border border-gray-600 h-40 mb-6"></textarea>
                <div class="flex gap-4">
                    <button name="open_dispute" class="flex-1 py-5 rounded-xl font-bold btn-red">
                        Submit
                    </button>
                    <button type="button" onclick="document.getElementById('disputeModal').classList.add('hidden')" class="flex-1 py-5 rounded-xl font-bold bg-gray-600">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let currentOffer = {};

        function openBuyModal(id, type, price, available, fullName, payType, provider, mobile, bankName, bankAccount) {
            currentOffer = {id, type, price, available, fullName, payType, provider, mobile, bankName, bankAccount};

            const optionsDiv = document.getElementById('paymentOptions');
            optionsDiv.innerHTML = '';

            let html = '';
            if (payType == 'mobile_money') {
                const icon = provider == 'MTN' ? 'fa-mobile-alt text-yellow-400' : 'fa-coins text-green-400';
                html = `<div class="glass p-6 rounded-2xl border-2 border-cyan-500">
                    <div class="flex items-center gap-6">
                        <i class="fas ${icon} text-5xl"></i>
                        <div>
                            <p class="font-bold text-xl">${provider} Mobile Money</p>
                            <p class="text-lg">${mobile}</p>
                            <p class="text-sm opacity-80">Name: ${fullName}</p>
                        </div>
                    </div>
                </div>`;
            } else {
                html = `<div class="glass p-6 rounded-2xl border-2 border-cyan-500">
                    <div class="flex items-center gap-6">
                        <i class="fas fa-university text-5xl text-indigo-400"></i>
                        <div>
                            <p class="font-bold text-xl">Bank Transfer</p>
                            <p class="text-lg">${bankName}</p>
                            <p class="text-lg">Acc: ${bankAccount}</p>
                            <p class="text-sm opacity-80">Name: ${fullName}</p>
                        </div>
                    </div>
                </div>`;
            }
            optionsDiv.innerHTML = html;

            document.getElementById('buyModal').classList.remove('hidden');
            document.getElementById('buyStep1').classList.remove('hidden');
            document.getElementById('buyStep2').classList.add('hidden');
            document.getElementById('buyStep3').classList.add('hidden');
        }

        function nextBuyStep() {
            document.getElementById('buyStep1').classList.add('hidden');
            document.getElementById('buyStep2').classList.remove('hidden');

            document.getElementById('offerSummary').innerHTML = `
                <p>TYPE: <span class="${currentOffer.type == 'sell' ? 'text-green-400' : 'text-red-400'}">${currentOffer.type.toUpperCase()} USDT</span></p>
                <p>PRICE: ${currentOffer.price.toFixed(4)}</p>
                <p>AVAILABLE: ${currentOffer.available.toFixed(2)} USDT</p>
            `;
        }

        document.getElementById('buyAmount').addEventListener('input', function() {
            const amt = parseFloat(this.value) || 0;
            const total = amt * currentOffer.price;
            document.getElementById('fiatTotal').textContent = total > 0 ? 'Total: ' + total.toFixed(2) + ' <?= $prices[$user['country']]['currency_symbol'] ?? '' ?>' : '';
        });

        function showBuyConfirm() {
            const amt = parseFloat(document.getElementById('buyAmount').value);
            if (amt <= 0 || amt > currentOffer.available) return alert("Invalid amount");

            const total = amt * currentOffer.price;
            let paymentHTML = '';
            if (currentOffer.payType == 'mobile_money') {
                paymentHTML = `<p><i class="fas fa-mobile-alt text-4xl text-yellow-400"></i> <strong>${currentOffer.provider} Mobile Money</strong></p>
                               <p><strong>${currentOffer.mobile}</strong></p>
                               <p><strong>Name: ${currentOffer.fullName}</strong></p>`;
            } else {
                paymentHTML = `<p><i class="fas fa-university text-4xl text-indigo-400"></i> <strong>Bank Transfer</strong></p>
                               <p><strong>${currentOffer.bankName}</strong></p>
                               <p><strong>Account: ${currentOffer.bankAccount}</strong></p>
                               <p><strong>Name: ${currentOffer.fullName}</strong></p>`;
            }

            document.getElementById('finalDetails').innerHTML = `
                <p>ORDER TYPE: <span class="${currentOffer.type == 'sell' ? 'text-green-400' : 'text-red-400'}"><strong>${currentOffer.type.toUpperCase()} USDT</strong></span></p>
                <p>USDT PRICE: <strong>${currentOffer.price.toFixed(4)}</strong></p>
                <p>AMOUNT: <strong>${amt.toFixed(2)} USDT</strong></p>
                <p>PAYMENT AMOUNT: <strong class="text-yellow-400">${total.toFixed(2)} <?= $prices[$user['country']]['currency_symbol'] ?? '' ?></strong></p>
                <div class="mt-8 p-8 bg-slate-800/50 rounded-3xl">
                    <p class="font-bold text-2xl mb-6">PAY TO:</p>
                    ${paymentHTML}
                </div>
            `;

            document.getElementById('buyStep2').classList.add('hidden');
            document.getElementById('buyStep3').classList.remove('hidden');
        }

        function submitBuyOrder() {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input name="offer_id" value="${currentOffer.id}">
                <input name="trade_amount" value="${document.getElementById('buyAmount').value}">
                <input name="accept_offer" value="1">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        function openReleaseModal(id) {
            document.getElementById('releaseOrderId').value = id;
            document.getElementById('releaseModal').classList.remove('hidden');
        }

        function openPaidModal(id) {
            document.getElementById('paidOrderId').value = id;
            document.getElementById('paidModal').classList.remove('hidden');
        }

        function openDisputeModal(id) {
            document.getElementById('disputeOrderId').value = id;
            document.getElementById('disputeModal').classList.remove('hidden');
        }

        // Chat functions (same as before)
        function sendMessage(orderId) {
            const input = document.getElementById('input-' + orderId);
            const msg = input.value.trim();
            if (!msg) return;
            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'send_message=1&order_id=' + orderId + '&message=' + encodeURIComponent(msg)
            }).then(() => {
                input.value = '';
                loadMessages(orderId);
            });
        }

        function loadMessages(orderId) {
            fetch('?load_chat=' + orderId)
                .then(r => r.text())
                .then(html => {
                    document.getElementById('messages-' + orderId).innerHTML = html;
                    const div = document.getElementById('messages-' + orderId);
                    div.scrollTop = div.scrollHeight;
                });
        }

        setInterval(() => {
            <?php foreach ($trades as $t): ?>
                loadMessages(<?= $t['id'] ?>);
            <?php endforeach; ?>
        }, 3000);

        <?php foreach ($trades as $t): ?>
            loadMessages(<?= $t['id'] ?>);
        <?php endforeach; ?>
    </script>

    <script>
//new script for tabs and offer toggles

function showOffers(type) {
    // Hide both
    document.getElementById('buy-offers').classList.add('hidden');
    document.getElementById('sell-offers').classList.add('hidden');

    // Show selected
    document.getElementById(type + '-offers').classList.remove('hidden');

    // Update title styles
    const buyTitle = document.getElementById('tab-buy-title');
    const sellTitle = document.getElementById('tab-sell-title');

    if (type === 'buy') {
        buyTitle.classList.remove('bg-green-900/30');
        buyTitle.classList.add('bg-green-900/50');
        sellTitle.classList.remove('bg-red-900/50');
        sellTitle.classList.add('bg-red-900/30');
    } else {
        sellTitle.classList.remove('bg-red-900/30');
        sellTitle.classList.add('bg-red-900/50');
        buyTitle.classList.remove('bg-green-900/50');
        buyTitle.classList.add('bg-green-900/30');
    }
}

// Default: Show BUY USDT
showOffers('buy');


        function openTab(tab) {
            document.getElementById('create-offer')?.classList.add('hidden');
            document.getElementById('live-offers')?.classList.add('hidden');
            document.getElementById('active-trades')?.classList.add('hidden');
            document.getElementById(tab)?.classList.remove('hidden');
        }

        function showOffers(type) {
            document.getElementById('buy-offers').classList.toggle('hidden', type !== 'buy');
            document.getElementById('sell-offers').classList.toggle('hidden', type !== 'sell');
        }

        // Default view: BUY USDT section
        showOffers('buy');

    </script>
</body>
</html>