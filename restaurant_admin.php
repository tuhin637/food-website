<?php
session_start();
include 'includes/db.php';
include 'includes/functions.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering restaurant_admin.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", user_id: " . ($_SESSION['user_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'restaurant') {
    error_log("Unauthorized access attempt to restaurant_admin.php, user_id: " . ($_SESSION['user_id'] ?? 'none'));
    header("Location: index.php");
    exit;
}

$restaurant_id = (int)$_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $csrf_token = bin2hex(random_bytes(32));
    $_SESSION['csrf_token'] = $csrf_token;
} else {
    $csrf_token = $_SESSION['csrf_token'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        error_log("CSRF validation failed for restaurant ID $restaurant_id");
        $_SESSION['error'] = 'Invalid CSRF token.';
        header("Location: restaurant_admin.php");
        exit;
    }

    $csrf_token = $_SESSION['csrf_token'];

    if (isset($_POST['add_item'])) {
        $name = sanitize(trim($_POST['name']));
        $category = sanitize(trim($_POST['category']));
        $price = (float)$_POST['price'];
        $prep_time = (int)$_POST['prep_time'];
        $image = sanitize(trim($_POST['image']) ?: 'https://via.placeholder.com/800x400?text=Image+Not+Found');

        if (empty($name) || empty($category) || $price <= 0 || $prep_time <= 0) {
            $_SESSION['error'] = 'Please fill all required fields with valid values.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO menu_items (restaurant_id, name, category, price, prep_time, image, availability) VALUES (?, ?, ?, ?, ?, ?, 1)");
                $stmt->execute([$restaurant_id, $name, $category, $price, $prep_time, $image]);
                $_SESSION['success'] = 'Menu item added successfully.';
            } catch (PDOException $e) {
                $_SESSION['error'] = 'Error adding menu item: ' . htmlspecialchars($e->getMessage());
            }
        }
    } elseif (isset($_POST['update_item'])) {
        $id = (int)$_POST['id'];
        $name = sanitize(trim($_POST['name']));
        $category = sanitize(trim($_POST['category']));
        $price = (float)$_POST['price'];
        $prep_time = (int)$_POST['prep_time'];
        $image = sanitize(trim($_POST['image']) ?: 'https://via.placeholder.com/800x400?text=Image+Not+Found');

        if (empty($name) || empty($category) || $price <= 0 || $prep_time <= 0) {
            $_SESSION['error'] = 'Please fill all required fields with valid values.';
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE menu_items SET name = ?, category = ?, price = ?, prep_time = ?, image = ? WHERE id = ? AND restaurant_id = ?");
                $stmt->execute([$name, $category, $price, $prep_time, $image, $id, $restaurant_id]);
                $_SESSION['success'] = 'Menu item updated successfully.';
            } catch (PDOException $e) {
                $_SESSION['error'] = 'Error updating menu item: ' . htmlspecialchars($e->getMessage());
            }
        }
    } elseif (isset($_POST['delete_item'])) {
        $id = (int)$_POST['id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ? AND restaurant_id = ?");
            $stmt->execute([$id, $restaurant_id]);
            $_SESSION['success'] = 'Menu item deleted successfully.';
        } catch (PDOException $e) {
            $_SESSION['error'] = 'Error deleting menu item: ' . htmlspecialchars($e->getMessage());
        }
    }
    header("Location: restaurant_admin.php");
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT * FROM menu_items WHERE restaurant_id = ?");
    $stmt->execute([$restaurant_id]);
    $menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $menuItems = [];
    $_SESSION['error'] = 'Error fetching menu items.';
}

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND status = 'delivered'");
    $stmt->execute([$restaurant_id]);
    $confirmedOrdersCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    $confirmedOrdersCount = 0;
}

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE restaurant_id = ? AND status = 'pending'");
    $stmt->execute([$restaurant_id]);
    $pendingOrdersCount = $stmt->fetchColumn();
} catch (PDOException $e) {
    $pendingOrdersCount = 0;
}

try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(total_price), 0) FROM orders WHERE restaurant_id = ? AND status = 'delivered'");
    $stmt->execute([$restaurant_id]);
    $totalRevenue = $stmt->fetchColumn();
} catch (PDOException $e) {
    $totalRevenue = 0;
}

$orderHistoryLink = 'restaurant_order_history.php';
$restaurantName = $_SESSION['name'] ?? 'Restaurant';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <title>TasteKart — Restaurant Dashboard</title>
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
        *,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
        html{scroll-behavior:smooth}
        body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg);color:var(--text);overflow-x:hidden;line-height:1.6;min-height:100vh}
        ::selection{background:var(--fire);color:#fff}
        ::-webkit-scrollbar{width:6px}
        ::-webkit-scrollbar-track{background:var(--bg2)}
        ::-webkit-scrollbar-thumb{background:var(--surface);border-radius:3px}

        /* HEADER */
        header{position:fixed;top:0;left:0;right:0;z-index:1000;padding:0 2.5rem;height:68px;display:flex;align-items:center;justify-content:space-between;background:rgba(14,14,15,.85);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border-bottom:1px solid var(--border);transition:background .3s}
        .logo{font-family:'Fraunces',serif;font-size:1.6rem;font-weight:900;letter-spacing:-.5px;text-decoration:none;background:linear-gradient(135deg,var(--fire),var(--gold));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
        nav{display:flex;align-items:center;gap:.25rem}
        nav a{color:var(--muted);text-decoration:none;font-size:.88rem;font-weight:500;padding:.45rem .9rem;border-radius:8px;transition:color .2s,background .2s;display:flex;align-items:center;gap:.4rem}
        nav a:hover,nav a.active{color:var(--text);background:var(--bg3)}
        .btn-logout{background:transparent;color:var(--muted);border:1px solid var(--border2);padding:.45rem 1.1rem;border-radius:8px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:500;cursor:pointer;text-decoration:none;transition:all .2s;margin-left:.25rem;display:flex;align-items:center;gap:.4rem}
        .btn-logout:hover{background:rgba(255,77,28,.1);color:var(--fire2);border-color:rgba(255,77,28,.3)}
        .hamburger{display:none;flex-direction:column;gap:5px;background:none;border:none;cursor:pointer;padding:4px}
        .hamburger span{display:block;width:22px;height:2px;background:var(--text);border-radius:2px;transition:all .3s}
        .hamburger.open span:nth-child(1){transform:translateY(7px) rotate(45deg)}
        .hamburger.open span:nth-child(2){opacity:0}
        .hamburger.open span:nth-child(3){transform:translateY(-7px) rotate(-45deg)}

        .page-wrap{padding-top:68px;min-height:100vh}

        /* HERO BANNER */
        .dash-hero{position:relative;padding:3.5rem 2.5rem 2.5rem;overflow:hidden;border-bottom:1px solid var(--border);background:var(--bg2)}
        .dash-hero::before{content:'';position:absolute;top:-40%;right:-5%;width:600px;height:600px;background:radial-gradient(circle,rgba(255,77,28,.12) 0%,transparent 65%);pointer-events:none}
        .dash-hero::after{content:'';position:absolute;bottom:-30%;left:-5%;width:400px;height:400px;background:radial-gradient(circle,rgba(255,184,48,.07) 0%,transparent 65%);pointer-events:none}
        .dash-hero-inner{max-width:1280px;margin:0 auto;display:flex;align-items:flex-end;justify-content:space-between;gap:2rem;flex-wrap:wrap;position:relative;z-index:2}
        .dash-badge{display:inline-flex;align-items:center;gap:.5rem;background:rgba(255,77,28,.12);border:1px solid rgba(255,77,28,.25);color:var(--fire2);font-size:.75rem;font-weight:600;padding:.35rem .85rem;border-radius:50px;margin-bottom:1rem;letter-spacing:.04em;text-transform:uppercase}
        .dash-badge span{width:6px;height:6px;background:var(--fire);border-radius:50%;animation:pulse 2s infinite}
        @keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
        .dash-hero h1{font-family:'Fraunces',serif;font-size:clamp(2rem,4vw,3rem);font-weight:900;line-height:1.1;letter-spacing:-1px;margin-bottom:.4rem}
        .dash-hero h1 em{font-style:italic;font-weight:300;color:var(--gold)}
        .dash-hero p{color:var(--muted);font-size:.95rem}
        .dash-hero-actions{display:flex;gap:.75rem;align-items:center;flex-wrap:wrap}
        .btn-primary{background:linear-gradient(135deg,var(--fire),var(--fire2));color:#fff;border:none;padding:.75rem 1.6rem;border-radius:12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:600;cursor:pointer;text-decoration:none;transition:all .25s;display:inline-flex;align-items:center;gap:.5rem}
        .btn-primary:hover{transform:translateY(-2px);box-shadow:0 12px 30px rgba(255,77,28,.35)}
        .btn-secondary{background:var(--bg3);color:var(--text);border:1px solid var(--border2);padding:.75rem 1.4rem;border-radius:12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;font-weight:500;cursor:pointer;text-decoration:none;transition:all .2s;display:inline-flex;align-items:center;gap:.5rem}
        .btn-secondary:hover{background:var(--surface)}

        /* STATS */
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem;max-width:1280px;margin:2rem auto;padding:0 2.5rem}
        .stat-card{background:var(--bg3);border:1px solid var(--border);border-radius:var(--r2);padding:1.5rem;display:flex;align-items:center;gap:1rem;transition:border-color .2s,transform .2s;animation:fadeUp .5s ease both}
        .stat-card:hover{border-color:var(--border2);transform:translateY(-2px)}
        .stat-card:nth-child(1){animation-delay:.05s}
        .stat-card:nth-child(2){animation-delay:.10s}
        .stat-card:nth-child(3){animation-delay:.15s}
        .stat-card:nth-child(4){animation-delay:.20s}
        @keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}
        .stat-icon{width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0}
        .stat-icon.fire-bg{background:rgba(255,77,28,.15);color:var(--fire2)}
        .stat-icon.gold-bg{background:rgba(255,184,48,.15);color:var(--gold)}
        .stat-icon.mint-bg{background:rgba(0,212,170,.15);color:var(--mint)}
        .stat-icon.blue-bg{background:rgba(100,149,237,.15);color:#6495ed}
        .stat-info .num{font-family:'Fraunces',serif;font-size:1.7rem;font-weight:900;line-height:1;letter-spacing:-.5px}
        .stat-info .lbl{font-size:.78rem;color:var(--muted);font-weight:500;margin-top:.2rem}

        /* CONTENT GRID */
        .content-wrap{max-width:1280px;margin:0 auto 3rem;padding:0 2.5rem;display:grid;grid-template-columns:360px 1fr;gap:1.5rem;align-items:start}

        /* SECTION HEAD */
        .section-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem}
        .section-title{font-family:'Fraunces',serif;font-size:1.4rem;font-weight:900;letter-spacing:-.3px}
        .section-count{background:var(--surface);color:var(--muted);font-size:.75rem;font-weight:600;padding:.25rem .65rem;border-radius:50px;border:1px solid var(--border)}

        /* ADD FORM PANEL */
        .form-panel{background:var(--bg3);border:1px solid var(--border);border-radius:var(--r2);padding:1.75rem;position:sticky;top:84px;animation:fadeUp .4s ease both}
        .form-group{margin-bottom:1.1rem}
        .form-group label{display:block;font-size:.78rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.45rem}
        .form-group input,.form-group select{width:100%;background:var(--surface);border:1px solid var(--border2);border-radius:10px;color:var(--text);font-family:'Plus Jakarta Sans',sans-serif;font-size:.9rem;padding:.65rem .9rem;transition:border-color .2s,box-shadow .2s;outline:none;-webkit-appearance:none;appearance:none}
        .form-group input::placeholder{color:var(--muted2)}
        .form-group input:focus,.form-group select:focus{border-color:var(--fire);box-shadow:0 0 0 3px rgba(255,77,28,.12)}
        .form-group select option{background:var(--bg3);color:var(--text)}
        .form-row{display:grid;grid-template-columns:1fr 1fr;gap:.75rem}
        .btn-submit{width:100%;background:linear-gradient(135deg,var(--fire),var(--fire2));color:#fff;border:none;padding:.8rem;border-radius:12px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.92rem;font-weight:600;cursor:pointer;transition:all .25s;margin-top:.5rem;display:flex;align-items:center;justify-content:center;gap:.5rem}
        .btn-submit:hover{transform:translateY(-2px);box-shadow:0 10px 25px rgba(255,77,28,.35)}

        /* ALERTS */
        .alert{border-radius:12px;padding:.85rem 1.1rem;font-size:.875rem;font-weight:500;margin-bottom:1.25rem;display:flex;align-items:center;gap:.65rem;border:1px solid;animation:fadeUp .3s ease}
        .alert-error{background:rgba(239,68,68,.1);border-color:rgba(239,68,68,.25);color:#fca5a5}
        .alert-success{background:rgba(0,212,170,.1);border-color:rgba(0,212,170,.25);color:var(--mint)}

        /* MENU PANEL */
        .menu-panel{animation:fadeUp .45s ease both .05s}

        /* FILTER BAR */
        .filter-bar{display:flex;gap:.75rem;margin-bottom:1.25rem;flex-wrap:wrap}
        .search-wrap{flex:1;min-width:180px;position:relative}
        .search-wrap i{position:absolute;left:.9rem;top:50%;transform:translateY(-50%);color:var(--muted2);font-size:.85rem;pointer-events:none}
        .search-wrap input{width:100%;background:var(--bg3);border:1px solid var(--border2);border-radius:10px;color:var(--text);font-family:'Plus Jakarta Sans',sans-serif;font-size:.875rem;padding:.6rem .9rem .6rem 2.3rem;outline:none;transition:border-color .2s,box-shadow .2s}
        .search-wrap input::placeholder{color:var(--muted2)}
        .search-wrap input:focus{border-color:var(--fire);box-shadow:0 0 0 3px rgba(255,77,28,.1)}
        .filter-select{background:var(--bg3);border:1px solid var(--border2);border-radius:10px;color:var(--muted);font-family:'Plus Jakarta Sans',sans-serif;font-size:.875rem;padding:.6rem .9rem;outline:none;cursor:pointer;transition:border-color .2s;-webkit-appearance:none;appearance:none}
        .filter-select:focus{border-color:var(--fire)}
        .filter-select option{background:var(--bg3)}

        /* MENU CARDS */
        .menu-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(270px,1fr));gap:1rem}
        .menu-card{background:var(--bg3);border:1px solid var(--border);border-radius:var(--r2);overflow:hidden;transition:border-color .25s,transform .25s,box-shadow .25s;animation:fadeUp .4s ease both}
        .menu-card:hover{border-color:var(--border2);transform:translateY(-3px);box-shadow:0 12px 35px rgba(0,0,0,.35)}
        .card-img{width:100%;aspect-ratio:16/9;object-fit:cover;display:block;background:var(--surface)}
        .card-body{padding:1rem 1.1rem 1.1rem}
        .card-meta{display:flex;align-items:center;justify-content:space-between;margin-bottom:.35rem}
        .card-cat{font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--fire2)}
        .card-id{font-size:.7rem;color:var(--muted2);font-weight:500}
        .card-name{font-family:'Fraunces',serif;font-size:1.05rem;font-weight:600;margin-bottom:.6rem;line-height:1.25}
        .card-details{display:flex;gap:1rem;margin-bottom:1rem;align-items:center}
        .card-detail{display:flex;align-items:center;gap:.3rem;font-size:.8rem;color:var(--muted)}
        .card-detail i{font-size:.75rem}
        .card-price{font-family:'Fraunces',serif;font-size:1.05rem;font-weight:900;color:var(--gold)}
        .card-actions{display:flex;gap:.5rem}
        .btn-edit{flex:1;background:var(--surface);color:var(--text);border:1px solid var(--border2);padding:.55rem .8rem;border-radius:9px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:600;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.4rem}
        .btn-edit:hover{background:rgba(255,184,48,.1);border-color:rgba(255,184,48,.35);color:var(--gold)}
        .btn-delete{background:transparent;color:var(--muted);border:1px solid var(--border);padding:.55rem .75rem;border-radius:9px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center}
        .btn-delete:hover{background:rgba(239,68,68,.1);border-color:rgba(239,68,68,.3);color:#fca5a5}

        /* INLINE EDIT PANEL */
        .edit-panel{display:none;background:var(--bg2);border-top:1px solid var(--border);padding:1rem 1.1rem 1.1rem}
        .edit-panel.open{display:block;animation:fadeUp .25s ease}
        .edit-panel .form-group{margin-bottom:.7rem}
        .edit-panel .form-group label{font-size:.72rem;margin-bottom:.3rem}
        .edit-panel .form-group input,.edit-panel .form-group select{font-size:.83rem;padding:.55rem .75rem}
        .edit-panel .form-row{gap:.5rem}
        .btn-update{width:100%;background:linear-gradient(135deg,var(--gold),var(--gold2));color:#0E0E0F;border:none;padding:.65rem;border-radius:10px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.85rem;font-weight:700;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.4rem;margin-top:.5rem}
        .btn-update:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(255,184,48,.3)}

        /* EMPTY STATE */
        .empty-state{grid-column:1/-1;text-align:center;padding:4rem 2rem;color:var(--muted)}
        .empty-state i{font-size:2.5rem;margin-bottom:1rem;opacity:.4;display:block}
        .empty-state p{font-size:.95rem}
        .empty-state strong{color:var(--text);font-weight:600}

        /* FOOTER */
        footer{background:var(--bg2);border-top:1px solid var(--border);padding:3rem 2.5rem 2rem}
        .footer-inner{max-width:1280px;margin:0 auto;display:grid;grid-template-columns:1.5fr 1fr 1fr;gap:3rem}
        .footer-logo-wrap .logo{display:block;margin-bottom:.75rem}
        .footer-logo-wrap p{font-size:.85rem;color:var(--muted);line-height:1.65;max-width:280px}
        .footer-col h5{font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--muted2);margin-bottom:1rem}
        .footer-col a{display:block;color:var(--muted);text-decoration:none;font-size:.875rem;margin-bottom:.5rem;transition:color .2s}
        .footer-col a:hover{color:var(--text)}
        .social-row{display:flex;gap:.6rem;margin-top:.25rem}
        .social-btn{width:36px;height:36px;border-radius:9px;background:var(--surface);border:1px solid var(--border);color:var(--muted);text-decoration:none;display:flex;align-items:center;justify-content:center;font-size:.85rem;transition:all .2s}
        .social-btn:hover{background:var(--bg3);color:var(--text);border-color:var(--border2)}
        .footer-bottom{max-width:1280px;margin:2rem auto 0;padding-top:1.5rem;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;font-size:.8rem;color:var(--muted2)}

        /* RESPONSIVE */
        @media(max-width:1024px){
            .content-wrap{grid-template-columns:1fr}
            .form-panel{position:static}
        }
        @media(max-width:768px){
            header{padding:0 1.25rem}
            nav{display:none}
            .hamburger{display:flex}
            .dash-hero{padding:2rem 1.25rem 1.75rem}
            .dash-hero-inner{flex-direction:column;align-items:flex-start;gap:1.25rem}
            .stats-grid{grid-template-columns:1fr 1fr;padding:0 1.25rem;gap:.75rem;margin:1.5rem auto}
            .stat-card{padding:1.1rem}
            .stat-info .num{font-size:1.4rem}
            .content-wrap{padding:0 1.25rem}
            .menu-grid{grid-template-columns:1fr 1fr}
            .footer-inner{grid-template-columns:1fr;gap:2rem}
            footer{padding:2.5rem 1.25rem 1.5rem}
        }
        @media(max-width:480px){
            .stats-grid{grid-template-columns:1fr 1fr}
            .stat-card{padding:1rem;gap:.75rem}
            .stat-icon{width:40px;height:40px;font-size:1rem}
            .stat-info .num{font-size:1.25rem}
            .menu-grid{grid-template-columns:1fr}
            .form-row{grid-template-columns:1fr}
            .dash-hero h1{font-size:1.75rem}
            .dash-hero-actions{flex-direction:column;align-items:flex-start}
        }
    </style>
</head>
<body>

<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php"><i class="fas fa-house"></i> Home</a>
        <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>"><i class="fas fa-clock-rotate-left"></i> Orders</a>
        <a href="restaurant_admin.php" class="active"><i class="fas fa-chart-line"></i> Dashboard</a>
        <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
        <a href="logout.php" class="btn-logout"><i class="fas fa-right-from-bracket"></i> Logout</a>
    </nav>
    <button class="hamburger" id="hamburger-btn" aria-label="Menu"><span></span><span></span><span></span></button>
</header>

<?php include 'includes/mobile_nav.php'; ?>

<div class="page-wrap">

    <!-- HERO -->
    <div class="dash-hero">
        <div class="dash-hero-inner">
            <div class="dash-hero-text">
                <div class="dash-badge"><span></span> Live Dashboard</div>
                <h1>Welcome back,<br><em><?php echo htmlspecialchars($restaurantName); ?></em></h1>
                <p>Manage your menu items and track your restaurant performance.</p>
            </div>
            <div class="dash-hero-actions">
                <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>" class="btn-primary">
                    <i class="fas fa-receipt"></i> View Orders
                </a>
                <a href="profile.php" class="btn-secondary">
                    <i class="fas fa-pen"></i> Edit Profile
                </a>
            </div>
        </div>
    </div>

    <!-- STATS -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon fire-bg"><i class="fas fa-utensils"></i></div>
            <div class="stat-info">
                <div class="num"><?php echo count($menuItems); ?></div>
                <div class="lbl">Menu Items</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon mint-bg"><i class="fas fa-circle-check"></i></div>
            <div class="stat-info">
                <div class="num"><?php echo $confirmedOrdersCount; ?></div>
                <div class="lbl">Delivered Orders</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon gold-bg"><i class="fas fa-clock"></i></div>
            <div class="stat-info">
                <div class="num"><?php echo $pendingOrdersCount; ?></div>
                <div class="lbl">Pending Orders</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue-bg"><i class="fas fa-bangladeshi-taka-sign"></i></div>
            <div class="stat-info">
                <div class="num">৳<?php echo number_format($totalRevenue, 0); ?></div>
                <div class="lbl">Total Revenue</div>
            </div>
        </div>
    </div>

    <!-- MAIN -->
    <div class="content-wrap">

        <!-- ADD FORM -->
        <aside class="form-panel">
            <div class="section-head">
                <div class="section-title">Add New Item</div>
            </div>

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

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <div class="form-group">
                    <label for="name">Item Name</label>
                    <input type="text" id="name" name="name" placeholder="e.g. Chicken Burger" required aria-label="Menu item name">
                </div>
                <div class="form-group">
                    <label for="category">Category</label>
                    <select id="category" name="category" required aria-label="Category">
                        <option value="pizza">🍕 Pizza</option>
                        <option value="burgers">🍔 Burgers</option>
                        <option value="asian">🍜 Asian</option>
                        <option value="desserts">🍰 Desserts</option>
                        <option value="beverages">🥤 Beverages</option>
                    </select>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="price">Price (৳)</label>
                        <input type="number" id="price" name="price" step="0.01" min="0.01" placeholder="0.00" required aria-label="Price">
                    </div>
                    <div class="form-group">
                        <label for="prep_time">Prep (min)</label>
                        <input type="number" id="prep_time" name="prep_time" min="1" placeholder="15" required aria-label="Prep time">
                    </div>
                </div>
                <div class="form-group">
                    <label for="image">Image URL <span style="color:var(--muted2);font-weight:400;text-transform:none;letter-spacing:0">(optional)</span></label>
                    <input type="text" id="image" name="image" placeholder="https://..." aria-label="Image URL">
                </div>
                <button type="submit" name="add_item" class="btn-submit">
                    <i class="fas fa-plus"></i> Add to Menu
                </button>
            </form>
        </aside>

        <!-- MENU ITEMS -->
        <main class="menu-panel">
            <div class="section-head">
                <div class="section-title">Your Menu</div>
                <span class="section-count" id="item-count"><?php echo count($menuItems); ?> items</span>
            </div>

            <div class="filter-bar">
                <div class="search-wrap">
                    <i class="fas fa-magnifying-glass"></i>
                    <input type="text" id="search-input" placeholder="Search items…" aria-label="Search">
                </div>
                <select class="filter-select" id="cat-filter" aria-label="Filter by category">
                    <option value="">All Categories</option>
                    <option value="pizza">Pizza</option>
                    <option value="burgers">Burgers</option>
                    <option value="asian">Asian</option>
                    <option value="desserts">Desserts</option>
                    <option value="beverages">Beverages</option>
                </select>
            </div>

            <div class="menu-grid" id="menu-grid">
                <?php if (empty($menuItems)): ?>
                    <div class="empty-state">
                        <i class="fas fa-bowl-food"></i>
                        <p><strong>Your menu is empty</strong><br>Add your first item using the form on the left.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($menuItems as $i => $item): ?>
                        <div class="menu-card"
                             data-name="<?php echo strtolower(htmlspecialchars($item['name'])); ?>"
                             data-cat="<?php echo htmlspecialchars($item['category']); ?>"
                             style="animation-delay:<?php echo ($i * 0.04); ?>s">

                            <img class="card-img"
                                 src="<?php echo htmlspecialchars($item['image'] ?: 'https://via.placeholder.com/640x360?text=No+Image'); ?>"
                                 alt="<?php echo htmlspecialchars($item['name']); ?>"
                                 loading="lazy"
                                 onerror="this.src='https://via.placeholder.com/640x360?text=No+Image'">

                            <div class="card-body">
                                <div class="card-meta">
                                    <span class="card-cat"><?php echo htmlspecialchars(ucfirst($item['category'])); ?></span>
                                    <span class="card-id">#<?php echo htmlspecialchars($item['id']); ?></span>
                                </div>
                                <div class="card-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                <div class="card-details">
                                    <span class="card-detail">
                                        <i class="fas fa-clock"></i> <?php echo htmlspecialchars($item['prep_time']); ?> min
                                    </span>
                                    <span class="card-detail card-price">
                                        ৳<?php echo number_format($item['price'], 2); ?>
                                    </span>
                                </div>
                                <div class="card-actions">
                                    <button class="btn-edit" type="button"
                                        onclick="toggleEdit(<?php echo $item['id']; ?>)"
                                        aria-label="Edit <?php echo htmlspecialchars($item['name']); ?>">
                                        <i class="fas fa-pen-to-square"></i> Edit
                                    </button>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this item?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($item['id']); ?>">
                                        <button type="submit" name="delete_item" class="btn-delete"
                                            aria-label="Delete <?php echo htmlspecialchars($item['name']); ?>">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <div class="edit-panel" id="edit-<?php echo $item['id']; ?>">
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                    <input type="hidden" name="id" value="<?php echo htmlspecialchars($item['id']); ?>">
                                    <div class="form-group">
                                        <label>Name</label>
                                        <input type="text" name="name" value="<?php echo htmlspecialchars($item['name']); ?>" required>
                                    </div>
                                    <div class="form-group">
                                        <label>Category</label>
                                        <select name="category" required>
                                            <option value="pizza" <?php echo $item['category']==='pizza'?'selected':''; ?>>Pizza</option>
                                            <option value="burgers" <?php echo $item['category']==='burgers'?'selected':''; ?>>Burgers</option>
                                            <option value="asian" <?php echo $item['category']==='asian'?'selected':''; ?>>Asian</option>
                                            <option value="desserts" <?php echo $item['category']==='desserts'?'selected':''; ?>>Desserts</option>
                                            <option value="beverages" <?php echo $item['category']==='beverages'?'selected':''; ?>>Beverages</option>
                                        </select>
                                    </div>
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label>Price (৳)</label>
                                            <input type="number" name="price" step="0.01" min="0.01" value="<?php echo htmlspecialchars($item['price']); ?>" required>
                                        </div>
                                        <div class="form-group">
                                            <label>Prep (min)</label>
                                            <input type="number" name="prep_time" min="1" value="<?php echo htmlspecialchars($item['prep_time']); ?>" required>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Image URL</label>
                                        <input type="text" name="image" value="<?php echo htmlspecialchars($item['image']); ?>" placeholder="https://...">
                                    </div>
                                    <button type="submit" name="update_item" class="btn-update">
                                        <i class="fas fa-check"></i> Save Changes
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- FOOTER -->
    <footer>
        <div class="footer-inner">
            <div class="footer-col footer-logo-wrap">
                <a href="index.php" class="logo">TasteKart</a>
                <p>Delivering joy, one meal at a time. TasteKart brings the best local flavors with fast, reliable service across Bangladesh.</p>
                <p style="margin-top:.5rem;font-size:.8rem;color:var(--muted2);">+880 01792920637 · support@tastekart.com</p>
            </div>
            <div class="footer-col">
                <h5>Quick Links</h5>
                <a href="index.php">Home</a>
                <a href="offers.php">Offers</a>
                <a href="<?php echo htmlspecialchars($orderHistoryLink); ?>">Order History</a>
                <a href="profile.php">Profile</a>
            </div>
            <div class="footer-col">
                <h5>Follow Us</h5>
                <div class="social-row">
                    <a href="https://www.facebook.com" target="_blank" class="social-btn" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://www.linkedin.com" target="_blank" class="social-btn" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                    <a href="https://www.instagram.com" target="_blank" class="social-btn" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.youtube.com" target="_blank" class="social-btn" aria-label="YouTube"><i class="fab fa-youtube"></i></a>
                </div>
            </div>
        </div>
        <div class="footer-bottom">
            <span>© 2025 TasteKart. All rights reserved.</span>
            <span>Designed by Tuhinuzzaman Tuhin</span>
        </div>
    </footer>

</div>

<script>
function toggleEdit(id) {
    const panel = document.getElementById('edit-' + id);
    const isOpen = panel.classList.contains('open');
    document.querySelectorAll('.edit-panel.open').forEach(p => p.classList.remove('open'));
    if (!isOpen) {
        panel.classList.add('open');
        panel.querySelector('input').focus();
    }
}

const searchInput = document.getElementById('search-input');
const catFilter   = document.getElementById('cat-filter');
const cards       = document.querySelectorAll('.menu-card');
const countEl     = document.getElementById('item-count');

function applyFilters() {
    const q   = searchInput ? searchInput.value.toLowerCase().trim() : '';
    const cat = catFilter ? catFilter.value : '';
    let visible = 0;
    cards.forEach(card => {
        const nameMatch = card.dataset.name.includes(q);
        const catMatch  = !cat || card.dataset.cat === cat;
        const show = nameMatch && catMatch;
        card.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    if (countEl) countEl.textContent = visible + ' item' + (visible !== 1 ? 's' : '');
    let empty = document.getElementById('empty-filter');
    if (visible === 0 && cards.length > 0) {
        if (!empty) {
            empty = document.createElement('div');
            empty.id = 'empty-filter';
            empty.className = 'empty-state';
            empty.style.gridColumn = '1/-1';
            empty.innerHTML = '<i class="fas fa-magnifying-glass"></i><p><strong>No results found</strong><br>Try a different search or category.</p>';
            document.getElementById('menu-grid').appendChild(empty);
        }
        empty.style.display = '';
    } else if (empty) {
        empty.style.display = 'none';
    }
}

if (searchInput) searchInput.addEventListener('input', applyFilters);
if (catFilter) catFilter.addEventListener('change', applyFilters);

setTimeout(() => {
    document.querySelectorAll('.alert').forEach(a => {
        a.style.transition = 'opacity .5s';
        a.style.opacity = '0';
        setTimeout(() => a.remove(), 500);
    });
}, 4000);
</script>
</body>
</html>