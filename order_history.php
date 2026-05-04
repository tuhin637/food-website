<?php
session_start();
include 'includes/db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering order_history.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", user_id: " . ($_SESSION['user_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || !is_numeric($_SESSION['user_id']) || $_SESSION['role'] !== 'customer') {
    error_log("Unauthorized access attempt to order_history.php, user_id: " . ($_SESSION['user_id'] ?? 'none'));
    $_SESSION['error'] = 'Please log in as a customer to view your order history.';
    header("Location: index.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];

try {
    $stmt = $pdo->prepare("
        SELECT o.*, u.name as restaurant_name 
        FROM orders o 
        LEFT JOIN users u ON o.restaurant_id = u.id 
        WHERE o.user_id = ? 
        ORDER BY o.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($orders)) {
        error_log("No orders found for user ID $user_id");
    } else {
        error_log("Fetched " . count($orders) . " orders for user ID $user_id");
    }
} catch (PDOException $e) {
    error_log("Error fetching orders for user ID $user_id: " . $e->getMessage());
    $orders = [];
    $_SESSION['error'] = 'Error fetching your order history. Please try again later.';
}

$reviewedOrders = [];
if (!empty($orders)) {
    try {
        $stmt = $pdo->prepare("SELECT order_id FROM reviews WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $reviewedOrders = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    } catch (PDOException $e) {
        error_log("Error fetching reviewed orders for user ID $user_id: " . $e->getMessage());
    }
}

$totalOrders     = count($orders);
$totalSpent      = array_sum(array_column($orders, 'total_amount'));
$deliveredOrders = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'delivered'));
$pendingOrders   = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'pending'));
$preparingOrders = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'preparing'));
$cancelledOrders = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'cancelled'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="description" content="TasteKart - Your complete order history with delivery tracking and reviews."/>
    <title>TasteKart — Order History</title>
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
        body { font-family:'Plus Jakarta Sans',sans-serif; background:var(--bg); color:var(--text); overflow-x:hidden; line-height:1.6; }
        ::selection { background:var(--fire); color:#fff; }
        ::-webkit-scrollbar { width:6px; }
        ::-webkit-scrollbar-track { background:var(--bg2); }
        ::-webkit-scrollbar-thumb { background:var(--surface); border-radius:3px; }

        /* HEADER */
        header {
            position:fixed; top:0; left:0; right:0; z-index:1000;
            padding:0 2.5rem; height:68px;
            display:flex; align-items:center; justify-content:space-between;
            background:rgba(14,14,15,0.75);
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
            color:var(--muted); text-decoration:none; font-size:0.88rem;
            font-weight:500; padding:0.45rem 0.9rem; border-radius:8px;
            transition:color 0.2s, background 0.2s;
        }
        nav a:hover { color:var(--text); background:var(--bg3); }
        nav a.active { color:var(--fire2); background:var(--bg3); }

        /* HAMBURGER */
        .hamburger {
            display:none; flex-direction:column; justify-content:center; align-items:center;
            width:40px; height:40px; cursor:pointer;
            background:var(--bg3); border:1px solid var(--border2); border-radius:10px;
            gap:5px; z-index:1100; transition:background 0.2s; flex-shrink:0;
        }
        .hamburger:hover { background:var(--surface); }
        .hamburger span { display:block; width:20px; height:2px; background:var(--text); border-radius:2px; transition:all 0.3s; }
        .hamburger.open span:nth-child(1) { transform:translateY(7px) rotate(45deg); }
        .hamburger.open span:nth-child(2) { opacity:0; transform:scaleX(0); }
        .hamburger.open span:nth-child(3) { transform:translateY(-7px) rotate(-45deg); }
        .mobile-nav-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:1040; backdrop-filter:blur(2px); }
        .mobile-nav-overlay.open { display:block; }
        .mobile-nav-drawer {
            position:fixed; top:0; right:-100%;
            width:min(280px,80vw); height:100vh;
            background:var(--bg2); border-left:1px solid var(--border);
            z-index:1050; padding:80px 1.25rem 2rem;
            transition:right 0.32s cubic-bezier(0.4,0,0.2,1);
            overflow-y:auto; display:flex; flex-direction:column; gap:0.35rem;
        }
        .mobile-nav-drawer.open { right:0; }
        .mobile-nav-drawer a, .mobile-nav-drawer button {
            display:flex; align-items:center; gap:0.65rem;
            width:100%; padding:0.75rem 1rem; background:transparent;
            border:none; border-radius:10px; color:var(--muted);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:0.95rem; font-weight:500;
            text-decoration:none; cursor:pointer; transition:all 0.18s; text-align:left;
        }
        .mobile-nav-drawer a:hover, .mobile-nav-drawer button:hover { background:var(--bg3); color:var(--text); }
        .mobile-nav-drawer .nav-divider { height:1px; background:var(--border); margin:0.5rem 0; }
        .mobile-nav-close-btn {
            position:absolute; top:1.1rem; right:1.1rem;
            background:var(--bg3); border:1px solid var(--border); color:var(--muted);
            width:32px; height:32px; border-radius:8px; cursor:pointer; font-size:1rem;
            display:flex; align-items:center; justify-content:center; transition:all 0.2s;
        }
        .mobile-nav-close-btn:hover { color:var(--text); background:var(--surface); }

        /* PAGE HERO */
        .page-hero {
            padding:108px 2.5rem 3rem;
            position:relative; overflow:hidden;
        }
        .page-hero::before {
            content:''; position:absolute; top:-20%; right:-10%;
            width:600px; height:600px;
            background:radial-gradient(circle,rgba(255,77,28,0.10) 0%,transparent 65%);
            pointer-events:none;
        }
        .page-hero::after {
            content:''; position:absolute; bottom:0; left:-5%;
            width:400px; height:400px;
            background:radial-gradient(circle,rgba(0,212,170,0.06) 0%,transparent 65%);
            pointer-events:none;
        }
        .page-hero-inner { position:relative; z-index:2; }
        .page-badge {
            display:inline-flex; align-items:center; gap:0.5rem;
            background:rgba(255,77,28,0.12); border:1px solid rgba(255,77,28,0.25);
            color:var(--fire2); font-size:0.8rem; font-weight:600;
            padding:0.4rem 0.9rem; border-radius:50px; margin-bottom:1.2rem; letter-spacing:0.03em;
        }
        .page-badge span { width:6px; height:6px; background:var(--fire); border-radius:50%; animation:pulse 2s infinite; }
        @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.3} }
        .page-hero h1 {
            font-family:'Fraunces',serif;
            font-size:clamp(2.2rem,4vw,3.5rem);
            font-weight:900; line-height:1.1; letter-spacing:-1px; margin-bottom:0.75rem;
        }
        .page-hero h1 em { font-style:italic; font-weight:300; color:var(--gold); }
        .page-hero p { font-size:1rem; color:var(--muted); max-width:480px; }

        /* STATS */
        .stats-row {
            display:grid; grid-template-columns:repeat(4,1fr);
            gap:1rem; padding:0 2.5rem 3rem;
        }
        .stat-card {
            background:var(--bg2); border:1px solid var(--border); border-radius:var(--r);
            padding:1.4rem 1.5rem; transition:border-color 0.22s, transform 0.22s;
        }
        .stat-card:hover { border-color:var(--border2); transform:translateY(-2px); }
        .stat-icon {
            width:40px; height:40px; border-radius:10px;
            display:flex; align-items:center; justify-content:center;
            font-size:1.1rem; margin-bottom:0.9rem;
        }
        .si-fire  { background:rgba(255,77,28,0.12); color:var(--fire2); }
        .si-gold  { background:rgba(255,184,48,0.12); color:var(--gold); }
        .si-mint  { background:rgba(0,212,170,0.12); color:var(--mint); }
        .si-muted { background:var(--bg3); color:var(--muted); }
        .stat-num { font-family:'Fraunces',serif; font-size:1.8rem; font-weight:900; color:var(--text); line-height:1; margin-bottom:0.25rem; }
        .sn-gold { color:var(--gold); }
        .sn-mint { color:var(--mint); }
        .stat-label { font-size:0.78rem; color:var(--muted); font-weight:500; }

        /* FILTER */
        .filter-bar { display:flex; align-items:center; gap:0.6rem; padding:0 2.5rem 1.5rem; flex-wrap:wrap; }
        .filter-label { font-size:0.78rem; font-weight:600; color:var(--muted); text-transform:uppercase; letter-spacing:0.08em; margin-right:0.25rem; }
        .filter-pill {
            display:inline-flex; align-items:center; gap:0.4rem;
            padding:0.45rem 1rem; border-radius:50px;
            background:var(--bg3); border:1px solid var(--border);
            color:var(--muted); font-size:0.84rem; font-weight:500;
            cursor:pointer; transition:all 0.2s; user-select:none;
            font-family:'Plus Jakarta Sans',sans-serif;
        }
        .filter-pill:hover { border-color:var(--border2); color:var(--text); }
        .filter-pill.active { background:var(--fire); border-color:var(--fire); color:#fff; }
        .filter-pill .count { font-size:0.72rem; font-weight:700; background:rgba(255,255,255,0.18); padding:0.1rem 0.45rem; border-radius:50px; }
        .filter-pill.active .count { background:rgba(255,255,255,0.25); }

        /* SECTION HEAD */
        .section-head { display:flex; align-items:baseline; justify-content:space-between; padding:0 2.5rem 1.25rem; }
        .section-head h2 { font-family:'Fraunces',serif; font-size:1.75rem; font-weight:700; letter-spacing:-0.5px; }
        .section-head .order-count { font-size:0.82rem; color:var(--muted); }

        /* ORDERS CARD */
        .orders-wrapper { padding:0 2.5rem 4rem; }
        .orders-card { background:var(--bg2); border:1px solid var(--border); border-radius:var(--r2); overflow:hidden; }
        .orders-table-wrap { overflow-x:auto; }
        .orders-table { width:100%; border-collapse:collapse; }
        .orders-table thead tr { background:var(--bg3); border-bottom:1px solid var(--border); }
        .orders-table th { padding:1rem 1.25rem; text-align:left; font-size:0.75rem; font-weight:700; text-transform:uppercase; letter-spacing:0.08em; color:var(--muted); white-space:nowrap; }
        .orders-table tbody tr { border-bottom:1px solid var(--border); transition:background 0.18s; }
        .orders-table tbody tr:last-child { border-bottom:none; }
        .orders-table tbody tr:hover { background:rgba(255,255,255,0.025); }
        .orders-table td { padding:1.1rem 1.25rem; font-size:0.9rem; vertical-align:middle; }
        .order-id-cell { font-family:'Fraunces',serif; font-size:1rem; font-weight:700; color:var(--text); }
        .order-id-cell small { font-family:'Plus Jakarta Sans',sans-serif; font-size:0.75rem; color:var(--muted); font-weight:400; display:block; margin-top:0.1rem; }
        .restaurant-cell { display:flex; align-items:center; gap:0.65rem; }
        .rest-avatar { width:36px; height:36px; background:var(--surface); border:1px solid var(--border); border-radius:9px; display:flex; align-items:center; justify-content:center; font-size:1.1rem; flex-shrink:0; }
        .rest-name { font-weight:600; color:var(--text); font-size:0.9rem; }
        .amount-cell { font-family:'Fraunces',serif; font-size:1.05rem; font-weight:700; color:var(--gold); }

        /* STATUS BADGES */
        .status-badge {
            display:inline-flex; align-items:center; gap:0.35rem;
            font-size:0.72rem; font-weight:700;
            padding:0.3rem 0.75rem; border-radius:50px;
            text-transform:uppercase; letter-spacing:0.05em;
        }
        .status-badge::before { content:''; width:6px; height:6px; border-radius:50%; }
        .s-delivered { background:rgba(74,222,128,0.12); color:#4ade80; border:1px solid rgba(74,222,128,0.2); }
        .s-delivered::before { background:#4ade80; }
        .s-pending   { background:rgba(255,184,48,0.12); color:var(--gold); border:1px solid rgba(255,184,48,0.2); }
        .s-pending::before { background:var(--gold); animation:pulse 2s infinite; }
        .s-preparing { background:rgba(255,77,28,0.12); color:var(--fire2); border:1px solid rgba(255,77,28,0.2); }
        .s-preparing::before { background:var(--fire2); animation:pulse 1.5s infinite; }
        .s-cancelled { background:rgba(255,80,80,0.10); color:#ff5050; border:1px solid rgba(255,80,80,0.18); }
        .s-cancelled::before { background:#ff5050; }
        .s-unknown   { background:var(--bg3); color:var(--muted); border:1px solid var(--border); }
        .s-unknown::before { background:var(--muted); }

        /* ACTIONS */
        .review-btn {
            display:inline-flex; align-items:center; gap:0.4rem;
            background:var(--surface); border:1px solid var(--border2); color:var(--text);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:0.8rem; font-weight:600;
            padding:0.5rem 1rem; border-radius:8px; text-decoration:none; cursor:pointer;
            transition:all 0.2s; white-space:nowrap;
        }
        .review-btn:hover { background:var(--fire); border-color:var(--fire); color:#fff; transform:translateY(-1px); }
        .review-done { display:inline-flex; align-items:center; gap:0.4rem; font-size:0.78rem; color:var(--mint); font-weight:600; }
        .no-action { color:var(--muted2); font-size:0.82rem; }

        /* MOBILE CARDS */
        .mobile-orders { display:none; }
        .mob-card { background:var(--bg3); border:1px solid var(--border); border-radius:var(--r); padding:1.25rem; transition:border-color 0.2s; }
        .mob-card:hover { border-color:var(--border2); }
        .mob-top { display:flex; align-items:center; justify-content:space-between; margin-bottom:0.9rem; }
        .mob-id { font-family:'Fraunces',serif; font-size:1.1rem; font-weight:700; }
        .mob-body { display:flex; flex-direction:column; gap:0.5rem; }
        .mob-row { display:flex; align-items:center; justify-content:space-between; font-size:0.85rem; }
        .mob-row .lbl { color:var(--muted); }
        .mob-row .val { font-weight:600; }
        .mob-row .val-gold { color:var(--gold); font-family:'Fraunces',serif; font-size:1rem; font-weight:700; }
        .mob-footer { display:flex; align-items:center; justify-content:space-between; margin-top:1rem; padding-top:0.85rem; border-top:1px solid var(--border); }

        /* EMPTY */
        .empty-state { text-align:center; padding:5rem 2rem; }
        .empty-icon { font-size:3.5rem; margin-bottom:1.25rem; opacity:0.4; }
        .empty-state h3 { font-family:'Fraunces',serif; font-size:1.5rem; font-weight:700; margin-bottom:0.5rem; }
        .empty-state p { font-size:0.9rem; color:var(--muted); margin-bottom:1.5rem; }
        .btn-primary {
            display:inline-flex; align-items:center; gap:0.5rem;
            background:linear-gradient(135deg,var(--fire),var(--fire2)); color:#fff; border:none;
            padding:0.75rem 1.75rem; border-radius:10px;
            font-family:'Plus Jakarta Sans',sans-serif; font-size:0.9rem; font-weight:600;
            text-decoration:none; cursor:pointer; transition:all 0.2s;
        }
        .btn-primary:hover { opacity:0.9; transform:translateY(-2px); box-shadow:0 8px 24px rgba(255,77,28,0.35); }

        /* ALERTS */
        .alert { margin:0 2.5rem 1.5rem; padding:1rem 1.25rem; border-radius:12px; font-size:0.9rem; font-weight:500; display:flex; align-items:center; gap:0.6rem; }
        .alert-error   { background:rgba(255,80,80,0.08); border:1px solid rgba(255,80,80,0.2); color:#ff5050; }
        .alert-success { background:rgba(74,222,128,0.08); border:1px solid rgba(74,222,128,0.2); color:#4ade80; }

        /* FOOTER */
        footer { background:var(--bg2); border-top:1px solid var(--border); padding:3.5rem 2.5rem 2rem; }
        .footer-grid { display:grid; grid-template-columns:2fr 1fr 1fr; gap:3rem; margin-bottom:2.5rem; }
        .footer-desc { font-size:0.88rem; color:var(--muted); line-height:1.7; margin:1rem 0; }
        .footer-contact { font-size:0.82rem; color:var(--muted2); }
        .footer-col h4 { font-size:0.78rem; font-weight:700; text-transform:uppercase; letter-spacing:0.08em; color:var(--muted); margin-bottom:1rem; }
        .footer-col a { display:block; color:var(--muted); text-decoration:none; font-size:0.88rem; padding:0.3rem 0; transition:color 0.2s; }
        .footer-col a:hover { color:var(--text); }
        .social-row { display:flex; gap:0.6rem; margin-top:0.25rem; }
        .social-link { width:36px; height:36px; background:var(--bg3); border:1px solid var(--border); color:var(--muted); border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:0.9rem; text-decoration:none; transition:all 0.2s; }
        .social-link:hover { color:var(--text); border-color:var(--border2); background:var(--surface); }
        .footer-bottom { border-top:1px solid var(--border); padding-top:1.5rem; display:flex; align-items:center; justify-content:space-between; }
        .footer-bottom p { font-size:0.8rem; color:var(--muted2); }

        /* ANIMATIONS */
        @keyframes fadeUp { from{opacity:0;transform:translateY(18px)} to{opacity:1;transform:translateY(0)} }
        .fade-up   { animation:fadeUp 0.5s ease both; }
        .fade-up-1 { animation-delay:0.08s; }
        .fade-up-2 { animation-delay:0.16s; }
        .fade-up-3 { animation-delay:0.24s; }
        .fade-up-4 { animation-delay:0.32s; }

        /* RESPONSIVE */
        @media (max-width:1024px) { .stats-row { grid-template-columns:repeat(2,1fr); } }
        @media (max-width:900px) {
            header { padding:0 1.25rem; }
            nav { display:none; }
            .hamburger { display:flex; }
            .page-hero,.filter-bar,.section-head,.orders-wrapper { padding-left:1.25rem; padding-right:1.25rem; }
            .stats-row { padding-left:1.25rem; padding-right:1.25rem; }
            footer { padding-left:1.25rem; padding-right:1.25rem; }
            .footer-grid { grid-template-columns:1fr 1fr; }
            .alert { margin-left:1.25rem; margin-right:1.25rem; }
        }
        @media (max-width:640px) {
            .stats-row { grid-template-columns:1fr 1fr; gap:0.75rem; }
            .orders-table-wrap { display:none; }
            .mobile-orders { display:flex; flex-direction:column; gap:0.75rem; padding:1.25rem; }
            .footer-grid { grid-template-columns:1fr; gap:2rem; }
            .footer-bottom { flex-direction:column; gap:0.5rem; text-align:center; }
            .page-hero { padding-top:90px; }
            .page-hero h1 { font-size:2rem; }
            .filter-bar { gap:0.4rem; }
            .section-head { flex-direction:column; gap:0.25rem; }
        }
        @media (min-width:901px) {
            .hamburger { display:none !important; }
            .mobile-nav-overlay, .mobile-nav-drawer { display:none !important; }
        }
    </style>
</head>
<body>

<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php"><i class="fas fa-home" style="font-size:.8rem;margin-right:.2rem;"></i> Home</a>
        <a href="offers.php">Offers</a>
        <a href="order_history.php" class="active">Orders</a>
        <a href="profile.php">Profile</a>
        <a href="logout.php">Logout</a>
    </nav>
    <div style="display:flex;align-items:center;gap:.5rem;">
        <button class="hamburger" id="hamburger-btn" aria-label="Menu" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </div>
</header>

<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer" role="navigation">
    <button class="mobile-nav-close-btn" id="mobile-nav-close">✕</button>
    <a href="index.php"><i class="fas fa-home" style="color:var(--fire2);width:16px;"></i> Home</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:var(--gold);width:16px;"></i> Offers</a>
    <a href="order_history.php" style="color:var(--fire2);"><i class="fas fa-clock-rotate-left" style="color:var(--fire2);width:16px;"></i> My Orders</a>
    <div class="nav-divider"></div>
    <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
    <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
</div>

<section class="page-hero">
    <div class="page-hero-inner">
        <div class="page-badge fade-up"><span></span> Order History</div>
        <h1 class="fade-up fade-up-1">Your <em>culinary</em><br>journey so far.</h1>
        <p class="fade-up fade-up-2">Every meal ordered, every dish enjoyed — all your past orders in one place.</p>
    </div>
</section>

<?php if (isset($_SESSION['error'])): ?>
<div class="alert alert-error fade-up"><i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['success'])): ?>
<div class="alert alert-success fade-up"><i class="fas fa-circle-check"></i> <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>

<div class="stats-row">
    <div class="stat-card fade-up fade-up-1">
        <div class="stat-icon si-fire"><i class="fas fa-bag-shopping"></i></div>
        <div class="stat-num"><?php echo $totalOrders; ?></div>
        <div class="stat-label">Total Orders</div>
    </div>
    <div class="stat-card fade-up fade-up-2">
        <div class="stat-icon si-gold"><i class="fas fa-bangladeshi-taka-sign"></i></div>
        <div class="stat-num sn-gold">৳<?php echo number_format($totalSpent, 0); ?></div>
        <div class="stat-label">Total Spent</div>
    </div>
    <div class="stat-card fade-up fade-up-3">
        <div class="stat-icon si-mint"><i class="fas fa-circle-check"></i></div>
        <div class="stat-num sn-mint"><?php echo $deliveredOrders; ?></div>
        <div class="stat-label">Delivered</div>
    </div>
    <div class="stat-card fade-up fade-up-4">
        <div class="stat-icon si-muted"><i class="fas fa-clock"></i></div>
        <div class="stat-num"><?php echo $pendingOrders; ?></div>
        <div class="stat-label">Pending</div>
    </div>
</div>

<?php if (!empty($orders)): ?>
<div class="filter-bar">
    <span class="filter-label">Filter:</span>
    <button class="filter-pill active" data-filter="all">All <span class="count"><?php echo $totalOrders; ?></span></button>
    <button class="filter-pill" data-filter="delivered"><i class="fas fa-circle-check" style="font-size:.75rem;"></i> Delivered <span class="count"><?php echo $deliveredOrders; ?></span></button>
    <button class="filter-pill" data-filter="pending"><i class="fas fa-clock" style="font-size:.75rem;"></i> Pending <span class="count"><?php echo $pendingOrders; ?></span></button>
    <button class="filter-pill" data-filter="preparing"><i class="fas fa-fire" style="font-size:.75rem;"></i> Preparing <span class="count"><?php echo $preparingOrders; ?></span></button>
    <button class="filter-pill" data-filter="cancelled"><i class="fas fa-xmark" style="font-size:.75rem;"></i> Cancelled <span class="count"><?php echo $cancelledOrders; ?></span></button>
</div>
<?php endif; ?>

<div class="section-head">
    <h2>Order History</h2>
    <span class="order-count" id="visible-count"><?php echo $totalOrders; ?> order<?php echo $totalOrders!==1?'s':''; ?></span>
</div>

<div class="orders-wrapper">
<?php if (empty($orders)): ?>
    <div class="orders-card">
        <div class="empty-state">
            <div class="empty-icon">📦</div>
            <h3>No orders yet</h3>
            <p>You haven't placed any orders. Start exploring our menu!</p>
            <a href="index.php" class="btn-primary"><i class="fas fa-fire"></i> Browse Menu</a>
        </div>
    </div>
<?php else:
    $restEmojis=['🍕','🍔','🍜','🍣','🌮','🥗','🍛','🥩','🧆','🍱'];
    $ei=0;
?>
    <div class="orders-card">
        <!-- Desktop Table -->
        <div class="orders-table-wrap">
            <table class="orders-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Restaurant</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="orders-tbody">
                    <?php foreach ($orders as $order):
                        $status=$order['status']??'unknown';
                        $sl=strtolower($status);
                        $sc=in_array($sl,['delivered','pending','preparing','cancelled'])?"s-$sl":"s-unknown";
                        $emoji=$restEmojis[$ei%count($restEmojis)]; $ei++;
                        $date=isset($order['created_at'])?date('d M Y',strtotime($order['created_at'])):'—';
                        $reviewed=in_array($order['id'],$reviewedOrders);
                    ?>
                    <tr data-status="<?php echo htmlspecialchars($sl); ?>">
                        <td>
                            <div class="order-id-cell">
                                #<?php echo htmlspecialchars($order['id']); ?>
                                <small><?php echo $date; ?></small>
                            </div>
                        </td>
                        <td>
                            <div class="restaurant-cell">
                                <div class="rest-avatar"><?php echo $emoji; ?></div>
                                <div class="rest-name"><?php echo htmlspecialchars($order['restaurant_name']??'Unknown Restaurant'); ?></div>
                            </div>
                        </td>
                        <td><span class="amount-cell">৳<?php echo number_format($order['total_amount'],2); ?></span></td>
                        <td style="color:var(--muted);font-size:.85rem;"><?php echo $date; ?></td>
                        <td><span class="status-badge <?php echo $sc; ?>"><?php echo ucfirst($sl); ?></span></td>
                        <td>
                            <?php if($sl==='delivered'): ?>
                                <?php if($reviewed): ?>
                                    <span class="review-done"><i class="fas fa-star" style="color:var(--gold);"></i> Reviewed</span>
                                <?php else: ?>
                                    <a href="review.php?order_id=<?php echo htmlspecialchars($order['id']); ?>" class="review-btn"><i class="fas fa-star"></i> Review</a>
                                <?php endif; ?>
                            <?php else: ?><span class="no-action">—</span><?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Mobile Cards -->
        <div class="mobile-orders" id="mobile-orders">
            <?php $ei2=0; foreach ($orders as $order):
                $status=$order['status']??'unknown';
                $sl=strtolower($status);
                $sc=in_array($sl,['delivered','pending','preparing','cancelled'])?"s-$sl":"s-unknown";
                $emoji=$restEmojis[$ei2%count($restEmojis)]; $ei2++;
                $date=isset($order['created_at'])?date('d M Y',strtotime($order['created_at'])):'—';
                $reviewed=in_array($order['id'],$reviewedOrders);
            ?>
            <div class="mob-card" data-status="<?php echo htmlspecialchars($sl); ?>">
                <div class="mob-top">
                    <div class="mob-id">#<?php echo htmlspecialchars($order['id']); ?></div>
                    <span class="status-badge <?php echo $sc; ?>"><?php echo ucfirst($sl); ?></span>
                </div>
                <div class="mob-body">
                    <div class="mob-row">
                        <span class="lbl"><i class="fas fa-store" style="color:var(--fire2);margin-right:.3rem;font-size:.75rem;"></i>Restaurant</span>
                        <span class="val"><?php echo htmlspecialchars($order['restaurant_name']??'Unknown'); ?></span>
                    </div>
                    <div class="mob-row">
                        <span class="lbl"><i class="fas fa-calendar" style="margin-right:.3rem;font-size:.75rem;"></i>Date</span>
                        <span class="val" style="color:var(--muted);"><?php echo $date; ?></span>
                    </div>
                    <div class="mob-row">
                        <span class="lbl"><i class="fas fa-bangladeshi-taka-sign" style="color:var(--gold);margin-right:.3rem;font-size:.75rem;"></i>Total</span>
                        <span class="val-gold">৳<?php echo number_format($order['total_amount'],2); ?></span>
                    </div>
                </div>
                <div class="mob-footer">
                    <?php if($sl==='delivered'): ?>
                        <?php if($reviewed): ?>
                            <span class="review-done"><i class="fas fa-star" style="color:var(--gold);"></i> Reviewed</span>
                        <?php else: ?>
                            <a href="review.php?order_id=<?php echo htmlspecialchars($order['id']); ?>" class="review-btn"><i class="fas fa-star"></i> Leave a Review</a>
                        <?php endif; ?>
                    <?php else: ?><span></span><?php endif; ?>
                    <span style="font-size:.75rem;color:var(--muted2);">#<?php echo htmlspecialchars($order['id']); ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>
</div>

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

<script>
    // FILTER
    const pills   = document.querySelectorAll('.filter-pill');
    const tRows   = document.querySelectorAll('#orders-tbody tr');
    const mCards  = document.querySelectorAll('.mob-card');
    const cntEl   = document.getElementById('visible-count');

    pills.forEach(pill => {
        pill.addEventListener('click', () => {
            pills.forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            const f = pill.dataset.filter;
            let vis = 0;
            tRows.forEach(r => { const show = f==='all'||r.dataset.status===f; r.style.display=show?'':'none'; if(show)vis++; });
            mCards.forEach(c => { c.style.display=(f==='all'||c.dataset.status===f)?'':'none'; });
            if(cntEl) cntEl.textContent=vis+' order'+(vis!==1?'s':'');
        });
    });

    // MOBILE NAV
    const hBtn=document.getElementById('hamburger-btn');
    const mDraw=document.getElementById('mobile-nav-drawer');
    const mOver=document.getElementById('mobile-nav-overlay');
    const mClose=document.getElementById('mobile-nav-close');
    function openMNav(){hBtn.classList.add('open');mDraw.classList.add('open');mOver.classList.add('open');document.body.style.overflow='hidden';hBtn.setAttribute('aria-expanded','true');}
    function closeMNav(){hBtn.classList.remove('open');mDraw.classList.remove('open');mOver.classList.remove('open');document.body.style.overflow='';hBtn.setAttribute('aria-expanded','false');}
    if(hBtn)hBtn.addEventListener('click',()=>mDraw.classList.contains('open')?closeMNav():openMNav());
    if(mOver)mOver.addEventListener('click',closeMNav);
    if(mClose)mClose.addEventListener('click',closeMNav);
    document.addEventListener('keydown',e=>{if(e.key==='Escape')closeMNav();});
</script>
</body>
</html>