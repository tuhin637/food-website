<?php
session_start();
include 'includes/db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering order_confirmation.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", order_id: " . ($_GET['order_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || !isset($_GET['order_id'])) {
    $_SESSION['error'] = 'Please log in and select an order.';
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
        $_SESSION['error'] = 'Order not found or you are not authorized to view it.';
        header("Location: order_history.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['error'] = 'Error fetching order details.';
    header("Location: order_history.php");
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT oi.*, mi.name as item_name FROM order_items oi JOIN menu_items mi ON oi.menu_item_id = mi.id WHERE oi.order_id = ?");
    $stmt->execute([$order_id]);
    $order_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $_SESSION['error'] = 'Error fetching order items.';
    header("Location: order_history.php");
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT latitude, longitude FROM delivery_locations WHERE order_id = ?");
    $stmt->execute([$order_id]);
    $coords = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $coords = null;
}

if (!$coords || $coords['latitude'] == 0 || $coords['longitude'] == 0) {
    $coords = ['latitude' => $_SESSION['latitude'] ?? 0, 'longitude' => $_SESSION['longitude'] ?? 0];
}

$location_address = $_SESSION['location_address'] ?? htmlspecialchars($order['delivery_address']);
$location_status  = "Ordered from: $location_address";
if ($order['status'] === 'delivered')   $location_status = "Delivered to: $location_address";
elseif ($order['status'] === 'in transit') $location_status = "In transit to: $location_address";

$status_map = [
    'pending'    => ['icon'=>'fa-clock',        'color'=>'#FFB830','label'=>'Pending'],
    'confirmed'  => ['icon'=>'fa-check-circle', 'color'=>'#00D4AA','label'=>'Confirmed'],
    'preparing'  => ['icon'=>'fa-fire-burner',  'color'=>'#FF7240','label'=>'Preparing'],
    'in transit' => ['icon'=>'fa-motorcycle',   'color'=>'#FF4D1C','label'=>'In Transit'],
    'delivered'  => ['icon'=>'fa-circle-check', 'color'=>'#00D4AA','label'=>'Delivered'],
    'cancelled'  => ['icon'=>'fa-circle-xmark', 'color'=>'#ef4444','label'=>'Cancelled'],
];
$cur_status = strtolower($order['status']);
$badge      = $status_map[$cur_status] ?? ['icon'=>'fa-info-circle','color'=>'#FFB830','label'=>ucfirst($cur_status)];

$steps      = ['pending','confirmed','preparing','in transit','delivered'];
$step_icons = ['fa-clock','fa-check','fa-fire-burner','fa-motorcycle','fa-circle-check'];
$step_labels= ['Placed','Confirmed','Preparing','On the Way','Delivered'];
$cur_step_idx = array_search($cur_status, $steps);
if ($cur_step_idx === false) $cur_step_idx = 0;
$fill_pct = ($cur_status === 'cancelled') ? 0 : round(($cur_step_idx / (count($steps)-1)) * 100);

$subtotal = 0;
foreach ($order_items as $item) $subtotal += $item['price'] * $item['quantity'];

$orderHistoryLink = 'order_history.php';
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin')       $orderHistoryLink = 'admin_order_history.php';
    elseif ($_SESSION['role'] === 'restaurant') $orderHistoryLink = 'restaurant_order_history.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<meta name="description" content="Order Confirmation — TasteKart"/>
<title>TasteKart — Order Confirmed</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,300;0,600;0,900;1,300;1,600&family=Plus+Jakarta+Sans:wght@300;400;500;600&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
:root{--bg:#0E0E0F;--bg2:#161618;--bg3:#1E1E21;--surface:#252529;--border:rgba(255,255,255,0.07);--border2:rgba(255,255,255,0.12);--fire:#FF4D1C;--fire2:#FF7240;--gold:#FFB830;--gold2:#FFD166;--mint:#00D4AA;--text:#F0EFE9;--muted:rgba(240,239,233,0.55);--muted2:rgba(240,239,233,0.3);--r:16px;--r2:24px;}
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
html{scroll-behavior:smooth;}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg);color:var(--text);overflow-x:hidden;line-height:1.6;min-height:100vh;}
::selection{background:var(--fire);color:#fff;}
::-webkit-scrollbar{width:6px;}::-webkit-scrollbar-track{background:var(--bg2);}::-webkit-scrollbar-thumb{background:var(--surface);border-radius:3px;}

/* HEADER */
header{position:fixed;top:0;left:0;right:0;z-index:1000;padding:0 2.5rem;height:68px;display:flex;align-items:center;justify-content:space-between;background:rgba(14,14,15,0.80);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border-bottom:1px solid var(--border);transition:background 0.3s;}
.logo{font-family:'Fraunces',serif;font-size:1.6rem;font-weight:900;letter-spacing:-0.5px;text-decoration:none;background:linear-gradient(135deg,var(--fire),var(--gold));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
nav{display:flex;align-items:center;gap:0.25rem;}
nav a{color:var(--muted);text-decoration:none;font-size:0.88rem;font-weight:500;padding:0.45rem 0.9rem;border-radius:8px;transition:color 0.2s,background 0.2s;}
nav a:hover{color:var(--text);background:var(--bg3);}

/* HAMBURGER */
.hamburger{display:none;flex-direction:column;justify-content:center;align-items:center;width:40px;height:40px;cursor:pointer;background:var(--bg3);border:1px solid var(--border2);border-radius:10px;gap:5px;z-index:1100;transition:background 0.2s;flex-shrink:0;}
.hamburger:hover{background:var(--surface);}
.hamburger span{display:block;width:20px;height:2px;background:var(--text);border-radius:2px;transition:all 0.3s ease;}
.hamburger.open span:nth-child(1){transform:translateY(7px) rotate(45deg);}
.hamburger.open span:nth-child(2){opacity:0;transform:scaleX(0);}
.hamburger.open span:nth-child(3){transform:translateY(-7px) rotate(-45deg);}

/* MOBILE NAV */
.mobile-nav-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:1040;backdrop-filter:blur(2px);}
.mobile-nav-overlay.open{display:block;}
.mobile-nav-drawer{position:fixed;top:0;right:-100%;width:min(280px,80vw);height:100vh;background:var(--bg2);border-left:1px solid var(--border);z-index:1050;padding:80px 1.25rem 2rem;transition:right 0.32s cubic-bezier(0.4,0,0.2,1);overflow-y:auto;display:flex;flex-direction:column;gap:0.35rem;}
.mobile-nav-drawer.open{right:0;}
.mobile-nav-drawer a{display:flex;align-items:center;gap:0.65rem;width:100%;padding:0.75rem 1rem;background:transparent;border-radius:10px;color:var(--muted);font-size:0.95rem;font-weight:500;text-decoration:none;transition:all 0.18s;}
.mobile-nav-drawer a:hover{background:var(--bg3);color:var(--text);}
.mobile-nav-drawer .nav-divider{height:1px;background:var(--border);margin:0.5rem 0;}
.mobile-nav-close-btn{position:absolute;top:1.1rem;right:1.1rem;background:var(--bg3);border:1px solid var(--border);color:var(--muted);width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;transition:all 0.2s;}
.mobile-nav-close-btn:hover{color:var(--text);background:var(--surface);}

/* PAGE */
.page-wrap{max-width:820px;margin:0 auto;padding:100px 1.5rem 4rem;}

/* SUCCESS BANNER */
.success-banner{text-align:center;margin-bottom:2.5rem;animation:fadeUp 0.55s ease both;}
.success-icon{width:72px;height:72px;border-radius:50%;background:rgba(0,212,170,0.12);border:2px solid var(--mint);display:inline-flex;align-items:center;justify-content:center;font-size:2rem;color:var(--mint);margin-bottom:1.25rem;animation:popIn 0.5s 0.2s cubic-bezier(0.175,0.885,0.32,1.275) both;}
.success-banner h1{font-family:'Fraunces',serif;font-size:clamp(1.8rem,5vw,2.8rem);font-weight:900;letter-spacing:-0.5px;background:linear-gradient(135deg,var(--mint),var(--gold));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;margin-bottom:0.5rem;}
.success-banner p{color:var(--muted);font-size:0.95rem;}
.order-id-chip{display:inline-flex;align-items:center;gap:0.4rem;background:var(--bg3);border:1px solid var(--border2);border-radius:999px;padding:0.35rem 1rem;font-size:0.82rem;color:var(--muted2);margin-top:0.75rem;}
.order-id-chip strong{color:var(--text);font-weight:600;}

/* ALERTS */
.alert{display:flex;align-items:center;gap:0.75rem;padding:0.9rem 1.1rem;border-radius:var(--r);margin-bottom:1.25rem;font-size:0.9rem;animation:fadeUp 0.4s ease both;}
.alert-error{background:rgba(239,68,68,0.08);border:1px solid rgba(239,68,68,0.25);color:#f87171;}
.alert-success{background:rgba(0,212,170,0.08);border:1px solid rgba(0,212,170,0.25);color:var(--mint);}

/* CARD */
.card{background:var(--bg2);border:1px solid var(--border);border-radius:var(--r2);padding:1.75rem;margin-bottom:1.25rem;animation:fadeUp 0.5s ease both;}
.card:nth-child(2){animation-delay:0.05s;}.card:nth-child(3){animation-delay:0.10s;}.card:nth-child(4){animation-delay:0.15s;}.card:nth-child(5){animation-delay:0.2s;}.card:nth-child(6){animation-delay:0.25s;}
.card-header{display:flex;align-items:center;gap:0.65rem;margin-bottom:1.25rem;padding-bottom:1rem;border-bottom:1px solid var(--border);}
.card-icon{width:36px;height:36px;border-radius:10px;background:var(--bg3);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;font-size:0.9rem;color:var(--fire2);flex-shrink:0;}
.card-header h2{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:600;letter-spacing:-0.2px;}

/* STATUS BADGE */
.status-badge{display:inline-flex;align-items:center;gap:0.5rem;padding:0.4rem 0.9rem;border-radius:999px;font-size:0.8rem;font-weight:600;border:1px solid;}

/* PROGRESS BAR */
.progress-wrap{position:relative;padding:0.25rem 0;}
.progress-track{position:absolute;top:50%;left:0;right:0;height:2px;background:var(--border);transform:translateY(-50%);z-index:0;}
.progress-fill{position:absolute;top:50%;left:0;height:2px;background:linear-gradient(90deg,var(--mint),var(--fire2));transform:translateY(-50%);z-index:1;width:0;transition:width 0.8s ease;}
.status-progress{display:flex;align-items:flex-start;justify-content:space-between;position:relative;z-index:2;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;gap:0.25rem;}
.status-progress::-webkit-scrollbar{display:none;}
.step{display:flex;flex-direction:column;align-items:center;gap:0.5rem;flex:1;min-width:58px;text-align:center;}
.step-dot{width:36px;height:36px;border-radius:50%;background:var(--bg3);border:2px solid var(--border2);display:flex;align-items:center;justify-content:center;font-size:0.8rem;color:var(--muted2);transition:all 0.3s ease;}
.step.done .step-dot{background:rgba(0,212,170,0.15);border-color:var(--mint);color:var(--mint);}
.step.active .step-dot{background:rgba(255,77,28,0.15);border-color:var(--fire);color:var(--fire);box-shadow:0 0 0 4px rgba(255,77,28,0.12);animation:pulse-dot 2s infinite;}
.step-label{font-size:0.68rem;color:var(--muted2);font-weight:500;white-space:nowrap;text-transform:uppercase;letter-spacing:0.04em;}
.step.done .step-label{color:var(--muted);}.step.active .step-label{color:var(--text);}

/* INFO GRID */
.info-grid{display:grid;grid-template-columns:1fr 1fr;gap:1.1rem;}
.info-item{display:flex;flex-direction:column;gap:0.3rem;}
.info-label{font-size:0.71rem;text-transform:uppercase;letter-spacing:0.07em;color:var(--muted2);font-weight:600;}
.info-value{font-size:0.92rem;color:var(--text);font-weight:500;}
.info-value.highlight{color:var(--gold);font-weight:700;font-size:1.05rem;}
.info-value.muted{color:var(--muted);font-size:0.88rem;line-height:1.5;}

/* ITEMS */
.items-list{display:flex;flex-direction:column;gap:0.55rem;}
.item-row{display:flex;align-items:center;justify-content:space-between;padding:0.85rem 1rem;background:var(--bg3);border:1px solid var(--border);border-radius:var(--r);transition:border-color 0.2s;}
.item-row:hover{border-color:var(--border2);}
.item-left{display:flex;align-items:center;gap:0.75rem;}
.item-qty{width:28px;height:28px;border-radius:8px;background:rgba(255,77,28,0.12);border:1px solid rgba(255,77,28,0.25);color:var(--fire2);font-size:0.78rem;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.item-name{font-size:0.9rem;font-weight:500;color:var(--text);}
.item-price{font-size:0.9rem;font-weight:600;color:var(--gold2);white-space:nowrap;}

/* TOTALS */
.totals{margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border);}
.total-row{display:flex;justify-content:space-between;align-items:center;padding:0.35rem 0;font-size:0.88rem;color:var(--muted);}
.total-row.grand{font-size:1.05rem;font-weight:700;color:var(--text);padding-top:0.75rem;margin-top:0.25rem;border-top:1px solid var(--border);}
.total-row.grand .val{color:var(--gold);}

/* MAP */
.map-box{background:var(--bg3);border:1px solid var(--border);border-radius:var(--r);height:190px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:0.5rem;color:var(--muted2);font-size:0.88rem;}
.map-box i{font-size:2rem;color:var(--fire2);margin-bottom:0.25rem;}
.coords{font-size:0.77rem;color:var(--muted2);font-family:monospace;}

/* ACTIONS */
.action-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:0.75rem;}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:0.5rem;padding:0.8rem 1rem;border-radius:var(--r);font-family:'Plus Jakarta Sans',sans-serif;font-size:0.85rem;font-weight:600;text-decoration:none;cursor:pointer;border:none;transition:all 0.2s ease;white-space:nowrap;}
.btn-primary{background:var(--fire);color:#fff;}
.btn-primary:hover{background:var(--fire2);transform:translateY(-1px);box-shadow:0 8px 20px rgba(255,77,28,0.25);}
.btn-secondary{background:var(--bg3);color:var(--text);border:1px solid var(--border2);}
.btn-secondary:hover{background:var(--surface);transform:translateY(-1px);}
.btn-ghost{background:transparent;color:var(--muted);border:1px solid var(--border);}
.btn-ghost:hover{color:var(--text);border-color:var(--border2);background:var(--bg3);}

/* FOOTER */
footer{background:var(--bg2);border-top:1px solid var(--border);padding:3.5rem 2.5rem 2rem;}
.footer-grid{display:grid;grid-template-columns:2fr 1fr 1fr;gap:3rem;margin-bottom:2.5rem;max-width:1200px;margin-left:auto;margin-right:auto;}
.footer-desc{font-size:0.88rem;color:var(--muted);line-height:1.7;margin:1rem 0;}
.footer-contact{font-size:0.82rem;color:var(--muted2);}
.footer-col h4{font-size:0.78rem;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;color:var(--muted);margin-bottom:1rem;}
.footer-col a{display:block;color:var(--muted);text-decoration:none;font-size:0.88rem;padding:0.3rem 0;transition:color 0.2s;}
.footer-col a:hover{color:var(--text);}
.social-row{display:flex;gap:0.6rem;margin-top:0.25rem;}
.social-link{width:36px;height:36px;background:var(--bg3);border:1px solid var(--border);color:var(--muted);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:0.9rem;text-decoration:none;transition:all 0.2s;}
.social-link:hover{color:var(--text);border-color:var(--border2);background:var(--surface);}
.footer-bottom{border-top:1px solid var(--border);padding-top:1.5rem;display:flex;align-items:center;justify-content:space-between;max-width:1200px;margin:0 auto;}
.footer-bottom p{font-size:0.8rem;color:var(--muted2);}
.pay-badges{display:flex;gap:0.5rem;flex-wrap:wrap;margin-top:1.5rem;}
.pay-badge{background:var(--bg3);border:1px solid var(--border);border-radius:6px;padding:0.3rem 0.7rem;font-size:0.75rem;color:var(--muted);}

/* ANIMATIONS */
@keyframes fadeUp{from{opacity:0;transform:translateY(16px);}to{opacity:1;transform:translateY(0);}}
@keyframes popIn{from{transform:scale(0.6);opacity:0;}to{transform:scale(1);opacity:1;}}
@keyframes pulse-dot{0%,100%{box-shadow:0 0 0 4px rgba(255,77,28,0.12);}50%{box-shadow:0 0 0 8px rgba(255,77,28,0.05);}}

/* RESPONSIVE */
@media(max-width:900px){
    .footer-grid{grid-template-columns:1fr 1fr;}
    header{padding:0 1.25rem;}
    .hamburger{display:flex;}
    nav{display:none;}
}
@media(max-width:600px){
    .page-wrap{padding:88px 1rem 3rem;}
    .card{padding:1.25rem;}
    .info-grid{grid-template-columns:1fr;}
    .action-grid{grid-template-columns:1fr;}
    .footer-grid{grid-template-columns:1fr;gap:2rem;}
    .footer-bottom{flex-direction:column;gap:0.5rem;text-align:center;}
    footer{padding:2.5rem 1.25rem 1.5rem;}
}
@media(max-width:480px){
    .success-banner h1{font-size:1.6rem;}
    .step{min-width:50px;}.step-label{font-size:0.6rem;}
    .action-grid{grid-template-columns:1fr 1fr;}
}
</style>
</head>
<body>

<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php">Home</a>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Orders</a>
        <a href="profile.php">Profile</a>
        <a href="logout.php">Logout</a>
    </nav>
    <div style="display:flex;align-items:center;">
        <button class="hamburger" id="hamburger-btn" aria-label="Menu" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </div>
</header>

<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer" role="navigation" aria-label="Mobile menu">
    <button class="mobile-nav-close-btn" id="mobile-nav-close" aria-label="Close menu">✕</button>
    <a href="index.php"><i class="fas fa-house" style="color:var(--fire2);width:16px;"></i> Home</a>
    <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>"><i class="fas fa-clock-rotate-left" style="color:var(--mint);width:16px;"></i> My Orders</a>
    <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
    <div class="nav-divider"></div>
    <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
</div>

<div class="page-wrap">

<?php if(isset($_SESSION['success'])): ?>
<div class="alert alert-success"><i class="fas fa-circle-check"></i><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if(isset($_SESSION['error'])): ?>
<div class="alert alert-error"><i class="fas fa-circle-exclamation"></i><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<!-- SUCCESS BANNER -->
<div class="success-banner">
    <div class="success-icon"><i class="fas fa-check"></i></div>
    <h1>Order Confirmed!</h1>
    <p>Your order has been placed. Sit back and relax!</p>
    <div class="order-id-chip">
        <i class="fas fa-receipt" style="color:var(--fire2);font-size:.8rem;"></i>
        Order <strong>#<?php echo htmlspecialchars($order['id']); ?></strong>
        &nbsp;·&nbsp;
        <?php echo htmlspecialchars($order['restaurant_name']); ?>
    </div>
</div>

<!-- PROGRESS CARD -->
<div class="card">
    <div class="card-header">
        <div class="card-icon"><i class="fas fa-route"></i></div>
        <h2>Order Progress</h2>
        <div style="margin-left:auto;">
            <?php
            $color = $badge['color'];
            echo "<span class='status-badge' style='color:{$color};border-color:{$color}33;background:{$color}12;'><i class='fas {$badge['icon']}'></i> {$badge['label']}</span>";
            ?>
        </div>
    </div>
    <div class="progress-wrap">
        <div class="progress-track"></div>
        <div class="progress-fill" id="pfill"></div>
        <div class="status-progress">
            <?php foreach($steps as $i => $s):
                $cls = '';
                if($cur_status !== 'cancelled'){
                    if($i < $cur_step_idx)       $cls = 'done';
                    elseif($i === $cur_step_idx) $cls = 'active';
                }
            ?>
            <div class="step <?php echo $cls; ?>">
                <div class="step-dot"><i class="fas <?php echo $step_icons[$i]; ?>"></i></div>
                <span class="step-label"><?php echo $step_labels[$i]; ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ORDER DETAILS CARD -->
<div class="card">
    <div class="card-header">
        <div class="card-icon"><i class="fas fa-circle-info"></i></div>
        <h2>Order Details</h2>
    </div>
    <div class="info-grid">
        <div class="info-item">
            <span class="info-label">Total Amount</span>
            <span class="info-value highlight">BDT <?php echo number_format($order['total_amount'],2); ?></span>
        </div>
        <div class="info-item">
            <span class="info-label">Est. Delivery</span>
            <span class="info-value"><?php echo htmlspecialchars($order['estimated_delivery'] ?? '30–45 min'); ?></span>
        </div>
        <div class="info-item">
            <span class="info-label">Delivery Address</span>
            <span class="info-value muted"><?php echo htmlspecialchars($order['delivery_address']); ?></span>
        </div>
        <div class="info-item">
            <span class="info-label">Location Status</span>
            <span class="info-value muted"><?php echo htmlspecialchars($location_status); ?></span>
        </div>
        <?php if(!empty($order['payment_method'])): ?>
        <div class="info-item">
            <span class="info-label">Payment</span>
            <span class="info-value"><?php echo htmlspecialchars($order['payment_method']); ?></span>
        </div>
        <?php endif; ?>
        <div class="info-item">
            <span class="info-label">Placed At</span>
            <span class="info-value"><?php echo date('d M Y, g:i A', strtotime($order['created_at'])); ?></span>
        </div>
    </div>
</div>

<!-- ORDER ITEMS CARD -->
<div class="card">
    <div class="card-header">
        <div class="card-icon"><i class="fas fa-utensils"></i></div>
        <h2>Order Items</h2>
        <span style="margin-left:auto;font-size:0.8rem;color:var(--muted2);"><?php echo count($order_items); ?> item<?php echo count($order_items)!==1?'s':''; ?></span>
    </div>
    <div class="items-list">
        <?php foreach($order_items as $item): ?>
        <div class="item-row">
            <div class="item-left">
                <div class="item-qty">×<?php echo (int)$item['quantity']; ?></div>
                <span class="item-name"><?php echo htmlspecialchars($item['item_name']); ?></span>
            </div>
            <span class="item-price">BDT <?php echo number_format($item['price']*$item['quantity'],2); ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="totals">
        <div class="total-row"><span>Subtotal</span><span>BDT <?php echo number_format($subtotal,2); ?></span></div>
        <div class="total-row"><span>Delivery Fee</span><span>BDT <?php echo number_format(max(0,$order['total_amount']-$subtotal),2); ?></span></div>
        <div class="total-row grand"><span>Total Paid</span><span class="val">BDT <?php echo number_format($order['total_amount'],2); ?></span></div>
    </div>
</div>

<!-- LOCATION CARD -->
<?php if($coords['latitude']!=0 && $coords['longitude']!=0): ?>
<div class="card">
    <div class="card-header">
        <div class="card-icon"><i class="fas fa-location-dot"></i></div>
        <h2>Delivery Location</h2>
    </div>
    <div class="map-box">
        <i class="fas fa-map-location-dot"></i>
        <span><?php echo htmlspecialchars($order['delivery_address']); ?></span>
        <span class="coords"><?php echo number_format($coords['latitude'],6); ?>, <?php echo number_format($coords['longitude'],6); ?></span>
    </div>
</div>
<?php endif; ?>

<!-- ACTIONS -->
<div class="card">
    <div class="action-grid">
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>" class="btn btn-secondary">
            <i class="fas fa-clock-rotate-left"></i> Order History
        </a>
        <a href="review.php?order_id=<?php echo (int)$order['id']; ?>" class="btn btn-primary">
            <i class="fas fa-star"></i> Write Review
        </a>
        <a href="download_file.php?order_id=<?php echo (int)$order['id']; ?>&type=pdf" class="btn btn-ghost" onclick="return confirm('Download PDF receipt?')">
            <i class="fas fa-file-arrow-down"></i> Receipt
        </a>
    </div>
</div>

</div><!-- /.page-wrap -->

<footer>
    <div class="footer-grid">
        <div>
            <a href="index.php" class="logo">TasteKart</a>
            <p class="footer-desc">Delivering joy, one meal at a time. Bringing you the best local flavors with fast, reliable service across Bangladesh.</p>
            <p class="footer-contact"><i class="fas fa-phone" style="margin-right:.4rem;"></i>+880 01792920637 &nbsp;|&nbsp; tastekart@gmail.com</p>
            <div class="pay-badges">
                <span class="pay-badge">bKash</span>
                <span class="pay-badge">Nagad</span>
                <span class="pay-badge">Rocket</span>
            </div>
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
        </div>
    </div>
    <div class="footer-bottom">
        <p>© 2025 TasteKart. All rights reserved.</p>
        <p>Designed by Tuhinuzzaman Tuhin</p>
    </div>
</footer>

<script>
// Progress fill animate
window.addEventListener('DOMContentLoaded',()=>{
    setTimeout(()=>{
        const pf = document.getElementById('pfill');
        if(pf) pf.style.width='<?php echo $fill_pct; ?>%';
    },300);
});

// Mobile Nav
const hBtn  = document.getElementById('hamburger-btn');
const mDraw = document.getElementById('mobile-nav-drawer');
const mOver = document.getElementById('mobile-nav-overlay');
const mCls  = document.getElementById('mobile-nav-close');
function openNav(){hBtn.classList.add('open');mDraw.classList.add('open');mOver.classList.add('open');document.body.style.overflow='hidden';hBtn.setAttribute('aria-expanded','true');}
function closeNav(){hBtn.classList.remove('open');mDraw.classList.remove('open');mOver.classList.remove('open');document.body.style.overflow='';hBtn.setAttribute('aria-expanded','false');}
if(hBtn) hBtn.addEventListener('click',()=>mDraw.classList.contains('open')?closeNav():openNav());
if(mOver) mOver.addEventListener('click',closeNav);
if(mCls)  mCls.addEventListener('click',closeNav);
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeNav();});
</script>
</body>
</html>
