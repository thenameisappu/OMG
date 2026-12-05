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
        $_SESSION['error_message'] = "Only the Main Administrator can delete or reset inquiries.";
        header("Location: admin.php?tab=inquiries");
        exit();
    }

    try {
        if ($_POST['action'] === 'reset_all_inquiries') {
            $db->exec("DELETE FROM inquiries");
            try { @$db->exec("ALTER TABLE inquiries AUTO_INCREMENT = 1"); } catch (Exception $e) {}
            $_SESSION['success_message'] = "All bespoke inquiries have been reset cleanly.";
        } elseif ($_POST['action'] === 'delete_inquiry') {
            $delId = (int)($_POST['id'] ?? 0);
            if ($delId > 0) {
                $delStmt = $db->prepare("DELETE FROM inquiries WHERE id = :id");
                $delStmt->execute([':id' => $delId]);
                $_SESSION['success_message'] = "Inquiry deleted.";
            }
        }
    } catch (Exception $e) {
        $_SESSION['error_message'] = "Action failed: " . $e->getMessage();
    }

    header("Location: admin.php?tab=inquiries");
    exit();
}

// Ensure inquiries table has columns package_name, upgrades, pincode
try {
    $cols = $db->query("SHOW COLUMNS FROM inquiries")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('package_name', $cols)) {
        $db->exec("ALTER TABLE inquiries ADD COLUMN `package_name` VARCHAR(255) DEFAULT NULL AFTER `event_type`");
    }
    if (!in_array('upgrades', $cols)) {
        $db->exec("ALTER TABLE inquiries ADD COLUMN `upgrades` TEXT DEFAULT NULL AFTER `package_name`");
    }
    if (!in_array('pincode', $cols)) {
        $db->exec("ALTER TABLE inquiries ADD COLUMN `pincode` VARCHAR(20) DEFAULT NULL AFTER `city`");
    }
} catch (Exception $e) {
    // Ignore error
}

// Fetch All Inquiries
$query = "SELECT * FROM inquiries ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$inquiries = $stmt->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Bespoke Inquiries";
require_once 'admin_header.php';
?>

<div class="space-y-8">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-200 pb-6">
        <div>
            <h1 class="text-2xl sm:text-3xl font-serif font-bold text-slate-900">Bespoke Event Inquiries</h1>
            <p class="text-slate-500 text-sm mt-1">Review custom surprise packages, selected additional requirements, and client briefs.</p>
        </div>
        <?php if ($isMainAdminAction && !empty($inquiries)): ?>
            <button type="button" onclick="openResetInquiriesModal()"
                class="py-2.5 px-4 bg-rose-50 text-rose-700 border border-rose-200 hover:bg-rose-100 font-bold rounded-xl text-xs shadow-2xs transition-all flex items-center gap-2 w-fit">
                <span>🧹</span> Reset All Inquiries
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
            <h3 class="font-semibold text-slate-800 text-base">Inquiries Log</h3>
            <span class="text-xs text-slate-500">Total: <?php echo count($inquiries); ?></span>
        </div>

        <div class="table-wrapper">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-100/70 text-slate-600 uppercase text-[11px] font-bold tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3.5 px-4">Date</th>
                        <th class="py-3.5 px-4">Client Contact</th>
                        <th class="py-3.5 px-4">Selected Package</th>
                        <th class="py-3.5 px-4">Additional Requirements</th>
                        <th class="py-3.5 px-4">Customer Message</th>
                        <th class="py-3.5 px-4">Location</th>
                        <?php if ($isMainAdminAction): ?>
                            <th class="py-3.5 px-4 text-right">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($inquiries)): ?>
                        <tr>
                            <td colspan="<?php echo $isMainAdminAction ? 7 : 6; ?>" class="py-12 text-center text-slate-400 italic">No inquiries received yet.</td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($inquiries as $inquiry): ?>
                        <?php
                            $pkgName = !empty($inquiry['package_name']) ? $inquiry['package_name'] : $inquiry['event_type'];
                            $upgStr = trim(!empty($inquiry['upgrades']) ? $inquiry['upgrades'] : ($inquiry['service_name'] ?? ''));
                        ?>
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="py-4 px-4 align-top text-xs text-slate-500 whitespace-nowrap">
                                <div class="font-medium text-slate-700"><?php echo date('d M Y', strtotime($inquiry['created_at'])); ?></div>
                                <div class="text-[11px] text-slate-400"><?php echo date('h:i A', strtotime($inquiry['created_at'])); ?></div>
                            </td>
                            <td class="py-4 px-4 align-top">
                                <strong class="text-slate-900 font-semibold block"><?php echo htmlspecialchars($inquiry['name']); ?></strong>
                                <a href="mailto:<?php echo htmlspecialchars($inquiry['email']); ?>" class="text-xs text-slate-500 hover:text-amber-600 block"><?php echo htmlspecialchars($inquiry['email']); ?></a>
                                <a href="tel:<?php echo htmlspecialchars($inquiry['contact_no']); ?>" class="text-xs text-amber-600 hover:underline font-mono font-medium block mt-0.5">📞 <?php echo htmlspecialchars($inquiry['contact_no']); ?></a>
                            </td>
                            <td class="py-4 px-4 align-top text-xs">
                                <span class="px-2.5 py-1.5 rounded-xl bg-amber-50 text-amber-900 font-bold border border-amber-300 block shadow-2xs font-serif">
                                    👑 <?php echo htmlspecialchars($pkgName); ?>
                                </span>
                            </td>
                            <td class="py-4 px-4 align-top text-xs">
                                <?php 
                                if (!empty($upgStr) && strtolower($upgStr) !== 'none selected' && strtolower($upgStr) !== 'n/a' && strtolower($upgStr) !== 'standard inclusions' && strtolower($upgStr) !== 'standard inclusions (no add-ons)'):
                                    $upgList = array_map('trim', explode(',', $upgStr));
                                ?>
                                    <div class="flex flex-wrap gap-1.5 max-w-xs">
                                        <?php foreach ($upgList as $u): ?>
                                            <span class="px-2 py-0.5 rounded-lg bg-emerald-50 text-emerald-800 text-[11px] font-semibold border border-emerald-200 inline-flex items-center gap-1 shadow-2xs">
                                                ✨ <?php echo htmlspecialchars($u); ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-slate-400 italic text-[11px] bg-slate-50 px-2 py-1 rounded border border-slate-200/60 inline-block">
                                        Standard Inclusions Only
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-4 align-top text-xs text-slate-700 max-w-xs whitespace-pre-wrap leading-relaxed">
                                <?php echo htmlspecialchars($inquiry['message']); ?>
                            </td>
                            <td class="py-4 px-4 align-top text-xs text-slate-600">
                                <div class="font-medium text-slate-800"><?php echo htmlspecialchars($inquiry['address'] ?? 'N/A'); ?></div>
                                <?php if (!empty($inquiry['pincode'])): ?>
                                    <span class="inline-block mt-1 font-mono text-[11px] text-slate-600 bg-slate-100 px-2 py-0.5 rounded border border-slate-200">📍 PIN: <?php echo htmlspecialchars($inquiry['pincode']); ?></span>
                                <?php endif; ?>
                                <div class="text-[11px] text-slate-400 mt-0.5"><?php echo htmlspecialchars($inquiry['city'] ?? 'Bengaluru'); ?></div>
                            </td>
                            <?php if ($isMainAdminAction): ?>
                                <td class="py-4 px-4 align-top text-right">
                                    <form method="POST" action="admin.php?tab=inquiries" onsubmit="return confirm('Delete this inquiry?');">
                                        <input type="hidden" name="action" value="delete_inquiry">
                                        <input type="hidden" name="id" value="<?php echo (int)$inquiry['id']; ?>">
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
<div id="resetInquiriesModal" class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs hidden items-center justify-center p-4">
    <div class="bg-white max-w-md w-full rounded-2xl p-6 shadow-2xl space-y-4 text-center">
        <div class="w-12 h-12 bg-rose-100 border border-rose-200 rounded-full flex items-center justify-center mx-auto text-rose-600 text-xl">🧹</div>
        <h3 class="text-lg font-serif font-bold text-slate-900">Reset All Inquiries?</h3>
        <p class="text-xs text-slate-600 leading-relaxed">
            This will permanently delete all <strong><?php echo count($inquiries); ?></strong> existing bespoke inquiries so you can start fresh. Surprise packages, subscriptions, and products will not be affected.
        </p>
        <form method="POST" action="admin.php?tab=inquiries" class="flex items-center justify-center gap-3 pt-2">
            <input type="hidden" name="action" value="reset_all_inquiries">
            <button type="button" onclick="closeResetInquiriesModal()" class="py-2 px-4 rounded-xl border border-slate-300 text-slate-700 text-xs font-semibold hover:bg-slate-50">Cancel</button>
            <button type="submit" class="py-2 px-5 bg-rose-600 hover:bg-rose-700 text-white font-bold rounded-xl text-xs shadow-md">Yes, Reset All</button>
        </form>
    </div>
</div>
<script>
function openResetInquiriesModal() {
    const m = document.getElementById('resetInquiriesModal');
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
}
function closeResetInquiriesModal() {
    const m = document.getElementById('resetInquiriesModal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
}
</script>
<?php endif; ?>

<?php require_once 'admin_footer.php'; ?>
