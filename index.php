<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CryptoTradePro - Trade BTC/USDT with Expert Analysis</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Custom styles for Inter font and overall layout */
        body {
            font-family: 'Inter', sans-serif;
            background-color: #0f172a; /* Dark background fallback */
            color: #e2e8f0;
            overflow-x: hidden; /* Prevent horizontal scroll from floating elements */
        }

        /* Main content area with background image */
        .hero-section {
            background-image: url('StockCake-Stock Market Analysis_1753187209.jpg');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            background-attachment: fixed; /* Keeps background fixed during scroll */
            min-height: 100vh; /* Full viewport height */
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 20px;
            position: relative; /* For absolute positioning of overlay/content */
            z-index: 1; /* Ensure content is above background overlay */
        }

        /* Overlay for better text readability on background image */
        .hero-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.6); /* Dark overlay */
            z-index: -1; /* Behind content */
        }

        /* Header/Navigation styles */
        .navbar {
            background-color: rgba(15, 23, 42, 0.9); /* Slightly transparent dark background */
            backdrop-filter: blur(5px); /* Frosted glass effect */
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 50; /* High z-index to stay on top */
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }
        .nav-link {
            color: #e2e8f0;
            padding: 8px 16px;
            border-radius: 8px;
            transition: all 0.2s ease;
        }
        .nav-link:hover {
            background-color: rgba(255, 255, 255, 0.1);
            color: #63b3ed; /* Light blue on hover */
        }
        .btn-nav-login {
            background-color: #4299e1; /* Blue login button */
            color: white;
            padding: 8px 20px;
            border-radius: 8px;
            font-weight: 600;
            transition: background-color 0.2s ease;
        }
        .btn-nav-login:hover {
            background-color: #3182ce;
        }
        .btn-nav-signup {
            background-color: #2f855a; /* Green signup button */
            color: white;
            padding: 8px 20px;
            border-radius: 8px;
            font-weight: 600;
            transition: background-color 0.2s ease;
        }
        .btn-nav-signup:hover {
            background-color: #276749;
        }

        /* Hero section content styles */
        .hero-title {
            font-size: 4.5rem; /* Large title */
            font-weight: 900;
            line-height: 1.1;
            margin-bottom: 20px;
            color: #ffffff;
            text-shadow: 0 4px 10px rgba(0, 0, 0, 0.5);
        }
        .hero-title span {
            color: #f6ad55; /* Orange for BTC/USDT */
        }
        .hero-description {
            font-size: 1.5rem;
            max-width: 800px;
            margin-bottom: 40px;
            color: #cbd5e0;
        }
        .btn-hero-primary {
            background: linear-gradient(90deg, #2f855a, #38a169);
            color: white;
            padding: 16px 32px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 1.2em;
            transition: all 0.3s ease;
            box-shadow: 0 4px 10px rgba(47, 133, 90, 0.4);
            display: inline-block;
            margin: 15px;
        }
        .btn-hero-primary:hover {
            background: linear-gradient(90deg, #38a169, #2f855a);
            transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(47, 133, 90, 0.6);
        }
        .btn-hero-secondary {
            background: linear-gradient(90deg, #4299e1, #63b3ed);
            color: white;
            padding: 16px 32px;
            border-radius: 10px;
            font-weight: 700;
            font-size: 1.2em;
            transition: all 0.3s ease;
            box-shadow: 0 4px 10px rgba(66, 153, 225, 0.4);
            display: inline-block;
            margin: 15px;
        }
        .btn-hero-secondary:hover {
            background: linear-gradient(90deg, #63b3ed, #4299e1);
            transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(66, 153, 225, 0.6);
        }

        /* Floating Recent Withdrawals */
        .withdrawals-container {
            position: sticky; /* Sticky positioning */
            bottom: 0;
            width: 100%;
            background-color: rgba(15, 23, 42, 0.9); /* Dark background with transparency */
            backdrop-filter: blur(5px);
            padding: 10px 0;
            overflow: hidden; /* Hide overflowing content */
            white-space: nowrap; /* Keep items in a single line */
            box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.3);
            z-index: 40; /* Below navbar, above other content */
        }

        .withdrawals-track {
            display: inline-block;
            animation: scroll-left 30s linear infinite; /* Adjust duration for speed */
            padding-left: 100%; /* Start off-screen */
        }

        .withdrawal-item {
            display: inline-block;
            margin-right: 40px; /* Space between items */
            font-size: 0.9em;
            color: #cbd5e0;
        }

        .withdrawal-item .amount {
            font-weight: bold;
            color: #48bb78; /* Green for amount */
        }

        .withdrawal-item .email-mask {
            color: #a0aec0; /* Grey for masked email */
        }

        @keyframes scroll-left {
            0% { transform: translateX(0%); }
            100% { transform: translateX(-100%); }
        }

        /* Statistics Section */
        .stats-section {
            background-color: #1a202c; /* Dark background */
            padding: 60px 20px;
            display: flex;
            flex-wrap: wrap; /* Allow items to wrap on smaller screens */
            justify-content: space-around;
            gap: 30px; /* Space between stat items */
            text-align: center;
        }
        .stat-item {
            flex: 1 1 200px; /* Flexible item, min width 200px */
            max-width: 250px;
            background-color: #2d3748;
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            transition: transform 0.3s ease;
        }
        .stat-item:hover {
            transform: translateY(-5px);
        }
        .stat-value {
            font-size: 2.5rem;
            font-weight: 800;
            color: #f6ad55; /* Orange for values */
            margin-bottom: 10px;
        }
        .stat-label {
            font-size: 1.1rem;
            color: #cbd5e0;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .hero-title {
                font-size: 3rem;
            }
            .hero-description {
                font-size: 1.2rem;
            }
            .btn-hero-primary, .btn-hero-secondary {
                padding: 12px 24px;
                font-size: 1em;
                margin: 10px;
            }
            .stats-section {
                flex-direction: column;
                align-items: center;
            }
            .stat-item {
                width: 90%;
                max-width: 300px;
            }
        }

        @media (max-width: 480px) {
            .hero-title {
                font-size: 2.5rem;
            }
            .hero-description {
                font-size: 1rem;
            }
            .navbar {
                padding: 10px;
            }
            .navbar .flex-grow {
                flex-direction: column;
                align-items: center;
            }
            .navbar .space-x-4 > *:not(:last-child) {
                margin-right: 0 !important;
                margin-bottom: 10px;
            }
            .navbar .space-x-4 {
                display: flex;
                flex-direction: column;
                align-items: center;
                width: 100%;
            }
            .navbar .flex-row {
                flex-direction: column;
                align-items: center;
            }
            .btn-nav-login, .btn-nav-signup {
                width: 80%;
                text-align: center;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar p-4 flex justify-between items-center">
        <div class="text-2xl font-bold text-white">CryptoTradePro</div>
        <div class="flex-grow flex justify-end items-center space-x-4">
            <a href="about.php" class="nav-link">About Us</a>
            <a href="fqs.php" class="nav-link">FAQs</a>
            <a href="login.php" class="btn-nav-login">Login</a>
            <a href="signup.php" class="btn-nav-signup">Sign Up</a>
        </div>
    </nav>

    <!-- Hero Section -->
    <header class="hero-section">
        <div class="hero-overlay"></div>
        <div class="relative z-10 p-4">
            <h1 class="hero-title">Trade <span class="text-yellow-400">BTC/USDT</span> with Expert Analysis</h1>
            <p class="hero-description">
                Join thousands of traders who trust our platform for secure,
                profitable cryptocurrency trading with professional market analysis.
            </p>
            <div class="button-group mt-8">
                <a href="signup.php" class="btn-hero-primary">Start Trading Now <span class="ml-2">→</span></a>
                <a href="about.php" class="btn-hero-secondary">Learn More</a>
            </div>
        </div>
    </header>

    <!-- Floating Recent Withdrawals -->
    <div class="withdrawals-container">
        <div class="withdrawals-track">
            <span class="withdrawal-item">● <span class="amount">2,100$</span> <span class="email-mask">m****@hotmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">850$</span> <span class="email-mask">s****k@hotmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">500$</span> <span class="email-mask">d****l@gmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">1,500$</span> <span class="email-mask">j****n@outlook.com</span></span>
            <span class="withdrawal-item">● <span class="amount">750$</span> <span class="email-mask">m****a@yahoo.com</span></span>
            <span class="withdrawal-item">● <span class="amount">3,200$</span> <span class="email-mask">a****b@gmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">1,100$</span> <span class="email-mask">z****y@outlook.com</span></span>
            <span class="withdrawal-item">● <span class="amount">900$</span> <span class="email-mask">p****q@yahoo.com</span></span>
            <span class="withdrawal-item">● <span class="amount">2,500$</span> <span class="email-mask">r****s@hotmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">600$</span> <span class="email-mask">t****u@gmail.com</span></span>
            <!-- Duplicate items to ensure continuous scroll -->
            <span class="withdrawal-item">● <span class="amount">2,100$</span> <span class="email-mask">m****@hotmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">850$</span> <span class="email-mask">s****k@hotmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">500$</span> <span class="email-mask">d****l@gmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">1,500$</span> <span class="email-mask">j****n@outlook.com</span></span>
            <span class="withdrawal-item">● <span class="amount">750$</span> <span class="email-mask">m****a@yahoo.com</span></span>
            <span class="withdrawal-item">● <span class="amount">3,200$</span> <span class="email-mask">a****b@gmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">1,100$</span> <span class="email-mask">z****y@outlook.com</span></span>
            <span class="withdrawal-item">● <span class="amount">900$</span> <span class="email-mask">p****q@yahoo.com</span></span>
            <span class="withdrawal-item">● <span class="amount">2,500$</span> <span class="email-mask">r****s@hotmail.com</span></span>
            <span class="withdrawal-item">● <span class="amount">600$</span> <span class="email-mask">t****u@gmail.com</span></span>
        </div>
    </div>

    <!-- Statistics Section -->
    <section class="stats-section">
        <div class="stat-item">
            <div class="stat-value">50K+</div>
            <div class="stat-label">Active Traders</div>
        </div>
        <div class="stat-item">
            <div class="stat-value">$2.1B+</div>
            <div class="stat-label">Trading Volume</div>
        </div>
        <div class="stat-item">
            <div class="stat-value">99.9%</div>
            <div class="stat-label">Uptime</div>
        </div>
        <div class="stat-item">
            <div class="stat-value">24/7</div>
            <div class="stat-label">Support</div>
        </div>
    </section>
</body>
</html>
