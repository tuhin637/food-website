<?php
session_start();
include 'includes/db.php';
include 'includes/functions.php';

error_log("Entering login.php at " . date('Y-m-d H:i:s') . " with session ID: " . session_id());

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        error_log("CSRF validation failed from IP={$_SERVER['REMOTE_ADDR']}");
        $error = "Invalid CSRF token. Please try again.";
    } else {
        $email = sanitize(trim($_POST['email']));
        $password = $_POST['password'];

        if (empty($email) || empty($password)) {
            $error = "Email and password are required.";
        } else {
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($password, $user['password'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];
                    unset($_SESSION['csrf_token']);
                    error_log("User logged in: email=$email, role={$user['role']}, IP={$_SERVER['REMOTE_ADDR']}");
                    header("Location: index.php");
                    exit;
                } else {
                    error_log("Failed login attempt for email=$email from IP={$_SERVER['REMOTE_ADDR']}");
                    $error = "Invalid email or password.";
                }
            } catch (PDOException $e) {
                error_log("Login failed for email=$email from IP={$_SERVER['REMOTE_ADDR']}: " . $e->getMessage());
                $error = "An error occurred. Please try again later.";
            }
        }
    }
    if (isset($error)) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1"/>
    <meta name="description" content="Log in to your TasteKart account."/>
    <title>Login — TasteKart</title>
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
        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            overflow-x: hidden;
            line-height: 1.6;
        }
        ::selection { background: var(--fire); color: #fff; }
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: var(--bg2); }
        ::-webkit-scrollbar-thumb { background: var(--surface); border-radius: 3px; }

        header {
            position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
            padding: 0 2.5rem;
            height: 68px;
            display: flex; align-items: center; justify-content: space-between;
            background: rgba(14,14,15,0.80);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
        }
        .logo {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem; font-weight: 900;
            letter-spacing: -0.5px;
            text-decoration: none;
            background: linear-gradient(135deg, var(--fire), var(--gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        nav { display: flex; align-items: center; gap: 0.25rem; }
        nav a {
            color: var(--muted); text-decoration: none;
            font-size: 0.88rem; font-weight: 500;
            padding: 0.45rem 0.9rem; border-radius: 8px;
            transition: color 0.2s, background 0.2s;
        }
        nav a:hover { color: var(--text); background: var(--bg3); }
        .nav-auth { display: flex; align-items: center; gap: 0.5rem; margin-left: 0.5rem; }
        .btn-outline {
            background: transparent; color: var(--text);
            border: 1px solid var(--border2);
            padding: 0.45rem 1.1rem; border-radius: 8px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem; font-weight: 500;
            cursor: pointer; text-decoration: none;
            transition: all 0.2s; display: inline-flex; align-items: center;
        }
        .btn-outline:hover { background: var(--surface); }
        .btn-fire {
            background: var(--fire); color: #fff; border: none;
            padding: 0.45rem 1.2rem; border-radius: 8px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.88rem; font-weight: 600;
            cursor: pointer; text-decoration: none;
            transition: all 0.2s; display: inline-flex; align-items: center;
        }
        .btn-fire:hover { background: var(--fire2); transform: translateY(-1px); }

        .page {
            min-height: 100vh;
            display: flex; align-items: center; justify-content: center;
            padding: 100px 1.5rem 3rem;
            position: relative;
        }
        .page::before {
            content: '';
            position: fixed; top: -15%; right: -10%;
            width: 600px; height: 600px;
            background: radial-gradient(circle, rgba(255,77,28,0.12) 0%, transparent 65%);
            pointer-events: none; z-index: 0;
        }
        .page::after {
            content: '';
            position: fixed; bottom: -10%; left: -10%;
            width: 500px; height: 500px;
            background: radial-gradient(circle, rgba(255,184,48,0.07) 0%, transparent 65%);
            pointer-events: none; z-index: 0;
        }

        .card {
            position: relative; z-index: 1;
            width: 100%; max-width: 440px;
            background: var(--bg2);
            border: 1px solid var(--border);
            border-radius: var(--r2);
            padding: 2.5rem 2.25rem;
            animation: fadeUp 0.5s ease both;
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(24px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .card-badge {
            display: inline-flex; align-items: center; gap: 0.45rem;
            background: rgba(255,77,28,0.1);
            border: 1px solid rgba(255,77,28,0.2);
            color: var(--fire2);
            font-size: 0.75rem; font-weight: 600;
            padding: 0.3rem 0.8rem; border-radius: 50px;
            margin-bottom: 1.5rem;
            letter-spacing: 0.04em; text-transform: uppercase;
        }
        .card-badge span {
            width: 6px; height: 6px;
            background: var(--fire); border-radius: 50%;
            animation: pulse 2s infinite;
        }
        @keyframes pulse { 0%,100%{opacity:1} 50%{opacity:0.3} }
        .card h1 {
            font-family: 'Fraunces', serif;
            font-size: 2.1rem; font-weight: 900;
            letter-spacing: -0.5px; line-height: 1.1;
            margin-bottom: 0.5rem;
        }
        .card h1 em { font-style: italic; font-weight: 300; color: var(--gold); }
        .card-sub { font-size: 0.9rem; color: var(--muted); margin-bottom: 2rem; }

        .alert {
            display: flex; align-items: center; gap: 0.6rem;
            background: rgba(255,77,28,0.08);
            border: 1px solid rgba(255,77,28,0.25);
            color: #FF8A6A; font-size: 0.88rem;
            padding: 0.75rem 1rem; border-radius: 10px;
            margin-bottom: 1.5rem;
            animation: fadeUp 0.3s ease both;
        }
        .alert i { font-size: 0.85rem; flex-shrink: 0; }

        .field { margin-bottom: 1.2rem; }
        .field label {
            display: block; font-size: 0.82rem; font-weight: 600;
            color: var(--muted); margin-bottom: 0.45rem;
            letter-spacing: 0.03em; text-transform: uppercase;
        }
        .input-wrap { position: relative; }
        .input-wrap > i.ico {
            position: absolute; left: 1rem; top: 50%; transform: translateY(-50%);
            color: var(--muted2); font-size: 0.88rem;
            pointer-events: none; transition: color 0.2s;
        }
        .field input {
            width: 100%;
            background: var(--bg3);
            border: 1px solid var(--border);
            color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem;
            padding: 0.8rem 1rem 0.8rem 2.6rem;
            border-radius: 12px; outline: none;
            transition: border-color 0.2s, background 0.2s, box-shadow 0.2s;
        }
        .field input::placeholder { color: var(--muted2); }
        .field input:focus {
            border-color: rgba(255,77,28,0.5);
            background: var(--surface);
            box-shadow: 0 0 0 3px rgba(255,77,28,0.08);
        }
        .input-wrap:focus-within > i.ico { color: var(--fire2); }
        .pw-toggle {
            position: absolute; right: 1rem; top: 50%; transform: translateY(-50%);
            background: none; border: none;
            color: var(--muted2); cursor: pointer;
            font-size: 0.88rem; padding: 0; line-height: 1;
            transition: color 0.2s;
        }
        .pw-toggle:hover { color: var(--muted); }

        .btn-submit {
            width: 100%;
            background: linear-gradient(135deg, var(--fire), var(--fire2));
            color: #fff; border: none;
            padding: 0.9rem; border-radius: 12px;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 0.95rem; font-weight: 600;
            cursor: pointer; margin-top: 0.5rem;
            transition: all 0.2s;
            display: flex; align-items: center; justify-content: center; gap: 0.5rem;
        }
        .btn-submit:hover { filter: brightness(1.1); transform: translateY(-1px); box-shadow: 0 8px 24px rgba(255,77,28,0.3); }
        .btn-submit:active { transform: translateY(0); }

        .divider {
            display: flex; align-items: center; gap: 0.75rem;
            margin: 1.5rem 0;
            color: var(--muted2); font-size: 0.8rem;
        }
        .divider::before, .divider::after {
            content: ''; flex: 1;
            height: 1px; background: var(--border);
        }
        .switch-link { text-align: center; font-size: 0.88rem; color: var(--muted); }
        .switch-link a { color: var(--fire2); text-decoration: none; font-weight: 600; transition: color 0.2s; }
        .switch-link a:hover { color: var(--gold); }

        footer {
            text-align: center; padding: 1.5rem;
            color: var(--muted2); font-size: 0.78rem;
            border-top: 1px solid var(--border);
        }
        footer a { color: var(--muted); text-decoration: none; }

        @media (max-width: 768px) {
            header { padding: 0 1.25rem; }
            nav { display: none; }
            .hamburger { display: flex !important; }
            .nav-auth { display: none; }
        }
        @media (max-width: 500px) {
            .card { padding: 2rem 1.25rem; }
            .card h1 { font-size: 1.75rem; }
        }
    </style>
</head>
<body>

<header>
    <a href="index.php" class="logo">TasteKart</a>
    <nav>
        <a href="index.php">Menu</a>
        <a href="offers.php">Offers</a>
    </nav>
    <div style="display:flex;align-items:center;gap:0.5rem;">
        <div class="nav-auth">
            <a href="login.php" class="btn-outline">Login</a>
            <a href="register.php" class="btn-fire">Register</a>
        </div>
        <button class="hamburger" id="hamburger-btn" aria-label="Menu" aria-expanded="false">
            <span></span><span></span><span></span>
        </button>
    </div>
</header>

<!-- Mobile Nav -->
<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer">
    <button class="mobile-nav-close-btn" id="mobile-nav-close">✕</button>
    <a href="index.php"><i class="fas fa-utensils" style="color:#FF7240;width:16px;"></i> Menu</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:#FFB830;width:16px;"></i> Offers</a>
    <div class="nav-divider"></div>
    <a href="login.php" class="nav-outline"><i class="fas fa-right-to-bracket" style="width:16px;"></i> Login</a>
    <a href="register.php" class="nav-cta"><i class="fas fa-user-plus" style="width:16px;"></i> Register Free</a>
</div>
<script>
(function(){
    var btn=document.getElementById('hamburger-btn'),
        dr=document.getElementById('mobile-nav-drawer'),
        ov=document.getElementById('mobile-nav-overlay'),
        cl=document.getElementById('mobile-nav-close');
    function open(){btn.classList.add('open');dr.classList.add('open');ov.classList.add('open');document.body.style.overflow='hidden';}
    function close(){btn.classList.remove('open');dr.classList.remove('open');ov.classList.remove('open');document.body.style.overflow='';}
    if(btn)btn.addEventListener('click',function(){dr.classList.contains('open')?close():open();});
    if(ov)ov.addEventListener('click',close);
    if(cl)cl.addEventListener('click',close);
    document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});
})();
</script>

<div class="page">
    <div class="card">
        <div class="card-badge"><span></span> Welcome back</div>
        <h1>Sign in to<br><em>TasteKart</em></h1>
        <p class="card-sub">Your favourite food is a click away.</p>

        <?php if (isset($error)): ?>
        <div class="alert">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>

        <form method="POST" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

            <div class="field">
                <label for="email">Email address</label>
                <div class="input-wrap">
                    <i class="fa-regular fa-envelope ico"></i>
                    <input type="email" id="email" name="email"
                           placeholder="you@example.com" required
                           value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                </div>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <i class="fa-solid fa-lock ico"></i>
                    <input type="password" id="password" name="password"
                           placeholder="••••••••" required>
                    <button type="button" class="pw-toggle" onclick="togglePw()" aria-label="Show password">
                        <i class="fa-regular fa-eye" id="pw-icon"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-submit">
                <i class="fa-solid fa-arrow-right-to-bracket"></i>
                Sign In
            </button>
        </form>

        <div class="divider">or</div>
        <p class="switch-link">Don't have an account? <a href="register.php">Create one &rarr;</a></p>
    </div>
</div>

<footer>
    &copy; <?php echo date('Y'); ?> TasteKart &nbsp;&middot;&nbsp;
    <a href="index.php">Home</a> &nbsp;&middot;&nbsp; <a href="offers.php">Offers</a>
</footer>

<script>
function togglePw() {
    const inp = document.getElementById('password');
    const ico = document.getElementById('pw-icon');
    if (inp.type === 'password') {
        inp.type = 'text';
        ico.classList.replace('fa-eye','fa-eye-slash');
    } else {
        inp.type = 'password';
        ico.classList.replace('fa-eye-slash','fa-eye');
    }
}
</script>
</body>
</html>