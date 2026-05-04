<?php
session_start();
include 'includes/db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Step 1: Entering payment.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id());
error_log("Step 2: Session data in payment.php: " . json_encode($_SESSION, JSON_PRETTY_PRINT));

if (!isset($_SESSION['user_id'])) {
    error_log("Step 3: User not logged in, redirecting to login.php");
    $_SESSION['error'] = 'Please log in to continue with payment.';
    session_write_close();
    header("Location: login.php");
    exit;
}

date_default_timezone_set('Asia/Dhaka');

if (!isset($_SESSION['cart']) || empty($_SESSION['cart'])) {
    $_SESSION['error'] = 'Your cart is empty. Please add items to proceed.';
    session_write_close();
    header("Location: index.php");
    exit;
}

if (!isset($_SESSION['delivery_address']) || empty($_SESSION['delivery_address'])) {
    $_SESSION['error'] = 'Delivery address is missing. Please go back to checkout.';
    header("Location: checkout.php");
    exit;
}

if (!isset($_SESSION['latitude']) || !isset($_SESSION['longitude']) || $_SESSION['latitude'] == 0 || $_SESSION['longitude'] == 0) {
    $_SESSION['error'] = 'Please provide your location coordinates to proceed.';
    header("Location: checkout.php");
    exit;
}

$cart = $_SESSION['cart'];
$total_amount = array_sum(array_map(function($item) {
    return $item['price'] * $item['qty'];
}, $cart));

$discount_percentage = isset($_SESSION['discount_percentage']) ? $_SESSION['discount_percentage'] : 0;
$discount_amount = $total_amount * ($discount_percentage / 100);
$final_amount = $total_amount - $discount_amount;

$restaurant_id = $cart[0]['restaurant_id'] ?? 0;

try {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'restaurant'");
    $stmt->execute([$restaurant_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'Invalid restaurant selected.';
        header("Location: checkout.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['error'] = 'Error processing payment. Please try again.';
    header("Location: checkout.php");
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['payment_method']) && isset($_POST['phone_number']) && isset($_POST['otp_code'])) {
    $payment_method = trim($_POST['payment_method'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $otp_code = trim($_POST['otp_code'] ?? '');
    $delivery_address = $_SESSION['delivery_address'];
    $latitude = $_SESSION['latitude'] ?? 0;
    $longitude = $_SESSION['longitude'] ?? 0;

    $valid_payment_methods = ['bkash', 'nagad', 'rocket'];
    if (!in_array($payment_method, $valid_payment_methods)) {
        $error = 'Invalid payment method selected.';
    } elseif (empty($phone_number) || !preg_match('/^\+?1?\d{10,15}$/', $phone_number)) {
        $error = 'Please enter a valid phone number (e.g., +8801234567890).';
    } elseif (empty($otp_code)) {
        $error = 'Please enter the OTP code received.';
    } elseif (empty($delivery_address)) {
        $error = 'Delivery address is missing.';
    } elseif (!$restaurant_id) {
        $error = 'Restaurant information is missing from the cart.';
    } else {
        if (!isset($_SESSION['otp_code']) || !isset($_SESSION['otp_timestamp']) || !isset($_SESSION['otp_expires'])) {
            $error = 'No valid OTP available. Please request a new one.';
        } elseif (time() - $_SESSION['otp_timestamp'] > $_SESSION['otp_expires']) {
            $error = 'OTP has expired. Please request a new one.';
            unset($_SESSION['otp_code'], $_SESSION['otp_timestamp'], $_SESSION['otp_expires']);
        } elseif (trim($otp_code) !== trim($_SESSION['otp_code'])) {
            $error = 'Invalid OTP code. Please check and try again.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO orders (user_id, restaurant_id, total_amount, status, delivery_address, created_at, estimated_delivery) VALUES (?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 1 HOUR))");
                $stmt->execute([$_SESSION['user_id'], $restaurant_id, $final_amount, 'validating', $delivery_address]);
                $order_id = $pdo->lastInsertId();

                foreach ($cart as $item) {
                    $stmt = $pdo->prepare("INSERT INTO order_items (order_id, menu_item_id, quantity, price) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$order_id, $item['id'], $item['qty'], $item['price']]);
                }

                $stmt = $pdo->prepare("INSERT INTO payment_transactions (order_id, payment_method, phone_number, otp_code, amount) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$order_id, $payment_method, $phone_number, $otp_code, $final_amount]);

                $stmt = $pdo->prepare("INSERT INTO delivery_locations (order_id, latitude, longitude) VALUES (?, ?, ?)");
                $stmt->execute([$order_id, $latitude, $longitude]);

                $pdo->commit();
                unset($_SESSION['cart'], $_SESSION['promo_code'], $_SESSION['discount_percentage'], $_SESSION['delivery_address'], $_SESSION['latitude'], $_SESSION['longitude'], $_SESSION['otp_code'], $_SESSION['otp_timestamp'], $_SESSION['otp_expires']);
                session_write_close();
                header("Location: order_confirmation.php?order_id=$order_id");
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = 'Error processing payment: ' . $e->getMessage();
            }
        }
    }
}

$orderHistoryLink = '#';
if (isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin': $orderHistoryLink = 'admin_order_history.php'; break;
        case 'customer': $orderHistoryLink = 'order_history.php'; break;
        case 'restaurant': $orderHistoryLink = 'restaurant_order_history.php'; break;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="description" content="Complete your payment on TasteKart with secure OTP verification."/>
    <title>Payment — TasteKart</title>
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
        header{position:fixed;top:0;left:0;right:0;z-index:1000;padding:0 2.5rem;height:68px;display:flex;align-items:center;justify-content:space-between;background:rgba(14,14,15,0.85);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border-bottom:1px solid var(--border);transition:background .3s;}
        .logo{font-family:'Fraunces',serif;font-size:1.6rem;font-weight:900;letter-spacing:-.5px;text-decoration:none;background:linear-gradient(135deg,var(--fire),var(--gold));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
        nav{display:flex;align-items:center;gap:.25rem;}
        nav a{color:var(--muted);text-decoration:none;font-size:.88rem;font-weight:500;padding:.45rem .9rem;border-radius:8px;transition:color .2s,background .2s;}
        nav a:hover{color:var(--text);background:var(--bg3);}

        /* HAMBURGER */
        .hamburger{display:none;flex-direction:column;justify-content:center;align-items:center;width:40px;height:40px;cursor:pointer;background:var(--bg3);border:1px solid var(--border2);border-radius:10px;gap:5px;z-index:1100;transition:background .2s;flex-shrink:0;}
        .hamburger:hover{background:var(--surface);}
        .hamburger span{display:block;width:20px;height:2px;background:var(--text);border-radius:2px;transition:all .3s ease;}
        .hamburger.open span:nth-child(1){transform:translateY(7px) rotate(45deg);}
        .hamburger.open span:nth-child(2){opacity:0;transform:scaleX(0);}
        .hamburger.open span:nth-child(3){transform:translateY(-7px) rotate(-45deg);}

        /* MOBILE NAV */
        .mobile-nav-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:1040;backdrop-filter:blur(2px);}
        .mobile-nav-overlay.open{display:block;}
        .mobile-nav-drawer{position:fixed;top:0;right:-100%;width:min(280px,80vw);height:100vh;background:var(--bg2);border-left:1px solid var(--border);z-index:1050;padding:80px 1.25rem 2rem;transition:right .32s cubic-bezier(.4,0,.2,1);overflow-y:auto;display:flex;flex-direction:column;gap:.35rem;}
        .mobile-nav-drawer.open{right:0;}
        .mobile-nav-drawer a,.mobile-nav-drawer button{display:flex;align-items:center;gap:.65rem;width:100%;padding:.75rem 1rem;background:transparent;border:none;border-radius:10px;color:var(--muted);font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;font-weight:500;text-decoration:none;cursor:pointer;transition:all .18s;text-align:left;}
        .mobile-nav-drawer a:hover,.mobile-nav-drawer button:hover{background:var(--bg3);color:var(--text);}
        .nav-divider{height:1px;background:var(--border);margin:.5rem 0;border-radius:1px;}
        .nav-cta{background:var(--fire)!important;color:#fff!important;padding:.8rem 1rem!important;border-radius:10px!important;font-weight:600!important;margin-top:.5rem!important;}
        .nav-cta:hover{background:var(--fire2)!important;}
        .mobile-nav-close-btn{position:absolute;top:1.1rem;right:1.1rem;background:var(--bg3);border:1px solid var(--border);color:var(--muted);width:32px;height:32px;border-radius:8px;cursor:pointer;font-size:1rem;display:flex;align-items:center;justify-content:center;transition:all .2s;}
        .mobile-nav-close-btn:hover{color:var(--text);background:var(--surface);}

        /* PAGE */
        .page-wrapper{min-height:100vh;padding:100px 2.5rem 4rem;display:flex;flex-direction:column;align-items:center;}

        /* BREADCRUMB */
        .breadcrumb{width:100%;max-width:820px;display:flex;align-items:center;gap:.5rem;margin-bottom:2rem;font-size:.82rem;color:var(--muted2);}
        .breadcrumb a{color:var(--muted);text-decoration:none;transition:color .2s;}
        .breadcrumb a:hover{color:var(--text);}
        .breadcrumb .sep{color:var(--muted2);}
        .breadcrumb .current{color:var(--fire2);}

        /* PROGRESS */
        .progress-bar{width:100%;max-width:820px;display:flex;align-items:center;margin-bottom:2.5rem;}
        .progress-step{display:flex;flex-direction:column;align-items:center;gap:.4rem;flex:1;}
        .step-circle{width:36px;height:36px;border-radius:50%;border:2px solid var(--border2);background:var(--bg3);display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:700;color:var(--muted);transition:all .3s;position:relative;z-index:2;}
        .step-circle.done{background:var(--mint);border-color:var(--mint);color:var(--bg);}
        .step-circle.active{background:var(--fire);border-color:var(--fire);color:#fff;box-shadow:0 0 0 4px rgba(255,77,28,.2);}
        .step-label{font-size:.72rem;font-weight:600;color:var(--muted2);text-transform:uppercase;letter-spacing:.05em;}
        .step-label.active{color:var(--fire2);}
        .step-label.done{color:var(--mint);}
        .progress-line{flex:1;height:2px;background:var(--border);margin-bottom:1.6rem;}
        .progress-line.done{background:var(--mint);}

        /* LAYOUT */
        .payment-layout{width:100%;max-width:820px;display:grid;grid-template-columns:1fr 320px;gap:1.5rem;align-items:start;}

        /* CARD */
        .card{background:var(--bg2);border:1px solid var(--border);border-radius:var(--r2);overflow:hidden;margin-bottom:1.25rem;}
        .card:last-child{margin-bottom:0;}
        .card-header{padding:1.4rem 1.75rem;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:.75rem;}
        .card-header .icon{width:38px;height:38px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0;}
        .icon-fire{background:rgba(255,77,28,.12);color:var(--fire2);}
        .icon-gold{background:rgba(255,184,48,.12);color:var(--gold);}
        .icon-mint{background:rgba(0,212,170,.12);color:var(--mint);}
        .card-header h2{font-family:'Fraunces',serif;font-size:1.12rem;font-weight:600;color:var(--text);}
        .card-body{padding:1.75rem;}

        /* ALERTS */
        .alert{padding:.85rem 1rem;border-radius:12px;font-size:.88rem;font-weight:500;margin-bottom:1.5rem;display:flex;align-items:flex-start;gap:.65rem;animation:fadeUp .4s ease both;}
        .alert-error{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);color:#fc8181;}
        .alert-success{background:rgba(0,212,170,.08);border:1px solid rgba(0,212,170,.2);color:var(--mint);}

        /* METHOD PILLS */
        .method-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:.75rem;margin-bottom:1.5rem;}
        .method-pill{cursor:pointer;border:2px solid var(--border);border-radius:14px;padding:1rem .75rem;background:var(--bg3);text-align:center;transition:all .2s;display:flex;flex-direction:column;align-items:center;gap:.5rem;user-select:none;}
        .method-pill:hover{border-color:var(--border2);background:var(--surface);}
        .method-pill.selected{border-color:var(--fire);background:rgba(255,77,28,.08);}
        .method-pill input[type="radio"]{display:none;}
        .method-logo{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;letter-spacing:0;}
        .bkash-logo{background:#E2136E;color:#fff;}
        .nagad-logo{background:#F7941D;color:#fff;}
        .rocket-logo{background:#8B3FC8;color:#fff;}
        .method-name{font-size:.8rem;font-weight:600;color:var(--muted);}
        .method-pill.selected .method-name{color:var(--text);}
        .method-check{width:18px;height:18px;border-radius:50%;border:2px solid var(--border2);display:flex;align-items:center;justify-content:center;font-size:.65rem;color:transparent;transition:all .2s;}
        .method-pill.selected .method-check{background:var(--fire);border-color:var(--fire);color:#fff;}

        /* FORM */
        .form-group{margin-bottom:1.25rem;}
        .form-label{display:block;font-size:.78rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem;}
        .form-control{width:100%;background:var(--bg3);border:1px solid var(--border2);color:var(--text);font-family:'Plus Jakarta Sans',sans-serif;font-size:.95rem;padding:.75rem 1rem;border-radius:12px;outline:none;transition:all .2s;}
        .form-control:focus{border-color:var(--fire);box-shadow:0 0 0 3px rgba(255,77,28,.12);}
        .form-control::placeholder{color:var(--muted2);}
        .input-group{display:flex;gap:.5rem;}
        .input-group .form-control{flex:1;}

        /* OTP */
        .otp-section{background:var(--bg3);border:1px solid var(--border);border-radius:14px;padding:1.25rem;margin-top:1.25rem;display:none;}
        .otp-section.visible{display:block;animation:fadeUp .35s ease both;}
        .otp-hint{font-size:.82rem;color:var(--muted);margin-bottom:1rem;display:flex;align-items:center;gap:.4rem;}
        .otp-hint i{color:var(--mint);}
        .otp-digits{display:flex;gap:.6rem;margin-bottom:.75rem;}
        .otp-digit{width:56px;height:60px;background:var(--bg2);border:2px solid var(--border2);border-radius:12px;text-align:center;font-size:1.6rem;font-weight:700;color:var(--text);font-family:'Fraunces',serif;outline:none;transition:all .2s;}
        .otp-digit:focus{border-color:var(--fire);box-shadow:0 0 0 3px rgba(255,77,28,.15);}
        .otp-digit.filled{border-color:var(--mint);background:rgba(0,212,170,.05);}
        .otp-timer{font-size:.78rem;color:var(--muted2);text-align:right;}
        .otp-timer span{color:var(--gold);font-weight:600;}

        /* BUTTONS */
        .btn{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;padding:.75rem 1.25rem;border-radius:12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:600;cursor:pointer;transition:all .22s;border:none;white-space:nowrap;}
        .btn-primary{background:linear-gradient(135deg,var(--fire),var(--fire2));color:#fff;width:100%;padding:.9rem;font-size:.95rem;}
        .btn-primary:hover:not(:disabled){transform:translateY(-2px);box-shadow:0 10px 28px rgba(255,77,28,.35);}
        .btn-primary:disabled{opacity:.45;cursor:not-allowed;transform:none;box-shadow:none;}
        .btn-outline{background:var(--bg3);color:var(--text);border:1px solid var(--border2);flex-shrink:0;}
        .btn-outline:hover:not(:disabled){background:var(--surface);}
        .btn-outline:disabled{opacity:.45;cursor:not-allowed;}
        .btn-ghost{background:transparent;color:var(--muted);border:1px solid var(--border);width:100%;}
        .btn-ghost:hover{background:var(--bg3);color:var(--text);}

        /* SECURE BADGE */
        .secure-badge{display:flex;align-items:center;justify-content:center;gap:.4rem;margin-top:1rem;font-size:.78rem;color:var(--muted2);}
        .secure-badge i{color:var(--mint);font-size:.8rem;}

        /* SUMMARY */
        .summary-item{display:flex;align-items:center;gap:.75rem;padding:.65rem 0;border-bottom:1px solid var(--border);}
        .summary-item:last-child{border-bottom:none;}
        .item-emoji{width:36px;height:36px;background:var(--bg3);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;}
        .item-info{flex:1;min-width:0;}
        .item-name{font-size:.88rem;font-weight:500;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
        .item-qty{font-size:.78rem;color:var(--muted);}
        .item-price{font-size:.88rem;font-weight:600;color:var(--gold);flex-shrink:0;}

        /* TOTALS */
        .totals{margin-top:.5rem;}
        .total-row{display:flex;justify-content:space-between;align-items:center;padding:.45rem 0;font-size:.88rem;}
        .total-row .t-label{color:var(--muted);}
        .total-row .t-value{font-weight:600;color:var(--text);}
        .total-row.discount .t-value{color:var(--mint);}
        .total-row.grand{border-top:1px solid var(--border);margin-top:.5rem;padding-top:.85rem;}
        .total-row.grand .t-label{font-size:.95rem;font-weight:700;color:var(--text);}
        .total-row.grand .t-value{font-family:'Fraunces',serif;font-size:1.3rem;font-weight:900;color:var(--gold);}

        /* DELIVERY INFO */
        .delivery-info{background:var(--bg3);border:1px solid var(--border);border-radius:12px;padding:.9rem 1rem;margin-top:1rem;display:flex;gap:.65rem;align-items:flex-start;}
        .delivery-info .d-icon{color:var(--fire2);margin-top:2px;font-size:.85rem;}
        .delivery-info .addr{font-size:.82rem;color:var(--muted);line-height:1.5;}
        .delivery-info .addr strong{color:var(--text);display:block;font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.2rem;}

        /* FOOTER */
        footer{background:var(--bg2);border-top:1px solid var(--border);padding:3.5rem 2.5rem 2rem;}
        .footer-grid{max-width:1200px;margin:0 auto;display:grid;grid-template-columns:2fr 1fr 1fr;gap:3rem;margin-bottom:2.5rem;}
        .footer-desc{font-size:.88rem;color:var(--muted);line-height:1.7;margin:1rem 0;}
        .footer-contact{font-size:.82rem;color:var(--muted2);}
        .footer-col h4{font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin-bottom:1rem;}
        .footer-col a{display:block;color:var(--muted);text-decoration:none;font-size:.88rem;padding:.3rem 0;transition:color .2s;}
        .footer-col a:hover{color:var(--text);}
        .social-row{display:flex;gap:.6rem;margin-top:.25rem;}
        .social-link{width:36px;height:36px;background:var(--bg3);border:1px solid var(--border);color:var(--muted);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.9rem;text-decoration:none;transition:all .2s;}
        .social-link:hover{color:var(--text);border-color:var(--border2);background:var(--surface);}
        .footer-bottom{max-width:1200px;margin:0 auto;border-top:1px solid var(--border);padding-top:1.5rem;display:flex;align-items:center;justify-content:space-between;}
        .footer-bottom p{font-size:.8rem;color:var(--muted2);}

        /* ANIMATIONS */
        @keyframes fadeUp{from{opacity:0;transform:translateY(16px);}to{opacity:1;transform:translateY(0);}}
        .fade-up{animation:fadeUp .45s ease both;}
        .fade-up-1{animation-delay:.08s;}
        .fade-up-2{animation-delay:.16s;}
        @keyframes spin{to{transform:rotate(360deg);}}
        .spinner{width:16px;height:16px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite;display:none;}

        /* TOAST */
        .toast{position:fixed;bottom:2rem;right:2rem;background:var(--surface);border:1px solid var(--border2);color:var(--text);padding:.75rem 1.25rem;border-radius:12px;font-size:.9rem;font-weight:500;z-index:3000;transform:translateY(80px);opacity:0;transition:all .3s cubic-bezier(.4,0,.2,1);display:flex;align-items:center;gap:.5rem;max-width:320px;}
        .toast.show{transform:translateY(0);opacity:1;}

        /* RESPONSIVE */
        @media(max-width:900px){
            .payment-layout{grid-template-columns:1fr;max-width:560px;}
            .order-summary-card{order:-1;}
            header{padding:0 1.25rem;}
            nav{display:none;}
            .hamburger{display:flex;}
            .page-wrapper{padding:90px 1.25rem 3rem;}
            .footer-grid{grid-template-columns:1fr 1fr;padding:0;}
        }
        @media(max-width:560px){
            .method-grid{gap:.5rem;}
            .method-pill{padding:.75rem .35rem;}
            .method-logo{width:38px;height:38px;font-size:.65rem;}
            .method-name{font-size:.7rem;}
            .otp-digits{gap:.4rem;}
            .otp-digit{width:48px;height:52px;font-size:1.4rem;}
            .step-label{display:none;}
            footer{padding:2.5rem 1.25rem 1.5rem;}
            .footer-grid{grid-template-columns:1fr;gap:1.5rem;}
            .footer-bottom{flex-direction:column;gap:.5rem;text-align:center;}
        }
    </style>
</head>
<body>

<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php">Home</a>
        <a href="offers.php">Offers</a>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">My Orders</a>
        <a href="profile.php">Profile</a>
        <a href="logout.php">Logout</a>
    </nav>
    <button class="hamburger" id="hamburger-btn" aria-label="Menu" aria-expanded="false">
        <span></span><span></span><span></span>
    </button>
</header>

<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer" role="navigation">
    <button class="mobile-nav-close-btn" id="mobile-nav-close">✕</button>
    <a href="index.php"><i class="fas fa-house" style="color:var(--fire2);width:16px;"></i> Home</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:var(--gold);width:16px;"></i> Offers</a>
    <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>"><i class="fas fa-clock-rotate-left" style="color:var(--mint);width:16px;"></i> My Orders</a>
    <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
    <div class="nav-divider"></div>
    <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
</div>

<div class="toast" id="toast"></div>

<div class="page-wrapper">
    <div class="breadcrumb fade-up">
        <a href="index.php"><i class="fas fa-house"></i></a>
        <span class="sep">›</span>
        <a href="checkout.php">Checkout</a>
        <span class="sep">›</span>
        <span class="current">Payment</span>
    </div>

    <div class="progress-bar fade-up">
        <div class="progress-step">
            <div class="step-circle done"><i class="fas fa-check" style="font-size:.7rem;"></i></div>
            <div class="step-label done">Cart</div>
        </div>
        <div class="progress-line done"></div>
        <div class="progress-step">
            <div class="step-circle done"><i class="fas fa-check" style="font-size:.7rem;"></i></div>
            <div class="step-label done">Checkout</div>
        </div>
        <div class="progress-line done"></div>
        <div class="progress-step">
            <div class="step-circle active">3</div>
            <div class="step-label active">Payment</div>
        </div>
        <div class="progress-line"></div>
        <div class="progress-step">
            <div class="step-circle">4</div>
            <div class="step-label">Confirmed</div>
        </div>
    </div>

    <div class="payment-layout">

        <!-- LEFT: Payment Form -->
        <div class="fade-up fade-up-1">
            <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-circle-exclamation"></i><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
            <div class="alert alert-success"><i class="fas fa-circle-check"></i><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <!-- Payment Method Card -->
            <div class="card">
                <div class="card-header">
                    <div class="icon icon-fire"><i class="fas fa-credit-card"></i></div>
                    <h2>Payment Method</h2>
                </div>
                <div class="card-body">
                    <p style="font-size:.85rem;color:var(--muted);margin-bottom:1.25rem;">Choose your preferred mobile banking to pay.</p>
                    <div class="method-grid">
                        <label class="method-pill" id="pill-bkash">
                            <input type="radio" name="payment_method_ui" value="bkash"/>
                            <div class="method-logo bkash-logo">bKash</div>
                            <div class="method-name">bKash</div>
                            <div class="method-check"><i class="fas fa-check" style="font-size:.6rem;"></i></div>
                        </label>
                        <label class="method-pill" id="pill-nagad">
                            <input type="radio" name="payment_method_ui" value="nagad"/>
                            <div class="method-logo nagad-logo">Nagad</div>
                            <div class="method-name">Nagad</div>
                            <div class="method-check"><i class="fas fa-check" style="font-size:.6rem;"></i></div>
                        </label>
                        <label class="method-pill" id="pill-rocket">
                            <input type="radio" name="payment_method_ui" value="rocket"/>
                            <div class="method-logo rocket-logo">Rocket</div>
                            <div class="method-name">Rocket</div>
                            <div class="method-check"><i class="fas fa-check" style="font-size:.6rem;"></i></div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- OTP Card -->
            <div class="card">
                <div class="card-header">
                    <div class="icon icon-gold"><i class="fas fa-mobile-screen-button"></i></div>
                    <h2>Verify &amp; Pay</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="payment.php" id="payment-form">
                        <input type="hidden" name="payment_method" id="payment-method-hidden"/>
                        <input type="hidden" name="phone_number" id="phone-hidden"/>
                        <input type="hidden" name="otp_code" id="otp-hidden"/>

                        <div class="form-group">
                            <label class="form-label" for="phone-number">Phone Number</label>
                            <div class="input-group">
                                <input type="tel" class="form-control" id="phone-number" placeholder="+8801XXXXXXXXX" pattern="\+?1?\d{10,15}" autocomplete="tel" required/>
                                <button type="button" class="btn btn-outline" id="send-otp-btn">
                                    <span id="otp-btn-text">Send OTP</span>
                                    <div class="spinner" id="otp-spinner"></div>
                                </button>
                            </div>
                            <div style="font-size:.76rem;color:var(--muted2);margin-top:.4rem;">Enter the number linked to your selected payment account.</div>
                        </div>

                        <div class="otp-section" id="otp-section">
                            <div class="otp-hint"><i class="fas fa-circle-info"></i> Enter the 4-digit OTP sent to your phone.</div>
                            <div class="otp-digits" id="otp-digits">
                                <input type="text" class="otp-digit" maxlength="1" inputmode="numeric" autocomplete="off" aria-label="OTP digit 1"/>
                                <input type="text" class="otp-digit" maxlength="1" inputmode="numeric" autocomplete="off" aria-label="OTP digit 2"/>
                                <input type="text" class="otp-digit" maxlength="1" inputmode="numeric" autocomplete="off" aria-label="OTP digit 3"/>
                                <input type="text" class="otp-digit" maxlength="1" inputmode="numeric" autocomplete="off" aria-label="OTP digit 4"/>
                            </div>
                            <div class="otp-timer" id="otp-timer" style="display:none;">Expires in <span id="otp-countdown">30</span>s</div>
                        </div>

                        <button type="submit" class="btn btn-primary" id="pay-now-btn" style="margin-top:1.5rem;" disabled>
                            <i class="fas fa-lock"></i>
                            <span id="pay-btn-text">Pay ৳<?php echo number_format($final_amount, 2); ?></span>
                            <div class="spinner" id="pay-spinner"></div>
                        </button>

                        <div class="secure-badge">
                            <i class="fas fa-shield-halved"></i>
                            256-bit encrypted · Powered by TasteKart Secure Pay
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- RIGHT: Order Summary -->
        <div class="order-summary-card fade-up fade-up-2">
            <div class="card">
                <div class="card-header">
                    <div class="icon icon-mint"><i class="fas fa-receipt"></i></div>
                    <h2>Order Summary</h2>
                </div>
                <div class="card-body">
                    <?php
                    $food_emojis = ['🍕','🍔','🌮','🍜','🍣','🥗','🍛','🥩','🍰','🥤','🧆','🍱'];
                    $ei = 0;
                    foreach ($cart as $item):
                        $emoji = $food_emojis[$ei % count($food_emojis)]; $ei++;
                    ?>
                    <div class="summary-item">
                        <div class="item-emoji"><?php echo $emoji; ?></div>
                        <div class="item-info">
                            <div class="item-name"><?php echo htmlspecialchars($item['name'] ?? 'Item'); ?></div>
                            <div class="item-qty">× <?php echo (int)($item['qty']); ?></div>
                        </div>
                        <div class="item-price">৳<?php echo number_format($item['price'] * $item['qty'], 0); ?></div>
                    </div>
                    <?php endforeach; ?>

                    <div class="totals">
                        <div class="total-row">
                            <span class="t-label">Subtotal</span>
                            <span class="t-value">৳<?php echo number_format($total_amount, 2); ?></span>
                        </div>
                        <?php if ($discount_amount > 0): ?>
                        <div class="total-row discount">
                            <span class="t-label">Discount (<?php echo $discount_percentage; ?>%)</span>
                            <span class="t-value">−৳<?php echo number_format($discount_amount, 2); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="total-row">
                            <span class="t-label">Delivery</span>
                            <span class="t-value" style="color:var(--mint);">Free</span>
                        </div>
                        <div class="total-row grand">
                            <span class="t-label">Total</span>
                            <span class="t-value">৳<?php echo number_format($final_amount, 2); ?></span>
                        </div>
                    </div>

                    <div class="delivery-info">
                        <i class="fas fa-location-dot d-icon"></i>
                        <div class="addr">
                            <strong>Delivering to</strong>
                            <?php echo htmlspecialchars($_SESSION['delivery_address'] ?? 'N/A'); ?>
                        </div>
                    </div>

                    <div style="display:flex;align-items:center;gap:.5rem;margin-top:1rem;font-size:.82rem;color:var(--muted);">
                        <i class="fas fa-clock" style="color:var(--gold);"></i>
                        Estimated: <strong style="color:var(--text);margin-left:.25rem;">45–60 min</strong>
                    </div>
                </div>
            </div>

            <a href="checkout.php" class="btn btn-ghost" style="margin-top:.75rem;">
                <i class="fas fa-arrow-left"></i> Back to Checkout
            </a>
        </div>
    </div>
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
// Mobile Nav
(function(){
    var btn=document.getElementById('hamburger-btn'),dr=document.getElementById('mobile-nav-drawer'),ov=document.getElementById('mobile-nav-overlay'),cl=document.getElementById('mobile-nav-close');
    function o(){btn.classList.add('open');dr.classList.add('open');ov.classList.add('open');document.body.style.overflow='hidden';btn.setAttribute('aria-expanded','true');}
    function c(){btn.classList.remove('open');dr.classList.remove('open');ov.classList.remove('open');document.body.style.overflow='';btn.setAttribute('aria-expanded','false');}
    if(btn)btn.addEventListener('click',function(){dr.classList.contains('open')?c():o();});
    if(ov)ov.addEventListener('click',c);
    if(cl)cl.addEventListener('click',c);
    document.addEventListener('keydown',function(e){if(e.key==='Escape')c();});
})();

// Toast
function showToast(msg,type){
    var t=document.getElementById('toast');
    var icons={success:'✅',error:'❌',info:'ℹ️'};
    t.innerHTML=(icons[type]||'ℹ️')+' '+msg;
    t.classList.add('show');
    setTimeout(function(){t.classList.remove('show');},3500);
}

// Method Pills
var selectedMethod='';
document.querySelectorAll('.method-pill').forEach(function(pill){
    pill.addEventListener('click',function(){
        document.querySelectorAll('.method-pill').forEach(function(p){p.classList.remove('selected');});
        pill.classList.add('selected');
        selectedMethod=pill.querySelector('input').value;
        document.getElementById('payment-method-hidden').value=selectedMethod;
        updatePayBtn();
    });
});

// OTP Digits
var digits=Array.from(document.querySelectorAll('.otp-digit'));
digits.forEach(function(input,idx){
    input.addEventListener('input',function(){
        var val=this.value.replace(/\D/g,'');
        this.value=val?val[0]:'';
        this.classList.toggle('filled',!!this.value);
        if(this.value&&idx<digits.length-1)digits[idx+1].focus();
        syncOtp();
    });
    input.addEventListener('keydown',function(e){
        if(e.key==='Backspace'&&!this.value&&idx>0){
            digits[idx-1].value='';digits[idx-1].classList.remove('filled');digits[idx-1].focus();
        }
    });
    input.addEventListener('paste',function(e){
        e.preventDefault();
        var p=(e.clipboardData||window.clipboardData).getData('text').replace(/\D/g,'').slice(0,4);
        p.split('').forEach(function(ch,i){if(digits[i]){digits[i].value=ch;digits[i].classList.add('filled');}});
        if(digits[Math.min(p.length,digits.length-1)])digits[Math.min(p.length,digits.length-1)].focus();
        syncOtp();
    });
});

function getOtp(){return digits.map(function(d){return d.value;}).join('');}
function syncOtp(){document.getElementById('otp-hidden').value=getOtp();updatePayBtn();}
function updatePayBtn(){document.getElementById('pay-now-btn').disabled=getOtp().length<4||!selectedMethod;}

// Countdown
var countInterval=null;
function startCountdown(sec){
    var timerEl=document.getElementById('otp-timer'),countEl=document.getElementById('otp-countdown');
    timerEl.style.display='block';countEl.textContent=sec;
    clearInterval(countInterval);
    countInterval=setInterval(function(){sec--;countEl.textContent=sec;if(sec<=0){clearInterval(countInterval);timerEl.style.display='none';}},1000);
}

// Send OTP
document.getElementById('send-otp-btn').addEventListener('click',function(){
    var phone=document.getElementById('phone-number').value.trim();
    if(!phone||!/^\+?1?\d{10,15}$/.test(phone)){showToast('Please enter a valid phone number.','error');return;}
    if(!selectedMethod){showToast('Please select a payment method first.','error');return;}

    var btn=this,btnText=document.getElementById('otp-btn-text'),spinner=document.getElementById('otp-spinner');
    btn.disabled=true;btnText.textContent='Sending…';spinner.style.display='block';

    fetch('send_otp.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'phone_number='+encodeURIComponent(phone)+'&payment_method='+encodeURIComponent(selectedMethod)})
    .then(function(r){if(!r.ok)throw new Error('HTTP '+r.status);return r.json();})
    .then(function(data){
        spinner.style.display='none';
        if(data.success){
            showToast('OTP sent! Demo OTP: '+data.otp,'success');
            document.getElementById('otp-section').classList.add('visible');
            document.getElementById('phone-hidden').value=phone;
            digits[0].focus();
            startCountdown(30);
            setTimeout(function(){btn.disabled=false;btnText.textContent='Resend OTP';},30000);
        } else {
            showToast(data.message||'Failed to send OTP. Try again.','error');
            btn.disabled=false;btnText.textContent='Send OTP';
        }
    })
    .catch(function(){
        spinner.style.display='none';
        showToast('Network error. Please try again.','error');
        btn.disabled=false;btnText.textContent='Send OTP';
    });
});

// Form submit
document.getElementById('payment-form').addEventListener('submit',function(e){
    document.getElementById('otp-hidden').value=getOtp();
    document.getElementById('phone-hidden').value=document.getElementById('phone-number').value.trim();
    if(!selectedMethod){e.preventDefault();showToast('Please select a payment method.','error');return;}
    if(getOtp().length<4){e.preventDefault();showToast('Please enter the complete 4-digit OTP.','error');return;}
    var payBtn=document.getElementById('pay-now-btn'),payText=document.getElementById('pay-btn-text'),paySpin=document.getElementById('pay-spinner');
    payBtn.disabled=true;payText.textContent='Processing…';paySpin.style.display='block';
});
</script>
</body>
</html>
