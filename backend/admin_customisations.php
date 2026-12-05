<?php
require_once 'config.php';

// --- ADMIN AUTHENTICATION ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$database = new Database();
$db = $database->getConnection();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin.php");
    exit();
}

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!$isMainAdminAction) {
        $_SESSION['error_message'] = "Only the Main Administrator can delete or reset customisation requests.";
        header("Location: admin.php?tab=customisations");
        exit();
    }

    try {
        if ($_POST['action'] === 'reset_all_customisations') {
            $db->exec("DELETE FROM customisations");
            try { @$db->exec("ALTER TABLE customisations AUTO_INCREMENT = 1"); } catch (Exception $e) {}
            $_SESSION['success_message'] = "All customisation requests have been reset cleanly.";
        } elseif ($_POST['action'] === 'delete_customisation') {
            $delId = (int)($_POST['id'] ?? 0);
            if ($delId > 0) {
                $delStmt = $db->prepare("DELETE FROM customisations WHERE id = :id");
                $delStmt->execute([':id' => $delId]);
                $_SESSION['success_message'] = "Customisation request deleted.";
            }
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Action failed: " . $e->getMessage();
    }

    header("Location: admin.php?tab=customisations");
    exit();
}

// Fetch All Customisations
$query = "SELECT * FROM customisations ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Customisation Requests";
require_once 'admin_header.php';
?>

<div class="space-y-8">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-200 pb-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-serif font-bold text-slate-900">Custom Floral Requests</h1>
            <p class="text-slate-500 text-sm mt-1">Manage custom arrangement specs and tailored order requests.</p>
        </div>
        <?php if ($isMainAdminAction && !empty($items)): ?>
            <button type="button" onclick="openResetCustomisationsModal()"
                class="py-2.5 px-4 bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100 font-bold rounded-xl text-xs shadow-2xs transition-all flex items-center gap-2 w-fit">
                <span>🧹</span> Reset All Customisations
            </button>
        <?php endif; ?>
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

    <!-- Main Card -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
            <h3 class="font-semibold text-slate-800 text-base">Custom Requests Log</h3>
            <span class="text-xs text-slate-500">Total: <?php echo count($items); ?></span>
        </div>

        <div class="table-wrapper">
            <table class="w-full text-left text-sm">
                <thead
                    class="bg-slate-100/70 text-slate-600 uppercase text-[11px] font-bold tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">Date</th>
                        <th class="py-3.5 px-4">Customer Details</th>
                        <th class="py-3.5 px-4">Event Type</th>
                        <th class="py-3.5 px-4">Requirements & Specs</th>
                        <th class="py-3.5 px-4">Delivery Address</th>
                        <th class="py-3.5 px-4">City</th>
                        <?php if ($isMainAdminAction): ?>
                            <th class="py-3.5 px-4 text-right">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="<?php echo $isMainAdminAction ? 7 : 6; ?>" class="py-12 text-center text-slate-400 italic">No customisation requests
                                received yet.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($items as $item): ?>
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="py-4 px-4 align-top text-xs text-slate-500 whitespace-nowrap">
                                <?php echo htmlspecialchars($item['created_at']); ?>
                            </td>
                            <td class="py-4 px-4 align-top">
                                <strong
                                    class="text-slate-900 font-semibold block"><?php echo htmlspecialchars($item['name']); ?></strong>
                                <span
                                    class="text-xs text-slate-500 block"><?php echo htmlspecialchars($item['email']); ?></span>
                                <span
                                    class="text-xs text-slate-500 block mt-0.5"><?php echo htmlspecialchars($item['contact_no']); ?></span>
                            </td>
                            <td class="py-4 px-4 align-top text-xs">
                                <span
                                    class="px-2.5 py-0.5 rounded bg-purple-50 text-purple-700 font-semibold border border-purple-200/60 inline-block">
                                    <?php echo htmlspecialchars($item['event_type']); ?>
                                </span>
                            </td>
                            <td
                                class="py-4 px-4 align-top text-xs text-slate-700 max-w-sm whitespace-pre-wrap leading-relaxed">
                                <?php echo htmlspecialchars($item['message']); ?>
                            </td>
                            <td class="py-4 px-4 align-top text-xs text-slate-600">
                                <?php echo htmlspecialchars($item['address'] ?? 'N/A'); ?>
                            </td>
                            <td class="py-4 px-4 align-top text-xs text-slate-600">
                                <?php echo htmlspecialchars($item['city'] ?? 'N/A'); ?>
                            </td>
                            <?php if ($isMainAdminAction): ?>
                                <td class="py-4 px-4 align-top text-right">
                                    <form method="POST" action="admin.php?tab=customisations" onsubmit="return confirm('Delete this customisation request?');">
                                        <input type="hidden" name="action" value="delete_customisation">
                                        <input type="hidden" name="id" value="<?php echo (int)$item['id']; ?>">
                                        <button type="submit" class="px-2.5 py-1 bg-rose-50 text-rose-600 border border-rose-200 rounded-lg text-xs font-bold hover:bg-rose-100 transition-colors">Delete</button>
                                    </form>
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
<div id="resetCustomisationsModal" class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs hidden items-center justify-center p-4">
    <div class="bg-white max-w-md w-full rounded-2xl p-6 shadow-2xl space-y-4 text-center">
        <div class="w-12 h-12 bg-rose-100 border border-rose-200 rounded-full flex items-center justify-center mx-auto text-rose-600 text-xl">🧹</div>
        <h3 class="text-lg font-serif font-bold text-slate-900">Reset All Customisations?</h3>
        <p class="text-xs text-slate-600 leading-relaxed">
            This will permanently delete all <strong><?php echo count($items); ?></strong> existing customisation requests so you can start fresh. Products, subscriptions, and surprises will not be affected.
        </p>
        <form method="POST" action="admin.php?tab=customisations" class="flex items-center justify-center gap-3 pt-2">
            <input type="hidden" name="action" value="reset_all_customisations">
            <button type="button" onclick="closeResetCustomisationsModal()" class="py-2 px-4 rounded-xl border border-slate-300 text-slate-700 text-xs font-semibold hover:bg-slate-50">Cancel</button>
            <button type="submit" class="py-2 px-5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-xs shadow-md">Yes, Reset All</button>
        </form>
    </div>
</div>
<script>
function openResetCustomisationsModal() {
    const m = document.getElementById('resetCustomisationsModal');
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
}
function closeResetCustomisationsModal() {
    const m = document.getElementById('resetCustomisationsModal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
}
</script>
<?php endif; ?>

<?php require_once 'admin_footer.php'; ?>