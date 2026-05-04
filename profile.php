<?php
session_start();
include 'includes/db.php';
include 'includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

$success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = sanitize($_POST['name']);
    $email   = sanitize($_POST['email']);
    $phone   = sanitize($_POST['phone']);
    $address = sanitize($_POST['address']);

    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, address = ? WHERE id = ?");
    $stmt->execute([$name, $email, $phone, $address, $user_id]);
    $success = true;
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
}

$orderHistoryLink = 'order_history.php';
if (isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':      $orderHistoryLink = 'admin_order_history.php'; break;
        case 'restaurant': $orderHistoryLink = 'restaurant_order_history.php'; break;
    }
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="Update your profile on TasteKart." />
    <title>Profile — TasteKart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,300;0,600;0,900;1,300;1,600&family=Plus+Jakarta+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
    <style>
        :root {
            --bg:        #0E0E0F;
            --bg2:       #161618;
            --bg3:       #1E1E21;
            --surface:   #252529;
            --border:    rgba(255,255,255,0.07);
            --border2:   rgba(255,255,255,0.12);
            --fire:      #FF4D1C;
            --fire2:     #FF7240;
            --gold:      #FFB830;
            --gold2:     #FFD166;
            --mint:      #00D4AA;
            --text:      #F0EFE9;
            --muted:     rgba(240,239,233,0.55);
            --muted2:    rgba(240,239,233,0.3);
            --r:         16px;
            --r2:        24px;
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

        /* HEADER */
        header {
            position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
            padding: 0 2.5rem;
            height: 68px;
            display: flex; align-items: center; justify-content: space-between;
            background: rgba(14,14,15,0.75);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
        }
        .logo {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem;
            font-weight: 900;
            letter-spacing: -0.5px;
            text-decoration: none;
            background: linear-gradient(135deg, var(--fire), var(--gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        nav { display: flex; align-items: center; gap: 0.25rem; }
        nav a {
            color: var(--muted);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 500;
            padding: 0.45rem 0.9rem;
            border-radius: 8px;
            transition: color 0.2s, background 0.2s;
        }
        nav a:hover, nav a.active { color: var(--text); background: var(--bg3); }

        /* HAMBURGER */
        .hamburger {
            display: none;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            width: 40px; height: 40px;
            cursor: pointer;
            background: var(--bg3);
            border: 1px solid var(--border2);
            border-radius: 10px;
            gap: 5px;
            z-index: 1100;
            transition: background 0.2s;
        }
        .hamburger:hover { background: var(--surface); }
        .hamburger span { display: block; width: 20px; height: 2px; background: var(--text); border-radius: 2px; transition: all 0.3s ease; }
        .hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .hamburger.open span:nth-child(2) { opacity: 0; transform: scaleX(0); }
        .hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

        /* MOBILE NAV */
        .mobile-nav-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(0,0,0,0.6); z-index: 1040;
            backdrop-filter: blur(2px);
        }
        .mobile-nav-overlay.open { display: block; }
        .mobile-nav-drawer {
            position: fixed; top: 0; right: -100%;
            width: min(280px, 80vw); height: 100vh;
            background: var(--bg2); border-left: 1px solid var(--border);
            z-index: 1050; padding: 80px 1.25rem 2rem;
            transition: right 0.32s cubic-bezier(0.4,0,0.2,1);
            overflow-y: auto; display: flex; flex-direction: column; gap: 0.35rem;
        }
        .mobile-nav-drawer.open { right: 0; }
        .mobile-nav-drawer a, .mobile-nav-drawer button {
            display: flex; align-items: center; gap: 0.65rem;
            width: 100%; padding: 0.75rem 1rem;
            background: transparent; border: none; border-radius: 10px;
            color: var(--muted); font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem; font-weight: 500;
            text-decoration: none; cursor: pointer; transition: all 0.18s; text-align: left;
        }
        .mobile-nav-drawer a:hover, .mobile-nav-drawer button:hover { background: var(--bg3); color: var(--text); }
        .mobile-nav-drawer .nav-divider { height: 1px; background: var(--border); margin: 0.5rem 0; }
        .mobile-nav-close-btn {
            position: absolute; top: 1.1rem; right: 1.1rem;
            background: var(--bg3); border: 1px solid var(--border);
            color: var(--muted); width: 32px; height: 32px;
            border-radius: 8px; cursor: pointer; font-size: 1rem;
            display: flex; align-items: center; justify-content: center; transition: all 0.2s;
        }
        .mobile-nav-close-btn:hover { color: var(--text); background: var(--surface); }

        /* PAGE */
        .page-wrapper { padding-top: 68px; min-height: 100vh; display: flex; flex-direction: column; }

        /* PROFILE BANNER */
        .profile-banner {
            background: var(--bg2);
            border-bottom: 1px solid var(--border);
            padding: 3rem 2.5rem 2.5rem;
            position: relative; overflow: hidden;
        }
        .profile-banner::before {
            content: ''; position: absolute; top: -60%; right: -5%;
            width: 500px; height: 500px;
            background: radial-gradient(circle, rgba(255,77,28,0.08) 0%, transparent 65%);
            pointer-events: none;
        }
        .profile-banner-inner {
            max-width: 1200px; margin: 0 auto;
            display: flex; align-items: center; gap: 1.5rem; position: relative; z-index: 2;
        }
        .profile-avatar {
            width: 72px; height: 72px; border-radius: 50%;
            background: linear-gradient(135deg, var(--fire), var(--gold));
            display: flex; align-items: center; justify-content: center;
            font-family: 'Fraunces', serif; font-size: 2rem; font-weight: 900;
            color: #fff; flex-shrink: 0; border: 3px solid rgba(255,255,255,0.1);
        }
        .profile-banner-text h1 {
            font-family: 'Fraunces', serif; font-size: 1.8rem;
            font-weight: 900; letter-spacing: -0.5px; margin-bottom: 0.2rem;
        }
        .profile-banner-text p { font-size: 0.88rem; color: var(--muted); }
        .profile-badge {
            margin-left: auto;
            display: inline-flex; align-items: center; gap: 0.5rem;
            background: rgba(255,77,28,0.1); border: 1px solid rgba(255,77,28,0.2);
            color: var(--fire2); font-size: 0.78rem; font-weight: 600;
            padding: 0.4rem 0.9rem; border-radius: 50px; letter-spacing: 0.03em;
        }

        /* MAIN GRID */
        .profile-main {
            flex: 1; max-width: 1200px; margin: 0 auto; width: 100%;
            padding: 2.5rem 2.5rem 4rem;
            display: grid; grid-template-columns: 1fr 320px;
            gap: 2rem; align-items: start;
        }

        /* FORM CARD */
        .form-card {
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2); padding: 2rem;
        }
        .form-card-title {
            font-family: 'Fraunces', serif; font-size: 1.25rem;
            font-weight: 900; letter-spacing: -0.3px; margin-bottom: 0.3rem;
        }
        .form-card-sub { font-size: 0.82rem; color: var(--muted); margin-bottom: 1.75rem; }
        .form-divider { height: 1px; background: var(--border); margin-bottom: 1.75rem; }

        /* FIELDS */
        .field-group { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1rem; }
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
        .field-wrap input, .field-wrap textarea {
            width: 100%; background: var(--bg3); border: 1px solid var(--border);
            border-radius: 10px; color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.92rem;
            padding: 0.72rem 1rem 0.72rem 2.4rem;
            transition: border-color 0.2s, background 0.2s; outline: none;
        }
        .field-wrap textarea { resize: vertical; min-height: 100px; padding-top: 0.75rem; }
        .field-wrap input::placeholder, .field-wrap textarea::placeholder { color: var(--muted2); }
        .field-wrap input:focus, .field-wrap textarea:focus {
            border-color: var(--fire2); background: var(--surface);
        }
        .btn-submit {
            margin-top: 1.5rem; width: 100%;
            background: linear-gradient(135deg, var(--fire), var(--fire2));
            color: #fff; border: none; padding: 0.85rem 2rem; border-radius: 12px;
            font-family: 'Plus Jakarta Sans', sans-serif; font-size: 0.95rem;
            font-weight: 600; cursor: pointer; transition: all 0.25s;
            display: inline-flex; align-items: center; justify-content: center;
            gap: 0.5rem; letter-spacing: 0.02em;
        }
        .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 12px 30px rgba(255,77,28,0.35); }

        /* SUCCESS */
        .success-bar {
            display: flex; align-items: center; gap: 0.75rem;
            background: rgba(0,212,170,0.1); border: 1px solid rgba(0,212,170,0.25);
            border-radius: 10px; padding: 0.9rem 1.1rem; margin-bottom: 1.5rem;
            font-size: 0.88rem; color: var(--mint);
            animation: fadeInMsg 0.3s ease;
        }
        @keyframes fadeInMsg { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }

        /* SIDEBAR */
        .sidebar { display: flex; flex-direction: column; gap: 1.25rem; }
        .info-card, .quick-links-card {
            background: var(--bg2); border: 1px solid var(--border);
            border-radius: var(--r2); padding: 1.5rem;
        }
        .info-card-title, .quick-links-card h3 {
            font-size: 0.78rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.08em;
            color: var(--muted); margin-bottom: 1.1rem;
        }
        .info-row {
            display: flex; align-items: flex-start; gap: 0.75rem;
            padding: 0.65rem 0; border-bottom: 1px solid var(--border);
        }
        .info-row:last-child { border-bottom: none; }
        .info-row-icon {
            width: 32px; height: 32px; background: var(--bg3);
            border: 1px solid var(--border); border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.8rem; color: var(--fire2); flex-shrink: 0;
        }
        .info-row-text .lbl {
            font-size: 0.72rem; color: var(--muted2); font-weight: 500;
            text-transform: uppercase; letter-spacing: 0.05em;
        }
        .info-row-text .val { font-size: 0.9rem; color: var(--text); font-weight: 500; word-break: break-word; }
        .quick-link {
            display: flex; align-items: center; gap: 0.65rem;
            padding: 0.65rem 0.75rem; border-radius: 10px;
            text-decoration: none; color: var(--muted);
            font-size: 0.88rem; font-weight: 500; transition: all 0.18s;
        }
        .quick-link i { font-size: 0.85rem; width: 16px; text-align: center; }
        .quick-link:hover { background: var(--bg3); color: var(--text); }

        /* FOOTER */
        footer { background: var(--bg2); border-top: 1px solid var(--border); padding: 3.5rem 2.5rem 2rem; }
        .footer-grid {
            max-width: 1200px; margin: 0 auto;
            display: grid; grid-template-columns: 2fr 1fr 1fr;
            gap: 3rem; margin-bottom: 2.5rem;
        }
        .footer-desc { font-size: 0.88rem; color: var(--muted); line-height: 1.7; margin: 1rem 0; }
        .footer-contact { font-size: 0.82rem; color: var(--muted2); }
        .footer-col h4 {
            font-size: 0.78rem; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.08em;
            color: var(--muted); margin-bottom: 1rem;
        }
        .footer-col a { display: block; color: var(--muted); text-decoration: none; font-size: 0.88rem; padding: 0.3rem 0; transition: color 0.2s; }
        .footer-col a:hover { color: var(--text); }
        .social-row { display: flex; gap: 0.6rem; margin-top: 0.25rem; }
        .social-link {
            width: 36px; height: 36px; background: var(--bg3);
            border: 1px solid var(--border); color: var(--muted);
            border-radius: 8px; display: flex; align-items: center;
            justify-content: center; font-size: 0.9rem;
            text-decoration: none; transition: all 0.2s;
        }
        .social-link:hover { color: var(--text); border-color: var(--border2); background: var(--surface); }
        .footer-bottom {
            max-width: 1200px; margin: 0 auto;
            border-top: 1px solid var(--border); padding-top: 1.5rem;
            display: flex; align-items: center; justify-content: space-between;
        }
        .footer-bottom p { font-size: 0.8rem; color: var(--muted2); }

        /* RESPONSIVE */
        @media (max-width: 900px) {
            header { padding: 0 1.25rem; }
            nav { display: none; }
            .hamburger { display: flex; }
            .profile-main { grid-template-columns: 1fr; padding: 1.5rem 1.25rem 3rem; }
            .sidebar { order: -1; }
            .field-group { grid-template-columns: 1fr; }
            .profile-banner { padding: 2rem 1.25rem; }
            .profile-badge { display: none; }
            footer { padding: 2.5rem 1.25rem 1.5rem; }
            .footer-grid { grid-template-columns: 1fr 1fr; gap: 2rem; }
        }
        @media (max-width: 560px) {
            .footer-grid { grid-template-columns: 1fr; }
            .footer-bottom { flex-direction: column; gap: 0.5rem; text-align: center; }
            .profile-banner-inner { flex-wrap: wrap; }
        }
    </style>
</head>
<body>

<!-- HEADER -->
<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php">Home</a>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Orders</a>
        <a href="offers.php">Offers</a>
        <a href="profile.php" class="active">Profile</a>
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
    <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>"><i class="fas fa-clock-rotate-left" style="color:var(--mint);width:16px;"></i> My Orders</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:var(--gold);width:16px;"></i> Offers</a>
    <div class="nav-divider"></div>
    <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
    <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
</div>

<div class="page-wrapper">

    <!-- BANNER -->
    <div class="profile-banner">
        <div class="profile-banner-inner">
            <div class="profile-avatar">
                <?php echo strtoupper(mb_substr($user['name'], 0, 1)); ?>
            </div>
            <div class="profile-banner-text">
                <h1><?php echo htmlspecialchars($user['name']); ?></h1>
                <p><?php echo htmlspecialchars($user['email']); ?></p>
            </div>
            <div class="profile-badge">
                <i class="fas fa-circle-check"></i> Verified Account
            </div>
        </div>
    </div>

    <!-- MAIN -->
    <div class="profile-main">

        <!-- FORM -->
        <div class="form-card">
            <div class="form-card-title">Edit Profile</div>
            <div class="form-card-sub">Update your personal information below</div>
            <div class="form-divider"></div>

            <?php if ($success): ?>
            <div class="success-bar">
                <i class="fas fa-circle-check"></i> Profile updated successfully!
            </div>
            <?php endif; ?>

            <form method="POST">
                <div class="field-group">
                    <div class="field">
                        <label for="name">Full Name</label>
                        <div class="field-wrap">
                            <i class="fas fa-user field-icon"></i>
                            <input type="text" id="name" name="name"
                                   value="<?php echo htmlspecialchars($user['name']); ?>"
                                   placeholder="Your full name" required />
                        </div>
                    </div>
                    <div class="field">
                        <label for="email">Email Address</label>
                        <div class="field-wrap">
                            <i class="fas fa-envelope field-icon"></i>
                            <input type="email" id="email" name="email"
                                   value="<?php echo htmlspecialchars($user['email']); ?>"
                                   placeholder="your@email.com" required />
                        </div>
                    </div>
                    <div class="field">
                        <label for="phone">Phone Number</label>
                        <div class="field-wrap">
                            <i class="fas fa-phone field-icon"></i>
                            <input type="text" id="phone" name="phone"
                                   value="<?php echo htmlspecialchars($user['phone']); ?>"
                                   placeholder="+880 XXXXXXXXXX" required />
                        </div>
                    </div>
                    <div class="field full">
                        <label for="address">Delivery Address</label>
                        <div class="field-wrap" style="align-items:flex-start;">
                            <i class="fas fa-location-dot field-icon" style="top:0.85rem;"></i>
                            <textarea id="address" name="address"
                                      placeholder="ঠিকানা লিখুন..."><?php echo htmlspecialchars($user['address']); ?></textarea>
                        </div>
                    </div>
                </div>
                <button type="submit" class="btn-submit">
                    <i class="fas fa-floppy-disk"></i> Save Changes
                </button>
            </form>
        </div>

        <!-- SIDEBAR -->
        <aside class="sidebar">
            <div class="info-card">
                <div class="info-card-title">Account Info</div>
                <div class="info-row">
                    <div class="info-row-icon"><i class="fas fa-user"></i></div>
                    <div class="info-row-text">
                        <div class="lbl">Name</div>
                        <div class="val"><?php echo htmlspecialchars($user['name']); ?></div>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-row-icon"><i class="fas fa-envelope"></i></div>
                    <div class="info-row-text">
                        <div class="lbl">Email</div>
                        <div class="val"><?php echo htmlspecialchars($user['email']); ?></div>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-row-icon"><i class="fas fa-phone"></i></div>
                    <div class="info-row-text">
                        <div class="lbl">Phone</div>
                        <div class="val"><?php echo htmlspecialchars($user['phone'] ?: '—'); ?></div>
                    </div>
                </div>
                <div class="info-row">
                    <div class="info-row-icon"><i class="fas fa-location-dot"></i></div>
                    <div class="info-row-text">
                        <div class="lbl">Address</div>
                        <div class="val"><?php echo htmlspecialchars($user['address'] ?: '—'); ?></div>
                    </div>
                </div>
            </div>

            <div class="quick-links-card">
                <h3>Quick Links</h3>
                <a href="index.php" class="quick-link">
                    <i class="fas fa-house" style="color:var(--fire2);"></i> Home
                </a>
                <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>" class="quick-link">
                    <i class="fas fa-clock-rotate-left" style="color:var(--mint);"></i> Order History
                </a>
                <a href="offers.php" class="quick-link">
                    <i class="fas fa-tag" style="color:var(--gold);"></i> Offers &amp; Deals
                </a>
                <a href="logout.php" class="quick-link">
                    <i class="fas fa-right-from-bracket" style="color:var(--muted);"></i> Logout
                </a>
            </div>
        </aside>

    </div>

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

</div>

<script>
    const hamburger = document.getElementById('hamburger-btn');
    const overlay   = document.getElementById('mobile-nav-overlay');
    const drawer    = document.getElementById('mobile-nav-drawer');
    const closeBtn  = document.getElementById('mobile-nav-close');

    function openNav() {
        hamburger.classList.add('open');
        overlay.classList.add('open');
        drawer.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
    function closeNav() {
        hamburger.classList.remove('open');
        overlay.classList.remove('open');
        drawer.classList.remove('open');
        document.body.style.overflow = '';
    }
    hamburger.addEventListener('click', () => hamburger.classList.contains('open') ? closeNav() : openNav());
    overlay.addEventListener('click', closeNav);
    closeBtn.addEventListener('click', closeNav);
</script>
</body>
</html>