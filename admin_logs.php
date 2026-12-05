<?php
session_start();
require_once __DIR__ . '/db.php';

$admin_username = "admin";
$admin_password_hash = password_hash("abena2026!", PASSWORD_DEFAULT);
$login_error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $user = trim($_POST['username'] ?? '');
    $pass = trim($_POST['password'] ?? '');

    if ($user === $admin_username && password_verify($pass, $admin_password_hash)) {
        $_SESSION['admin_logged_in'] = true;
        header("Location: admin_logs.php");
        exit;
    } else {
        $login_error = "Invalid username or password.";
    }
}

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin_logs.php");
    exit;
}

$is_authenticated = $_SESSION['admin_logged_in'] ?? false;
$logs_dir = __DIR__ . '/logs';
$banned_json_file = $logs_dir . '/banned_ips.json';
$log_file = $logs_dir . '/security_audit.csv';
$current_time = time();

if ($is_authenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unban_ip'])) {
    $ip_to_unban = trim($_POST['ip_address'] ?? '');
    if ($ip_to_unban && file_exists($banned_json_file)) {
        $raw_bans = json_decode(file_get_contents($banned_json_file), true) ?: [];
        if (isset($raw_bans[$ip_to_unban])) {
            unset($raw_bans[$ip_to_unban]);
            file_put_contents($banned_json_file, json_encode($raw_bans, JSON_PRETTY_PRINT), LOCK_EX);
        }
    }
    header("Location: admin_logs.php");
    exit;
}

$logs = [];
$headers = [];
if ($is_authenticated && file_exists($log_file)) {
    if (($handle = fopen($log_file, 'r')) !== FALSE) {
        $headers = fgetcsv($handle);
        while (($data = fgetcsv($handle)) !== FALSE) {
            $logs[] = $data;
        }
        fclose($handle);
    }
    $search_ip = trim($_GET['ip'] ?? '');
    $search_date = trim($_GET['date'] ?? '');
    $logs = array_filter($logs, function($row) use ($search_ip, $search_date) {
        $match = true;
        if (!empty($search_ip) && stripos($row[1], $search_ip) === false) $match = false;
        if (!empty($search_date) && strpos($row[0], $search_date) === false) $match = false;
        return $match;
    });
    $logs = array_reverse($logs);
}

$active_bans = [];
if ($is_authenticated && file_exists($banned_json_file)) {
    $raw_bans = json_decode(file_get_contents($banned_json_file), true) ?: [];
    foreach ($raw_bans as $ip => $expiry) {
        if ($expiry > $current_time) {
            $active_bans[$ip] = $expiry;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Command Center | Abena-Jiyu</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#FAF9F6] text-gray-900 min-h-screen">
    <?php if (!$is_authenticated): ?>
        <div class="flex items-center justify-center min-h-screen px-4">
            <div class="max-w-md w-full bg-white p-8 rounded-2xl shadow-xl border border-gray-100">
                <div class="text-center mb-6">
                    <h2 class="text-2xl font-bold text-[#1B4332]">Admin Portal</h2>
                    <p class="text-sm text-gray-500">Sign in with PIN (abena2026!)</p>
                </div>
                <?php if ($login_error): ?>
                    <div class="mb-4 p-3 bg-red-100 text-red-700 text-sm rounded-lg text-center font-medium"><?= htmlspecialchars($login_error) ?></div>
                <?php endif; ?>
                <form method="POST" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Username</label>
                        <input type="text" name="username" required class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-[#1B4332] outline-none">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                        <input type="password" name="password" required class="w-full px-4 py-2 border rounded-lg focus:ring-2 focus:ring-[#1B4332] outline-none">
                    </div>
                    <button type="submit" name="login" class="w-full py-3 bg-[#1B4332] text-white font-medium rounded-lg hover:bg-[#133023] transition-colors">Access Dashboard</button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <div class="max-w-7xl mx-auto px-4 py-8 space-y-8">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-3xl font-bold text-[#1B4332]">🛡️ Admin Command Center</h1>
                    <p class="text-sm text-gray-500">Manage security logs, temporary bans, and store backups.</p>
                </div>
                <div class="flex gap-2">
                    <a href="backup.php?token=abena_secure_backup_key_2026" class="px-4 py-2 bg-emerald-600 text-white text-sm font-medium rounded-lg hover:bg-emerald-700 transition-colors">📥 Backup DB</a>
                    <a href="?logout=true" class="px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 transition-colors">Logout</a>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h2 class="text-xl font-bold text-[#1B4332] mb-4">🚫 Active Temporary IP Bans (<?= count($active_bans) ?>)</h2>
                <?php if (empty($active_bans)): ?>
                    <p class="text-sm text-gray-400 py-4 text-center">No active IP restrictions.</p>
                <?php else: ?>
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-600 uppercase">
                                <th class="p-3">IP Address</th>
                                <th class="p-3">Expires At</th>
                                <th class="p-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            <?php foreach ($active_bans as $ip => $expiry): ?>
                                <tr>
                                    <td class="p-3 font-mono text-xs text-red-700 font-bold"><?= htmlspecialchars($ip) ?></td>
                                    <td class="p-3 text-gray-600"><?= date('Y-m-d H:i:s', $expiry) ?></td>
                                    <td class="p-3 text-right">
                                        <form method="POST">
                                            <input type="hidden" name="ip_address" value="<?= htmlspecialchars($ip) ?>">
                                            <button type="submit" name="unban_ip" class="px-3 py-1 bg-green-600 text-white text-xs rounded hover:bg-green-700">Lift Ban</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h2 class="text-xl font-bold text-[#1B4332] mb-4">📋 Failed Verification Security Logs</h2>
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-600 uppercase">
                            <th class="p-3">Timestamp</th>
                            <th class="p-3">IP Address</th>
                            <th class="p-3">Attempted Email</th>
                            <th class="p-3">Score</th>
                            <th class="p-3">User Agent</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        <?php if (empty($logs)): ?>
                            <tr><td colspan="5" class="p-8 text-center text-gray-400">No security logs recorded.</td></tr>
                        <?php else: ?>
                            <?php foreach ($logs as $row): ?>
                                <tr>
                                    <td class="p-3 text-gray-600 text-xs"><?= htmlspecialchars($row[0] ?? '') ?></td>
                                    <td class="p-3 font-mono text-xs text-[#1B4332] font-semibold"><?= htmlspecialchars($row[1] ?? '') ?></td>
                                    <td class="p-3 text-xs text-gray-800"><?= htmlspecialchars($row[2] ?? 'N/A') ?></td>
                                    <td class="p-3 text-xs"><span class="px-2 py-0.5 bg-red-100 text-red-800 rounded-full font-bold"><?= htmlspecialchars($row[3] ?? '0.0') ?></span></td>
                                    <td class="p-3 text-xs text-gray-500 max-w-xs truncate"><?= htmlspecialchars($row[4] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</body>
</html>
