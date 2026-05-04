<?php
session_start();
include 'includes/db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering review.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", order_id: " . ($_GET['order_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || !isset($_GET['order_id'])) {
    error_log("Unauthorized access or missing order_id in review.php");
    $_SESSION['error'] = 'Please log in and select an order to review.';
    header("Location: index.php");
    exit;
}

$order_id = (int)$_GET['order_id'];
$user_id  = (int)$_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("SELECT o.*, u.name as restaurant_name FROM orders o JOIN users u ON o.restaurant_id = u.id WHERE o.id = ? AND o.user_id = ?");
    $stmt->execute([$order_id, $user_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        $_SESSION['error'] = 'Order not found or you are not authorized to review it.';
        header("Location: order_history.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['error'] = 'Error fetching order details. Please try again later.';
    header("Location: order_history.php");
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id FROM reviews WHERE order_id = ? AND user_id = ?");
    $stmt->execute([$order_id, $user_id]);
    if ($stmt->fetch()) {
        $_SESSION['error'] = 'You have already submitted a review for this order.';
        header("Location: order_history.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['error'] = 'Error fetching reviews. Please try again later.';
    header("Location: order_history.php");
    exit;
}

// Fetch existing restaurant reviews
$restaurantReviews = [];
try {
    $stmt = $pdo->prepare("SELECT r.*, u.name as reviewer_name FROM reviews r JOIN users u ON r.user_id = u.id WHERE r.restaurant_id = ? ORDER BY r.created_at DESC LIMIT 10");
    $stmt->execute([$order['restaurant_id']]);
    $restaurantReviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $restaurantReviews = []; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating  = isset($_POST['rating']) ? (int)$_POST['rating'] : 0;
    $comment = isset($_POST['comment']) ? trim($_POST['comment']) : '';

    if ($rating < 1 || $rating > 5) {
        $_SESSION['error'] = 'Rating must be between 1 and 5.';
        header("Location: review.php?order_id=" . $order_id);
        exit;
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO reviews (order_id, user_id, restaurant_id, rating, comment, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->execute([$order_id, $user_id, $order['restaurant_id'], $rating, $comment]);
        $_SESSION['success'] = 'Review submitted successfully. Thank you!';
        header("Location: order_history.php");
        exit;
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Error submitting review. Please try again.';
        header("Location: review.php?order_id=" . $order_id);
        exit;
    }
}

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
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="description" content="Leave a review for your TasteKart order."/>
    <title>Review Order #<?php echo $order_id; ?> — TasteKart</title>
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
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            overflow-x: hidden;
            line-height: 1.6;
        }
        ::selection { background: var(--fire); color:#fff; }
        ::-webkit-scrollbar { width:6px; }
        ::-webkit-scrollbar-track { background: var(--bg2); }
        ::-webkit-scrollbar-thumb { background: var(--surface); border-radius:3px; }

        /* ── HEADER ── */
        header {
            position: fixed; top:0; left:0; right:0; z-index:1000;
            padding: 0 2.5rem; height:68px;
            display:flex; align-items:center; justify-content:space-between;
            background: rgba(14,14,15,0.85);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
        }
        .logo {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem; font-weight:900;
            letter-spacing: -0.5px; text-decoration:none;
            background: linear-gradient(135deg, var(--fire), var(--gold));
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        nav { display:flex; align-items:center; gap:0.25rem; }
        nav a {
            color: var(--muted); text-decoration:none;
            font-size:0.88rem; font-weight:500;
            padding: 0.45rem 0.9rem; border-radius:8px;
            transition: color 0.2s, background 0.2s;
        }
        nav a:hover, nav a.active { color: var(--text); background: var(--bg3); }
        .nav-auth { display:flex; align-items:center; gap:0.5rem; margin-left:0.5rem; }
        .btn-login {
            background:transparent; color:var(--text);
            border: 1px solid var(--border2);
            padding: 0.45rem 1.1rem; border-radius:8px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size:0.88rem; font-weight:500; cursor:pointer; transition:all 0.2s;
        }
        .btn-login:hover { background: var(--surface); }
        .btn-register {
            background: var(--fire); color:#fff; border:none;
            padding: 0.45rem 1.2rem; border-radius:8px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size:0.88rem; font-weight:600; cursor:pointer; transition:all 0.2s;
        }
        .btn-register:hover { background: var(--fire2); transform:translateY(-1px); }

        /* Hamburger */
        .hamburger {
            display:none; flex-direction:column; justify-content:center; align-items:center;
            width:40px; height:40px; cursor:pointer;
            background: var(--bg3); border: 1px solid var(--border2);
            border-radius:10px; gap:5px; z-index:1100;
            transition: background 0.2s; flex-shrink:0;
        }
        .hamburger:hover { background: var(--surface); }
        .hamburger span {
            display:block; width:20px; height:2px;
            background: var(--text); border-radius:2px; transition:all 0.3s ease;
        }
        .hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .hamburger.open span:nth-child(2) { opacity:0; transform:scaleX(0); }
        .hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }
        .mobile-nav-overlay {
            display:none; position:fixed; inset:0;
            background: rgba(0,0,0,0.6); z-index:1040; backdrop-filter:blur(2px);
        }
        .mobile-nav-overlay.open { display:block; }
        .mobile-nav-drawer {
            position:fixed; top:0; right:-100%;
            width: min(280px, 80vw); height:100vh;
            background: var(--bg2); border-left: 1px solid var(--border);
            z-index:1050; padding: 80px 1.25rem 2rem;
            transition: right 0.32s cubic-bezier(0.4,0,0.2,1);
            overflow-y:auto; display:flex; flex-direction:column; gap:0.35rem;
        }
        .mobile-nav-drawer.open { right:0; }
        .mobile-nav-drawer a, .mobile-nav-drawer button {
            display:flex; align-items:center; gap:0.65rem;
            width:100%; padding: 0.75rem 1rem;
            background:transparent; border:none; border-radius:10px;
            color: var(--muted); font-family: 'Plus Jakarta Sans', sans-serif;
            font-size:0.95rem; font-weight:500;
            text-decoration:none; cursor:pointer; transition:all 0.18s; text-align:left;
        }
        .mobile-nav-drawer a:hover, .mobile-nav-drawer button:hover { background: var(--bg3); color: var(--text); }
        .mobile-nav-drawer .nav-divider { height:1px; background: var(--border); margin:0.5rem 0; }
        .mobile-nav-drawer .nav-cta { background: var(--fire); color:#fff; padding: 0.8rem 1rem; border-radius:10px; font-weight:600; margin-top:0.5rem; }
        .mobile-nav-drawer .nav-cta:hover { background: var(--fire2); }
        .mobile-nav-close-btn {
            position:absolute; top:1.1rem; right:1.1rem;
            background: var(--bg3); border: 1px solid var(--border);
            color: var(--muted); width:32px; height:32px;
            border-radius:8px; cursor:pointer; font-size:1rem;
            display:flex; align-items:center; justify-content:center; transition:all 0.2s;
        }
        .mobile-nav-close-btn:hover { color: var(--text); background: var(--surface); }

        /* ── PAGE ── */
        .page-wrap {
            min-height: 100vh;
            padding: 88px 2.5rem 4rem;
            max-width: 1100px;
            margin: 0 auto;
        }

        .breadcrumb {
            display:flex; align-items:center; gap:0.5rem;
            font-size:0.8rem; color: var(--muted2); margin-bottom:2rem;
        }
        .breadcrumb a { color: var(--muted); text-decoration:none; transition:color 0.2s; }
        .breadcrumb a:hover { color: var(--text); }
        .breadcrumb i { font-size:0.65rem; }

        .page-title-block { margin-bottom:2.5rem; animation: fadeUp 0.5s ease both; }
        .page-title-badge {
            display:inline-flex; align-items:center; gap:0.5rem;
            background: rgba(255,77,28,0.12);
            border: 1px solid rgba(255,77,28,0.25);
            color: var(--fire2); font-size:0.78rem; font-weight:600;
            padding: 0.35rem 0.85rem; border-radius:50px;
            margin-bottom:0.9rem; letter-spacing:0.03em;
        }
        .page-title-badge .dot { width:6px; height:6px; background: var(--fire); border-radius:50%; animation: pulse 2s infinite; }
        .page-title-block h1 {
            font-family: 'Fraunces', serif;
            font-size: clamp(2rem, 4vw, 3rem);
            font-weight:900; letter-spacing:-1px; line-height:1.1;
        }
        .page-title-block h1 em { font-style:italic; font-weight:300; color: var(--gold); }
        .page-title-block p { font-size:0.95rem; color: var(--muted); margin-top:0.5rem; }

        .alert {
            display:flex; align-items:center; gap:0.75rem;
            padding: 0.85rem 1.1rem; border-radius: var(--r);
            font-size:0.88rem; font-weight:500; margin-bottom:1.5rem;
            animation: fadeUp 0.4s ease both;
        }
        .alert-error  { background: rgba(255,80,80,0.1);  border: 1px solid rgba(255,80,80,0.25); color: #ff8080; }
        .alert-success{ background: rgba(0,212,170,0.1);  border: 1px solid rgba(0,212,170,0.25); color: var(--mint); }

        /* Order info */
        .order-info-card {
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2); padding:1.5rem;
            margin-bottom:1.75rem;
            animation: fadeUp 0.5s 0.1s ease both;
        }
        .order-info-card .card-label {
            font-size:0.72rem; font-weight:700;
            text-transform:uppercase; letter-spacing:0.08em;
            color: var(--muted2); margin-bottom:1rem;
        }
        .order-meta-row {
            display:flex; align-items:center; gap:0.75rem;
            padding: 0.6rem 0; border-bottom: 1px solid var(--border);
        }
        .order-meta-row:last-child { border-bottom:none; padding-bottom:0; }
        .icon-wrap {
            width:32px; height:32px;
            background: var(--bg3); border: 1px solid var(--border);
            border-radius:8px; display:flex; align-items:center; justify-content:center;
            font-size:0.85rem; color: var(--fire2); flex-shrink:0;
        }
        .meta-lbl { font-size:0.72rem; color: var(--muted2); }
        .meta-val  { font-size:0.9rem; font-weight:600; color: var(--text); }

        /* Layout */
        .review-layout {
            display:grid; grid-template-columns: 1fr 360px;
            gap:1.75rem; align-items:start;
        }

        /* Form card */
        .review-form-card {
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2); padding:2rem;
            animation: fadeUp 0.5s 0.15s ease both;
        }
        .form-title {
            font-family: 'Fraunces', serif; font-size:1.4rem; font-weight:700;
            margin-bottom:1.75rem; display:flex; align-items:center; gap:0.6rem;
        }
        .form-title i { color: var(--gold); }

        /* Stars */
        .star-rating-group { margin-bottom:1.5rem; }
        .star-rating-label {
            font-size:0.78rem; font-weight:600; color: var(--muted);
            text-transform:uppercase; letter-spacing:0.07em; margin-bottom:0.75rem;
        }
        .stars-wrapper { display:flex; gap:0.3rem; margin-bottom:0.5rem; }
        .star-btn {
            background:none; border:none; cursor:pointer;
            font-size:2rem; color: var(--muted2);
            transition: color 0.15s, transform 0.15s; padding:0;
            line-height:1;
        }
        .star-btn:hover { transform:scale(1.2); }
        .star-btn.hovered, .star-btn.selected { color: var(--gold); }
        .star-hint { font-size:0.82rem; color: var(--muted2); min-height:1.4em; transition:color 0.2s; }
        .star-hint.visible { color: var(--gold2); font-weight:600; }
        #rating { display:none; }

        /* Textarea */
        .form-group { margin-bottom:1.5rem; }
        .form-group label {
            display:block; font-size:0.78rem; font-weight:600;
            color: var(--muted); text-transform:uppercase;
            letter-spacing:0.07em; margin-bottom:0.65rem;
        }
        .form-group textarea {
            width:100%; background: var(--bg3);
            border: 1px solid var(--border); border-radius: var(--r);
            color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size:0.92rem; line-height:1.6;
            padding: 0.9rem 1.1rem; resize:vertical; min-height:120px;
            transition: border-color 0.2s, box-shadow 0.2s; outline:none;
        }
        .form-group textarea::placeholder { color: var(--muted2); }
        .form-group textarea:focus {
            border-color: var(--border2);
            box-shadow: 0 0 0 3px rgba(255,77,28,0.08);
        }
        .char-count { font-size:0.72rem; color: var(--muted2); text-align:right; margin-top:0.35rem; }

        .btn-submit {
            width:100%;
            background: linear-gradient(135deg, var(--fire), var(--fire2));
            color:#fff; border:none; padding: 0.9rem;
            border-radius:12px; font-family: 'Plus Jakarta Sans', sans-serif;
            font-size:0.95rem; font-weight:700; cursor:pointer;
            transition:all 0.25s;
            display:flex; align-items:center; justify-content:center; gap:0.5rem;
        }
        .btn-submit:hover { opacity:0.9; transform:translateY(-2px); box-shadow:0 10px 28px rgba(255,77,28,0.35); }
        .btn-submit:active { transform:translateY(0); }
        .btn-submit:disabled { opacity:0.4; cursor:not-allowed; transform:none; box-shadow:none; }

        /* Reviews panel */
        .reviews-panel {
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2); padding:1.75rem;
            animation: fadeUp 0.5s 0.25s ease both;
            position:sticky; top:88px; max-height: calc(100vh - 108px);
            overflow-y:auto;
        }
        .reviews-panel::-webkit-scrollbar { width:4px; }
        .reviews-panel::-webkit-scrollbar-thumb { background: var(--surface); border-radius:2px; }
        .panel-title {
            font-family: 'Fraunces', serif; font-size:1.1rem; font-weight:700;
            margin-bottom:0.25rem; display:flex; align-items:center; gap:0.5rem;
        }
        .panel-title i { color: var(--gold); }
        .panel-sub { font-size:0.78rem; color: var(--muted2); margin-bottom:1.25rem; }

        .overall-score {
            background: var(--bg3); border: 1px solid var(--border);
            border-radius: var(--r); padding:1rem;
            display:flex; align-items:center; gap:1rem; margin-bottom:1.25rem;
        }
        .score-big { font-family: 'Fraunces', serif; font-size:2.5rem; font-weight:900; color: var(--gold); line-height:1; }
        .score-stars { display:flex; gap:2px; margin:0.2rem 0; }
        .score-stars i { font-size:0.7rem; color: var(--gold); }
        .score-stars i.empty { color: var(--muted2); }
        .score-count { font-size:0.75rem; color: var(--muted2); }

        .review-list { display:flex; flex-direction:column; gap:0.9rem; }
        .review-item {
            background: var(--bg3); border: 1px solid var(--border);
            border-radius: var(--r); padding:1rem; transition:border-color 0.2s;
        }
        .review-item:hover { border-color: var(--border2); }
        .review-item-top {
            display:flex; align-items:center;
            justify-content:space-between; margin-bottom:0.5rem;
        }
        .reviewer-info { display:flex; align-items:center; gap:0.6rem; }
        .reviewer-avatar {
            width:30px; height:30px; border-radius:50%;
            background: linear-gradient(135deg, var(--fire), var(--gold));
            display:flex; align-items:center; justify-content:center;
            font-size:0.75rem; font-weight:700; color:#fff; flex-shrink:0;
        }
        .reviewer-name { font-size:0.85rem; font-weight:600; }
        .review-stars { display:flex; gap:2px; }
        .review-stars i { font-size:0.65rem; color: var(--gold); }
        .review-stars i.empty { color: var(--muted2); }
        .review-comment { font-size:0.82rem; color: var(--muted); line-height:1.6; margin-top:0.3rem; }
        .review-date { font-size:0.7rem; color: var(--muted2); margin-top:0.4rem; }
        .no-reviews { text-align:center; padding:2rem 1rem; color: var(--muted2); font-size:0.88rem; }
        .no-reviews .e-icon { font-size:2.5rem; margin-bottom:0.75rem; opacity:0.4; }

        /* ── FOOTER ── */
        footer {
            background: var(--bg2); border-top: 1px solid var(--border);
            padding: 3.5rem 2.5rem 2rem;
        }
        .footer-inner { max-width:1100px; margin:0 auto; }
        .footer-grid {
            display:grid; grid-template-columns: 2fr 1fr 1fr;
            gap:3rem; margin-bottom:2.5rem;
        }
        .footer-desc { font-size:0.88rem; color: var(--muted); line-height:1.7; margin:1rem 0; }
        .footer-contact { font-size:0.82rem; color: var(--muted2); }
        .footer-col h4 {
            font-size:0.78rem; font-weight:700;
            text-transform:uppercase; letter-spacing:0.08em;
            color: var(--muted); margin-bottom:1rem;
        }
        .footer-col a {
            display:block; color: var(--muted); text-decoration:none;
            font-size:0.88rem; padding:0.3rem 0; transition:color 0.2s;
        }
        .footer-col a:hover { color: var(--text); }
        .social-row { display:flex; gap:0.6rem; margin-top:0.25rem; }
        .social-link {
            width:36px; height:36px;
            background: var(--bg3); border: 1px solid var(--border);
            color: var(--muted); border-radius:8px;
            display:flex; align-items:center; justify-content:center;
            font-size:0.9rem; text-decoration:none; transition:all 0.2s;
        }
        .social-link:hover { color: var(--text); border-color: var(--border2); background: var(--surface); }
        .footer-bottom {
            border-top: 1px solid var(--border); padding-top:1.5rem;
            display:flex; align-items:center; justify-content:space-between;
        }
        .footer-bottom p { font-size:0.8rem; color: var(--muted2); }

        /* ── TOAST ── */
        .toast {
            position:fixed; bottom:2rem; right:2rem;
            background: var(--surface); border: 1px solid var(--border2);
            color: var(--text); padding: 0.75rem 1.25rem;
            border-radius:12px; font-size:0.9rem; font-weight:500;
            z-index:3000; transform:translateY(100px); opacity:0;
            transition:all 0.3s cubic-bezier(0.4,0,0.2,1);
            display:flex; align-items:center; gap:0.5rem;
        }
        .toast.show { transform:translateY(0); opacity:1; }

        /* ── ANIMATIONS ── */
        @keyframes fadeUp {
            from { opacity:0; transform:translateY(20px); }
            to   { opacity:1; transform:translateY(0); }
        }
        @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.3} }

        /* ── RESPONSIVE ── */
        @media (max-width: 900px) {
            header { padding:0 1.25rem; }
            nav { display:none; }
            .hamburger { display:flex; }
            .page-wrap { padding:80px 1.25rem 3rem; }
            .review-layout { grid-template-columns:1fr; }
            .reviews-panel { position:static; max-height:none; }
            .footer-grid { grid-template-columns:1fr 1fr; }
            footer { padding-left:1.25rem; padding-right:1.25rem; }
        }
        @media (max-width: 580px) {
            header { height:60px; }
            .page-wrap { padding-top:72px; }
            .star-btn { font-size:2.2rem; }
            .footer-grid { grid-template-columns:1fr; gap:2rem; }
            .footer-bottom { flex-direction:column; gap:0.5rem; text-align:center; }
        }
        @media (min-width: 901px) {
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
        <a href="index.php#restaurants">Restaurants</a>
        <a href="index.php#menu">Menu</a>
        <a href="offers.php">Offers</a>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>" class="active">Orders</a>
        <?php if (isset($_SESSION['user_id'])): ?>
            <?php if ($_SESSION['role'] === 'restaurant'): ?>
                <a href="restaurant_admin.php">Dashboard</a>
            <?php elseif ($_SESSION['role'] === 'admin'): ?>
                <a href="admin_dashboard.php">Dashboard</a>
            <?php endif; ?>
            <a href="profile.php">Profile</a>
            <a href="logout.php">Logout</a>
        <?php else: ?>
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

<!-- ─── MOBILE NAV ─── -->
<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer" role="navigation" aria-label="Mobile menu">
    <button class="mobile-nav-close-btn" id="mobile-nav-close" aria-label="Close menu">✕</button>
    <a href="index.php"><i class="fas fa-home" style="color:var(--fire2);width:16px;"></i> Home</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:var(--gold);width:16px;"></i> Offers</a>
    <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>"><i class="fas fa-clock-rotate-left" style="color:var(--mint);width:16px;"></i> My Orders</a>
    <?php if (isset($_SESSION['user_id'])): ?>
        <div class="nav-divider"></div>
        <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
        <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
    <?php else: ?>
        <div class="nav-divider"></div>
        <a href="login.php"><i class="fas fa-right-to-bracket" style="width:16px;"></i> Login</a>
        <a href="register.php" class="nav-cta"><i class="fas fa-user-plus" style="width:16px;"></i> Register Free</a>
    <?php endif; ?>
</div>

<!-- ─── MAIN ─── -->
<main class="page-wrap">

    <!-- Breadcrumb -->
    <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="index.php">Home</a>
        <i class="fas fa-chevron-right"></i>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Orders</a>
        <i class="fas fa-chevron-right"></i>
        <span>Review #<?php echo $order_id; ?></span>
    </nav>

    <!-- Title -->
    <div class="page-title-block">
        <div class="page-title-badge"><span class="dot"></span> Share your experience</div>
        <h1>Rate your <em>order</em></h1>
        <p>Your feedback helps restaurants improve and serve you better.</p>
    </div>

    <!-- Alerts -->
    <?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-error">
        <i class="fas fa-circle-exclamation"></i>
        <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
    </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success">
        <i class="fas fa-circle-check"></i>
        <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
    </div>
    <?php endif; ?>

    <!-- Order info -->
    <div class="order-info-card">
        <div class="card-label">Order details</div>
        <div class="order-meta-row">
            <div class="icon-wrap"><i class="fas fa-hashtag"></i></div>
            <div>
                <div class="meta-lbl">Order ID</div>
                <div class="meta-val">#<?php echo htmlspecialchars($order_id); ?></div>
            </div>
        </div>
        <div class="order-meta-row">
            <div class="icon-wrap"><i class="fas fa-store"></i></div>
            <div>
                <div class="meta-lbl">Restaurant</div>
                <div class="meta-val"><?php echo htmlspecialchars($order['restaurant_name']); ?></div>
            </div>
        </div>
        <div class="order-meta-row">
            <div class="icon-wrap"><i class="fas fa-bangladeshi-taka-sign"></i></div>
            <div>
                <div class="meta-lbl">Order Total</div>
                <div class="meta-val" style="color:var(--gold);">৳<?php echo number_format($order['total_amount'], 2); ?></div>
            </div>
        </div>
    </div>

    <!-- Grid layout -->
    <div class="review-layout">

        <!-- FORM -->
        <div class="review-form-card">
            <div class="form-title">
                <i class="fas fa-star"></i> Write a Review
            </div>

            <form method="POST" action="review.php?order_id=<?php echo $order_id; ?>" id="review-form">

                <!-- Star Rating -->
                <div class="star-rating-group">
                    <div class="star-rating-label">Your Rating <span style="color:var(--fire);">*</span></div>
                    <div class="stars-wrapper" id="stars-wrapper" role="group" aria-label="Star rating">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                        <button type="button" class="star-btn" data-value="<?php echo $i; ?>" aria-label="<?php echo $i; ?> star<?php echo $i>1?'s':''; ?>">
                            <i class="fas fa-star"></i>
                        </button>
                        <?php endfor; ?>
                    </div>
                    <div class="star-hint" id="star-hint">Click a star to rate</div>
                    <input type="hidden" name="rating" id="rating" value=""/>
                </div>

                <!-- Comment -->
                <div class="form-group">
                    <label for="comment">Your Comment <span style="color:var(--muted2);font-weight:400;">(Optional)</span></label>
                    <textarea name="comment" id="comment" placeholder="Tell us about the food quality, delivery speed, packaging…" maxlength="500"></textarea>
                    <div class="char-count"><span id="char-num">0</span> / 500</div>
                </div>

                <button type="submit" class="btn-submit" id="submit-btn" disabled>
                    <i class="fas fa-paper-plane"></i> Submit Review
                </button>
            </form>
        </div>

        <!-- REVIEWS PANEL -->
        <aside class="reviews-panel">
            <div class="panel-title"><i class="fas fa-comments"></i> Reviews</div>
            <div class="panel-sub"><?php echo htmlspecialchars($order['restaurant_name']); ?></div>

            <?php if (!empty($restaurantReviews)):
                $totalRating = array_sum(array_column($restaurantReviews, 'rating'));
                $avgRating   = $totalRating / count($restaurantReviews);
                $fullStars   = (int)floor($avgRating);
                $hasHalf     = ($avgRating - $fullStars) >= 0.5;
            ?>
            <div class="overall-score">
                <div>
                    <div class="score-big"><?php echo number_format($avgRating, 1); ?></div>
                    <div class="score-stars">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star<?php if ($i > $fullStars && !($i === $fullStars+1 && $hasHalf)) echo ' empty'; ?>"></i>
                        <?php endfor; ?>
                    </div>
                    <div class="score-count"><?php echo count($restaurantReviews); ?> review<?php echo count($restaurantReviews)!==1?'s':''; ?></div>
                </div>
                <div style="flex:1;"></div>
                <i class="fas fa-star" style="font-size:2rem;color:rgba(255,184,48,0.15);"></i>
            </div>

            <div class="review-list">
                <?php foreach ($restaurantReviews as $rev):
                    $initials = strtoupper(substr($rev['reviewer_name'] ?? 'U', 0, 1));
                    $rStars   = (int)$rev['rating'];
                ?>
                <div class="review-item">
                    <div class="review-item-top">
                        <div class="reviewer-info">
                            <div class="reviewer-avatar"><?php echo htmlspecialchars($initials); ?></div>
                            <div class="reviewer-name"><?php echo htmlspecialchars($rev['reviewer_name'] ?? 'User'); ?></div>
                        </div>
                        <div class="review-stars">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fas fa-star<?php echo $i > $rStars ? ' empty' : ''; ?>"></i>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <?php if (!empty($rev['comment'])): ?>
                    <div class="review-comment"><?php echo htmlspecialchars($rev['comment']); ?></div>
                    <?php endif; ?>
                    <div class="review-date"><i class="fas fa-clock" style="margin-right:.3rem;"></i><?php echo date('M j, Y', strtotime($rev['created_at'])); ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <?php else: ?>
            <div class="no-reviews">
                <div class="e-icon">⭐</div>
                <p>No reviews yet.<br>Be the first to share!</p>
            </div>
            <?php endif; ?>
        </aside>

    </div>
</main>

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
    </div>
</footer>

<div class="toast" id="toast"></div>

<script>
    /* ── Toast ── */
    function showToast(msg, icon = '✅') {
        const t = document.getElementById('toast');
        t.innerHTML = icon + ' ' + msg;
        t.classList.add('show');
        setTimeout(() => t.classList.remove('show'), 2800);
    }

    /* ── Star Rating ── */
    const stars       = document.querySelectorAll('.star-btn');
    const ratingInput = document.getElementById('rating');
    const starHint    = document.getElementById('star-hint');
    const submitBtn   = document.getElementById('submit-btn');
    const hints = ['', 'Terrible 😞', 'Poor 😕', 'Okay 😐', 'Good 😊', 'Excellent 🔥'];
    let selectedRating = 0;

    function paintStars(val, mode) {
        stars.forEach((s, i) => {
            s.classList.remove('selected', 'hovered');
            if (mode === 'select' && i < val) s.classList.add('selected');
            if (mode === 'hover'  && i < val) s.classList.add('hovered');
        });
        starHint.textContent = val > 0 ? hints[val] : 'Click a star to rate';
        starHint.classList.toggle('visible', val > 0);
    }

    stars.forEach(star => {
        const v = parseInt(star.dataset.value);
        star.addEventListener('mouseenter', () => paintStars(v, 'hover'));
        star.addEventListener('mouseleave', () => paintStars(selectedRating, 'select'));
        star.addEventListener('click', () => {
            selectedRating   = v;
            ratingInput.value = v;
            paintStars(v, 'select');
            submitBtn.disabled = false;
            showToast(hints[v], '⭐');
        });
    });

    /* ── Char count ── */
    const commentArea = document.getElementById('comment');
    const charNum     = document.getElementById('char-num');
    commentArea.addEventListener('input', () => {
        charNum.textContent = commentArea.value.length;
    });

    /* ── Form validate ── */
    document.getElementById('review-form').addEventListener('submit', function(e) {
        if (!ratingInput.value || ratingInput.value === '') {
            e.preventDefault();
            showToast('Please select a star rating first!', '⚠️');
            document.getElementById('stars-wrapper').scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    /* ── Mobile Nav ── */
    const hamburgerBtn  = document.getElementById('hamburger-btn');
    const mobileDrawer  = document.getElementById('mobile-nav-drawer');
    const mobileOverlay = document.getElementById('mobile-nav-overlay');
    const mobileClose   = document.getElementById('mobile-nav-close');

    function openMobileNav() {
        hamburgerBtn.classList.add('open');
        mobileDrawer.classList.add('open');
        mobileOverlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        hamburgerBtn.setAttribute('aria-expanded', 'true');
    }
    function closeMobileNav() {
        hamburgerBtn.classList.remove('open');
        mobileDrawer.classList.remove('open');
        mobileOverlay.classList.remove('open');
        document.body.style.overflow = '';
        hamburgerBtn.setAttribute('aria-expanded', 'false');
    }
    if (hamburgerBtn) hamburgerBtn.addEventListener('click', () =>
        mobileDrawer.classList.contains('open') ? closeMobileNav() : openMobileNav());
    if (mobileOverlay) mobileOverlay.addEventListener('click', closeMobileNav);
    if (mobileClose)   mobileClose.addEventListener('click', closeMobileNav);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMobileNav(); });
</script>
</body>
</html>
