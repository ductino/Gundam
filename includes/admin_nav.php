<?php
require_once __DIR__ . '/auth.php';
$adminBasePath    = $basePath ?? '';
$currentAdminPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

if (!function_exists('adminNavLink')) {
    /**
     * In một mục menu sidebar, tự đánh dấu active theo trang hiện tại.
     */
    function adminNavLink($href, $icon, $label, array $pages, $currentAdminPage, $extraClass = '') {
        $active = in_array($currentAdminPage, $pages, true) ? ' active' : '';
        echo '<a href="' . htmlspecialchars($href) . '" class="admin-nav-link' . $active . ($extraClass ? ' ' . $extraClass : '') . '">'
            . '<i class="fas ' . $icon . '"></i><span>' . htmlspecialchars($label) . '</span></a>';
    }
}

$posLabels = [
    'admin'           => __('role_admin'),
    'order_manager'   => __('role_order_manager'),
    'product_manager' => __('role_product_manager'),
    'staff'           => __('role_staff'),
];
$pos = $_SESSION['position'] ?? null;
$displayRole = $posLabels[$pos] ?? ((($_SESSION['role'] ?? '') === 'admin') ? __('role_admin') : __('role_staff'));
$adminUsername = $_SESSION['username'] ?? 'admin';
$A = $adminBasePath . 'admin/';
?>
<div class="admin-topbar">
    <button type="button" class="admin-topbar-toggle" id="navToggle" aria-label="Menu">
        <i class="fas fa-bars"></i>
    </button>
    <a href="<?php echo $A; ?>index.php" class="admin-topbar-brand">
        <img src="<?php echo $adminBasePath; ?>assets/images/LOGO.jpg" alt="Gundam Store">
        <span>Gundam Store</span>
    </a>
</div>

<aside class="admin-sidebar" id="navMenu">
    <a href="<?php echo $A; ?>index.php" class="admin-brand">
        <img src="<?php echo $adminBasePath; ?>assets/images/LOGO.jpg" alt="Gundam Store">
        <span class="admin-brand-text">
            <strong>Gundam Store</strong>
            <small>Admin Panel</small>
        </span>
    </a>

    <nav class="admin-nav">
        <div class="admin-nav-group">
            <span class="admin-nav-label">Tổng quan</span>
            <?php adminNavLink($A . 'index.php', 'fa-chart-pie', __('dashboard'), ['index.php'], $currentAdminPage); ?>
            <?php if (hasPermission('ai')): ?>
                <?php adminNavLink($A . 'ai_strategy.php', 'fa-brain', 'AI chiến lược', ['ai_strategy.php'], $currentAdminPage, 'is-ai'); ?>
            <?php endif; ?>
        </div>

        <?php if (hasPermission('products') || hasPermission('orders') || hasPermission('returns')): ?>
        <div class="admin-nav-group">
            <span class="admin-nav-label">Bán hàng</span>
            <?php if (hasPermission('products')): ?>
                <?php adminNavLink($A . 'models.php', 'fa-robot', __('products'), ['models.php', 'add_model.php', 'edit_model.php'], $currentAdminPage); ?>
                <?php adminNavLink($A . 'categories.php', 'fa-tags', 'Danh mục', ['categories.php'], $currentAdminPage); ?>
            <?php endif; ?>
            <?php if (hasPermission('orders')): ?>
                <?php adminNavLink($A . 'orders.php', 'fa-shopping-bag', __('orders'), ['orders.php', 'order_detail.php'], $currentAdminPage); ?>
            <?php endif; ?>
            <?php if (hasPermission('returns')): ?>
                <?php adminNavLink($A . 'returns.php', 'fa-undo', __('returns'), ['returns.php'], $currentAdminPage); ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (hasPermission('users') || isAdmin()): ?>
        <div class="admin-nav-group">
            <span class="admin-nav-label">Quản lý</span>
            <?php if (hasPermission('users')): ?>
                <?php adminNavLink($A . 'users.php', 'fa-users', __('users'), ['users.php', 'add_user.php', 'edit_user.php'], $currentAdminPage); ?>
            <?php endif; ?>
            <?php if (isAdmin()): ?>
                <?php adminNavLink($A . 'coupons.php', 'fa-ticket-alt', __('coupons'), ['coupons.php'], $currentAdminPage); ?>
                <?php adminNavLink($A . 'send_notification.php', 'fa-paper-plane', __('send_notif'), ['send_notification.php'], $currentAdminPage); ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (hasPermission('orders') || isAdmin()): ?>
        <div class="admin-nav-group">
            <span class="admin-nav-label">Xuất Excel</span>
            <?php if (hasPermission('orders')): ?>
                <?php adminNavLink($A . 'export_excel.php?type=orders', 'fa-file-excel', __('export_orders'), [], $currentAdminPage, 'is-export'); ?>
                <?php adminNavLink($A . 'export_excel.php?type=revenue', 'fa-chart-line', __('export_revenue'), [], $currentAdminPage, 'is-export'); ?>
            <?php endif; ?>
            <?php if (isAdmin()): ?>
                <?php adminNavLink($A . 'export_excel.php?type=users', 'fa-user-friends', __('export_users'), [], $currentAdminPage, 'is-export'); ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </nav>

    <div class="admin-sidebar-footer">
        <div class="admin-user">
            <span class="admin-avatar"><?php echo htmlspecialchars(mb_strtoupper(mb_substr($adminUsername, 0, 1))); ?></span>
            <span class="admin-user-text">
                <strong><?php echo htmlspecialchars($adminUsername); ?></strong>
                <small><?php echo htmlspecialchars($displayRole); ?></small>
            </span>
        </div>
        <div class="admin-sidebar-actions">
            <button type="button" class="theme-toggle" title="<?php echo __('theme_toggle'); ?>" aria-label="<?php echo __('theme_toggle'); ?>">
                <i class="fas fa-sun"></i>
            </button>
            <a href="<?php echo $adminBasePath; ?>logout.php" class="admin-logout" title="<?php echo __('logout'); ?>">
                <i class="fas fa-sign-out-alt"></i>
            </a>
        </div>
    </div>
</aside>
