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

// Resolve Main Admin privilege safely
$isMainAdminAction = !empty($_SESSION['is_main_admin']) || (($_SESSION['admin_username'] ?? '') === 'main_admin');
if (!$isMainAdminAction && !empty($_SESSION['admin_username'])) {
    try {
        $admChk = $db->prepare("SELECT is_main_admin FROM admin_users WHERE username = :u LIMIT 1");
        $admChk->execute([':u' => $_SESSION['admin_username']]);
        $admRow = $admChk->fetch(PDO::FETCH_ASSOC);
        if ($admRow && !empty($admRow['is_main_admin'])) {
            $isMainAdminAction = true;
        }
    } catch (Exception $e) {
    }
}

$message = $_SESSION['success_message'] ?? '';
$error = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Handle bulk or single user deletion BEFORE any output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_users') {
    if (!$isMainAdminAction) {
        $_SESSION['error_message'] = "Only the Main Administrator can delete user accounts.";
        header("Location: admin.php?tab=users");
        exit();
    }

    $rawIds = $_POST['user_ids'] ?? [];
    if (!is_array($rawIds)) {
        $rawIds = [$rawIds];
    }

    $validIds = [];
    foreach ($rawIds as $uid) {
        $clean = trim((string)$uid);
        if ($clean !== '') {
            $validIds[] = $clean;
        }
    }
    $validIds = array_values(array_unique($validIds));

    if (empty($validIds)) {
        $_SESSION['error_message'] = "Please select at least one user to delete.";
        header("Location: admin.php?tab=users");
        exit();
    }

    try {
        $placeholders = implode(',', array_fill(0, count($validIds), '?'));
        $db->beginTransaction();

        // Clean up child tables referencing users(id)
        $optionalUserTables = [
            ['table' => 'user_profiles', 'col' => 'id'],
            ['table' => 'wishlist', 'col' => 'user_id'],
            ['table' => 'product_ratings', 'col' => 'user_id'],
            ['table' => 'subscriptions', 'col' => 'user_id'],
        ];
        foreach ($optionalUserTables as $tbl) {
            try {
                $chk = $db->query("SHOW TABLES LIKE '{$tbl['table']}'");
                if ($chk && $chk->rowCount() > 0) {
                    $delChild = $db->prepare("DELETE FROM `{$tbl['table']}` WHERE `{$tbl['col']}` IN ($placeholders)");
                    $delChild->execute($validIds);
                }
            } catch (Exception $e) {
            }
        }

        // Disable FK checks briefly in case past orders reference user_id without ON DELETE CASCADE
        $db->exec("SET FOREIGN_KEY_CHECKS=0");
        try {
            $delUsers = $db->prepare("DELETE FROM users WHERE id IN ($placeholders)");
            $delUsers->execute($validIds);
            $deletedCount = $delUsers->rowCount();
        } finally {
            $db->exec("SET FOREIGN_KEY_CHECKS=1");
        }

        $db->commit();
        $_SESSION['success_message'] = "Deleted {$deletedCount} user account(s). Those emails can now create a new account via Sign Up.";
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $_SESSION['error_message'] = "Failed to delete user(s): " . $e->getMessage();
    }

    header("Location: admin.php?tab=users");
    exit();
}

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
} elseif ($statusFilter === 'guest') {
    $whereClauses[] = "COALESCE(u.is_guest, 0) = 1";
} elseif ($statusFilter === 'registered') {
    $whereClauses[] = "COALESCE(u.is_guest, 0) = 0";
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
        COALESCE(u.is_guest, 0) AS is_guest,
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
    fputcsv($out, ['Name', 'Email', 'Account Type', 'Phone', 'City', 'Verification Status', 'Total Orders', 'Active/Past Subscriptions', 'Signed Up At']);
    foreach ($usersList as $u) {
        fputcsv($out, [
            !empty($u['name']) ? $u['name'] : 'N/A',
            $u['email'],
            ((int)($u['is_guest'] ?? 0) === 1) ? 'Guest (OTP)' : 'Registered',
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
        SUM(CASE WHEN COALESCE(is_guest, 0) = 1 THEN 1 ELSE 0 END) AS guest_users,
        SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS new_30_days
    FROM users
")->fetch(PDO::FETCH_ASSOC);

$totalUsers = (int)($statsRow['total_users'] ?? 0);
$verifiedUsers = (int)($statsRow['verified_users'] ?? 0);
$unverifiedUsers = (int)($statsRow['unverified_users'] ?? 0);
$guestUsers = (int)($statsRow['guest_users'] ?? 0);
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
        <div class="flex flex-wrap items-center gap-2.5">
            <?php if ($isMainAdminAction): ?>
                <button type="button" id="bulk-delete-users-btn" onclick="openBulkDeleteUsersModal()"
                    class="hidden py-2.5 px-4 bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100 font-bold rounded-xl text-xs shadow-2xs transition-all items-center gap-1.5">
                    <span>🗑️</span> <span id="bulk-delete-users-label">Delete Selected (0)</span>
                </button>
            <?php endif; ?>
            <a href="admin.php?tab=users&export=csv<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($statusFilter) ? '&status=' . urlencode($statusFilter) : ''; ?>"
                class="py-2.5 px-4 bg-white border border-slate-300 text-slate-700 hover:bg-slate-50 font-semibold rounded-xl text-xs shadow-2xs transition-all flex items-center gap-2">
                <span>⬇️</span> Export CSV
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 px-4 py-3 rounded-xl text-sm font-medium flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span>✅</span> <span><?php echo htmlspecialchars($message); ?></span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-800 font-bold">×</button>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-sm font-medium flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span>❌</span> <span><?php echo htmlspecialchars($error); ?></span>
            </div>
            <button onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-800 font-bold">×</button>
        </div>
    <?php endif; ?>

    <!-- Quick Stats Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-4">
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Users</span>
            <p class="text-2xl font-bold text-slate-900 mt-1"><?php echo number_format($totalUsers); ?></p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Verified Accounts</span>
            <p class="text-2xl font-bold text-emerald-600 mt-1"><?php echo number_format($verifiedUsers); ?></p>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Guest OTP Users</span>
            <p class="text-2xl font-bold text-purple-600 mt-1"><?php echo number_format($guestUsers); ?></p>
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
                <option value="">All Users</option>
                <option value="verified" <?php echo $statusFilter === 'verified' ? 'selected' : ''; ?>>Verified Only</option>
                <option value="unverified" <?php echo $statusFilter === 'unverified' ? 'selected' : ''; ?>>Pending Verification</option>
                <option value="registered" <?php echo $statusFilter === 'registered' ? 'selected' : ''; ?>>Registered Accounts</option>
                <option value="guest" <?php echo $statusFilter === 'guest' ? 'selected' : ''; ?>>Guest OTP Only</option>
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
                        <?php if ($isMainAdminAction): ?>
                            <th class="py-3.5 px-3 w-10">
                                <input type="checkbox" id="select-all-users" title="Select All" onchange="toggleSelectAllUsers(this)"
                                    class="w-4 h-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer">
                            </th>
                        <?php endif; ?>
                        <th class="py-3.5 px-4">#</th>
                        <th class="py-3.5 px-4">Name</th>
                        <th class="py-3.5 px-4">Email Address</th>
                        <th class="py-3.5 px-4">Phone & City</th>
                        <th class="py-3.5 px-4">Verification</th>
                        <th class="py-3.5 px-4">Activity</th>
                        <th class="py-3.5 px-4">Signed Up</th>
                        <?php if ($isMainAdminAction): ?>
                            <th class="py-3.5 px-4 text-right">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($usersList)): ?>
                        <tr>
                            <td colspan="<?php echo $isMainAdminAction ? 9 : 7; ?>" class="py-12 text-center text-slate-400 italic">No registered users found matching your filters.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($usersList as $idx => $u): ?>
                        <?php
                            $displayName = trim($u['name'] ?? '');
                            $initialSource = $displayName !== '' ? $displayName : $u['email'];
                            $initial = strtoupper(substr($initialSource, 0, 1));
                            $isVerified = ((int)$u['is_verified'] === 1);
                            $isGuest = ((int)($u['is_guest'] ?? 0) === 1);
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <?php if ($isMainAdminAction): ?>
                                <td class="py-3.5 px-3 align-middle">
                                    <input type="checkbox"
                                        class="user-checkbox w-4 h-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer"
                                        value="<?php echo htmlspecialchars($u['id']); ?>"
                                        data-user-label="<?php echo htmlspecialchars(($displayName !== '' ? $displayName . ' — ' : '') . $u['email']); ?>"
                                        onchange="updateSelectedUsersBar()">
                                </td>
                            <?php endif; ?>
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
                                <div class="flex flex-col gap-1 items-start">
                                    <?php if ($isVerified): ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Verified
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                            Pending OTP
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($isGuest): ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-purple-50 text-purple-700 border border-purple-200">
                                            Guest OTP
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-slate-100 text-slate-600 border border-slate-200">
                                            Signed Up
                                        </span>
                                    <?php endif; ?>
                                </div>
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
                            <?php if ($isMainAdminAction): ?>
                                <td class="py-3.5 px-4 align-middle text-right">
                                    <button type="button"
                                        onclick="openSingleDeleteUserModal('<?php echo htmlspecialchars($u['id'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars(($displayName !== '' ? $displayName . ' (' . $u['email'] . ')' : $u['email']), ENT_QUOTES); ?>')"
                                        class="px-2.5 py-1 bg-rose-50 text-rose-600 border border-rose-200 rounded-lg text-xs font-bold hover:bg-rose-100 transition-colors">
                                        Delete
                                    </button>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($isMainAdminAction): ?>
<div id="deleteUsersModal" class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs hidden items-center justify-center p-4">
    <div class="bg-white max-w-md w-full rounded-2xl p-6 shadow-2xl space-y-4 text-center">
        <div class="w-12 h-12 bg-rose-100 border border-rose-200 rounded-full flex items-center justify-center mx-auto text-rose-600 text-xl">🗑️</div>
        <h3 class="text-lg font-serif font-bold text-slate-900">Delete Selected User(s)?</h3>
        <p id="delete_users_summary" class="text-xs text-slate-600 leading-relaxed"></p>
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-3 text-[11px] text-emerald-800 text-left">
            ✅ After deletion, their email address will be freed immediately so they can create a fresh account anytime via <strong>Sign Up</strong>.
        </div>
        <form id="deleteUsersForm" method="POST" action="admin.php?tab=users" class="flex items-center justify-center gap-3 pt-2">
            <input type="hidden" name="action" value="delete_users">
            <div id="delete_users_inputs"></div>
            <button type="button" onclick="closeDeleteUsersModal()"
                class="py-2 px-4 rounded-xl border border-slate-300 text-slate-700 text-xs font-semibold hover:bg-slate-50">Cancel</button>
            <button type="submit"
                class="py-2 px-5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-xs shadow-md">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
function getSelectedUserCheckboxes() {
    return Array.from(document.querySelectorAll('.user-checkbox:checked'));
}

function updateSelectedUsersBar() {
    const selected = getSelectedUserCheckboxes();
    const btn = document.getElementById('bulk-delete-users-btn');
    const label = document.getElementById('bulk-delete-users-label');
    const selectAll = document.getElementById('select-all-users');
    const all = document.querySelectorAll('.user-checkbox');

    if (btn && label) {
        label.textContent = 'Delete Selected (' + selected.length + ')';
        if (selected.length > 0) {
            btn.classList.remove('hidden');
            btn.classList.add('inline-flex');
        } else {
            btn.classList.add('hidden');
            btn.classList.remove('inline-flex');
        }
    }

    if (selectAll) {
        if (all.length === 0 || selected.length === 0) {
            selectAll.checked = false;
            selectAll.indeterminate = false;
        } else if (selected.length === all.length) {
            selectAll.checked = true;
            selectAll.indeterminate = false;
        } else {
            selectAll.checked = false;
            selectAll.indeterminate = true;
        }
    }
}

function toggleSelectAllUsers(master) {
    document.querySelectorAll('.user-checkbox').forEach(cb => {
        cb.checked = master.checked;
    });
    updateSelectedUsersBar();
}

function populateDeleteModal(ids, summaryHtml) {
    const container = document.getElementById('delete_users_inputs');
    const summary = document.getElementById('delete_users_summary');
    container.innerHTML = '';
    ids.forEach(id => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'user_ids[]';
        input.value = id;
        container.appendChild(input);
    });
    summary.innerHTML = summaryHtml;

    const modal = document.getElementById('deleteUsersModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function openBulkDeleteUsersModal() {
    const selected = getSelectedUserCheckboxes();
    if (selected.length === 0) return;
    const ids = selected.map(cb => cb.value);
    const noun = ids.length === 1 ? 'user account' : 'user accounts';
    const summaryHtml = ids.length === 1
        ? 'Are you sure you want to permanently delete <strong>' + escapeHtml(selected[0].dataset.userLabel || ids[0]) + '</strong>?'
        : 'Are you sure you want to permanently delete <strong>' + ids.length + ' ' + noun + '</strong>?';
    populateDeleteModal(ids, summaryHtml);
}

function openSingleDeleteUserModal(userId, label) {
    populateDeleteModal([userId], 'Are you sure you want to permanently delete <strong>' + escapeHtml(label) + '</strong>?');
}

function closeDeleteUsersModal() {
    const modal = document.getElementById('deleteUsersModal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

const delUsersModal = document.getElementById('deleteUsersModal');
if (delUsersModal) {
    delUsersModal.addEventListener('click', function(e) {
        if (e.target === this) closeDeleteUsersModal();
    });
}
</script>
<?php endif; ?>

<?php require_once 'admin_footer.php'; ?>
