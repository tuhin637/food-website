<?php
// Mobile Nav Drawer — include after <header> on pages that use style.css
$_current_role = $_SESSION['role'] ?? '';
$_order_link = '#';
if ($_current_role === 'admin') $_order_link = 'admin_order_history.php';
elseif ($_current_role === 'customer') $_order_link = 'order_history.php';
elseif ($_current_role === 'restaurant') $_order_link = 'restaurant_order_history.php';
?>
<div class="mobile-nav-overlay" id="mobile-nav-overlay"></div>
<div class="mobile-nav-drawer" id="mobile-nav-drawer">
    <button class="mobile-nav-close-btn" id="mobile-nav-close">✕</button>
    <a href="index.php"><i class="fas fa-house" style="color:#FF7240;width:16px;"></i> Home</a>
    <a href="offers.php"><i class="fas fa-tag" style="color:#FFB830;width:16px;"></i> Offers</a>
    <?php if (isset($_SESSION['user_id'])): ?>
    <a href="<?php echo $_order_link; ?>"><i class="fas fa-clock-rotate-left" style="color:#00D4AA;width:16px;"></i> My Orders</a>
    <a href="profile.php"><i class="fas fa-user" style="color:rgba(240,239,233,0.5);width:16px;"></i> Profile</a>
    <?php if ($_current_role === 'restaurant'): ?>
    <a href="restaurant_admin.php"><i class="fas fa-chart-line" style="color:#00D4AA;width:16px;"></i> Dashboard</a>
    <?php elseif ($_current_role === 'admin'): ?>
    <a href="admin_dashboard.php"><i class="fas fa-shield-halved" style="color:#00D4AA;width:16px;"></i> Admin</a>
    <?php endif; ?>
    <div class="nav-divider"></div>
    <a href="logout.php"><i class="fas fa-right-from-bracket" style="width:16px;"></i> Logout</a>
    <?php else: ?>
    <div class="nav-divider"></div>
    <a href="login.php" class="nav-outline"><i class="fas fa-right-to-bracket" style="width:16px;"></i> Login</a>
    <a href="register.php" class="nav-cta"><i class="fas fa-user-plus" style="width:16px;"></i> Register</a>
    <?php endif; ?>
</div>
<script>
(function(){
    var btn=document.getElementById('hamburger-btn'),
        dr=document.getElementById('mobile-nav-drawer'),
        ov=document.getElementById('mobile-nav-overlay'),
        cl=document.getElementById('mobile-nav-close');
    function open(){if(btn)btn.classList.add('open');dr.classList.add('open');ov.classList.add('open');document.body.style.overflow='hidden';}
    function close(){if(btn)btn.classList.remove('open');dr.classList.remove('open');ov.classList.remove('open');document.body.style.overflow='';}
    if(btn)btn.addEventListener('click',function(){dr.classList.contains('open')?close():open();});
    if(ov)ov.addEventListener('click',close);
    if(cl)cl.addEventListener('click',close);
    document.addEventListener('keydown',function(e){if(e.key==='Escape')close();});
})();
</script>
