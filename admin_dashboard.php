<?php
session_start();
include 'includes/db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

error_log("Entering admin_dashboard.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id() . ", user_id: " . ($_SESSION['user_id'] ?? 'none'));

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    $_SESSION['error'] = 'Please log in as an admin to access this page.';
    header("Location: index.php");
    exit;
}

try { $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders"); $stmt->execute(); $totalOrders = $stmt->fetchColumn(); } catch (PDOException $e) { $totalOrders = 0; }
try { $stmt = $pdo->prepare("SELECT SUM(total_amount) FROM orders"); $stmt->execute(); $totalRevenue = $stmt->fetchColumn() ?? 0; } catch (PDOException $e) { $totalRevenue = 0; }
try { $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status = 'delivered'"); $stmt->execute(); $confirmedOrdersCount = $stmt->fetchColumn(); } catch (PDOException $e) { $confirmedOrdersCount = 0; }
try { $stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE status = 'pending'"); $stmt->execute(); $pendingOrdersCount = $stmt->fetchColumn(); } catch (PDOException $e) { $pendingOrdersCount = 0; }
try { $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'customer'"); $stmt->execute(); $totalCustomers = $stmt->fetchColumn(); } catch (PDOException $e) { $totalCustomers = 0; }
try { $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'restaurant'"); $stmt->execute(); $totalRestaurants = $stmt->fetchColumn(); } catch (PDOException $e) { $totalRestaurants = 0; }

try {
    $stmt = $pdo->prepare("SELECT DATE(created_at) as order_date, COUNT(*) as order_count FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY DATE(created_at) ORDER BY order_date ASC");
    $stmt->execute();
    $orderTrends = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($orderTrends as &$trend) { $trend['order_date'] = date('M d', strtotime($trend['order_date'])); }
    unset($trend);
} catch (PDOException $e) { $orderTrends = []; }

try {
    $stmt = $pdo->prepare("SELECT o.id, o.total_amount, o.status, o.created_at, u.name as customer_name, r.name as restaurant_name FROM orders o JOIN users u ON o.user_id = u.id JOIN users r ON o.restaurant_id = r.id ORDER BY o.created_at DESC LIMIT 8");
    $stmt->execute();
    $recentOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $recentOrders = []; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <title>Admin Dashboard — TasteKart</title>
    <link rel="preconnect" href="https://fonts.googleapis.com"/>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin/>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,300;0,600;0,900;1,300;1,600&family=Plus+Jakarta+Sans:wght@300;400;500;600&display=swap" rel="stylesheet"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        :root {
            --bg:#0E0E0F; --bg2:#161618; --bg3:#1E1E21; --surface:#252529;
            --border:rgba(255,255,255,0.07); --border2:rgba(255,255,255,0.12);
            --fire:#FF4D1C; --fire2:#FF7240; --gold:#FFB830; --gold2:#FFD166;
            --mint:#00D4AA; --text:#F0EFE9; --muted:rgba(240,239,233,0.55);
            --muted2:rgba(240,239,233,0.3); --r:16px; --r2:24px;
        }
        *,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
        html{scroll-behavior:smooth;}
        body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;overflow-x:hidden;line-height:1.6;}
        ::selection{background:var(--fire);color:#fff;}
        ::-webkit-scrollbar{width:6px;} ::-webkit-scrollbar-track{background:var(--bg2);} ::-webkit-scrollbar-thumb{background:var(--surface);border-radius:3px;}

        header{position:fixed;top:0;left:0;right:0;z-index:1000;padding:0 2.5rem;height:68px;display:flex;align-items:center;justify-content:space-between;background:rgba(14,14,15,0.75);backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border-bottom:1px solid var(--border);}
        .logo{font-family:'Fraunces',serif;font-size:1.6rem;font-weight:900;letter-spacing:-0.5px;text-decoration:none;background:linear-gradient(135deg,var(--fire),var(--gold));-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;}
        nav{display:flex;align-items:center;gap:.25rem;}
        nav a{color:var(--muted);text-decoration:none;font-size:.88rem;font-weight:500;padding:.45rem .9rem;border-radius:8px;transition:color .2s,background .2s;}
        nav a:hover,nav a.active{color:var(--text);background:var(--bg3);}
        .nav-auth{display:flex;align-items:center;gap:.5rem;margin-left:.5rem;}
        .admin-badge{background:rgba(255,77,28,.12);border:1px solid rgba(255,77,28,.25);color:var(--fire2);font-size:.75rem;font-weight:600;padding:.3rem .7rem;border-radius:50px;display:inline-flex;align-items:center;gap:.35rem;}
        .admin-badge-dot{width:5px;height:5px;background:var(--fire);border-radius:50%;animation:pulse 2s infinite;}
        @keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
        .btn-logout{background:transparent;color:var(--muted);border:1px solid var(--border2);padding:.45rem 1.1rem;border-radius:8px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.88rem;font-weight:500;cursor:pointer;text-decoration:none;transition:all .2s;display:inline-flex;align-items:center;gap:.4rem;}
        .btn-logout:hover{background:var(--surface);color:var(--text);}

        .page{padding-top:68px;min-height:100vh;}

        .page-hero{padding:3rem 2.5rem 2rem;position:relative;overflow:hidden;}
        .page-hero::before{content:'';position:absolute;top:-30%;right:-5%;width:600px;height:600px;background:radial-gradient(circle,rgba(255,77,28,.08) 0%,transparent 65%);pointer-events:none;}
        .page-hero-inner{position:relative;z-index:1;}
        .page-badge{display:inline-flex;align-items:center;gap:.5rem;background:rgba(255,77,28,.12);border:1px solid rgba(255,77,28,.25);color:var(--fire2);font-size:.78rem;font-weight:600;padding:.35rem .85rem;border-radius:50px;margin-bottom:1rem;letter-spacing:.04em;text-transform:uppercase;}
        .page-hero h1{font-family:'Fraunces',serif;font-size:clamp(2rem,4vw,3rem);font-weight:900;letter-spacing:-1px;line-height:1.1;margin-bottom:.5rem;}
        .page-hero h1 em{font-style:italic;font-weight:300;color:var(--gold);}
        .page-hero p{color:var(--muted);font-size:.95rem;max-width:460px;}

        .stats-section{padding:1.5rem 2.5rem 2rem;}
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:1rem;}
        .stat-card{background:var(--bg2);border:1px solid var(--border);border-radius:var(--r2);padding:1.5rem 1.75rem;transition:all .25s;position:relative;overflow:hidden;}
        .stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:linear-gradient(90deg,var(--fire),var(--gold));opacity:0;transition:opacity .25s;}
        .stat-card:hover{border-color:var(--border2);transform:translateY(-3px);box-shadow:0 16px 40px rgba(0,0,0,.35);}
        .stat-card:hover::before{opacity:1;}
        .stat-icon{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;margin-bottom:1rem;}
        .stat-icon.fire{background:rgba(255,77,28,.12);color:var(--fire2);}
        .stat-icon.gold{background:rgba(255,184,48,.12);color:var(--gold);}
        .stat-icon.mint{background:rgba(0,212,170,.12);color:var(--mint);}
        .stat-icon.purple{background:rgba(167,139,250,.12);color:#a78bfa;}
        .stat-icon.blue{background:rgba(96,165,250,.12);color:#60a5fa;}
        .stat-label{font-size:.78rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.4rem;}
        .stat-value{font-family:'Fraunces',serif;font-size:2rem;font-weight:900;color:var(--text);line-height:1;}
        .stat-value.gold-val{color:var(--gold);}
        .stat-sub{font-size:.78rem;color:var(--muted2);margin-top:.35rem;}

        .section-head{display:flex;align-items:baseline;justify-content:space-between;padding:0 2.5rem 1.25rem;}
        .section-head h2{font-family:'Fraunces',serif;font-size:1.6rem;font-weight:700;letter-spacing:-.5px;}
        .section-head a{font-size:.88rem;color:var(--fire2);text-decoration:none;font-weight:600;}
        .section-head a:hover{color:var(--fire);}

        .chart-section{padding:0 2.5rem 3rem;}
        .chart-card{background:var(--bg2);border:1px solid var(--border);border-radius:var(--r2);padding:1.75rem;}
        .chart-card h3{font-family:'Fraunces',serif;font-size:1.1rem;font-weight:700;margin-bottom:.35rem;}
        .chart-card p{font-size:.82rem;color:var(--muted);margin-bottom:1.5rem;}
        #chart-canvas{max-height:260px;}

        .orders-section{padding:0 2.5rem 4rem;}
        .orders-table-wrap{background:var(--bg2);border:1px solid var(--border);border-radius:var(--r2);overflow:hidden;}
        table{width:100%;border-collapse:collapse;}
        thead tr{background:var(--bg3);border-bottom:1px solid var(--border);}
        thead th{padding:.9rem 1.25rem;text-align:left;font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:var(--muted);}
        tbody tr{border-bottom:1px solid var(--border);transition:background .15s;}
        tbody tr:last-child{border-bottom:none;}
        tbody tr:hover{background:var(--bg3);}
        tbody td{padding:.9rem 1.25rem;font-size:.88rem;color:var(--text);}
        td.muted{color:var(--muted);font-size:.82rem;}
        td.amount{font-family:'Fraunces',serif;font-weight:700;color:var(--gold);}
        .order-id{color:var(--muted2);font-size:.78rem;}
        .status-badge{display:inline-block;font-size:.72rem;font-weight:700;padding:.22rem .65rem;border-radius:5px;text-transform:uppercase;letter-spacing:.05em;}
        .status-delivered{background:rgba(74,222,128,.12);color:#4ade80;}
        .status-pending{background:rgba(255,184,48,.12);color:var(--gold);}
        .status-received{background:rgba(96,165,250,.12);color:#60a5fa;}
        .status-preparing{background:rgba(255,77,28,.12);color:var(--fire2);}
        .status-cancelled{background:rgba(255,80,80,.12);color:#ff5050;}
        .empty-state{text-align:center;padding:4rem 2rem;color:var(--muted);}
        .empty-state .e-icon{font-size:2.5rem;margin-bottom:.75rem;opacity:.4;}
        .empty-state p{font-size:.9rem;}

        .alert{margin:0 2.5rem 1.5rem;padding:.9rem 1.25rem;border-radius:var(--r);font-size:.88rem;font-weight:500;display:flex;align-items:center;gap:.6rem;}
        .alert-error{background:rgba(255,80,80,.1);border:1px solid rgba(255,80,80,.25);color:#ff8080;}
        .alert-success{background:rgba(74,222,128,.1);border:1px solid rgba(74,222,128,.25);color:#4ade80;}

        footer{background:var(--bg2);border-top:1px solid var(--border);padding:3.5rem 2.5rem 2rem;}
        .footer-grid{display:grid;grid-template-columns:2fr 1fr 1fr;gap:3rem;margin-bottom:2.5rem;}
        .footer-desc{font-size:.88rem;color:var(--muted);line-height:1.7;margin:1rem 0;}
        .footer-contact{font-size:.82rem;color:var(--muted2);}
        .footer-col h4{font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin-bottom:1rem;}
        .footer-col a{display:block;color:var(--muted);text-decoration:none;font-size:.88rem;padding:.3rem 0;transition:color .2s;}
        .footer-col a:hover{color:var(--text);}
        .social-row{display:flex;gap:.6rem;margin-top:.25rem;}
        .social-link{width:36px;height:36px;background:var(--bg3);border:1px solid var(--border);color:var(--muted);border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.9rem;text-decoration:none;transition:all .2s;}
        .social-link:hover{color:var(--text);border-color:var(--border2);background:var(--surface);}
        .footer-bottom{border-top:1px solid var(--border);padding-top:1.5rem;display:flex;align-items:center;justify-content:space-between;}
        .footer-bottom p{font-size:.8rem;color:var(--muted2);}

        @keyframes fadeUp{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
        .fade-up{animation:fadeUp .45s ease both;}
        .fade-up-1{animation-delay:.05s;} .fade-up-2{animation-delay:.1s;} .fade-up-3{animation-delay:.15s;} .fade-up-4{animation-delay:.2s;} .fade-up-5{animation-delay:.25s;}

        @media(max-width:900px){
            header{padding:0 1.25rem;}
            .page-hero,.stats-section,.section-head,.chart-section,.orders-section,footer{padding-left:1.25rem;padding-right:1.25rem;}
            .stats-grid{grid-template-columns:1fr 1fr;}
            .footer-grid{grid-template-columns:1fr 1fr;}
            nav a:not(.active){display:none;}
        }
        @media(max-width:580px){
            .stats-grid{grid-template-columns:1fr;}
            .footer-grid{grid-template-columns:1fr;gap:2rem;}
            thead th:nth-child(3),tbody td:nth-child(3),thead th:nth-child(4),tbody td:nth-child(4){display:none;}
        }
    </style>
</head>
<body>

<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php">Home</a>
        <a href="admin_dashboard.php" class="active">Dashboard</a>
        <a href="admin_order_history.php">Orders</a>
        <a href="profile.php">Profile</a>
    </nav>
    <div class="nav-auth">
        <span class="admin-badge"><span class="admin-badge-dot"></span>Admin</span>
        <a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>
</header>

<div class="page">

    <div class="page-hero fade-up">
        <div class="page-hero-inner">
            <span class="page-badge"><i class="fas fa-shield-halved"></i> Admin Panel</span>
            <h1>Welcome back, <em>Admin</em></h1>
            <p>Here's what's happening across TasteKart today.</p>
        </div>
    </div>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-error fade-up"><i class="fas fa-circle-exclamation"></i><?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success fade-up"><i class="fas fa-circle-check"></i><?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
    <?php endif; ?>

    <div class="stats-section">
        <div class="stats-grid">
            <div class="stat-card fade-up fade-up-1">
                <div class="stat-icon fire"><i class="fas fa-receipt"></i></div>
                <div class="stat-label">Total Orders</div>
                <div class="stat-value"><?php echo number_format($totalOrders); ?></div>
                <div class="stat-sub">All time</div>
            </div>
            <div class="stat-card fade-up fade-up-2">
                <div class="stat-icon gold"><i class="fas fa-bangladeshi-taka-sign"></i></div>
                <div class="stat-label">Total Revenue</div>
                <div class="stat-value gold-val">৳<?php echo number_format($totalRevenue, 0); ?></div>
                <div class="stat-sub">Gross earnings</div>
            </div>
            <div class="stat-card fade-up fade-up-3">
                <div class="stat-icon mint"><i class="fas fa-circle-check"></i></div>
                <div class="stat-label">Delivered</div>
                <div class="stat-value"><?php echo number_format($confirmedOrdersCount); ?></div>
                <div class="stat-sub">Completed orders</div>
            </div>
            <div class="stat-card fade-up fade-up-4">
                <div class="stat-icon purple"><i class="fas fa-clock"></i></div>
                <div class="stat-label">Pending</div>
                <div class="stat-value"><?php echo number_format($pendingOrdersCount); ?></div>
                <div class="stat-sub">Awaiting action</div>
            </div>
            <div class="stat-card fade-up fade-up-5">
                <div class="stat-icon blue"><i class="fas fa-users"></i></div>
                <div class="stat-label">Customers</div>
                <div class="stat-value"><?php echo number_format($totalCustomers); ?></div>
                <div class="stat-sub"><?php echo $totalRestaurants; ?> restaurants</div>
            </div>
        </div>
    </div>

    <div class="section-head fade-up">
        <h2>Order Trends</h2>
        <span style="font-size:.82rem;color:var(--muted);">Last 7 days</span>
    </div>
    <div class="chart-section fade-up">
        <div class="chart-card">
            <h3>Daily Orders</h3>
            <p>Number of orders placed each day over the past week.</p>
            <?php if (!empty($orderTrends)): ?>
                <canvas id="chart-canvas"></canvas>
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    new Chart(document.getElementById('chart-canvas').getContext('2d'), {
                        type: 'line',
                        data: {
                            labels: <?php echo json_encode(array_column($orderTrends, 'order_date')); ?>,
                            datasets: [{
                                label: 'Orders',
                                data: <?php echo json_encode(array_column($orderTrends, 'order_count')); ?>,
                                fill: true,
                                borderColor: '#FF4D1C',
                                backgroundColor: 'rgba(255,77,28,0.08)',
                                tension: 0.4,
                                pointBackgroundColor: '#FF4D1C',
                                pointBorderColor: '#FF4D1C',
                                pointRadius: 5,
                                pointHoverRadius: 7,
                            }]
                        },
                        options: {
                            responsive: true,
                            plugins: {
                                legend: { display: false },
                                tooltip: { backgroundColor: '#252529', borderColor: 'rgba(255,255,255,0.12)', borderWidth: 1, titleColor: '#F0EFE9', bodyColor: 'rgba(240,239,233,0.7)', padding: 10 }
                            },
                            scales: {
                                x: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: 'rgba(240,239,233,0.5)', font: { size: 11 } }, border: { color: 'rgba(255,255,255,0.07)' } },
                                y: { beginAtZero: true, grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: 'rgba(240,239,233,0.5)', font: { size: 11 }, stepSize: 1 }, border: { color: 'rgba(255,255,255,0.07)' } }
                            }
                        }
                    });
                });
                </script>
            <?php else: ?>
                <div class="empty-state"><div class="e-icon">📊</div><p>No orders in the last 7 days.</p></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="section-head fade-up">
        <h2>Recent Orders</h2>
        <a href="admin_order_history.php">View all <i class="fas fa-arrow-right" style="font-size:.75rem;"></i></a>
    </div>
    <div class="orders-section fade-up">
        <div class="orders-table-wrap">
            <?php if (!empty($recentOrders)): ?>
            <table>
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Restaurant</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentOrders as $order): ?>
                    <tr>
                        <td><span class="order-id">#<?php echo htmlspecialchars($order['id']); ?></span></td>
                        <td><?php echo htmlspecialchars($order['customer_name']); ?></td>
                        <td class="muted"><?php echo htmlspecialchars($order['restaurant_name']); ?></td>
                        <td class="amount">৳<?php echo number_format($order['total_amount'], 2); ?></td>
                        <td><span class="status-badge status-<?php echo htmlspecialchars($order['status']); ?>"><?php echo htmlspecialchars($order['status']); ?></span></td>
                        <td class="muted"><?php echo date('M d, h:i A', strtotime($order['created_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <div class="empty-state"><div class="e-icon">🛍️</div><p>No orders yet.</p></div>
            <?php endif; ?>
        </div>
    </div>

    <footer>
        <div class="footer-grid">
            <div class="footer-col">
                <a href="index.php" class="logo">TasteKart</a>
                <p class="footer-desc">Delivering joy, one meal at a time. TasteKart brings the best local flavors with fast, reliable service across Bangladesh.</p>
                <p class="footer-contact"><i class="fas fa-phone" style="margin-right:.4rem;"></i>+880 01792920637 &nbsp;|&nbsp; tastekart@gmail.com</p>
            </div>
            <div class="footer-col">
                <h4>Quick Links</h4>
                <a href="index.php">Home</a>
                <a href="admin_order_history.php">Order History</a>
                <a href="profile.php">Profile</a>
                <a href="logout.php">Logout</a>
            </div>
            <div class="footer-col">
                <h4>Follow Us</h4>
                <div class="social-row">
                    <a href="https://www.facebook.com" target="_blank" class="social-link"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://www.linkedin.com" target="_blank" class="social-link"><i class="fab fa-linkedin-in"></i></a>
                    <a href="https://www.instagram.com" target="_blank" class="social-link"><i class="fab fa-instagram"></i></a>
                    <a href="https://www.youtube.com" target="_blank" class="social-link"><i class="fab fa-youtube"></i></a>
                </div>
                <div style="margin-top:1.5rem;">
                    <h4>Pay With</h4>
                    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.5rem;">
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
</body>
</html>