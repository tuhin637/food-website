<?php
session_start();
include 'includes/db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Checkout.php session ID: " . session_id() . " at " . date('Y-m-d H:i:s'));

if (!isset($_SESSION['user_id'])) {
    error_log("User not logged in, redirecting to login.php");
    $_SESSION['error'] = 'Please log in to proceed to checkout.';
    header("Location: login.php");
    exit;
}

// Sync cart from POST if present
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_items'])) {
    $cart = json_decode($_POST['cart_items'], true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $_SESSION['cart'] = $cart;
        error_log("Cart synced to session from POST in checkout.php: " . json_encode($_SESSION['cart']));
    }
}

if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    $_SESSION['error'] = 'Your cart is empty. Please add items to proceed.';
    header("Location: index.php");
    exit;
}

$cart = $_SESSION['cart'];
try {
    foreach ($cart as &$item) {
        $stmt = $pdo->prepare("SELECT name, image FROM menu_items WHERE id = ?");
        $stmt->execute([$item['id']]);
        $menu_item = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($menu_item) {
            $item['name']  = $menu_item['name'];
            $item['image'] = $menu_item['image'];
        }
    }
} catch (PDOException $e) {
    error_log("Database error fetching cart items: " . $e->getMessage());
    $_SESSION['error'] = 'Error fetching cart items. Please try again.';
    header("Location: index.php");
    exit;
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delivery_address'])) {
    $delivery_address = trim($_POST['delivery_address'] ?? '');
    $coupon_code      = trim($_POST['coupon_code'] ?? '');
    $latitude         = trim($_POST['latitude'] ?? '');
    $longitude        = trim($_POST['longitude'] ?? '');

    if (empty($delivery_address)) {
        $error = 'Please enter a delivery address.';
    } elseif (!is_numeric($latitude) || !is_numeric($longitude) || $latitude == 0 || $longitude == 0) {
        $error = 'Please provide valid location coordinates.';
    } else {
        $total_amount       = array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $cart));
        $discount_percentage = 0;

        if ($coupon_code) {
            try {
                $stmt = $pdo->prepare("SELECT discount, min_order_value FROM coupons WHERE code = ? AND expiry_date >= CURDATE() AND min_order_value <= ?");
                $stmt->execute([$coupon_code, $total_amount]);
                $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($coupon && $total_amount >= $coupon['min_order_value']) {
                    $discount_percentage = $coupon['discount'];
                    $_SESSION['discount_percentage'] = $discount_percentage;
                    $_SESSION['promo_code'] = $coupon_code;
                    $success = 'Coupon applied! ' . $coupon['discount'] . '% discount added.';
                } else {
                    $error = 'Invalid or expired coupon code.';
                }
            } catch (PDOException $e) {
                error_log("Coupon query error: " . $e->getMessage());
                $error = 'Error applying coupon. Please try again.';
            }
        }

        if (!$error) {
            $_SESSION['delivery_address'] = $delivery_address;
            $_SESSION['latitude']         = $latitude;
            $_SESSION['longitude']        = $longitude;
            session_write_close();
            header("Location: payment.php");
            exit;
        }
    }
}

$subtotal        = array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $cart));
$item_count      = array_sum(array_column($cart, 'qty'));
$delivery_fee    = $subtotal >= 500 ? 0 : 50;
$total_display   = $subtotal + $delivery_fee;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="description" content="Complete your order on TasteKart. Enter delivery details and apply coupons."/>
    <title>TasteKart — Checkout</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,300;0,600;0,900;1,300;1,600&family=Plus+Jakarta+Sans:wght@300;400;500;600&display=swap" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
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
        *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
        html { scroll-behavior:smooth; }
        body {
            font-family:'Plus Jakarta Sans',sans-serif;
            background:var(--bg);
            color:var(--text);
            overflow-x:hidden;
            line-height:1.6;
            min-height:100vh;
        }
        ::selection { background:var(--fire); color:#fff; }
        ::-webkit-scrollbar { width:6px; }
        ::-webkit-scrollbar-track { background:var(--bg2); }
        ::-webkit-scrollbar-thumb { background:var(--surface); border-radius:3px; }

        /* ── HEADER ── */
        header {
            position:fixed; top:0; left:0; right:0; z-index:1000;
            padding:0 2.5rem; height:68px;
            display:flex; align-items:center; justify-content:space-between;
            background:rgba(14,14,15,0.85);
            backdrop-filter:blur(20px); -webkit-backdrop-filter:blur(20px);
            border-bottom:1px solid var(--border);
        }
        .logo {
            font-family:'Fraunces',serif; font-size:1.6rem; font-weight:900;
            letter-spacing:-0.5px; text-decoration:none;
            background:linear-gradient(135deg,var(--fire),var(--gold));
            -webkit-background-clip:text; -webkit-text-fill-color:transparent; background-clip:text;
        }
        nav { display:flex; align-items:center; gap:0.25rem; }
        nav a {
            color:var(--muted); text-decoration:none; font-size:0.88rem; font-weight:500;
            padding:0.45rem 0.9rem; border-radius:8px; transition:color .2s,background .2s;
        }
        nav a:hover { color:var(--text); background:var(--bg3); }

        /* ── HAMBURGER ── */
        .hamburger {
            display:none; flex-direction:column; justify-content:center; align-items:center;
            width:40px; height:40px; cursor:pointer;
            background:var(--bg3); border:1px solid var(--border2); border-radius:10px;
            gap:5px; z-index:1100; transition:background .2s; flex-shrink:0;
        }
        .hamburger:hover { background:var(--surface); }
        .hamburger span { display:block; width:20px; height:2px; background:var(--text); border-radius:2px; transition:all .3s ease; }
        .hamburger.open span:nth-child(1) { transform:translateY(7px) rotate(45deg); }
        .hamburger.open span:nth-child(2) { opacity:0; transform:scaleX(0); }
        .hamburger.open span:nth-child(3) { transform:translateY(-7px) rotate(-45deg); }

        .mobile-nav-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:1040; backdrop-filter:blur(2px); }
        .mobile-nav-overlay.open { display:block; }
        .mobile-nav-drawer {
            position:fixed; top:0; right:-100%; width:min(280px,80vw); height:100vh;
            background:var(--bg2); border-left:1px solid var(--border); z-index:1050;
            padding:80px 1.25rem 2rem; transition:right .32s cubic-bezier(.4,0,.2,1);
            overflow-y:auto; display:flex; flex-direction:column; gap:0.35rem;
        }
        .mobile-nav-drawer.open { right:0; }
        .mobile-nav-drawer a {
            display:flex; align-items:center; gap:0.65rem; width:100%; padding:0.75rem 1rem;
            background:transparent; border:none; border-radius:10px; color:var(--muted);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:0.95rem; font-weight:500;
            text-decoration:none; cursor:pointer; transition:all .18s;
        }
        .mobile-nav-drawer a:hover { background:var(--bg3); color:var(--text); }
        .mobile-nav-drawer .nav-divider { height:1px; background:var(--border); margin:.5rem 0; }
        .mobile-nav-close-btn {
            position:absolute; top:1.1rem; right:1.1rem;
            background:var(--bg3); border:1px solid var(--border); color:var(--muted);
            width:32px; height:32px; border-radius:8px; cursor:pointer; font-size:1rem;
            display:flex; align-items:center; justify-content:center; transition:all .2s;
        }
        .mobile-nav-close-btn:hover { color:var(--text); background:var(--surface); }

        /* ── PAGE ── */
        .page-wrap {
            max-width:1100px; margin:0 auto;
            padding:100px 2.5rem 4rem;
        }

        /* ── BREADCRUMB ── */
        .breadcrumb {
            display:flex; align-items:center; gap:0.5rem;
            font-size:0.8rem; color:var(--muted2); margin-bottom:2rem;
        }
        .breadcrumb a { color:var(--muted); text-decoration:none; transition:color .2s; }
        .breadcrumb a:hover { color:var(--text); }
        .breadcrumb i { font-size:0.7rem; }

        /* ── PAGE HEADER ── */
        .page-eyebrow {
            display:inline-flex; align-items:center; gap:0.5rem;
            background:rgba(255,77,28,0.1); border:1px solid rgba(255,77,28,0.2);
            color:var(--fire2); font-size:0.78rem; font-weight:600;
            padding:0.35rem 0.85rem; border-radius:50px; letter-spacing:.04em;
            text-transform:uppercase; margin-bottom:0.75rem;
        }
        .page-header { margin-bottom:2.5rem; }
        .page-header h1 {
            font-family:'Fraunces',serif; font-size:clamp(1.8rem,3.5vw,2.6rem);
            font-weight:900; letter-spacing:-1px; line-height:1.1;
        }
        .page-header p { color:var(--muted); font-size:0.92rem; margin-top:.5rem; }

        /* ── PROGRESS STEPS ── */
        .progress-steps {
            display:flex; align-items:center; gap:0; margin-bottom:2.5rem;
        }
        .step {
            display:flex; align-items:center; gap:0.6rem;
            flex:1; position:relative;
        }
        .step-num {
            width:32px; height:32px; border-radius:50%;
            display:flex; align-items:center; justify-content:center;
            font-size:0.8rem; font-weight:700; flex-shrink:0; z-index:1;
            border:2px solid var(--border);
            background:var(--bg3); color:var(--muted);
            transition:all .3s;
        }
        .step.active .step-num   { background:var(--fire); border-color:var(--fire); color:#fff; }
        .step.done .step-num     { background:var(--mint); border-color:var(--mint); color:#fff; }
        .step-label { font-size:0.8rem; font-weight:600; color:var(--muted); white-space:nowrap; }
        .step.active .step-label { color:var(--text); }
        .step.done .step-label   { color:var(--mint); }
        .step-line {
            flex:1; height:2px; background:var(--border);
            margin:0 0.5rem; border-radius:1px;
        }
        .step-line.done { background:var(--mint); }

        /* ── GRID ── */
        .checkout-grid {
            display:grid;
            grid-template-columns:1fr 380px;
            gap:1.5rem;
            align-items:start;
        }

        /* ── CARD ── */
        .card {
            background:var(--bg2); border:1px solid var(--border);
            border-radius:var(--r2); overflow:hidden;
        }
        .card-header {
            padding:1.25rem 1.5rem;
            border-bottom:1px solid var(--border);
            display:flex; align-items:center; gap:0.75rem;
        }
        .card-header-icon {
            width:36px; height:36px; border-radius:9px;
            display:flex; align-items:center; justify-content:center;
            font-size:0.95rem;
        }
        .chi-fire { background:rgba(255,77,28,.12); color:var(--fire2); }
        .chi-gold { background:rgba(255,184,48,.12); color:var(--gold); }
        .chi-mint { background:rgba(0,212,170,.12);  color:var(--mint); }
        .card-title {
            font-family:'Fraunces',serif; font-size:1.1rem; font-weight:700;
        }
        .card-subtitle { font-size:0.78rem; color:var(--muted); margin-top:0.1rem; }
        .card-body { padding:1.5rem; }

        /* ── ALERTS ── */
        .alert {
            padding:.85rem 1.1rem; border-radius:var(--r); font-size:.85rem; font-weight:500;
            margin-bottom:1.5rem; display:flex; align-items:center; gap:.6rem;
        }
        .alert-error   { background:rgba(255,80,80,.1);  border:1px solid rgba(255,80,80,.2);  color:#ff6b6b; }
        .alert-success { background:rgba(0,212,170,.1);  border:1px solid rgba(0,212,170,.2);  color:var(--mint); }

        /* ── CART ITEMS ── */
        .cart-item-row {
            display:flex; align-items:center; gap:1rem;
            padding:0.85rem 0; border-bottom:1px solid var(--border);
        }
        .cart-item-row:last-child { border-bottom:none; padding-bottom:0; }
        .cart-item-img {
            width:52px; height:52px; border-radius:10px;
            object-fit:cover; flex-shrink:0;
            background:var(--bg3); border:1px solid var(--border);
        }
        .cart-item-info { flex:1; min-width:0; }
        .cart-item-name {
            font-size:0.9rem; font-weight:600;
            white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
        }
        .cart-item-qty { font-size:0.78rem; color:var(--muted); margin-top:0.15rem; }
        .cart-item-price {
            font-family:'Fraunces',serif; font-size:0.95rem;
            font-weight:700; color:var(--gold); flex-shrink:0;
        }

        /* ── FORM ── */
        .form-group { margin-bottom:1.25rem; }
        .form-label {
            display:block; font-size:0.82rem; font-weight:600;
            color:var(--muted); margin-bottom:0.5rem;
            text-transform:uppercase; letter-spacing:.04em;
        }
        .form-input {
            width:100%; background:var(--bg3); border:1px solid var(--border);
            color:var(--text); font-family:'Plus Jakarta Sans',sans-serif; font-size:0.9rem;
            padding:0.75rem 1rem; border-radius:10px; outline:none;
            transition:border-color .2s, box-shadow .2s;
        }
        .form-input::placeholder { color:var(--muted2); }
        .form-input:focus { border-color:var(--fire); box-shadow:0 0 0 3px rgba(255,77,28,.08); }

        /* Address row with locate button */
        .input-with-btn { position:relative; }
        .input-with-btn .form-input { padding-right:9rem; }
        .locate-inline {
            position:absolute; right:6px; top:50%; transform:translateY(-50%);
            background:var(--bg2); border:1px solid var(--border2); color:var(--fire2);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:0.78rem; font-weight:600;
            padding:0.35rem 0.75rem; border-radius:7px; cursor:pointer;
            display:flex; align-items:center; gap:0.35rem; transition:all .2s; white-space:nowrap;
        }
        .locate-inline:hover { background:var(--surface); border-color:var(--fire2); }

        /* Coupon row */
        .coupon-row { display:flex; gap:0.6rem; }
        .coupon-row .form-input { flex:1; }
        .btn-apply {
            background:var(--bg3); border:1px solid var(--border2); color:var(--text);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:0.85rem; font-weight:600;
            padding:0 1.1rem; border-radius:10px; cursor:pointer; transition:all .2s;
            white-space:nowrap; flex-shrink:0;
        }
        .btn-apply:hover { background:var(--mint); border-color:var(--mint); color:#0E0E0F; }

        /* ── ORDER SUMMARY ── */
        .summary-row {
            display:flex; justify-content:space-between; align-items:center;
            font-size:0.88rem; padding:0.55rem 0;
        }
        .summary-row .lbl { color:var(--muted); }
        .summary-row .val { font-weight:600; }
        .summary-row.total {
            border-top:1px solid var(--border); margin-top:0.5rem; padding-top:1rem;
        }
        .summary-row.total .lbl { font-size:0.9rem; font-weight:700; color:var(--text); }
        .summary-row.total .val {
            font-family:'Fraunces',serif; font-size:1.4rem; font-weight:900; color:var(--gold);
        }
        .free-delivery-tag {
            display:inline-block; background:rgba(0,212,170,.1); border:1px solid rgba(0,212,170,.2);
            color:var(--mint); font-size:0.7rem; font-weight:700; padding:.2rem .5rem;
            border-radius:5px; text-transform:uppercase; letter-spacing:.04em; margin-left:.4rem;
        }

        /* ── PROCEED BUTTON ── */
        .btn-proceed {
            width:100%; margin-top:1.5rem;
            background:linear-gradient(135deg,var(--fire),var(--fire2));
            color:#fff; border:none; padding:1rem;
            border-radius:12px; font-family:'Plus Jakarta Sans',sans-serif;
            font-size:1rem; font-weight:700; cursor:pointer;
            transition:all .25s; display:flex; align-items:center; justify-content:center; gap:0.5rem;
        }
        .btn-proceed:hover { opacity:.9; transform:translateY(-1px); box-shadow:0 10px 30px rgba(255,77,28,.35); }
        .btn-proceed:disabled { opacity:.5; cursor:not-allowed; transform:none; box-shadow:none; }

        /* Secure badge */
        .secure-badge {
            display:flex; align-items:center; justify-content:center; gap:.4rem;
            margin-top:0.85rem; font-size:0.75rem; color:var(--muted2);
        }
        .secure-badge i { color:var(--mint); }

        /* Back link */
        .back-link {
            display:inline-flex; align-items:center; gap:0.4rem;
            color:var(--muted); font-size:0.85rem; text-decoration:none;
            transition:color .2s; margin-bottom:1.5rem;
        }
        .back-link:hover { color:var(--text); }

        /* ── FOOTER ── */
        footer { background:var(--bg2); border-top:1px solid var(--border); padding:3.5rem 2.5rem 2rem; }
        .footer-inner { max-width:1100px; margin:0 auto; }
        .footer-grid { display:grid; grid-template-columns:2fr 1fr 1fr; gap:3rem; margin-bottom:2.5rem; }
        .footer-desc { font-size:.88rem; color:var(--muted); line-height:1.7; margin:1rem 0; }
        .footer-contact { font-size:.82rem; color:var(--muted2); }
        .footer-col h4 { font-size:.78rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:var(--muted); margin-bottom:1rem; }
        .footer-col a { display:block; color:var(--muted); text-decoration:none; font-size:.88rem; padding:.3rem 0; transition:color .2s; }
        .footer-col a:hover { color:var(--text); }
        .social-row { display:flex; gap:.6rem; margin-top:.25rem; }
        .social-link { width:36px; height:36px; background:var(--bg3); border:1px solid var(--border); color:var(--muted); border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:.9rem; text-decoration:none; transition:all .2s; }
        .social-link:hover { color:var(--text); border-color:var(--border2); background:var(--surface); }
        .footer-bottom { border-top:1px solid var(--border); padding-top:1.5rem; display:flex; align-items:center; justify-content:space-between; }
        .footer-bottom p { font-size:.8rem; color:var(--muted2); }

        /* ── TOAST ── */
        .toast {
            position:fixed; bottom:2rem; right:2rem;
            background:var(--surface); border:1px solid var(--border2); color:var(--text);
            padding:.75rem 1.25rem; border-radius:12px; font-size:.9rem; font-weight:500;
            z-index:3000; transform:translateY(100px); opacity:0;
            transition:all .3s cubic-bezier(.4,0,.2,1); display:flex; align-items:center; gap:.5rem;
        }
        .toast.show { transform:translateY(0); opacity:1; }

        /* ── ANIMATIONS ── */
        @keyframes fadeUp { from{opacity:0;transform:translateY(16px)} to{opacity:1;transform:translateY(0)} }
        .fade-up   { animation:fadeUp .45s ease both; }
        .fade-up-1 { animation-delay:.05s; }
        .fade-up-2 { animation-delay:.12s; }
        .fade-up-3 { animation-delay:.18s; }

        /* ── RESPONSIVE ── */
        @media (max-width:900px) {
            header { padding:0 1.25rem; }
            .page-wrap { padding:88px 1.25rem 3rem; }
            nav { display:none; }
            .hamburger { display:flex; }
            .checkout-grid { grid-template-columns:1fr; }
            .order-summary-col { order:-1; }
            footer { padding:2.5rem 1.25rem 1.5rem; }
            .footer-grid { grid-template-columns:1fr 1fr; }
        }
        @media (max-width:580px) {
            .progress-steps { gap:0; }
            .step-label { display:none; }
            .step-num { width:28px; height:28px; font-size:.75rem; }
            .input-with-btn .form-input { padding-right:1rem; }
            .locate-inline { position:static; transform:none; width:100%; justify-content:center; margin-top:.5rem; padding:.6rem 1rem; border-radius:9px; }
            .input-with-btn { display:flex; flex-direction:column; }
            .footer-grid { grid-template-columns:1fr; gap:2rem; }
            .footer-bottom { flex-direction:column; gap:.5rem; text-align:center; }
            .coupon-row { flex-direction:column; }
            .btn-apply { padding:.75rem 1rem; text-align:center; }
        }
        @media (min-width:901px) {
            .hamburger { display:none !important; }
            .mobile-nav-overlay, .mobile-nav-drawer { display:none !important; }
        }
    </style>
</head>
<body>

<!-- ─── HEADER ─── -->
<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php"><i class="fas fa-house" style="margin-right:.3rem;font-size:.8rem;"></i>Home</a>
        <a href="order_history.php">Orders</a>
        <a href="profile.php">Profile</a>
        <a href="logout.php">Logout</a>
    </nav>
    <button class="hamburger" id="hamburger-btn" aria-label="Menu" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
</header>

<!-- ─── MOBILE NAV ─── -->
<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer">
    <button class="mobile-nav-close-btn" id="mobile-nav-close">✕</button>
    <a href="index.php"><i class="fas fa-house" style="color:var(--fire2);width:16px;"></i> Home</a>
    <a href="order_history.php"><i class="fas fa-clock-rotate-left" style="color:var(--mint);width:16px;"></i> My Orders</a>
    <div class="nav-divider"></div>
    <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
    <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
</div>

<!-- ─── MAIN ─── -->
<main class="page-wrap">

    <!-- Breadcrumb -->
    <div class="breadcrumb fade-up">
        <a href="index.php">Home</a>
        <i class="fas fa-chevron-right"></i>
        <span>Checkout</span>
    </div>

    <!-- Page Header -->
    <div class="page-header fade-up">
        <div class="page-eyebrow"><i class="fas fa-bag-shopping"></i> Order Summary</div>
        <h1>Checkout</h1>
        <p>Review your items and enter delivery details below.</p>
    </div>

    <!-- Progress Steps -->
    <div class="progress-steps fade-up fade-up-1">
        <div class="step done">
            <div class="step-num"><i class="fas fa-check" style="font-size:.7rem;"></i></div>
            <span class="step-label">Cart</span>
        </div>
        <div class="step-line done"></div>
        <div class="step active">
            <div class="step-num">2</div>
            <span class="step-label">Checkout</span>
        </div>
        <div class="step-line"></div>
        <div class="step">
            <div class="step-num">3</div>
            <span class="step-label">Payment</span>
        </div>
        <div class="step-line"></div>
        <div class="step">
            <div class="step-num">4</div>
            <span class="step-label">Confirm</span>
        </div>
    </div>

    <!-- Alerts -->
    <?php if ($error): ?>
        <div class="alert alert-error fade-up"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success fade-up"><i class="fas fa-circle-check"></i> <?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <!-- Two column grid -->
    <div class="checkout-grid">

        <!-- LEFT — Delivery form -->
        <div class="fade-up fade-up-2">

            <!-- Cart Items Card -->
            <div class="card" style="margin-bottom:1.25rem;">
                <div class="card-header">
                    <div class="card-header-icon chi-fire"><i class="fas fa-bag-shopping"></i></div>
                    <div>
                        <div class="card-title">Your Items</div>
                        <div class="card-subtitle"><?php echo $item_count; ?> item<?php echo $item_count !== 1 ? 's' : ''; ?> in cart</div>
                    </div>
                </div>
                <div class="card-body">
                    <?php foreach ($cart as $item):
                        $imgSrc = !empty($item['image']) ? htmlspecialchars($item['image']) : 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=200&auto=format&fit=crop';
                    ?>
                    <div class="cart-item-row">
                        <img class="cart-item-img"
                             src="<?php echo $imgSrc; ?>"
                             alt="<?php echo htmlspecialchars($item['name'] ?? 'Item'); ?>"
                             onerror="this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=200&auto=format&fit=crop'"/>
                        <div class="cart-item-info">
                            <div class="cart-item-name"><?php echo htmlspecialchars($item['name'] ?? 'Item'); ?></div>
                            <div class="cart-item-qty">Qty: <?php echo (int)$item['qty']; ?> &times; ৳<?php echo number_format($item['price'], 2); ?></div>
                        </div>
                        <div class="cart-item-price">৳<?php echo number_format($item['price'] * $item['qty'], 2); ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Delivery Details Card -->
            <div class="card">
                <div class="card-header">
                    <div class="card-header-icon chi-mint"><i class="fas fa-location-dot"></i></div>
                    <div>
                        <div class="card-title">Delivery Details</div>
                        <div class="card-subtitle">Tell us where to deliver your order</div>
                    </div>
                </div>
                <div class="card-body">
                    <form method="POST" action="checkout.php" id="checkout-form">

                        <div class="form-group">
                            <label class="form-label" for="delivery_address">
                                <i class="fas fa-map-marker-alt" style="color:var(--fire2);margin-right:.3rem;"></i>
                                Delivery Address
                            </label>
                            <div class="input-with-btn">
                                <input type="text" class="form-input" id="delivery_address" name="delivery_address"
                                       placeholder="Enter your full address…" required
                                       value="<?php echo isset($_SESSION['delivery_address']) ? htmlspecialchars($_SESSION['delivery_address']) : ''; ?>"/>
                                <button type="button" class="locate-inline" id="locate-me-btn">
                                    <i class="fas fa-location-crosshairs"></i> Locate Me
                                </button>
                            </div>
                        </div>

                        <input type="hidden" id="latitude"  name="latitude"  value="<?php echo isset($_SESSION['latitude'])  ? htmlspecialchars($_SESSION['latitude'])  : 0; ?>"/>
                        <input type="hidden" id="longitude" name="longitude" value="<?php echo isset($_SESSION['longitude']) ? htmlspecialchars($_SESSION['longitude']) : 0; ?>"/>

                        <div class="form-group">
                            <label class="form-label" for="coupon_code">
                                <i class="fas fa-tag" style="color:var(--gold);margin-right:.3rem;"></i>
                                Coupon Code <span style="font-weight:400;text-transform:none;color:var(--muted2);">(optional)</span>
                            </label>
                            <div class="coupon-row">
                                <input type="text" class="form-input" id="coupon_code" name="coupon_code"
                                       placeholder="Enter promo code…"
                                       value="<?php echo isset($_SESSION['promo_code']) ? htmlspecialchars($_SESSION['promo_code']) : ''; ?>"/>
                                <button type="submit" name="apply_coupon" class="btn-apply">Apply</button>
                            </div>
                        </div>

                        <!-- Proceed button shown inside form on mobile via sticky footer, here for desktop -->
                        <button type="submit" id="proceed-payment-btn" class="btn-proceed">
                            <i class="fas fa-lock"></i> Proceed to Payment
                        </button>
                        <div class="secure-badge">
                            <i class="fas fa-shield-halved"></i> Secured with 256-bit SSL encryption
                        </div>

                    </form>
                </div>
            </div>
        </div><!-- /left -->

        <!-- RIGHT — Order Summary -->
        <div class="order-summary-col fade-up fade-up-3">
            <div class="card" style="position:sticky;top:88px;">
                <div class="card-header">
                    <div class="card-header-icon chi-gold"><i class="fas fa-receipt"></i></div>
                    <div>
                        <div class="card-title">Order Summary</div>
                        <div class="card-subtitle"><?php echo $item_count; ?> item<?php echo $item_count !== 1 ? 's' : ''; ?></div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="summary-row">
                        <span class="lbl">Subtotal</span>
                        <span class="val">৳<?php echo number_format($subtotal, 2); ?></span>
                    </div>
                    <div class="summary-row">
                        <span class="lbl">Delivery fee</span>
                        <span class="val">
                            <?php if ($delivery_fee == 0): ?>
                                <span style="text-decoration:line-through;color:var(--muted2);margin-right:.3rem;">৳50.00</span>
                                <span class="free-delivery-tag">Free</span>
                            <?php else: ?>
                                ৳<?php echo number_format($delivery_fee, 2); ?>
                            <?php endif; ?>
                        </span>
                    </div>
                    <?php if (isset($_SESSION['discount_percentage']) && $_SESSION['discount_percentage'] > 0): ?>
                    <div class="summary-row">
                        <span class="lbl" style="color:var(--mint);">Coupon discount</span>
                        <span class="val" style="color:var(--mint);">−<?php echo $_SESSION['discount_percentage']; ?>%</span>
                    </div>
                    <?php endif; ?>
                    <div class="summary-row total">
                        <span class="lbl">Total</span>
                        <span class="val">৳<?php echo number_format($total_display, 2); ?></span>
                    </div>

                    <?php if ($subtotal < 500): ?>
                    <div style="margin-top:1rem;background:rgba(255,184,48,.06);border:1px solid rgba(255,184,48,.15);border-radius:10px;padding:.75rem 1rem;font-size:.78rem;color:var(--muted);">
                        <i class="fas fa-truck" style="color:var(--gold);margin-right:.4rem;"></i>
                        Add <strong style="color:var(--gold);">৳<?php echo number_format(500 - $subtotal, 2); ?></strong> more for free delivery!
                    </div>
                    <?php else: ?>
                    <div style="margin-top:1rem;background:rgba(0,212,170,.06);border:1px solid rgba(0,212,170,.15);border-radius:10px;padding:.75rem 1rem;font-size:.78rem;color:var(--mint);">
                        <i class="fas fa-check-circle" style="margin-right:.4rem;"></i>
                        You've unlocked <strong>free delivery</strong>! 🎉
                    </div>
                    <?php endif; ?>

                    <!-- Payment methods -->
                    <div style="margin-top:1.5rem;padding-top:1.25rem;border-top:1px solid var(--border);">
                        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);margin-bottom:.75rem;">We Accept</div>
                        <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                            <span style="background:var(--bg3);border:1px solid var(--border);border-radius:7px;padding:.3rem .75rem;font-size:.78rem;color:var(--muted);font-weight:600;">bKash</span>
                            <span style="background:var(--bg3);border:1px solid var(--border);border-radius:7px;padding:.3rem .75rem;font-size:.78rem;color:var(--muted);font-weight:600;">Nagad</span>
                            <span style="background:var(--bg3);border:1px solid var(--border);border-radius:7px;padding:.3rem .75rem;font-size:.78rem;color:var(--muted);font-weight:600;">Rocket</span>
                            <span style="background:var(--bg3);border:1px solid var(--border);border-radius:7px;padding:.3rem .75rem;font-size:.78rem;color:var(--muted);font-weight:600;">Cash</span>
                        </div>
                    </div>
                </div>
            </div>
        </div><!-- /right -->

    </div><!-- /grid -->

</main>

<!-- TOAST -->
<div class="toast" id="toast"></div>

<!-- ─── FOOTER ─── -->
<footer>
    <div class="footer-inner">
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
                    <a href="https://facebook.com"  target="_blank" class="social-link"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://twitter.com"   target="_blank" class="social-link"><i class="fab fa-x-twitter"></i></a>
                    <a href="https://instagram.com" target="_blank" class="social-link"><i class="fab fa-instagram"></i></a>
                    <a href="https://youtube.com"   target="_blank" class="social-link"><i class="fab fa-youtube"></i></a>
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
    </div>
</footer>

<script>
    /* ── TOAST ── */
    function showToast(msg, icon='✅') {
        const t = document.getElementById('toast');
        t.innerHTML = icon + ' ' + msg;
        t.classList.add('show');
        setTimeout(() => t.classList.remove('show'), 2800);
    }

    /* ── LOCATE ME ── */
    const locateBtn      = document.getElementById('locate-me-btn');
    const addressInput   = document.getElementById('delivery_address');
    const latInput       = document.getElementById('latitude');
    const lonInput       = document.getElementById('longitude');
    const proceedBtn     = document.getElementById('proceed-payment-btn');

    function doLocate() {
        if (!navigator.geolocation) { showToast('Geolocation not supported', '⚠️'); return; }
        locateBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Locating…';
        locateBtn.disabled  = true;

        navigator.geolocation.getCurrentPosition(pos => {
            const lat = pos.coords.latitude;
            const lon = pos.coords.longitude;
            fetch('set_location.php', {
                method:'POST',
                headers:{'Content-Type':'application/x-www-form-urlencoded'},
                body:`lat=${lat}&lon=${lon}`
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    addressInput.value = data.address;
                    latInput.value     = lat;
                    lonInput.value     = lon;
                    showToast('Location detected!', '📍');
                } else {
                    showToast(data.message || 'Location failed', '⚠️');
                }
            })
            .catch(() => showToast('Could not fetch address', '⚠️'))
            .finally(() => {
                locateBtn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Locate Me';
                locateBtn.disabled  = false;
            });
        }, err => {
            showToast('Location access denied: ' + err.message, '⚠️');
            locateBtn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Locate Me';
            locateBtn.disabled  = false;
        }, { enableHighAccuracy:true, timeout:15000 });
    }

    if (locateBtn) locateBtn.addEventListener('click', doLocate);

    /* ── AUTO-PROMPT LOCATION if coords missing ── */
    window.addEventListener('load', () => {
        if ((latInput && latInput.value == 0) || (lonInput && lonInput.value == 0)) {
            if (navigator.geolocation) {
                setTimeout(() => {
                    showToast('Tap "Locate Me" to auto-fill your address 📍', 'ℹ️');
                }, 800);
            }
        }
    });

    /* ── FORM VALIDATION ── */
    const form = document.getElementById('checkout-form');
    if (form) {
        form.addEventListener('submit', function(e) {
            const addr = addressInput ? addressInput.value.trim() : '';
            const lat  = latInput  ? parseFloat(latInput.value)  : 0;
            const lon  = lonInput  ? parseFloat(lonInput.value)  : 0;

            if (!addr) {
                e.preventDefault();
                addressInput.focus();
                showToast('Please enter a delivery address', '⚠️');
                return;
            }
            if (!lat || !lon || lat == 0 || lon == 0) {
                e.preventDefault();
                showToast('Please use "Locate Me" to set your coordinates', '📍');
                return;
            }

            if (proceedBtn) {
                proceedBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing…';
                proceedBtn.disabled  = true;
            }
        });
    }

    /* ── MOBILE NAV ── */
    const hamburgerBtn  = document.getElementById('hamburger-btn');
    const mobileDrawer  = document.getElementById('mobile-nav-drawer');
    const mobileOverlay = document.getElementById('mobile-nav-overlay');
    const mobileClose   = document.getElementById('mobile-nav-close');
    function openMobileNav()  { hamburgerBtn.classList.add('open'); mobileDrawer.classList.add('open'); mobileOverlay.classList.add('open'); document.body.style.overflow='hidden'; hamburgerBtn.setAttribute('aria-expanded','true'); }
    function closeMobileNav() { hamburgerBtn.classList.remove('open'); mobileDrawer.classList.remove('open'); mobileOverlay.classList.remove('open'); document.body.style.overflow=''; hamburgerBtn.setAttribute('aria-expanded','false'); }
    if (hamburgerBtn)  hamburgerBtn.addEventListener('click',  () => mobileDrawer.classList.contains('open') ? closeMobileNav() : openMobileNav());
    if (mobileOverlay) mobileOverlay.addEventListener('click', closeMobileNav);
    if (mobileClose)   mobileClose.addEventListener('click',   closeMobileNav);
    document.addEventListener('keydown', e => { if (e.key==='Escape') closeMobileNav(); });

    /* ── AUTO DISMISS ALERTS ── */
    document.querySelectorAll('.alert').forEach(el => {
        setTimeout(() => { el.style.transition='all .4s'; el.style.opacity='0'; el.style.transform='translateY(-8px)'; setTimeout(() => el.remove(), 400); }, 4500);
    });
</script>
</body>
</html>