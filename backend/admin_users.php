<?php
require_once 'config.php';

// --- ADMIN AUTHENTICATION ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();
if ($db === null) {
    die("Database connection failed.");
}

ensureAuthTablesExist($db);

$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

// Build shared WHERE clause for filtering users
$whereClauses = ["1=1"];
$params = [];

if (!empty($search)) {
    $whereClauses[] = "(u.email LIKE :search OR COALESCE(up.name, '') LIKE :search OR COALESCE(up.phone, '') LIKE :search OR COALESCE(up.city, '') LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}

if ($statusFilter === 'verified') {
    $whereClauses[] = "u.is_verified = 1";
} elseif ($statusFilter === 'unverified') {
    $whereClauses[] = "COALESCE(u.is_verified, 0) = 0";
}

$whereSql = implode(' AND ', $whereClauses);

// Check whether subscriptions table exists so query never fails
$hasSubscriptionsTable = false;
try {
    $subTblCheck = $db->query("SHOW TABLES LIKE 'subscriptions'");
    $hasSubscriptionsTable = ($subTblCheck && $subTblCheck->rowCount() > 0);
} catch (Exception $e) {
    $hasSubscriptionsTable = false;
}

$subJoinSql = $hasSubscriptionsTable
    ? "LEFT JOIN (SELECT user_id, COUNT(*) AS sub_count FROM subscriptions GROUP BY user_id) sub ON u.id = sub.user_id"
    : "";
$subSelectSql = $hasSubscriptionsTable
    ? "COALESCE(sub.sub_count, 0) AS sub_count"
    : "0 AS sub_count";

$usersQuery = "
    SELECT
        u.id,
        u.email,
        COALESCE(u.is_verified, 0) AS is_verified,
        u.created_at,
        up.name,
        up.phone,
        up.city,
        up.address,
        COALESCE(ord.order_count, 0) AS order_count,
        COALESCE(ord.paid_total, 0) AS paid_total,
        {$subSelectSql}
    FROM users u
    LEFT JOIN user_profiles up ON u.id = up.id
    LEFT JOIN (
        SELECT
            user_id,
            COUNT(*) AS order_count,
            SUM(CASE WHEN payment_status = 'paid' THEN total_amount ELSE 0 END) AS paid_total
        FROM orders
        GROUP BY user_id
    ) ord ON u.id = ord.user_id
    {$subJoinSql}
    WHERE {$whereSql}
    ORDER BY u.created_at DESC
";

$stmt = $db->prepare($usersQuery);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$usersList = $stmt->fetchAll(PDO::FETCH_ASSOC);

// CSV Export Handler (must execute before admin_header.php outputs HTML)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="omg_registered_users_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Name', 'Email', 'Phone', 'City', 'Verification Status', 'Total Orders', 'Active/Past Subscriptions', 'Signed Up At']);
    foreach ($usersList as $u) {
        fputcsv($out, [
            !empty($u['name']) ? $u['name'] : 'N/A',
            $u['email'],
            $u['phone'] ?? '',
            $u['city'] ?? '',
            ((int)$u['is_verified'] === 1) ? 'Verified' : 'Pending OTP',
            (int)$u['order_count'],
            (int)$u['sub_count'],
            $u['created_at']
        ]);
    }
    fclose($out);
    exit();
}

// Compute overall platform user metrics (unfiltered)
$statsRow = $db->query("
    SELECT
        COUNT(*) AS total_users,
        SUM(CASE WHEN is_verified = 1 THEN 1 ELSE 0 END) AS verified_users,
        SUM(CASE WHEN COALESCE(is_verified, 0) = 0 THEN 1 ELSE 0 END) AS unverified_users,
        SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS new_30_days
    FROM users
")->fetch(PDO::FETCH_ASSOC);

$totalUsers = (int)($statsRow['total_users'] ?? 0);
$verifiedUsers = (int)($statsRow['verified_users'] ?? 0);
$unverifiedUsers = (int)($statsRow['unverified_users'] ?? 0);
$new30Days = (int)($statsRow['new_30_days'] ?? 0);

$pageTitle = "Registered Users";
require_once 'admin_header.php';
?>

<div class="space-y-8">
    <!-- Page Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-200 pb-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-serif font-bold text-slate-900">Registered Users</h1>
            <p class="text-slate-500 text-sm mt-1">Customers who signed up on Oh My Gudness with their name, email, and verification status.</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="admin.php?tab=users&export=csv<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($statusFilter) ? '&status=' . urlencode($statusFilter) : ''; ?>"
                class="py-2.5 px-4 bg-white border border-slate-300 text-slate-700 hover:bg-slate-50 font-semibold rounded-xl text-xs shadow-2xs transition-all flex items-center gap-2">
                <span>⬇️</span> Export CSV
            </a>
        </div>
    </div>

    <!-- Quick Stats Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Users</span>
            <p class="text-2xl font-bold text-slate-900 mt-1"><?php echo number_format($totalUsers); ?></p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Verified Accounts</span>
            <p class="text-2xl font-bold text-emerald-600 mt-1"><?php echo number_format($verifiedUsers); ?></p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Pending OTP</span>
            <p class="text-2xl font-bold text-amber-600 mt-1"><?php echo number_format($unverifiedUsers); ?></p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">New (30 Days)</span>
            <p class="text-2xl font-bold text-sky-600 mt-1"><?php echo number_format($new30Days); ?></p>
        </div>
    </div>

    <!-- Search & Filter Bar -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row justify-between items-center gap-4">
        <form method="GET" action="admin.php" class="flex flex-wrap items-center gap-3 w-full sm:w-auto">
            <input type="hidden" name="tab" value="users">
            <input type="text" name="search" placeholder="Search by name, email, phone..."
                value="<?php echo htmlspecialchars($search); ?>"
                class="px-4 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-amber-500 outline-none w-full sm:w-72">
            <select name="status"
                class="px-4 py-2 rounded-xl border border-slate-300 text-sm focus:ring-2 focus:ring-amber-500 outline-none bg-white">
                <option value="">All Statuses</option>
                <option value="verified" <?php echo $statusFilter === 'verified' ? 'selected' : ''; ?>>Verified Only</option>
                <option value="unverified" <?php echo $statusFilter === 'unverified' ? 'selected' : ''; ?>>Pending Verification</option>
            </select>
            <button type="submit"
                class="py-2 px-4 bg-slate-900 text-white font-semibold rounded-xl text-sm hover:bg-slate-800 transition-colors">Filter</button>
            <?php if (!empty($search) || !empty($statusFilter)): ?>
                <a href="admin.php?tab=users"
                    class="py-2 px-3 text-slate-500 hover:text-slate-800 text-sm font-medium">Reset</a>
            <?php endif; ?>
        </form>
        <span class="text-xs text-slate-500 font-medium">Showing <strong><?php echo count($usersList); ?></strong> users</span>
    </div>

    <!-- Users Table Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="table-wrapper">
            <table class="w-full text-left text-sm border-collapse">
                <thead class="bg-slate-100/70 text-slate-600 uppercase text-[11px] font-bold tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">#</th>
                        <th class="py-3.5 px-4">Name</th>
                        <th class="py-3.5 px-4">Email Address</th>
                        <th class="py-3.5 px-4">Phone & City</th>
                        <th class="py-3.5 px-4">Verification</th>
                        <th class="py-3.5 px-4">Activity</th>
                        <th class="py-3.5 px-4">Signed Up</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($usersList)): ?>
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400 italic">No registered users found matching your filters.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($usersList as $idx => $u): ?>
                        <?php
                            $displayName = trim($u['name'] ?? '');
                            $initialSource = $displayName !== '' ? $displayName : $u['email'];
                            $initial = strtoupper(substr($initialSource, 0, 1));
                            $isVerified = ((int)$u['is_verified'] === 1);
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="py-3.5 px-4 align-middle text-xs text-slate-400 font-mono">
                                <?php echo $idx + 1; ?>
                            </td>
                            <td class="py-3.5 px-4 align-middle">
                                <div class="flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-full bg-amber-100 border border-amber-300/70 text-amber-900 font-serif font-bold text-sm flex items-center justify-center shrink-0">
                                        <?php echo htmlspecialchars($initial); ?>
                                    </div>
                                    <div class="min-w-0">
                                        <?php if ($displayName !== ''): ?>
                                            <strong class="text-slate-900 font-semibold block truncate"><?php echo htmlspecialchars($displayName); ?></strong>
                                        <?php else: ?>
                                            <span class="text-slate-400 italic text-xs block">Name not provided</span>
                                        <?php endif; ?>
                                        <span class="text-[11px] text-slate-400 font-mono">ID: <?php echo htmlspecialchars(substr($u['id'], 0, 8)); ?></span>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 align-middle">
                                <a href="mailto:<?php echo htmlspecialchars($u['email']); ?>"
                                    class="text-sm text-slate-700 hover:text-amber-600 font-medium break-all">
                                    <?php echo htmlspecialchars($u['email']); ?>
                                </a>
                            </td>
                            <td class="py-3.5 px-4 align-middle text-xs">
                                <?php if (!empty($u['phone'])): ?>
                                    <a href="tel:<?php echo htmlspecialchars($u['phone']); ?>" class="text-amber-700 hover:underline font-mono font-semibold block">
                                        <?php echo htmlspecialchars($u['phone']); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="text-slate-400 block">—</span>
                                <?php endif; ?>
                                <?php if (!empty($u['city'])): ?>
                                    <span class="text-slate-500 block mt-0.5"><?php echo htmlspecialchars($u['city']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 align-middle text-xs">
                                <?php if ($isVerified): ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Verified
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Pending OTP
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 align-middle text-xs">
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold border border-slate-200">
                                        Orders: <?php echo (int)$u['order_count']; ?>
                                    </span>
                                    <?php if ((int)$u['sub_count'] > 0): ?>
                                        <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 font-semibold border border-amber-200">
                                            Subs: <?php echo (int)$u['sub_count']; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 align-middle text-xs text-slate-500 whitespace-nowrap">
                                <div class="font-medium text-slate-700"><?php echo date('d M Y', strtotime($u['created_at'])); ?></div>
                                <div class="text-[11px] text-slate-400"><?php echo date('h:i A', strtotime($u['created_at'])); ?></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>
