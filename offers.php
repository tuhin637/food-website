<?php
session_start();
include 'includes/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_coupon']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    $code            = $_POST['code'];
    $discount        = $_POST['discount'];
    $expiry_date     = $_POST['expiry_date'];
    $min_order_value = $_POST['min_order_value'];
    $stmt = $pdo->prepare("INSERT INTO coupons (code, discount, expiry_date, min_order_value) VALUES (?, ?, ?, ?)");
    $stmt->execute([$code, $discount, $expiry_date, $min_order_value]);
}

$stmt    = $pdo->query("SELECT * FROM coupons");
$coupons = $stmt->fetchAll(PDO::FETCH_ASSOC);

$orderHistoryLink = '#';
if (isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':      $orderHistoryLink = 'admin_order_history.php'; break;
        case 'customer':   $orderHistoryLink = 'order_history.php'; break;
        case 'restaurant': $orderHistoryLink = 'restaurant_order_history.php'; break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="TasteKart — Exclusive offers and coupon codes." />
    <title>Offers & Coupons — TasteKart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,300;0,600;0,900;1,300;1,600&family=Plus+Jakarta+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <style>
        :root {
            --bg:      #0E0E0F;
            --bg2:     #161618;
            --bg3:     #1E1E21;
            --surface: #252529;
            --border:  rgba(255,255,255,0.07);
            --border2: rgba(255,255,255,0.12);
            --fire:    #FF4D1C;
            --fire2:   #FF7240;
            --gold:    #FFB830;
            --gold2:   #FFD166;
            --mint:    #00D4AA;
            --text:    #F0EFE9;
            --muted:   rgba(240,239,233,0.55);
            --muted2:  rgba(240,239,233,0.3);
            --r:       16px;
            --r2:      24px;
        }
        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            overflow-x: hidden;
            line-height: 1.6;
            min-height: 100vh;
        }
        ::selection { background: var(--fire); color: #fff; }
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: var(--bg2); }
        ::-webkit-scrollbar-thumb { background: var(--surface); border-radius: 3px; }

        /* ── HEADER ── */
        header {
            position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
            padding: 0 2.5rem; height: 68px;
            display: flex; align-items: center; justify-content: space-between;
            background: rgba(14,14,15,0.75);
            backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
        }
        .logo {
            font-family: 'Fraunces', serif; font-size: 1.6rem;
            font-weight: 900; letter-spacing: -0.5px; text-decoration: none;
            background: linear-gradient(135deg, var(--fire), var(--gold));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
        }
        nav { display: flex; align-items: center; gap: 0.25rem; }
        nav a {
            color: var(--muted); text-decoration: none; font-size: 0.88rem;
            font-weight: 500; padding: 0.45rem 0.9rem; border-radius: 8px;
            transition: color 0.2s, background 0.2s;
        }
        nav a:hover, nav a.active { color: var(--text); background: var(--bg3); }
        .nav-auth { display: flex; align-items: center; gap: 0.5rem; margin-left: 0.5rem; }
        .btn-login {
            background: transparent; color: var(--text); border: 1px solid var(--border2);
            padding: 0.45rem 1.1rem; border-radius: 8px; font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem; font-weight: 500; cursor: pointer; transition: all 0.2s;
        }
        .btn-login:hover { background: var(--surface); }
        .btn-register {
            background: var(--fire); color: #fff; border: none;
            padding: 0.45rem 1.2rem; border-radius: 8px; font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem; font-weight: 600; cursor: pointer; transition: all 0.2s;
        }
        .btn-register:hover { background: var(--fire2); transform: translateY(-1px); }

        /* ── HAMBURGER ── */
        .hamburger {
            display: none; flex-direction: column; justify-content: center;
            align-items: center; width: 40px; height: 40px; cursor: pointer;
            background: var(--bg3); border: 1px solid var(--border2); border-radius: 10px;
            gap: 5px; z-index: 1100; transition: background 0.2s;
        }
        .hamburger:hover { background: var(--surface); }
        .hamburger span { display: block; width: 20px; height: 2px; background: var(--text); border-radius: 2px; transition: all 0.3s ease; }
        .hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .hamburger.open span:nth-child(2) { opacity: 0; transform: scaleX(0); }
        .hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

        /* ── MOBILE NAV ── */
        .mobile-nav-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(0,0,0,0.6); z-index: 1040; backdrop-filter: blur(2px);
        }
        .mobile-nav-overlay.open { display: block; }
        .mobile-nav-drawer {
            position: fixed; top: 0; right: -100%; width: min(280px,80vw); height: 100vh;
            background: var(--bg2); border-left: 1px solid var(--border); z-index: 1050;
            padding: 80px 1.25rem 2rem; transition: right 0.32s cubic-bezier(0.4,0,0.2,1);
            overflow-y: auto; display: flex; flex-direction: column; gap: 0.35rem;
        }
        .mobile-nav-drawer.open { right: 0; }
        .mobile-nav-drawer a, .mobile-nav-drawer button {
            display: flex; align-items: center; gap: 0.65rem; width: 100%;
            padding: 0.75rem 1rem; background: transparent; border: none; border-radius: 10px;
            color: var(--muted); font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem; font-weight: 500; text-decoration: none; cursor: pointer;
            transition: all 0.18s; text-align: left;
        }
        .mobile-nav-drawer a:hover, .mobile-nav-drawer button:hover { background: var(--bg3); color: var(--text); }
        .mobile-nav-drawer .nav-divider { height: 1px; background: var(--border); margin: 0.5rem 0; }
        .mobile-nav-drawer .nav-cta { background: var(--fire); color: #fff; border-radius: 10px; font-weight: 600; margin-top: 0.5rem; }
        .mobile-nav-drawer .nav-cta:hover { background: var(--fire2); }
        .mobile-nav-close-btn {
            position: absolute; top: 1.1rem; right: 1.1rem;
            background: var(--bg3); border: 1px solid var(--border); color: var(--muted);
            width: 32px; height: 32px; border-radius: 8px; cursor: pointer; font-size: 1rem;
            display: flex; align-items: center; justify-content: center; transition: all 0.2s;
        }
        .mobile-nav-close-btn:hover { color: var(--text); background: var(--surface); }

        /* ── PAGE ── */
        .page-wrapper { padding-top: 68px; min-height: 100vh; display: flex; flex-direction: column; }

        /* ── OFFERS BANNER ── */
        .offers-banner {
            background: var(--bg2); border-bottom: 1px solid var(--border);
            padding: 3.5rem 2.5rem 3rem; position: relative; overflow: hidden; text-align: center;
        }
        .offers-banner::before {
            content: ''; position: absolute; top: -40%; left: 50%; transform: translateX(-50%);
            width: 600px; height: 600px;
            background: radial-gradient(circle, rgba(255,184,48,0.07) 0%, transparent 65%);
            pointer-events: none;
        }
        .offers-banner::after {
            content: ''; position: absolute; bottom: -30%; right: 5%;
            width: 400px; height: 400px;
            background: radial-gradient(circle, rgba(255,77,28,0.06) 0%, transparent 65%);
            pointer-events: none;
        }
        .offers-banner-inner { position: relative; z-index: 2; }
        .offers-eyebrow {
            display: inline-flex; align-items: center; gap: 0.5rem;
            background: rgba(255,184,48,0.1); border: 1px solid rgba(255,184,48,0.2);
            color: var(--gold); font-size: 0.78rem; font-weight: 600;
            padding: 0.4rem 0.9rem; border-radius: 50px; margin-bottom: 1rem; letter-spacing: 0.05em;
        }
        .offers-eyebrow span { width: 6px; height: 6px; background: var(--gold); border-radius: 50%; animation: pulse 2s infinite; }
        @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.3} }
        .offers-banner h1 {
            font-family: 'Fraunces', serif; font-size: clamp(2rem, 4vw, 3rem);
            font-weight: 900; letter-spacing: -1px; margin-bottom: 0.75rem;
        }
        .offers-banner h1 em { font-style: italic; font-weight: 300; color: var(--gold); }
        .offers-banner p { font-size: 1rem; color: var(--muted); max-width: 480px; margin: 0 auto; }

        /* ── MAIN ── */
        .offers-main {
            flex: 1; max-width: 1200px; margin: 0 auto; width: 100%;
            padding: 2.5rem 2.5rem 4rem;
        }

        /* ── ADMIN FORM ── */
        .admin-section { margin-bottom: 3rem; }
        .section-head {
            display: flex; align-items: center; gap: 0.75rem; margin-bottom: 1.5rem;
        }
        .section-head-icon {
            width: 36px; height: 36px; background: rgba(255,77,28,0.12);
            border: 1px solid rgba(255,77,28,0.2); border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.9rem; color: var(--fire2);
        }
        .section-head-title { font-family: 'Fraunces', serif; font-size: 1.2rem; font-weight: 900; letter-spacing: -0.3px; }
        .section-head-sub { font-size: 0.8rem; color: var(--muted); }

        .admin-form-card {
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2); padding: 2rem;
        }
        .admin-field-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .field { display: flex; flex-direction: column; gap: 0.5rem; }
        .field.full { grid-column: 1 / -1; }
        .field label {
            font-size: 0.78rem; font-weight: 600; color: var(--muted);
            text-transform: uppercase; letter-spacing: 0.06em;
        }
        .field-wrap { position: relative; display: flex; align-items: center; }
        .field-wrap .field-icon {
            position: absolute; left: 0.9rem;
            color: var(--muted2); font-size: 0.85rem; pointer-events: none;
        }
        .field-wrap input {
            width: 100%; background: var(--bg3); border: 1px solid var(--border);
            border-radius: 10px; color: var(--text); font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.92rem; padding: 0.72rem 1rem 0.72rem 2.4rem;
            transition: border-color 0.2s, background 0.2s; outline: none;
        }
        .field-wrap input::placeholder { color: var(--muted2); }
        .field-wrap input:focus { border-color: var(--fire2); background: var(--surface); }
        /* date input color fix */
        .field-wrap input[type="date"]::-webkit-calendar-picker-indicator { filter: invert(0.6); cursor: pointer; }

        .btn-add {
            margin-top: 1.5rem;
            background: linear-gradient(135deg, var(--fire), var(--fire2));
            color: #fff; border: none; padding: 0.8rem 2rem; border-radius: 12px;
            font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.92rem; font-weight: 600;
            cursor: pointer; transition: all 0.25s;
            display: inline-flex; align-items: center; gap: 0.5rem;
        }
        .btn-add:hover { transform: translateY(-2px); box-shadow: 0 12px 28px rgba(255,77,28,0.3); }

        /* ── DIVIDER ── */
        .section-divider { height: 1px; background: var(--border); margin: 2.5rem 0; }

        /* ── OFFERS GRID ── */
        .offers-section-head {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;
        }
        .offers-count {
            font-size: 0.82rem; color: var(--muted);
            background: var(--bg3); border: 1px solid var(--border);
            padding: 0.3rem 0.8rem; border-radius: 20px;
        }

        .offers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(270px, 1fr));
            gap: 1.25rem;
        }

        .offer-card {
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2); padding: 1.5rem;
            transition: border-color 0.2s, transform 0.2s, box-shadow 0.2s;
            position: relative; overflow: hidden;
        }
        .offer-card::before {
            content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
            background: linear-gradient(90deg, var(--fire), var(--gold));
            opacity: 0; transition: opacity 0.25s;
        }
        .offer-card:hover {
            border-color: var(--border2);
            transform: translateY(-3px);
            box-shadow: 0 16px 40px rgba(0,0,0,0.25);
        }
        .offer-card:hover::before { opacity: 1; }

        .offer-card-top {
            display: flex; align-items: flex-start; justify-content: space-between;
            margin-bottom: 1.2rem; gap: 1rem;
        }
        .offer-code-badge {
            background: rgba(255,184,48,0.1); border: 1px solid rgba(255,184,48,0.22);
            border-radius: 8px; padding: 0.35rem 0.75rem;
            font-family: 'Fraunces', serif; font-size: 1rem; font-weight: 900;
            color: var(--gold2); letter-spacing: 1px; word-break: break-all;
        }
        .offer-discount-pill {
            background: linear-gradient(135deg, var(--fire), var(--fire2));
            color: #fff; border-radius: 50px; padding: 0.3rem 0.85rem;
            font-size: 0.82rem; font-weight: 700; white-space: nowrap; flex-shrink: 0;
        }

        .offer-meta { display: flex; flex-direction: column; gap: 0.55rem; }
        .offer-meta-row {
            display: flex; align-items: center; gap: 0.6rem;
            font-size: 0.84rem; color: var(--muted);
        }
        .offer-meta-row i { color: var(--muted2); font-size: 0.78rem; width: 14px; text-align: center; }
        .offer-meta-row strong { color: var(--text); font-weight: 600; }

        .offer-copy-btn {
            margin-top: 1.25rem; width: 100%;
            background: var(--bg3); border: 1px solid var(--border);
            color: var(--muted); padding: 0.65rem 1rem; border-radius: 10px;
            font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.85rem; font-weight: 600;
            cursor: pointer; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 0.5rem;
        }
        .offer-copy-btn:hover { background: var(--surface); color: var(--text); border-color: var(--border2); }
        .offer-copy-btn.copied { background: rgba(0,212,170,0.1); border-color: rgba(0,212,170,0.3); color: var(--mint); }

        /* ── EMPTY STATE ── */
        .empty-state {
            text-align: center; padding: 4rem 2rem;
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2);
        }
        .empty-icon {
            width: 64px; height: 64px; margin: 0 auto 1.25rem;
            background: var(--bg3); border: 1px solid var(--border);
            border-radius: 50%; display: flex; align-items: center;
            justify-content: center; font-size: 1.5rem; color: var(--muted2);
        }
        .empty-state h3 { font-family: 'Fraunces', serif; font-size: 1.2rem; font-weight: 900; margin-bottom: 0.5rem; }
        .empty-state p { font-size: 0.88rem; color: var(--muted); }

        /* ── FOOTER ── */
        footer { background: var(--bg2); border-top: 1px solid var(--border); padding: 3.5rem 2.5rem 2rem; }
        .footer-grid {
            max-width: 1200px; margin: 0 auto;
            display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 3rem; margin-bottom: 2.5rem;
        }
        .footer-desc { font-size: 0.88rem; color: var(--muted); line-height: 1.7; margin: 1rem 0; }
        .footer-contact { font-size: 0.82rem; color: var(--muted2); }
        .footer-col h4 {
            font-size: 0.78rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.08em; color: var(--muted); margin-bottom: 1rem;
        }
        .footer-col a { display: block; color: var(--muted); text-decoration: none; font-size: 0.88rem; padding: 0.3rem 0; transition: color 0.2s; }
        .footer-col a:hover { color: var(--text); }
        .social-row { display: flex; gap: 0.6rem; margin-top: 0.25rem; }
        .social-link {
            width: 36px; height: 36px; background: var(--bg3); border: 1px solid var(--border);
            color: var(--muted); border-radius: 8px; display: flex; align-items: center;
            justify-content: center; font-size: 0.9rem; text-decoration: none; transition: all 0.2s;
        }
        .social-link:hover { color: var(--text); border-color: var(--border2); background: var(--surface); }
        .footer-bottom {
            max-width: 1200px; margin: 0 auto;
            border-top: 1px solid var(--border); padding-top: 1.5rem;
            display: flex; align-items: center; justify-content: space-between;
        }
        .footer-bottom p { font-size: 0.8rem; color: var(--muted2); }

        /* ── RESPONSIVE ── */
        @media (max-width: 900px) {
            header { padding: 0 1.25rem; }
            nav { display: none; }
            .hamburger { display: flex; }
            .offers-main { padding: 1.5rem 1.25rem 3rem; }
            .offers-banner { padding: 2.5rem 1.25rem 2rem; }
            .admin-field-grid { grid-template-columns: 1fr; }
            footer { padding: 2.5rem 1.25rem 1.5rem; }
            .footer-grid { grid-template-columns: 1fr 1fr; gap: 2rem; }
        }
        @media (max-width: 560px) {
            .footer-grid { grid-template-columns: 1fr; }
            .footer-bottom { flex-direction: column; gap: 0.5rem; text-align: center; }
            .offers-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- HEADER -->
<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php">Home</a>
        <?php if (isset($_SESSION['user_id'])): ?>
            <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Orders</a>
            <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
                <a href="admin_dashboard.php">Dashboard</a>
            <?php endif; ?>
            <a href="offers.php" class="active">Offers</a>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        <?php else: ?>
            <a href="offers.php" class="active">Offers</a>
            <div class="nav-auth">
                <button class="btn-login" onclick="location.href='login.php'">Login</button>
                <button class="btn-register" onclick="location.href='register.php'">Register</button>
            </div>
        <?php endif; ?>
    </nav>
    <button class="hamburger" id="hamburger-btn" aria-label="Menu" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
</header>

<!-- MOBILE NAV -->
<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer">
    <button class="mobile-nav-close-btn" id="mobile-nav-close">✕</button>
    <a href="index.php"><i class="fas fa-house" style="color:var(--fire2);width:16px;"></i> Home</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:var(--gold);width:16px;"></i> Offers</a>
    <?php if (isset($_SESSION['user_id'])): ?>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>"><i class="fas fa-clock-rotate-left" style="color:var(--mint);width:16px;"></i> My Orders</a>
        <div class="nav-divider"></div>
        <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
        <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
    <?php else: ?>
        <div class="nav-divider"></div>
        <a href="login.php"><i class="fas fa-right-to-bracket" style="width:16px;"></i> Login</a>
        <a href="register.php" class="nav-cta"><i class="fas fa-user-plus" style="width:16px;"></i> Register Free</a>
    <?php endif; ?>
</div>

<div class="page-wrapper">

    <!-- BANNER -->
    <div class="offers-banner">
        <div class="offers-banner-inner">
            <div class="offers-eyebrow"><span></span> Limited Time Deals</div>
            <h1>Exclusive <em>Offers</em> &amp; Coupons</h1>
            <p>Copy a code at checkout and save on your next order — fresh deals added regularly.</p>
        </div>
    </div>

    <!-- MAIN -->
    <div class="offers-main">

        <!-- ADMIN ADD COUPON -->
        <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        <div class="admin-section">
            <div class="section-head">
                <div class="section-head-icon"><i class="fas fa-plus"></i></div>
                <div>
                    <div class="section-head-title">Add New Coupon</div>
                    <div class="section-head-sub">Admin only — fill in details and publish</div>
                </div>
            </div>
            <div class="admin-form-card">
                <form method="POST">
                    <div class="admin-field-grid">
                        <div class="field">
                            <label for="code">Coupon Code</label>
                            <div class="field-wrap">
                                <i class="fas fa-ticket field-icon"></i>
                                <input type="text" id="code" name="code" placeholder="e.g. SAVE20" required />
                            </div>
                        </div>
                        <div class="field">
                            <label for="discount">Discount (%)</label>
                            <div class="field-wrap">
                                <i class="fas fa-percent field-icon"></i>
                                <input type="number" id="discount" name="discount" step="0.01" placeholder="e.g. 15" required />
                            </div>
                        </div>
                        <div class="field">
                            <label for="min_order_value">Minimum Order (৳)</label>
                            <div class="field-wrap">
                                <i class="fas fa-bangladeshi-taka-sign field-icon"></i>
                                <input type="number" id="min_order_value" name="min_order_value" step="0.01" placeholder="e.g. 200" required />
                            </div>
                        </div>
                        <div class="field">
                            <label for="expiry_date">Expiry Date</label>
                            <div class="field-wrap">
                                <i class="fas fa-calendar field-icon"></i>
                                <input type="date" id="expiry_date" name="expiry_date" required />
                            </div>
                        </div>
                    </div>
                    <button type="submit" name="add_coupon" class="btn-add">
                        <i class="fas fa-plus"></i> Publish Coupon
                    </button>
                </form>
            </div>
            <div class="section-divider"></div>
        </div>
        <?php endif; ?>

        <!-- COUPONS LIST -->
        <div class="offers-section-head">
            <div class="section-head" style="margin-bottom:0;">
                <div class="section-head-icon" style="background:rgba(255,184,48,0.1);border-color:rgba(255,184,48,0.2);">
                    <i class="fas fa-tag" style="color:var(--gold);"></i>
                </div>
                <div>
                    <div class="section-head-title">Available Offers</div>
                    <div class="section-head-sub">Apply at checkout for instant savings</div>
                </div>
            </div>
            <div class="offers-count"><?php echo count($coupons); ?> active coupon<?php echo count($coupons) !== 1 ? 's' : ''; ?></div>
        </div>

        <?php if (empty($coupons)): ?>
        <div class="empty-state">
            <div class="empty-icon"><i class="fas fa-tag"></i></div>
            <h3>No Offers Yet</h3>
            <p>Check back soon — new deals are on the way!</p>
        </div>

        <?php else: ?>
        <div class="offers-grid">
            <?php foreach ($coupons as $coupon): ?>
            <div class="offer-card">
                <div class="offer-card-top">
                    <div class="offer-code-badge"><?php echo htmlspecialchars($coupon['code']); ?></div>
                    <div class="offer-discount-pill"><?php echo htmlspecialchars($coupon['discount']); ?>% OFF</div>
                </div>
                <div class="offer-meta">
                    <div class="offer-meta-row">
                        <i class="fas fa-cart-shopping"></i>
                        Min. order: <strong>৳<?php echo htmlspecialchars($coupon['min_order_value']); ?></strong>
                    </div>
                    <div class="offer-meta-row">
                        <i class="fas fa-calendar-xmark"></i>
                        Expires: <strong><?php echo htmlspecialchars($coupon['expiry_date']); ?></strong>
                    </div>
                </div>
                <button class="offer-copy-btn" onclick="copyCoupon(this, '<?php echo htmlspecialchars($coupon['code']); ?>')">
                    <i class="fas fa-copy"></i> Copy Code
                </button>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div><!-- end .offers-main -->

    <!-- FOOTER -->
    <footer>
        <div class="footer-grid">
            <div>
                <a href="index.php" class="logo">TasteKart</a>
                <p class="footer-desc">Delivering joy, one meal at a time. Bringing you the best local flavors with fast, reliable service across Bangladesh.</p>
                <p class="footer-contact"><i class="fas fa-phone" style="margin-right:.4rem;"></i>+880 01792920637 &nbsp;|&nbsp; tastekart@gmail.com</p>
            </div>
            <div class="footer-col">
                <h4>Quick Links</h4>
                <a href="#">About Us</a>
                <a href="#">Contact</a>
                <a href="#">Terms &amp; Conditions</a>
                <a href="#">Privacy Policy</a>
            </div>
            <div class="footer-col">
                <h4>Follow Us</h4>
                <div class="social-row">
                    <a href="https://facebook.com" target="_blank" class="social-link"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com" target="_blank" class="social-link"><i class="fab fa-x-twitter"></i></a>
                    <a href="https://instagram.com" target="_blank" class="social-link"><i class="fab fa-instagram"></i></a>
                    <a href="https://youtube.com" target="_blank" class="social-link"><i class="fab fa-youtube"></i></a>
                </div>
                <div style="margin-top:1.5rem;">
                    <h4 style="margin-bottom:.75rem;">Pay With</h4>
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                        <span style="background:var(--bg3);border:1px solid var(--border);border-radius:6px;padding:.3rem .7rem;font-size:.75rem;color:var(--muted);">bKash</span>
                        <span style="background:var(--bg3);border:1px solid var(--border);border-radius:6px;padding:.3rem .7rem;font-size:.75rem;color:var(--muted);">Nagad</span>
                        <span style="background:var(--bg3);border:1px solid var(--border);border-radius:6px;padding:.3rem .7rem;font-size:.75rem;color:var(--muted);">Rocket</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <p>© 2025 TasteKart. All rights reserved.</p>
            <p>Designed by Tuhinuzzaman Tuhin</p>
        </div>
    </footer>

</div><!-- end .page-wrapper -->

<script>
    // Mobile nav
    const hamburger = document.getElementById('hamburger-btn');
    const overlay   = document.getElementById('mobile-nav-overlay');
    const drawer    = document.getElementById('mobile-nav-drawer');
    const closeBtn  = document.getElementById('mobile-nav-close');

    function openNav()  { hamburger.classList.add('open'); overlay.classList.add('open'); drawer.classList.add('open'); document.body.style.overflow = 'hidden'; }
    function closeNav() { hamburger.classList.remove('open'); overlay.classList.remove('open'); drawer.classList.remove('open'); document.body.style.overflow = ''; }
    hamburger.addEventListener('click', () => hamburger.classList.contains('open') ? closeNav() : openNav());
    overlay.addEventListener('click', closeNav);
    closeBtn.addEventListener('click', closeNav);

    // Copy coupon code
    function copyCoupon(btn, code) {
        navigator.clipboard.writeText(code).then(() => {
            btn.classList.add('copied');
            btn.innerHTML = '<i class="fas fa-circle-check"></i> Copied!';
            setTimeout(() => {
                btn.classList.remove('copied');
                btn.innerHTML = '<i class="fas fa-copy"></i> Copy Code';
            }, 2000);
        }).catch(() => {
            btn.innerHTML = '<i class="fas fa-copy"></i> ' + code;
        });
    }
</script>
</body>
</html>