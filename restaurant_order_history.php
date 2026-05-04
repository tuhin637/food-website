<?php
session_start();
include 'includes/db.php';
include 'includes/functions.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering restaurant_order_history.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", user_id: " . ($_SESSION['user_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'restaurant') {
    error_log("Unauthorized access attempt to restaurant_order_history.php, user_id: " . ($_SESSION['user_id'] ?? 'none'));
    $_SESSION['error'] = 'Please log in as a restaurant to view order history.';
    header("Location: index.php");
    exit;
}

$restaurant_id = (int)$_SESSION['user_id'];

// CSRF token generation - reuse existing token to avoid invalidating other pages
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND status = 'delivered'");
    $stmt->execute([$restaurant_id]);
    $confirmedOrdersCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log("Error fetching confirmed orders count: " . $e->getMessage());
    $confirmedOrdersCount = 0;
    $_SESSION['error'] = 'Error fetching confirmed orders count.';
}

try {
    $stmt = $pdo->prepare("SELECT o.*, u.name as customer_name FROM orders o LEFT JOIN users u ON o.user_id = u.id WHERE o.restaurant_id = ? ORDER BY o.created_at DESC");
    $stmt->execute([$restaurant_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error fetching orders: " . $e->getMessage());
    $orders = [];
    $_SESSION['error'] = 'Error fetching orders.';
}

// Stats
$totalRevenue   = array_sum(array_column(array_filter($orders, fn($o) => $o['status'] === 'delivered'), 'total_amount'));
$pendingCount   = count(array_filter($orders, fn($o) => in_array($o['status'], ['pending', 'received', 'preparing', 'validating'])));

$orderHistoryLink = 'restaurant_order_history.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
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

        /* HEADER */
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
        nav a.active { color:var(--text); background:var(--bg3); }

        /* HAMBURGER */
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

        /* PAGE */
        .page-wrap { max-width:1300px; margin:0 auto; padding:100px 2.5rem 4rem; }

        .page-eyebrow {
            display:inline-flex; align-items:center; gap:0.5rem;
            background:rgba(255,77,28,0.1); border:1px solid rgba(255,77,28,0.2);
            color:var(--fire2); font-size:0.78rem; font-weight:600;
            padding:0.35rem 0.85rem; border-radius:50px; letter-spacing:.04em;
            text-transform:uppercase; margin-bottom:0.75rem;
        }
        .page-header { margin-bottom:2.5rem; }
        .page-header h1 {
            font-family:'Fraunces',serif; font-size:clamp(1.8rem,3.5vw,2.8rem);
            font-weight:900; letter-spacing:-1px; line-height:1.1;
        }
        .page-header p { color:var(--muted); font-size:0.95rem; margin-top:.5rem; }

        /* ALERTS */
        .alert {
            padding:.9rem 1.2rem; border-radius:var(--r); font-size:.88rem; font-weight:500;
            margin-bottom:1.5rem; display:flex; align-items:center; gap:.6rem;
        }
        .alert-error   { background:rgba(255,80,80,.1);   border:1px solid rgba(255,80,80,.2);   color:#ff6b6b; }
        .alert-success { background:rgba(0,212,170,.1);   border:1px solid rgba(0,212,170,.2);   color:var(--mint); }

        /* STATS */
        .stats-grid {
            display:grid; grid-template-columns:repeat(4,1fr);
            gap:1rem; margin-bottom:2.5rem;
        }
        .stat-card {
            background:var(--bg2); border:1px solid var(--border);
            border-radius:var(--r2); padding:1.5rem; transition:border-color .2s, transform .2s;
        }
        .stat-card:hover { border-color:var(--border2); transform:translateY(-2px); }
        .stat-icon {
            width:40px; height:40px; border-radius:10px;
            display:flex; align-items:center; justify-content:center;
            font-size:1.1rem; margin-bottom:1rem;
        }
        .si-fire  { background:rgba(255,77,28,.12);  color:var(--fire2); }
        .si-mint  { background:rgba(0,212,170,.12);  color:var(--mint); }
        .si-gold  { background:rgba(255,184,48,.12); color:var(--gold); }
        .si-muted { background:rgba(240,239,233,.07);color:var(--muted); }
        .stat-num { font-family:'Fraunces',serif; font-size:1.9rem; font-weight:900; line-height:1; margin-bottom:.3rem; }
        .sn-fire  { color:var(--fire2); }
        .sn-mint  { color:var(--mint); }
        .sn-gold  { color:var(--gold); }
        .sn-muted { color:var(--muted); }
        .stat-label { font-size:.8rem; color:var(--muted); font-weight:500; }

        /* TOOLBAR */
        .toolbar { display:flex; align-items:center; gap:.75rem; margin-bottom:1.25rem; flex-wrap:wrap; }
        .toolbar-left { flex:1; display:flex; gap:.5rem; flex-wrap:wrap; }
        .search-wrap { position:relative; flex:1; min-width:200px; max-width:320px; }
        .search-wrap i { position:absolute; left:.9rem; top:50%; transform:translateY(-50%); color:var(--muted2); font-size:.85rem; }
        #search-orders {
            width:100%; background:var(--bg3); border:1px solid var(--border);
            color:var(--text); font-family:'Plus Jakarta Sans',sans-serif; font-size:.88rem;
            padding:.6rem 1rem .6rem 2.4rem; border-radius:10px; outline:none; transition:border-color .2s;
        }
        #search-orders::placeholder { color:var(--muted2); }
        #search-orders:focus { border-color:var(--border2); }
        .filter-select {
            background:var(--bg3); border:1px solid var(--border); color:var(--muted);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:.85rem;
            padding:.6rem 1rem; border-radius:10px; outline:none; cursor:pointer; transition:border-color .2s;
        }
        .filter-select:focus { border-color:var(--border2); }
        .results-count { font-size:.82rem; color:var(--muted); white-space:nowrap; padding:.6rem 0; }

        /* TABLE */
        .table-card { background:var(--bg2); border:1px solid var(--border); border-radius:var(--r2); overflow:hidden; }
        .table-scroll { overflow-x:auto; }
        table { width:100%; border-collapse:collapse; min-width:720px; }
        thead tr { border-bottom:1px solid var(--border); }
        thead th {
            padding:.95rem 1.2rem; text-align:left; font-size:.75rem; font-weight:700;
            text-transform:uppercase; letter-spacing:.06em; color:var(--muted);
            white-space:nowrap; background:var(--bg3);
        }
        thead th:first-child { padding-left:1.5rem; }
        thead th:last-child  { padding-right:1.5rem; }
        tbody tr { border-bottom:1px solid var(--border); transition:background .15s; }
        tbody tr:last-child { border-bottom:none; }
        tbody tr:hover { background:rgba(255,255,255,.02); }
        tbody td { padding:1rem 1.2rem; font-size:.88rem; vertical-align:middle; }
        tbody td:first-child { padding-left:1.5rem; }
        tbody td:last-child  { padding-right:1.5rem; }

        .order-id { font-family:'Fraunces',serif; font-weight:700; font-size:.95rem; }
        .customer-name { font-weight:600; }
        .order-date { color:var(--muted); font-size:.82rem; }
        .location-text { font-size:.82rem; color:var(--muted); max-width:220px; }
        .location-text strong { display:block; font-weight:600; font-size:.75rem; color:var(--muted2); text-transform:uppercase; letter-spacing:.04em; margin-bottom:.15rem; }
        .order-amount { font-family:'Fraunces',serif; font-size:1rem; font-weight:700; color:var(--gold); }

        /* STATUS BADGES */
        .status-badge {
            display:inline-flex; align-items:center; gap:.4rem; font-size:.72rem; font-weight:700;
            padding:.3rem .75rem; border-radius:50px; text-transform:uppercase; letter-spacing:.05em; white-space:nowrap;
        }
        .status-badge::before { content:''; width:6px; height:6px; border-radius:50%; flex-shrink:0; }
        .s-delivered  { background:rgba(74,222,128,.1);  color:#4ade80; border:1px solid rgba(74,222,128,.2); }
        .s-delivered::before  { background:#4ade80; }
        .s-pending    { background:rgba(255,184,48,.1);  color:var(--gold); border:1px solid rgba(255,184,48,.2); }
        .s-pending::before    { background:var(--gold); }
        .s-preparing  { background:rgba(255,114,64,.1);  color:var(--fire2); border:1px solid rgba(255,114,64,.2); }
        .s-preparing::before  { background:var(--fire2); }
        .s-received   { background:rgba(0,212,170,.1);   color:var(--mint); border:1px solid rgba(0,212,170,.2); }
        .s-received::before   { background:var(--mint); }
        .s-cancelled  { background:rgba(255,80,80,.1);   color:#ff6b6b; border:1px solid rgba(255,80,80,.2); }
        .s-cancelled::before  { background:#ff6b6b; }
        .s-validating { background:rgba(149,117,205,.1); color:#b39ddb; border:1px solid rgba(149,117,205,.2); }
        .s-validating::before { background:#b39ddb; }

        /* ACTION */
        .action-form { display:flex; align-items:center; gap:.5rem; flex-wrap:wrap; }
        .status-select {
            background:var(--bg3); border:1px solid var(--border); color:var(--text);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:.82rem;
            padding:.45rem .75rem; border-radius:8px; outline:none; cursor:pointer; transition:border-color .2s;
        }
        .status-select:focus { border-color:var(--border2); }
        .update-btn {
            background:var(--bg3); border:1px solid var(--border); color:var(--text);
            font-family:'Plus Jakarta Sans',sans-serif; font-size:.8rem; font-weight:600;
            padding:.45rem .85rem; border-radius:8px; cursor:pointer; transition:all .2s;
            white-space:nowrap; display:inline-flex; align-items:center; gap:.35rem;
        }
        .update-btn:hover { background:var(--fire); border-color:var(--fire); color:#fff; }

        /* EMPTY */
        .empty-state { text-align:center; padding:4rem 2rem; color:var(--muted); }
        .empty-icon { font-size:3rem; margin-bottom:1rem; opacity:.4; }
        .empty-state h3 { font-family:'Fraunces',serif; font-size:1.3rem; font-weight:700; color:var(--text); margin-bottom:.5rem; }
        .empty-state p { font-size:.88rem; }

        /* FOOTER */
        footer { background:var(--bg2); border-top:1px solid var(--border); padding:3.5rem 2.5rem 2rem; }
        .footer-inner { max-width:1300px; margin:0 auto; }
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

        /* TOAST */
        .toast {
            position:fixed; bottom:2rem; right:2rem;
            background:var(--surface); border:1px solid var(--border2); color:var(--text);
            padding:.75rem 1.25rem; border-radius:12px; font-size:.9rem; font-weight:500;
            z-index:3000; transform:translateY(100px); opacity:0;
            transition:all .3s cubic-bezier(.4,0,.2,1); display:flex; align-items:center; gap:.5rem;
        }
        .toast.show { transform:translateY(0); opacity:1; }

        /* ANIMATIONS */
        @keyframes fadeUp { from{opacity:0;transform:translateY(16px)} to{opacity:1;transform:translateY(0)} }
        .fade-up   { animation:fadeUp .45s ease both; }
        .fade-up-1 { animation-delay:.05s; }
        .fade-up-2 { animation-delay:.1s; }
        .fade-up-3 { animation-delay:.15s; }

        /* RESPONSIVE */
        @media (max-width:1024px) { .stats-grid { grid-template-columns:repeat(2,1fr); } }
        @media (max-width:900px) {
            header { padding:0 1.25rem; }
            .page-wrap { padding:88px 1.25rem 3rem; }
            nav { display:none; }
            .hamburger { display:flex; }
            footer { padding:2.5rem 1.25rem 1.5rem; }
            .footer-grid { grid-template-columns:1fr 1fr; }
        }
        @media (max-width:600px) {
            .stats-grid { grid-template-columns:repeat(2,1fr); gap:.75rem; }
            .stat-card { padding:1.1rem; }
            .stat-num { font-size:1.5rem; }
            .toolbar { flex-direction:column; align-items:stretch; }
            .toolbar-left { flex-direction:column; }
            .search-wrap { max-width:100%; }
            .footer-grid { grid-template-columns:1fr; gap:2rem; }
            .footer-bottom { flex-direction:column; gap:.5rem; text-align:center; }
        }
        @media (min-width:901px) {
            .hamburger { display:none !important; }
            .mobile-nav-overlay, .mobile-nav-drawer { display:none !important; }
        }
    </style>
</head>
<body>

<!-- HEADER -->
<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php"><i class="fas fa-house" style="margin-right:.3rem;font-size:.8rem;"></i>Home</a>
        <a href="restaurant_admin.php">Dashboard</a>
        <a href="restaurant_order_history.php" class="active">Orders</a>
        <a href="profile.php">Profile</a>
        <a href="logout.php">Logout</a>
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
    <a href="restaurant_admin.php"><i class="fas fa-chart-line" style="color:var(--mint);width:16px;"></i> Dashboard</a>
    <a href="restaurant_order_history.php"><i class="fas fa-clock-rotate-left" style="color:var(--gold);width:16px;"></i> Order History</a>
    <div class="nav-divider"></div>
    <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
    <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
</div>

<!-- MAIN -->
<main class="page-wrap">

    <div class="page-header fade-up">
        <div class="page-eyebrow"><i class="fas fa-store"></i> Restaurant Panel</div>
        <h1>Order History</h1>
        <p>Manage and update your incoming orders in real-time.</p>
    </div>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-error fade-up">
            <i class="fas fa-circle-exclamation"></i>
            <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success fade-up">
            <i class="fas fa-circle-check"></i>
            <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
        </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats-grid fade-up fade-up-1">
        <div class="stat-card">
            <div class="stat-icon si-fire"><i class="fas fa-receipt"></i></div>
            <div class="stat-num sn-fire"><?php echo count($orders); ?></div>
            <div class="stat-label">Total Orders</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon si-mint"><i class="fas fa-circle-check"></i></div>
            <div class="stat-num sn-mint"><?php echo $confirmedOrdersCount; ?></div>
            <div class="stat-label">Delivered</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon si-gold"><i class="fas fa-bangladeshi-taka-sign"></i></div>
            <div class="stat-num sn-gold">৳<?php echo number_format($totalRevenue, 0); ?></div>
            <div class="stat-label">Total Revenue</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon si-muted"><i class="fas fa-hourglass-half"></i></div>
            <div class="stat-num sn-muted"><?php echo $pendingCount; ?></div>
            <div class="stat-label">Active Orders</div>
        </div>
    </div>

    <!-- Toolbar -->
    <div class="toolbar fade-up fade-up-2">
        <div class="toolbar-left">
            <div class="search-wrap">
                <i class="fas fa-magnifying-glass"></i>
                <input type="text" id="search-orders" placeholder="Search by order ID or customer…" autocomplete="off"/>
            </div>
            <select class="filter-select" id="filter-status">
                <option value="">All Statuses</option>
                <option value="pending">Pending</option>
                <option value="received">Received</option>
                <option value="validating">Validating</option>
                <option value="preparing">Preparing</option>
                <option value="delivered">Delivered</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>
        <div class="results-count" id="results-count">
            <?php echo count($orders); ?> order<?php echo count($orders) !== 1 ? 's' : ''; ?>
        </div>
    </div>

    <!-- Table -->
    <div class="table-card fade-up fade-up-3">
        <div class="table-scroll">
            <table aria-label="Order history table">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Date</th>
                        <th>Delivery Address</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Update</th>
                    </tr>
                </thead>
                <tbody id="orders-tbody">
                    <?php if (empty($orders)): ?>
                        <tr><td colspan="7">
                            <div class="empty-state">
                                <div class="empty-icon">📦</div>
                                <h3>No Orders Yet</h3>
                                <p>Orders placed at your restaurant will appear here.</p>
                            </div>
                        </td></tr>
                    <?php else: ?>
                        <?php foreach ($orders as $order):
                            $status   = $order['status'] ?? 'pending';
                            $address  = $order['delivery_address'] ?? 'No address';
                            $locLabel = match($status) {
                                'delivered'  => 'Delivered to',
                                'in transit' => 'In transit to',
                                default      => 'Ordered from',
                            };
                            $sCls = 's-' . strtolower(str_replace([' '], ['-'], $status));
                        ?>
                        <tr data-order-id="<?php echo $order['id']; ?>"
                            data-customer="<?php echo strtolower(htmlspecialchars($order['customer_name'] ?? '')); ?>"
                            data-status="<?php echo htmlspecialchars($status); ?>">
                            <td><span class="order-id">#<?php echo htmlspecialchars($order['id']); ?></span></td>
                            <td><div class="customer-name"><?php echo htmlspecialchars($order['customer_name'] ?? 'Unknown'); ?></div></td>
                            <td>
                                <span class="order-date">
                                    <?php echo date('d M Y', strtotime($order['created_at'])); ?><br>
                                    <small style="color:var(--muted2);"><?php echo date('H:i', strtotime($order['created_at'])); ?></small>
                                </span>
                            </td>
                            <td>
                                <div class="location-text">
                                    <strong><?php echo $locLabel; ?></strong>
                                    <?php echo htmlspecialchars($address); ?>
                                </div>
                            </td>
                            <td><span class="order-amount">৳<?php echo number_format($order['total_amount'], 2); ?></span></td>
                            <td>
                                <span class="status-badge <?php echo htmlspecialchars($sCls); ?>">
                                    <?php echo htmlspecialchars(ucfirst($status)); ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST" action="update_order.php" class="action-form">
                                    <input type="hidden" name="order_id"   value="<?php echo htmlspecialchars($order['id']); ?>">
                                    <select name="status" class="status-select" aria-label="Update status #<?php echo $order['id']; ?>">
                                        <?php foreach (['pending','received','validating','preparing','delivered','cancelled'] as $s): ?>
                                        <option value="<?php echo $s; ?>" <?php echo $status === $s ? 'selected' : ''; ?>>
                                            <?php echo ucfirst($s); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" name="update_status" value="1" class="update-btn">
                                        <i class="fas fa-rotate"></i> Update
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</main>

<div class="toast" id="toast"></div>

<!-- FOOTER -->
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
    /* SEARCH & FILTER */
    const searchInput  = document.getElementById('search-orders');
    const filterSelect = document.getElementById('filter-status');
    const resultsCount = document.getElementById('results-count');
    const tbody = document.getElementById('orders-tbody');

    function filterTable() {
        const query  = searchInput.value.toLowerCase().trim();
        const status = filterSelect.value.toLowerCase();
        const rows   = tbody ? tbody.querySelectorAll('tr[data-order-id]') : [];
        let visible  = 0;
        rows.forEach(row => {
            const matchSearch = !query  || String(row.dataset.orderId).includes(query) || (row.dataset.customer || '').includes(query);
            const matchStatus = !status || (row.dataset.status || '') === status;
            const show = matchSearch && matchStatus;
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        if (resultsCount) resultsCount.textContent = `${visible} order${visible !== 1 ? 's' : ''}`;
    }
    if (searchInput)  searchInput.addEventListener('input',  filterTable);
    if (filterSelect) filterSelect.addEventListener('change', filterTable);

    /* SUBMIT FEEDBACK */
    document.querySelectorAll('.action-form').forEach(form => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('.update-btn');
            if (btn) {
                setTimeout(() => {
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving…';
                    btn.disabled = true;
                }, 0);
            }
        });
    });

    /* MOBILE NAV */
    const hamburgerBtn  = document.getElementById('hamburger-btn');
    const mobileDrawer  = document.getElementById('mobile-nav-drawer');
    const mobileOverlay = document.getElementById('mobile-nav-overlay');
    const mobileClose   = document.getElementById('mobile-nav-close');
    function openMobileNav()  { hamburgerBtn.classList.add('open'); mobileDrawer.classList.add('open'); mobileOverlay.classList.add('open'); document.body.style.overflow='hidden'; hamburgerBtn.setAttribute('aria-expanded','true'); }
    function closeMobileNav() { hamburgerBtn.classList.remove('open'); mobileDrawer.classList.remove('open'); mobileOverlay.classList.remove('open'); document.body.style.overflow=''; hamburgerBtn.setAttribute('aria-expanded','false'); }
    if (hamburgerBtn) hamburgerBtn.addEventListener('click', () => mobileDrawer.classList.contains('open') ? closeMobileNav() : openMobileNav());
    if (mobileOverlay) mobileOverlay.addEventListener('click', closeMobileNav);
    if (mobileClose)   mobileClose.addEventListener('click', closeMobileNav);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMobileNav(); });

    /* AUTO DISMISS ALERTS */
    document.querySelectorAll('.alert').forEach(el => {
        setTimeout(() => { el.style.transition='all .4s'; el.style.opacity='0'; el.style.transform='translateY(-8px)'; setTimeout(() => el.remove(), 400); }, 4000);
    });
</script>
</body>
</html>