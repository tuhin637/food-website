<?php
session_start();
include 'includes/db.php';

try {
    $stmt = $pdo->query("SELECT mi.*, u.name as restaurant_name 
                       FROM menu_items mi 
                       JOIN users u ON mi.restaurant_id = u.id 
                       WHERE mi.availability = 1");
    $menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($menuItems)) {
        foreach ($menuItems as &$item) {
            $item['id'] = (int)$item['id'];
            $item['price'] = (float)$item['price'];
            $item['prep_time'] = (int)$item['prep_time'];
            $item['restaurant_id'] = (int)$item['restaurant_id'];
        }
    }
    $stmt = $pdo->query("SELECT id, name FROM users WHERE role = 'restaurant'");
    $restaurants = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $orders = [];
    if (isset($_SESSION['user_id'])) {
        $user_id = (int)$_SESSION['user_id'];
        try {
            $stmt = $pdo->prepare("SELECT o.*, u.name as restaurant_name FROM orders o LEFT JOIN users u ON o.restaurant_id = u.id WHERE o.user_id = ? ORDER BY o.created_at DESC LIMIT 5");
            $stmt->execute([$user_id]);
            $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) { $orders = []; }
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cart_items'])) {
        $cart = json_decode($_POST['cart_items'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $_SESSION['cart'] = $cart;
            header("Location: checkout.php");
            exit;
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
} catch (PDOException $e) {
    $menuItems = [];
    $restaurants = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="description" content="TasteKart - Bangladesh's finest food delivery platform"/>
    <title>TasteKart — Food, Fast & Fresh</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,300;0,600;0,900;1,300;1,600&family=Plus+Jakarta+Sans:wght@300;400;500;600&display=swap" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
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
        }
        ::selection { background: var(--fire); color: #fff; }
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: var(--bg2); }
        ::-webkit-scrollbar-thumb { background: var(--surface); border-radius: 3px; }

        /* ── HEADER ── */
        header {
            position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
            padding: 0 2.5rem;
            height: 68px;
            display: flex; align-items: center; justify-content: space-between;
            background: rgba(14,14,15,0.75);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
            transition: background 0.3s;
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
        nav a:hover { color: var(--text); background: var(--bg3); }
        .nav-auth { display: flex; align-items: center; gap: 0.5rem; margin-left: 0.5rem; }
        .btn-login {
            background: transparent;
            color: var(--text);
            border: 1px solid var(--border2);
            padding: 0.45rem 1.1rem;
            border-radius: 8px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-login:hover { background: var(--surface); border-color: var(--border2); }
        .btn-register {
            background: var(--fire);
            color: #fff;
            border: none;
            padding: 0.45rem 1.2rem;
            border-radius: 8px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-register:hover { background: var(--fire2); transform: translateY(-1px); }
        #cart-toggle {
            position: relative;
            background: var(--bg3);
            border: 1px solid var(--border);
            color: var(--text);
            width: 42px; height: 42px;
            border-radius: 10px;
            font-size: 1.15rem;
            cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            margin-left: 0.5rem;
            transition: all 0.2s;
        }
        #cart-toggle:hover { background: var(--surface); border-color: var(--border2); }
        #cart-count {
            position: absolute;
            top: -6px; right: -6px;
            background: var(--fire);
            color: #fff;
            font-size: 0.65rem;
            font-weight: 700;
            width: 18px; height: 18px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            border: 2px solid var(--bg);
        }
        #cart-count:empty, #cart-count[data-count="0"] { display: none; }

        /* ── HERO ── */
        .hero {
            min-height: 100vh;
            padding: 100px 2.5rem 0;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 3rem;
            align-items: center;
            position: relative;
            overflow: hidden;
        }
        .hero::before {
            content: '';
            position: absolute;
            top: -20%;
            right: -10%;
            width: 700px;
            height: 700px;
            background: radial-gradient(circle, rgba(255,77,28,0.15) 0%, transparent 65%);
            pointer-events: none;
        }
        .hero::after {
            content: '';
            position: absolute;
            bottom: 10%;
            left: -5%;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, rgba(255,184,48,0.08) 0%, transparent 65%);
            pointer-events: none;
        }
        .hero-text { position: relative; z-index: 2; }
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            background: rgba(255,77,28,0.12);
            border: 1px solid rgba(255,77,28,0.25);
            color: var(--fire2);
            font-size: 0.8rem;
            font-weight: 600;
            padding: 0.4rem 0.9rem;
            border-radius: 50px;
            margin-bottom: 1.5rem;
            letter-spacing: 0.03em;
        }
        .hero-badge span { width: 6px; height: 6px; background: var(--fire); border-radius: 50%; animation: pulse 2s infinite; }
        @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.3} }
        .hero h1 {
            font-family: 'Fraunces', serif;
            font-size: clamp(3rem, 5vw, 4.5rem);
            font-weight: 900;
            line-height: 1.05;
            letter-spacing: -1.5px;
            margin-bottom: 1.25rem;
        }
        .hero h1 em {
            font-style: italic;
            font-weight: 300;
            color: var(--gold);
        }
        .hero-sub {
            font-size: 1.05rem;
            color: var(--muted);
            line-height: 1.7;
            max-width: 440px;
            margin-bottom: 2rem;
        }
        .hero-actions { display: flex; gap: 0.75rem; align-items: center; margin-bottom: 2.5rem; flex-wrap: wrap; }
        .btn-primary {
            background: linear-gradient(135deg, var(--fire), var(--fire2));
            color: #fff;
            border: none;
            padding: 0.85rem 2rem;
            border-radius: 12px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.25s;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 12px 30px rgba(255,77,28,0.35); }
        .btn-secondary {
            background: var(--bg3);
            color: var(--text);
            border: 1px solid var(--border2);
            padding: 0.85rem 1.5rem;
            border-radius: 12px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-secondary:hover { background: var(--surface); }
        .hero-stats { display: flex; gap: 2rem; }
        .hero-stat .num {
            font-family: 'Fraunces', serif;
            font-size: 1.8rem;
            font-weight: 900;
            color: var(--gold);
        }
        .hero-stat .lbl { font-size: 0.78rem; color: var(--muted); font-weight: 500; }

        /* Hero right: Image carousel */
        .hero-visual { position: relative; z-index: 2; }
        .hero-img-wrapper {
            position: relative;
            border-radius: var(--r2);
            overflow: hidden;
            aspect-ratio: 4/3;
            border: 1px solid var(--border);
        }
        .hero-slider { display: flex; transition: transform 0.7s cubic-bezier(0.4,0,0.2,1); height: 100%; }
        .hero-slide { min-width: 100%; height: 100%; position: relative; }
        .hero-slide img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .hero-slide::after {
            content: '';
            position: absolute; inset: 0;
            background: linear-gradient(to top, rgba(0,0,0,0.6) 0%, transparent 50%);
        }
        .hero-slide-label {
            position: absolute;
            bottom: 1.25rem; left: 1.25rem;
            z-index: 2;
            font-family: 'Fraunces', serif;
            font-size: 1.1rem;
            font-weight: 600;
            color: #fff;
        }
        .hero-dots {
            position: absolute; bottom: -1.5rem; left: 50%; transform: translateX(-50%);
            display: flex; gap: 6px;
        }
        .hero-dot {
            width: 6px; height: 6px;
            border-radius: 50%;
            background: var(--muted2);
            cursor: pointer;
            transition: all 0.3s;
        }
        .hero-dot.active { width: 24px; border-radius: 3px; background: var(--fire); }
        /* Floating badge on image */
        .img-badge {
            position: absolute;
            top: 1rem; right: 1rem;
            z-index: 5;
            background: rgba(14,14,15,0.8);
            backdrop-filter: blur(10px);
            border: 1px solid var(--border2);
            border-radius: 10px;
            padding: 0.5rem 0.75rem;
            display: flex; align-items: center; gap: 0.4rem;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .img-badge-dot { width: 8px; height: 8px; background: #4ade80; border-radius: 50%; animation: pulse 2s infinite; }

        /* ── SEARCH BAR ── */
        .search-section {
            padding: 5rem 2.5rem 2rem;
        }
        .search-inner {
            max-width: 700px;
            margin: 0 auto;
        }
        .search-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 0.75rem;
        }
        .search-bar {
            display: flex;
            background: var(--bg3);
            border: 1px solid var(--border);
            border-radius: 14px;
            overflow: hidden;
            transition: border-color 0.2s;
        }
        .search-bar:focus-within { border-color: var(--border2); }
        #location-input {
            flex: 1;
            background: transparent;
            border: none;
            outline: none;
            color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem;
            padding: 0.9rem 1.2rem;
        }
        #location-input::placeholder { color: var(--muted2); }
        .search-divider { width: 1px; background: var(--border); margin: 0.6rem 0; }
        #locate-me {
            background: transparent;
            border: none;
            color: var(--fire2);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 600;
            padding: 0 1.2rem;
            cursor: pointer;
            transition: color 0.2s;
            display: flex; align-items: center; gap: 0.4rem;
            white-space: nowrap;
        }
        #locate-me:hover { color: var(--fire); }
        #find-food {
            background: var(--fire);
            color: #fff;
            border: none;
            padding: 0 1.5rem;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            margin: 5px;
            border-radius: 10px;
            transition: all 0.2s;
        }
        #find-food:hover { background: var(--fire2); }

        /* ── CATEGORIES ── */
        .categories-bar {
            display: flex;
            gap: 0.6rem;
            padding: 2rem 2.5rem;
            overflow-x: auto;
            scrollbar-width: none;
        }
        .categories-bar::-webkit-scrollbar { display: none; }
        .cat-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.55rem 1.2rem;
            border-radius: 50px;
            background: var(--bg3);
            border: 1px solid var(--border);
            color: var(--muted);
            font-size: 0.88rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
            user-select: none;
        }
        .cat-pill:hover { border-color: var(--border2); color: var(--text); }
        .cat-pill.active {
            background: var(--fire);
            border-color: var(--fire);
            color: #fff;
            font-weight: 600;
        }
        .cat-emoji { font-size: 1rem; }

        /* ── SECTION HEADER ── */
        .section-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            padding: 0 2.5rem 1.5rem;
        }
        .section-head h2 {
            font-family: 'Fraunces', serif;
            font-size: 1.9rem;
            font-weight: 700;
            letter-spacing: -0.5px;
        }
        .section-head a {
            font-size: 0.88rem;
            color: var(--fire2);
            text-decoration: none;
            font-weight: 600;
        }
        .section-head a:hover { color: var(--fire); }

        /* ── RESTAURANTS ── */
        #restaurants { padding: 1rem 0; }
        .restaurants-scroll {
            display: flex;
            gap: 1rem;
            padding: 0.5rem 2.5rem 1rem;
            overflow-x: auto;
            scrollbar-width: none;
        }
        .restaurants-scroll::-webkit-scrollbar { display: none; }
        .restaurant-card {
            flex-shrink: 0;
            background: var(--bg3);
            border: 1px solid var(--border);
            border-radius: var(--r);
            padding: 1.2rem 1.5rem;
            cursor: pointer;
            transition: all 0.22s;
            min-width: 160px;
            text-align: center;
        }
        .restaurant-card:hover {
            border-color: var(--fire);
            background: rgba(255,77,28,0.06);
            transform: translateY(-2px);
        }
        .restaurant-card.selected {
            border-color: var(--fire);
            background: rgba(255,77,28,0.1);
        }
        .rest-icon {
            width: 44px; height: 44px;
            background: var(--surface);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.3rem;
            margin: 0 auto 0.75rem;
        }
        .restaurant-name {
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--text);
        }
        .rest-all {
            background: rgba(255,77,28,0.08);
            border-color: rgba(255,77,28,0.25);
        }

        /* ── RESTAURANT FILTER SELECT ── */
        #filter-restaurant {
            background: var(--bg3);
            border: 1px solid var(--border);
            color: var(--muted);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            padding: 0.55rem 1rem;
            border-radius: 10px;
            cursor: pointer;
            outline: none;
            margin-left: 2.5rem;
            margin-bottom: 0.5rem;
        }
        #filter-restaurant:focus { border-color: var(--border2); }

        /* ── MENU SECTION ── */
        #menu { padding-bottom: 4rem; }
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 1.25rem;
            padding: 0 2.5rem;
        }
        .menu-card {
            background: var(--bg2);
            border: 1px solid var(--border);
            border-radius: var(--r2);
            overflow: hidden;
            transition: all 0.25s;
            cursor: pointer;
            position: relative;
        }
        .menu-card:hover {
            border-color: var(--border2);
            transform: translateY(-4px);
            box-shadow: 0 20px 50px rgba(0,0,0,0.4);
        }
        .menu-card-img {
            height: 190px;
            overflow: hidden;
            position: relative;
        }
        .menu-card-img img {
            width: 100%; height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.4s;
        }
        .menu-card:hover .menu-card-img img { transform: scale(1.07); }
        .discount-badge {
            position: absolute;
            top: 0.75rem; left: 0.75rem;
            background: var(--fire);
            color: #fff;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 0.25rem 0.6rem;
            border-radius: 6px;
            letter-spacing: 0.03em;
        }
        .menu-card-body { padding: 1.1rem 1.25rem 1.25rem; }
        .menu-card-body h3 {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 0.25rem;
            color: var(--text);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .menu-from {
            font-size: 0.78rem;
            color: var(--muted);
            margin-bottom: 0.9rem;
            display: flex; align-items: center; gap: 0.3rem;
        }
        .menu-meta {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .menu-price {
            font-family: 'Fraunces', serif;
            font-size: 1.2rem;
            font-weight: 700;
            color: var(--gold);
        }
        .menu-orig-price {
            font-size: 0.78rem;
            color: var(--muted2);
            text-decoration: line-through;
            font-family: 'Fraunces', serif;
            margin-left: 0.25rem;
        }
        .menu-prep {
            display: flex; align-items: center; gap: 0.3rem;
            font-size: 0.78rem; color: var(--muted);
        }
        .add-to-cart-btn {
            width: 100%;
            margin-top: 1rem;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 600;
            padding: 0.65rem;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 0.4rem;
        }
        .add-to-cart-btn:hover {
            background: var(--fire);
            border-color: var(--fire);
            color: #fff;
        }
        .add-to-cart-btn.added {
            background: rgba(0,212,170,0.15);
            border-color: var(--mint);
            color: var(--mint);
        }

        /* ── RECENT ORDERS ── */
        .orders-section {
            padding: 2rem 2.5rem 4rem;
        }
        .orders-toggle-btn {
            background: var(--bg3);
            border: 1px solid var(--border);
            color: var(--muted);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem;
            font-weight: 500;
            padding: 0.55rem 1.2rem;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            margin-top: 1rem;
        }
        .orders-toggle-btn:hover { color: var(--text); border-color: var(--border2); }
        .order-history { display: none; }
        .order-history.active { display: block; margin-top: 1.25rem; }
        .order-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 1rem;
        }
        .order-card {
            background: var(--bg2);
            border: 1px solid var(--border);
            border-radius: var(--r);
            padding: 1.25rem;
        }
        .order-card h3 {
            font-size: 0.95rem;
            font-weight: 600;
            margin-bottom: 0.6rem;
            color: var(--text);
        }
        .order-card p { font-size: 0.82rem; color: var(--muted); margin-bottom: 0.3rem; }
        .order-status {
            display: inline-block;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 0.2rem 0.6rem;
            border-radius: 5px;
            margin-top: 0.5rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .status-delivered { background: rgba(74,222,128,0.12); color: #4ade80; }
        .status-pending   { background: rgba(255,184,48,0.12); color: var(--gold); }
        .status-preparing { background: rgba(255,77,28,0.12); color: var(--fire2); }
        .status-cancelled { background: rgba(255,80,80,0.12); color: #ff5050; }

        /* ── CART SIDEBAR ── */
        #cart-sidebar {
            position: fixed;
            top: 0; right: -420px;
            width: 400px;
            height: 100vh;
            background: var(--bg2);
            border-left: 1px solid var(--border);
            z-index: 2000;
            display: flex;
            flex-direction: column;
            transition: right 0.35s cubic-bezier(0.4,0,0.2,1);
        }
        #cart-sidebar.active { right: 0; }
        .cart-overlay {
            position: fixed; inset: 0;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(4px);
            z-index: 1999;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s;
        }
        .cart-overlay.active { opacity: 1; pointer-events: all; }
        .cart-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.5rem 1.5rem 1.25rem;
            border-bottom: 1px solid var(--border);
        }
        .cart-header h3 {
            font-family: 'Fraunces', serif;
            font-size: 1.3rem;
            font-weight: 700;
        }
        #close-cart {
            width: 34px; height: 34px;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--muted);
            border-radius: 8px;
            font-size: 1.1rem;
            cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: all 0.2s;
        }
        #close-cart:hover { color: var(--text); }
        #cart-items {
            flex: 1;
            overflow-y: auto;
            padding: 1rem 1.5rem;
        }
        .cart-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.9rem 0;
            border-bottom: 1px solid var(--border);
        }
        .cart-item:last-child { border-bottom: none; }
        .cart-item-details { flex: 1; }
        .cart-item-name { font-size: 0.9rem; font-weight: 600; margin-bottom: 0.5rem; }
        .cart-item-price { font-size: 0.85rem; color: var(--gold); font-weight: 600; }
        .qty-controls { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.4rem; }
        .qty-btn {
            width: 28px; height: 28px;
            background: var(--surface);
            border: 1px solid var(--border);
            color: var(--text);
            border-radius: 7px;
            font-size: 1rem;
            cursor: pointer;
            display: flex; align-items: center; justify-content: center;
            transition: all 0.15s;
        }
        .qty-btn:hover { background: var(--fire); border-color: var(--fire); }
        .qty-num { font-size: 0.9rem; font-weight: 600; min-width: 20px; text-align: center; }
        .remove-btn {
            background: transparent;
            border: none;
            color: var(--muted2);
            font-size: 0.75rem;
            cursor: pointer;
            padding: 0.2rem 0.4rem;
            border-radius: 4px;
            transition: color 0.2s;
            margin-top: 0.3rem;
        }
        .remove-btn:hover { color: #ff5050; }
        .cart-footer {
            padding: 1.25rem 1.5rem;
            border-top: 1px solid var(--border);
        }
        .cart-total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        .cart-total-row .label { font-size: 0.88rem; color: var(--muted); }
        #cart-total-price {
            font-family: 'Fraunces', serif;
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--gold);
        }
        #checkout-btn {
            width: 100%;
            background: linear-gradient(135deg, var(--fire), var(--fire2));
            color: #fff;
            border: none;
            padding: 0.9rem;
            border-radius: 12px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 0.5rem;
        }
        #checkout-btn:hover { opacity: 0.9; transform: translateY(-1px); box-shadow: 0 8px 24px rgba(255,77,28,0.4); }

        /* ── FOOTER ── */
        footer {
            background: var(--bg2);
            border-top: 1px solid var(--border);
            padding: 3.5rem 2.5rem 2rem;
        }
        .footer-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 3rem;
            margin-bottom: 2.5rem;
        }
        .footer-desc { font-size: 0.88rem; color: var(--muted); line-height: 1.7; margin: 1rem 0; }
        .footer-contact { font-size: 0.82rem; color: var(--muted2); }
        .footer-col h4 {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--muted);
            margin-bottom: 1rem;
        }
        .footer-col a {
            display: block;
            color: var(--muted);
            text-decoration: none;
            font-size: 0.88rem;
            padding: 0.3rem 0;
            transition: color 0.2s;
        }
        .footer-col a:hover { color: var(--text); }
        .social-row { display: flex; gap: 0.6rem; margin-top: 0.25rem; }
        .social-link {
            width: 36px; height: 36px;
            background: var(--bg3);
            border: 1px solid var(--border);
            color: var(--muted);
            border-radius: 8px;
            display: flex; align-items: center; justify-content: center;
            font-size: 0.9rem;
            text-decoration: none;
            transition: all 0.2s;
        }
        .social-link:hover { color: var(--text); border-color: var(--border2); background: var(--surface); }
        .footer-bottom {
            border-top: 1px solid var(--border);
            padding-top: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .footer-bottom p { font-size: 0.8rem; color: var(--muted2); }

        /* ── TOAST ── */
        .toast {
            position: fixed;
            bottom: 2rem; right: 2rem;
            background: var(--surface);
            border: 1px solid var(--border2);
            color: var(--text);
            padding: 0.75rem 1.25rem;
            border-radius: 12px;
            font-size: 0.9rem;
            font-weight: 500;
            z-index: 3000;
            transform: translateY(100px);
            opacity: 0;
            transition: all 0.3s cubic-bezier(0.4,0,0.2,1);
            display: flex; align-items: center; gap: 0.5rem;
        }
        .toast.show { transform: translateY(0); opacity: 1; }

        /* ── EMPTY STATES ── */
        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
            color: var(--muted);
        }
        .empty-state .e-icon { font-size: 3rem; margin-bottom: 1rem; opacity: 0.5; }
        .empty-state p { font-size: 0.9rem; }

        /* ── ANIMATIONS ── */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .fade-up { animation: fadeUp 0.5s ease both; }
        .fade-up-1 { animation-delay: 0.1s; }
        .fade-up-2 { animation-delay: 0.2s; }
        .fade-up-3 { animation-delay: 0.3s; }
        .fade-up-4 { animation-delay: 0.4s; }

        /* ── HAMBURGER ── */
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
            flex-shrink: 0;
        }
        .hamburger:hover { background: var(--surface); }
        .hamburger span {
            display: block; width: 20px; height: 2px;
            background: var(--text); border-radius: 2px;
            transition: all 0.3s ease;
        }
        .hamburger.open span:nth-child(1) { transform: translateY(7px) rotate(45deg); }
        .hamburger.open span:nth-child(2) { opacity: 0; transform: scaleX(0); }
        .hamburger.open span:nth-child(3) { transform: translateY(-7px) rotate(-45deg); }

        .mobile-nav-overlay {
            display: none;
            position: fixed; inset: 0;
            background: rgba(0,0,0,0.6);
            z-index: 1040;
            backdrop-filter: blur(2px);
        }
        .mobile-nav-overlay.open { display: block; }

        .mobile-nav-drawer {
            position: fixed;
            top: 0; right: -100%;
            width: min(280px, 80vw);
            height: 100vh;
            background: var(--bg2);
            border-left: 1px solid var(--border);
            z-index: 1050;
            padding: 80px 1.25rem 2rem;
            transition: right 0.32s cubic-bezier(0.4,0,0.2,1);
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 0.35rem;
        }
        .mobile-nav-drawer.open { right: 0; }
        .mobile-nav-drawer a,
        .mobile-nav-drawer button {
            display: flex; align-items: center; gap: 0.65rem;
            width: 100%; padding: 0.75rem 1rem;
            background: transparent;
            border: none; border-radius: 10px;
            color: var(--muted);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem; font-weight: 500;
            text-decoration: none; cursor: pointer;
            transition: all 0.18s;
            text-align: left;
        }
        .mobile-nav-drawer a:hover,
        .mobile-nav-drawer button:hover { background: var(--bg3); color: var(--text); }
        .mobile-nav-drawer .nav-divider {
            height: 1px; background: var(--border);
            margin: 0.5rem 0; border-radius: 1px;
        }
        .mobile-nav-drawer .nav-cta {
            background: var(--fire); color: #fff;
            padding: 0.8rem 1rem; border-radius: 10px;
            font-weight: 600; margin-top: 0.5rem;
        }
        .mobile-nav-drawer .nav-cta:hover { background: var(--fire2); }
        .mobile-nav-close-btn {
            position: absolute; top: 1.1rem; right: 1.1rem;
            background: var(--bg3); border: 1px solid var(--border);
            color: var(--muted); width: 32px; height: 32px;
            border-radius: 8px; cursor: pointer; font-size: 1rem;
            display: flex; align-items: center; justify-content: center;
            transition: all 0.2s;
        }
        .mobile-nav-close-btn:hover { color: var(--text); background: var(--surface); }

        /* ── RESPONSIVE ── */
        @media (max-width: 900px) {
            .hero { grid-template-columns: 1fr; padding-top: 80px; min-height: auto; padding-bottom: 3rem; }
            .hero-visual { display: none; }
            .footer-grid { grid-template-columns: 1fr 1fr; }
            header { padding: 0 1.25rem; }
            .hero, .search-section, .categories-bar, .section-head, .restaurants-scroll, .menu-grid, .orders-section, footer { padding-left: 1.25rem; padding-right: 1.25rem; }
            .menu-grid { grid-template-columns: 1fr 1fr; }
            nav { display: none; }
            .hamburger { display: flex; }
        }
        @media (max-width: 580px) {
            .menu-grid { grid-template-columns: 1fr; }
            #cart-sidebar { width: 100%; right: -100%; border-radius: 20px 20px 0 0; bottom: 0; top: auto; height: 85vh; }
            #cart-items { max-height: calc(85vh - 220px); }
            .footer-grid { grid-template-columns: 1fr; gap: 2rem; }
            .hero-stats { gap: 1.5rem; }
            .hero-text h1 { font-size: 2.2rem; }
            .hero-actions { flex-direction: column; align-items: stretch; }
            .hero-actions .btn-primary,
            .hero-actions .btn-secondary { width: 100%; justify-content: center; }
            .search-bar { flex-direction: column; border-radius: 16px; padding: 0.75rem; gap: 0.5rem; }
            .search-divider { display: none; }
            #location-input { border-radius: 10px !important; padding: 0.75rem 1rem !important; }
            #locate-me, #find-food { width: 100%; border-radius: 10px; padding: 0.75rem 1rem; text-align: center; justify-content: center; }
            .categories-bar { gap: 0.5rem; padding: 0 1.25rem; overflow-x: auto; scrollbar-width: none; -webkit-overflow-scrolling: touch; flex-wrap: nowrap; }
            .categories-bar::-webkit-scrollbar { display: none; }
            .restaurants-scroll { gap: 0.75rem; padding: 0 1.25rem; overflow-x: auto; scrollbar-width: none; flex-wrap: nowrap; }
            .restaurants-scroll::-webkit-scrollbar { display: none; }
            .menu-card { max-width: 100%; }
            .section-head { flex-direction: column; align-items: flex-start; gap: 0.5rem; }
            header { height: 60px; }
        }
        @media (min-width: 901px) {
            .hamburger { display: none !important; }
            .mobile-nav-overlay, .mobile-nav-drawer { display: none !important; }
        }
    </style>
</head>
<body>

<!-- ─── HEADER ─── -->
<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="#restaurants">Restaurants</a>
        <a href="#menu">Menu</a>
        <a href="offers.php">Offers</a>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Orders</a>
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
    <div style="display:flex;align-items:center;gap:0.5rem;">
        <button id="cart-toggle" aria-label="Cart">
            <i class="fas fa-bag-shopping"></i>
            <span id="cart-count">0</span>
        </button>
        <button class="hamburger" id="hamburger-btn" aria-label="Menu" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </div>
</header>

<!-- ─── MOBILE NAV DRAWER ─── -->
<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer" role="navigation" aria-label="Mobile menu">
    <button class="mobile-nav-close-btn" id="mobile-nav-close" aria-label="Close menu">✕</button>
    <a href="#restaurants" onclick="closeMobileNav()"><i class="fas fa-store" style="color:var(--fire2);width:16px;"></i> Restaurants</a>
    <a href="#menu" onclick="closeMobileNav()"><i class="fas fa-utensils" style="color:var(--fire2);width:16px;"></i> Menu</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:var(--gold);width:16px;"></i> Offers</a>
    <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>"><i class="fas fa-clock-rotate-left" style="color:var(--mint);width:16px;"></i> My Orders</a>
    <?php if (isset($_SESSION['user_id'])): ?>
        <div class="nav-divider"></div>
        <?php if ($_SESSION['role'] === 'restaurant'): ?>
            <a href="restaurant_admin.php"><i class="fas fa-chart-line" style="color:var(--mint);width:16px;"></i> Dashboard</a>
        <?php elseif ($_SESSION['role'] === 'admin'): ?>
            <a href="admin_dashboard.php"><i class="fas fa-shield-halved" style="color:var(--mint);width:16px;"></i> Admin</a>
        <?php endif; ?>
        <a href="profile.php"><i class="fas fa-user" style="color:var(--muted);width:16px;"></i> Profile</a>
        <a href="logout.php"><i class="fas fa-right-from-bracket" style="color:var(--muted);width:16px;"></i> Logout</a>
    <?php else: ?>
        <div class="nav-divider"></div>
        <a href="login.php"><i class="fas fa-right-to-bracket" style="width:16px;"></i> Login</a>
        <a href="register.php" class="nav-cta"><i class="fas fa-user-plus" style="width:16px;"></i> Register Free</a>
    <?php endif; ?>
</div>

<!-- ─── CART OVERLAY ─── -->
<div class="cart-overlay" id="cart-overlay"></div>

<!-- ─── HERO ─── -->
<section class="hero">
    <div class="hero-text">
        <div class="hero-badge fade-up"><span></span> Now delivering across Bangladesh</div>
        <h1 class="fade-up fade-up-1">
            Taste the<br><em>extraordinary,</em><br>delivered fast.
        </h1>
        <p class="hero-sub fade-up fade-up-2">
            Hundreds of restaurants. Real-time delivery tracking. Bkash, Nagad &amp; Rocket payments. Your next great meal is minutes away.
        </p>
        <div class="hero-actions fade-up fade-up-3">
            <button class="btn-primary" id="explore-menu-btn">
                <i class="fas fa-fire"></i> Order Now
            </button>
            <button class="btn-secondary" onclick="document.getElementById('restaurants').scrollIntoView({behavior:'smooth'})">
                Browse Restaurants
            </button>
        </div>
        <div class="hero-stats fade-up fade-up-4">
            <div class="hero-stat"><div class="num">50+</div><div class="lbl">Restaurants</div></div>
            <div class="hero-stat"><div class="num">200+</div><div class="lbl">Menu Items</div></div>
            <div class="hero-stat"><div class="num">30min</div><div class="lbl">Avg. Delivery</div></div>
        </div>
    </div>
    <div class="hero-visual fade-up fade-up-2">
        <div class="hero-img-wrapper">
            <div class="hero-slider" id="hero-slider">
                <div class="hero-slide">
                    <img src="https://images.unsplash.com/photo-1625940951329-4e8d09f87692?q=80&w=900&auto=format&fit=crop" alt="Pizza"/>
                    <div class="hero-slide-label">Explore Pizzas</div>
                </div>
                <div class="hero-slide">
                    <img src="https://images.unsplash.com/photo-1568901346375-23c9450c58cd?q=80&w=900&auto=format&fit=crop" alt="Burger"/>
                    <div class="hero-slide-label">Juicy Burgers</div>
                </div>
                <div class="hero-slide">
                    <img src="https://images.unsplash.com/photo-1546069901-ba9599a7e63c?q=80&w=900&auto=format&fit=crop" alt="Asian"/>
                    <div class="hero-slide-label">Asian Delights</div>
                </div>
                <div class="hero-slide">
                    <img src="https://images.unsplash.com/photo-1551024506-0bccd828d307?q=80&w=900&auto=format&fit=crop" alt="Desserts"/>
                    <div class="hero-slide-label">Sweet Desserts</div>
                </div>
                <div class="hero-slide">
                    <img src="https://images.unsplash.com/photo-1553361371-9b22f78e8b1d?q=80&w=900&auto=format&fit=crop" alt="Beverages"/>
                    <div class="hero-slide-label">Refresh &amp; Sip</div>
                </div>
            </div>
            <div class="img-badge">
                <span class="img-badge-dot"></span> Live Orders
            </div>
        </div>
        <div class="hero-dots" id="hero-dots"></div>
    </div>
</section>

<!-- ─── SEARCH BAR ─── -->
<section class="search-section">
    <div class="search-inner">
        <div class="search-label"><i class="fas fa-location-dot" style="color:var(--fire);margin-right:.4rem;"></i> Delivery address</div>
        <div class="search-bar">
            <input type="text" id="location-input" placeholder="Enter your address or area..." aria-label="Delivery address"/>
            <div class="search-divider"></div>
            <button id="locate-me"><i class="fas fa-location-crosshairs"></i> Locate Me</button>
            <button id="find-food"><i class="fas fa-magnifying-glass"></i> Find Food</button>
        </div>
    </div>
</section>

<!-- ─── RESTAURANTS ─── -->
<section id="restaurants">
    <div class="section-head">
        <h2>Top Restaurants</h2>
    </div>
    <div class="restaurants-scroll">
        <div class="restaurant-card rest-all selected" data-restaurant="" tabindex="0">
            <div class="rest-icon">🏪</div>
            <div class="restaurant-name">All</div>
        </div>
        <?php
        $rest_emojis = ['🍕','🍔','🍜','🍣','🌮','🥗','🍛','🥩','🧆','🍱'];
        $ei = 0;
        foreach ($restaurants as $r):
            $emoji = $rest_emojis[$ei % count($rest_emojis)]; $ei++;
        ?>
        <div class="restaurant-card" data-restaurant="<?php echo htmlspecialchars($r['name']); ?>" tabindex="0">
            <div class="rest-icon"><?php echo $emoji; ?></div>
            <div class="restaurant-name"><?php echo htmlspecialchars($r['name']); ?></div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($restaurants)): ?>
        <p style="color:var(--muted);font-size:.88rem;padding:.5rem 0;">No restaurants found.</p>
        <?php endif; ?>
    </div>
</section>

<!-- ─── CATEGORIES ─── -->
<div class="categories-bar" role="list">
    <div class="cat-pill active" data-category="all" role="listitem" tabindex="0"><span class="cat-emoji">✨</span> All</div>
    <div class="cat-pill" data-category="pizza"     role="listitem" tabindex="0"><span class="cat-emoji">🍕</span> Pizza</div>
    <div class="cat-pill" data-category="burgers"   role="listitem" tabindex="0"><span class="cat-emoji">🍔</span> Burgers</div>
    <div class="cat-pill" data-category="asian"     role="listitem" tabindex="0"><span class="cat-emoji">🍜</span> Asian</div>
    <div class="cat-pill" data-category="desserts"  role="listitem" tabindex="0"><span class="cat-emoji">🍰</span> Desserts</div>
    <div class="cat-pill" data-category="beverages" role="listitem" tabindex="0"><span class="cat-emoji">🥤</span> Beverages</div>
</div>

<!-- Restaurant filter dropdown (hidden, used by restaurant cards) -->
<select id="filter-restaurant" aria-label="Filter by restaurant" style="display:none;">
    <option value="">All Restaurants</option>
    <?php foreach ($restaurants as $r): ?>
    <option value="<?php echo htmlspecialchars($r['name']); ?>"><?php echo htmlspecialchars($r['name']); ?></option>
    <?php endforeach; ?>
</select>

<!-- ─── MENU ─── -->
<section id="menu">
    <div class="section-head">
        <h2>Popular Dishes</h2>
    </div>
    <div class="menu-grid" id="menu-grid">
        <div class="empty-state" style="grid-column:1/-1;">
            <div class="e-icon">🍽️</div>
            <p>Loading menu...</p>
        </div>
    </div>
</section>

<!-- ─── RECENT ORDERS ─── -->
<?php if (isset($_SESSION['user_id'])): ?>
<section class="orders-section">
    <div class="section-head" style="padding:0 0 0.5rem;">
        <h2>Recent Orders</h2>
    </div>
    <button class="orders-toggle-btn" onclick="toggleOrderHistory()">
        <i class="fas fa-clock-rotate-left"></i> View Order History
    </button>
    <div class="order-history" id="order-history">
        <div class="order-grid" style="margin-top:1.25rem;">
            <?php if (empty($orders)): ?>
            <div class="empty-state" style="grid-column:1/-1; padding:2rem;">
                <div class="e-icon">📦</div>
                <p>No recent orders yet.</p>
            </div>
            <?php else: ?>
            <?php foreach ($orders as $o):
                $statusClass = 'status-' . ($o['status'] ?? 'pending');
            ?>
            <div class="order-card">
                <h3>Order #<?php echo htmlspecialchars($o['id']); ?></h3>
                <p><i class="fas fa-store" style="color:var(--fire2);margin-right:.3rem;"></i><?php echo htmlspecialchars($o['restaurant_name'] ?? 'Unknown'); ?></p>
                <p><i class="fas fa-bangladeshi-taka-sign" style="color:var(--gold);margin-right:.3rem;"></i>৳<?php echo number_format($o['total_amount'], 2); ?></p>
                <span class="order-status <?php echo htmlspecialchars($statusClass); ?>"><?php echo htmlspecialchars($o['status'] ?? 'pending'); ?></span>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php else: ?>
<section class="orders-section" style="text-align:center; padding: 3rem 2.5rem;">
    <p style="color:var(--muted); font-size:.95rem;">
        <a href="login.php" style="color:var(--fire2); text-decoration:none; font-weight:600;">Log in</a> to view your order history.
    </p>
</section>
<?php endif; ?>

<!-- ─── CART SIDEBAR ─── -->
<aside id="cart-sidebar" aria-label="Shopping Cart" aria-hidden="true">
    <div class="cart-header">
        <h3>Your Cart 🛒</h3>
        <button id="close-cart" aria-label="Close cart">✕</button>
    </div>
    <div id="cart-items">
        <div class="empty-state">
            <div class="e-icon">🛒</div>
            <p>Your cart is empty</p>
        </div>
    </div>
    <div class="cart-footer">
        <div class="cart-total-row">
            <span class="label">Total</span>
            <span id="cart-total-price">৳0.00</span>
        </div>
        <button id="checkout-btn">
            <i class="fas fa-arrow-right"></i> Proceed to Checkout
        </button>
    </div>
</aside>

<!-- ─── TOAST ─── -->
<div class="toast" id="toast"></div>

<!-- ─── FOOTER ─── -->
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
    const menuItems = <?php echo json_encode($menuItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: '[]'; ?>;
    const isLoggedIn = <?php echo isset($_SESSION['user_id']) ? 'true' : 'false'; ?>;
    let cart = [];
    try { cart = JSON.parse(localStorage.getItem('cart')) || []; } catch(e) { cart = []; }

    let activeCategory = 'all';
    let activeRestaurant = '';

    /* ── TOAST ── */
    function showToast(msg, icon = '✅') {
        const t = document.getElementById('toast');
        t.innerHTML = icon + ' ' + msg;
        t.classList.add('show');
        setTimeout(() => t.classList.remove('show'), 2500);
    }

    /* ── HERO SLIDER ── */
    const heroSlider = document.getElementById('hero-slider');
    const heroDots   = document.getElementById('hero-dots');
    const slides     = document.querySelectorAll('.hero-slide');
    let currentSlide = 0, heroInterval;

    slides.forEach((_, i) => {
        const d = document.createElement('div');
        d.className = 'hero-dot' + (i === 0 ? ' active' : '');
        d.onclick = () => goSlide(i);
        heroDots.appendChild(d);
    });

    function goSlide(n) {
        currentSlide = n;
        heroSlider.style.transform = `translateX(-${n * 100}%)`;
        document.querySelectorAll('.hero-dot').forEach((d, i) => d.classList.toggle('active', i === n));
    }
    function nextSlide() { goSlide((currentSlide + 1) % slides.length); }

    heroInterval = setInterval(nextSlide, 4500);
    heroSlider.closest('.hero-img-wrapper') &&
        heroSlider.closest('.hero-img-wrapper').addEventListener('mouseenter', () => clearInterval(heroInterval));
    heroSlider.closest('.hero-img-wrapper') &&
        heroSlider.closest('.hero-img-wrapper').addEventListener('mouseleave', () => { heroInterval = setInterval(nextSlide, 4500); });

    /* ── RESTAURANT CARDS ── */
    document.querySelectorAll('.restaurant-card').forEach(card => {
        card.addEventListener('click', () => {
            document.querySelectorAll('.restaurant-card').forEach(c => c.classList.remove('selected'));
            card.classList.add('selected');
            activeRestaurant = card.dataset.restaurant || '';
            document.getElementById('filter-restaurant').value = activeRestaurant;
            renderMenuItems();
            document.getElementById('menu').scrollIntoView({ behavior: 'smooth' });
        });
        card.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); card.click(); }});
    });

    /* ── CATEGORY PILLS ── */
    document.querySelectorAll('.cat-pill').forEach(pill => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('.cat-pill').forEach(p => p.classList.remove('active'));
            pill.classList.add('active');
            activeCategory = pill.dataset.category;
            renderMenuItems();
        });
        pill.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pill.click(); }});
    });

    /* ── RENDER MENU ── */
    function renderMenuItems() {
        const grid = document.getElementById('menu-grid');
        if (!Array.isArray(menuItems) || menuItems.length === 0) {
            grid.innerHTML = '<div class="empty-state" style="grid-column:1/-1;"><div class="e-icon">🍽️</div><p>No menu items found. Add items from the restaurant dashboard.</p></div>';
            return;
        }
        let items = menuItems;
        if (activeCategory !== 'all') items = items.filter(m => m.category && m.category.toLowerCase() === activeCategory);
        if (activeRestaurant) items = items.filter(m => m.restaurant_name && m.restaurant_name.toLowerCase() === activeRestaurant.toLowerCase());
        if (items.length === 0) {
            grid.innerHTML = '<div class="empty-state" style="grid-column:1/-1;"><div class="e-icon">🔍</div><p>No items found for this selection.</p></div>';
            return;
        }
        grid.innerHTML = items.map(item => {
            const orig = parseFloat(item.price);
            let final = orig, disc = '', discLabel = '';
            if (item.category && item.category.toLowerCase() === 'pizza')   { final = orig * 0.75; disc = '25% OFF'; }
            if (item.category && item.category.toLowerCase() === 'burgers') { final = orig * 0.80; disc = '20% OFF'; }
            const imgSrc = item.image || 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=400&auto=format&fit=crop';
            return `
            <article class="menu-card" tabindex="0" aria-label="${item.name}">
                <div class="menu-card-img">
                    <img src="${imgSrc}" alt="${item.name}" loading="lazy" onerror="this.src='https://images.unsplash.com/photo-1546069901-ba9599a7e63c?w=400&auto=format&fit=crop'"/>
                    ${disc ? `<span class="discount-badge">${disc}</span>` : ''}
                </div>
                <div class="menu-card-body">
                    <h3>${item.name}</h3>
                    <div class="menu-from"><i class="fas fa-store" style="color:var(--fire2);font-size:.7rem;"></i>${item.restaurant_name}</div>
                    <div class="menu-meta">
                        <div>
                            <span class="menu-price">৳${final.toFixed(2)}</span>
                            ${disc ? `<span class="menu-orig-price">৳${orig.toFixed(2)}</span>` : ''}
                        </div>
                        <div class="menu-prep"><i class="fas fa-clock" style="color:var(--muted);"></i>${item.prep_time} min</div>
                    </div>
                    <button class="add-to-cart-btn" data-id="${item.id}">
                        <i class="fas fa-plus"></i> Add to Cart
                    </button>
                </div>
            </article>`;
        }).join('');

        grid.querySelectorAll('.add-to-cart-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = parseInt(btn.getAttribute('data-id'));
                addToCart(id);
                btn.classList.add('added');
                btn.innerHTML = '<i class="fas fa-check"></i> Added!';
                setTimeout(() => {
                    btn.classList.remove('added');
                    btn.innerHTML = '<i class="fas fa-plus"></i> Add to Cart';
                }, 1500);
            });
        });
    }

    /* ── CART ── */
    function addToCart(itemId) {
        const item = menuItems.find(m => m.id === itemId);
        if (!item) return;
        let price = parseFloat(item.price);
        if (item.category && item.category.toLowerCase() === 'pizza')   price *= 0.75;
        if (item.category && item.category.toLowerCase() === 'burgers') price *= 0.80;
        const existing = cart.find(c => c.id === itemId);
        if (existing) { existing.qty++; }
        else { cart.push({ id: itemId, qty: 1, price, name: item.name, restaurant_id: item.restaurant_id }); }
        try { localStorage.setItem('cart', JSON.stringify(cart)); } catch(e) {}
        updateCartUI();
        openCart();
        showToast(item.name + ' added to cart!', '🛒');
    }

    function updateCartUI() {
        const count = cart.reduce((a, c) => a + c.qty, 0);
        const countEl = document.getElementById('cart-count');
        countEl.textContent = count;
        countEl.style.display = count > 0 ? 'flex' : 'none';

        const itemsContainer = document.getElementById('cart-items');
        const totalEl = document.getElementById('cart-total-price');

        if (cart.length === 0) {
            itemsContainer.innerHTML = '<div class="empty-state"><div class="e-icon">🛒</div><p>Your cart is empty</p></div>';
            totalEl.textContent = '৳0.00';
            return;
        }
        itemsContainer.innerHTML = cart.map(item => `
            <div class="cart-item">
                <div class="cart-item-details">
                    <div class="cart-item-name">${item.name}</div>
                    <div class="cart-item-price">৳${(item.price * item.qty).toFixed(2)}</div>
                    <div class="qty-controls">
                        <button class="qty-btn decrease" data-id="${item.id}">−</button>
                        <span class="qty-num">${item.qty}</span>
                        <button class="qty-btn increase" data-id="${item.id}">+</button>
                    </div>
                    <button class="remove-btn" data-id="${item.id}">Remove</button>
                </div>
            </div>`).join('');

        const total = cart.reduce((s, i) => s + i.price * i.qty, 0);
        totalEl.textContent = '৳' + total.toFixed(2);

        itemsContainer.querySelectorAll('.remove-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                cart = cart.filter(c => c.id !== parseInt(btn.dataset.id));
                try { localStorage.setItem('cart', JSON.stringify(cart)); } catch(e) {}
                updateCartUI();
            });
        });
        itemsContainer.querySelectorAll('.qty-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = parseInt(btn.dataset.id);
                const item = cart.find(c => c.id === id);
                if (!item) return;
                if (btn.classList.contains('increase')) item.qty++;
                else item.qty = Math.max(1, item.qty - 1);
                try { localStorage.setItem('cart', JSON.stringify(cart)); } catch(e) {}
                updateCartUI();
            });
        });
    }

    function openCart() {
        document.getElementById('cart-sidebar').classList.add('active');
        document.getElementById('cart-sidebar').setAttribute('aria-hidden', 'false');
        document.getElementById('cart-overlay').classList.add('active');
    }
    function closeCart() {
        document.getElementById('cart-sidebar').classList.remove('active');
        document.getElementById('cart-sidebar').setAttribute('aria-hidden', 'true');
        document.getElementById('cart-overlay').classList.remove('active');
    }

    document.getElementById('cart-toggle').addEventListener('click', () => {
        document.getElementById('cart-sidebar').classList.contains('active') ? closeCart() : openCart();
    });
    document.getElementById('close-cart').addEventListener('click', closeCart);
    document.getElementById('cart-overlay').addEventListener('click', closeCart);

    document.getElementById('checkout-btn').addEventListener('click', () => {
        if (cart.length === 0) { showToast('Cart is empty!', '⚠️'); return; }
        if (!isLoggedIn) { showToast('Please log in first.', '🔒'); setTimeout(() => location.href = 'login.php', 1000); return; }
        const form = document.createElement('form');
        form.method = 'POST'; form.action = 'checkout.php';
        const inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = 'cart_items'; inp.value = JSON.stringify(cart);
        form.appendChild(inp); document.body.appendChild(form); form.submit();
    });

    /* ── LOCATION ── */
    document.getElementById('explore-menu-btn').addEventListener('click', () =>
        document.getElementById('menu').scrollIntoView({ behavior: 'smooth' }));

    function locateMe() {
        const input = document.getElementById('location-input');
        const btn = document.getElementById('locate-me');
        if (!navigator.geolocation) { input.value = 'Dhaka, Bangladesh'; return; }
        input.value = 'Locating...';
        input.disabled = btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Locating...';
        navigator.geolocation.getCurrentPosition(pos => {
            fetch('set_location.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `lat=${pos.coords.latitude}&lon=${pos.coords.longitude}`
            }).then(r => r.json()).then(data => {
                input.value = data.success ? data.address : 'Dhaka, Bangladesh';
                if (data.success) {
                    let lat = document.getElementById('latitude-input') || (() => { const e = document.createElement('input'); e.type='hidden'; e.id='latitude-input'; e.name='latitude'; document.body.appendChild(e); return e; })();
                    let lon = document.getElementById('longitude-input') || (() => { const e = document.createElement('input'); e.type='hidden'; e.id='longitude-input'; e.name='longitude'; document.body.appendChild(e); return e; })();
                    lat.value = pos.coords.latitude;
                    lon.value = pos.coords.longitude;
                    showToast('Location set!', '📍');
                }
            }).catch(() => { input.value = 'Dhaka, Bangladesh'; })
            .finally(() => { input.disabled = btn.disabled = false; btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Locate Me'; });
        }, () => { input.value = 'Dhaka, Bangladesh'; input.disabled = btn.disabled = false; btn.innerHTML = '<i class="fas fa-location-crosshairs"></i> Locate Me'; },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    }
    document.getElementById('locate-me').addEventListener('click', locateMe);
    document.getElementById('find-food').addEventListener('click', () => {
        const v = document.getElementById('location-input').value.trim();
        if (v && v !== 'Locating...') document.getElementById('menu').scrollIntoView({ behavior: 'smooth' });
        else showToast('Please enter your location first.', '📍');
    });

    /* ── ORDER HISTORY TOGGLE ── */
    function toggleOrderHistory() {
        document.getElementById('order-history').classList.toggle('active');
    }

    /* ── INIT ── */
    renderMenuItems();
    updateCartUI();

    /* ── MOBILE NAV ── */
    const hamburgerBtn = document.getElementById('hamburger-btn');
    const mobileDrawer = document.getElementById('mobile-nav-drawer');
    const mobileOverlay = document.getElementById('mobile-nav-overlay');
    const mobileClose = document.getElementById('mobile-nav-close');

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
    if (hamburgerBtn) hamburgerBtn.addEventListener('click', () => {
        mobileDrawer.classList.contains('open') ? closeMobileNav() : openMobileNav();
    });
    if (mobileOverlay) mobileOverlay.addEventListener('click', closeMobileNav);
    if (mobileClose) mobileClose.addEventListener('click', closeMobileNav);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMobileNav(); });
</script>
</body>
</html>