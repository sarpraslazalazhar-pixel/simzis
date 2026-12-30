<?php

declare(strict_types=1);

/**
 * Runner migrasi sementara (disposable) untuk CodeIgniter 4.
 *
 * File ini berdiri sendiri dan aman dihapus kapan saja setelah migrasi selesai
 * (melalui tombol "Hapus File run.php" di browser, CLI `php public/run.php delete`,
 * atau hapus manual file `public/run.php`).
 *
 * Penggunaan browser : https://domain-anda/run.php (atau http://localhost:8080/run.php)
 * Penggunaan CLI     : php public/run.php [status|migrate|delete]
 */

$minPhpVersion = '8.2';
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    http_response_code(503);
    exit("PHP minimal {$minPhpVersion} diperlukan. Versi saat ini: " . PHP_VERSION);
}

const RUNNER_DEFAULT_KEY  = '6980afabcf16379ed134f98ede9920b0';
const RUNNER_SESSION_AUTH = 'mpz_run_migrate_unlocked';
const RUNNER_SESSION_CSRF = 'mpz_run_migrate_csrf';

$isCli      = PHP_SAPI === 'cli';
$projectDir = dirname(__DIR__);
$selfFile   = __FILE__;

/**
 * Baca nilai satu variabel dari .env tanpa memuat seluruh framework.
 */
function runnerReadEnvKey(string $projectDir, string $name): ?string
{
    $envVal = getenv($name);
    if (is_string($envVal) && trim($envVal) !== '') {
        return trim($envVal);
    }

    $envFile = $projectDir . DIRECTORY_SEPARATOR . '.env';
    if (! is_file($envFile) || ! is_readable($envFile)) {
        return null;
    }

    $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (! is_array($lines)) {
        return null;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if ($k === $name) {
            $clean = trim($v, " \t\n\r\0\x0B\"'");
            return $clean !== '' ? $clean : null;
        }
    }

    return null;
}

/**
 * Bootstrap minimum CodeIgniter 4 untuk menjalankan MigrationRunner.
 *
 * @return array{runner: \CodeIgniter\Database\MigrationRunner, db: \CodeIgniter\Database\BaseConnection, group: string}
 */
function runnerBootMigrations(): array
{
    static $booted = null;
    if (is_array($booted)) {
        return $booted;
    }

    define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);
    if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
        chdir(FCPATH);
    }

    require FCPATH . '../app/Config/Paths.php';
    $paths = new \Config\Paths();

    require_once $paths->systemDirectory . '/Config/DotEnv.php';
    $envDir = $paths->envDirectory ?? dirname(__DIR__);
    (new \CodeIgniter\Config\DotEnv($envDir))->load();

    if (! defined('ENVIRONMENT')) {
        $env = $_ENV['CI_ENVIRONMENT'] ?? $_SERVER['CI_ENVIRONMENT'] ?? getenv('CI_ENVIRONMENT') ?: 'production';
        define('ENVIRONMENT', $env);
    }

    require_once $paths->systemDirectory . '/Boot.php';
    \CodeIgniter\Boot::bootConsole($paths);

    $dbConfig = new \Config\Database();
    $group    = $dbConfig->defaultGroup;
    $db       = \Config\Database::connect($group);
    $runner   = \Config\Services::migrations(null, $db, false);
    $runner->setNamespace(null);
    $runner->setGroup($group);
    $runner->setSilent(false);

    $booted = [
        'runner' => $runner,
        'db'     => $db,
        'group'  => $group,
    ];

    return $booted;
}

/**
 * Ambil ringkasan seluruh migrasi (sudah berjalan & pending).
 *
 * @return array{rows: list<array<string, mixed>>, appliedCount: int, pendingCount: int, lastBatch: int}
 */
function runnerCollectStatus(\CodeIgniter\Database\MigrationRunner $runner, string $group): array
{
    $available  = $runner->findMigrations();
    $history    = $runner->getHistory($group);
    $historyMap = [];
    foreach ($history as $item) {
        $uid              = $runner->getObjectUid($item);
        $historyMap[$uid] = $item;
    }

    $rows         = [];
    $appliedCount = 0;
    $pendingCount = 0;

    foreach ($available as $uid => $mig) {
        $done = $historyMap[$uid] ?? null;
        if ($done !== null) {
            $appliedCount++;
        } else {
            $pendingCount++;
        }
        $rows[] = [
            'uid'       => (string) $uid,
            'namespace' => (string) $mig->namespace,
            'version'   => (string) $mig->version,
            'name'      => (string) $mig->name,
            'applied'   => $done !== null,
            'batch'     => $done !== null ? (int) $done->batch : null,
            'time'      => $done !== null ? (int) $done->time : null,
        ];
    }

    return [
        'rows'         => $rows,
        'appliedCount' => $appliedCount,
        'pendingCount' => $pendingCount,
        'lastBatch'    => $runner->getLastBatch(),
    ];
}

function runnerEsc(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function runnerDeleteSelf(string $selfFile): bool
{
    if (! is_file($selfFile)) {
        return true;
    }

    return @unlink($selfFile);
}

// -----------------------------------------------------------------------------
// Mode CLI: php public/run.php [status|migrate|delete]
// -----------------------------------------------------------------------------
if ($isCli) {
    $cmd = strtolower((string) ($argv[1] ?? 'migrate'));
    if ($cmd === 'delete') {
        if (runnerDeleteSelf($selfFile)) {
            fwrite(STDOUT, "OK: File public/run.php berhasil dihapus.\n");
            exit(0);
        }
        fwrite(STDERR, "ERROR: Gagal menghapus public/run.php. Periksa izin file.\n");
        exit(1);
    }

    if (! in_array($cmd, ['status', 'migrate'], true)) {
        fwrite(STDERR, "Pemakaian: php public/run.php [status|migrate|delete]\n");
        exit(1);
    }

    try {
        ['runner' => $runner, 'db' => $db, 'group' => $group] = runnerBootMigrations();
        $status = runnerCollectStatus($runner, $group);
        fwrite(STDOUT, 'Environment : ' . ENVIRONMENT . "\n");
        fwrite(STDOUT, 'Database    : ' . $db->getDatabase() . ' (' . $db->getPlatform() . ")\n");
        fwrite(STDOUT, "Sudah jalan : {$status['appliedCount']} | Pending: {$status['pendingCount']}\n\n");

        if ($cmd === 'migrate' && $status['pendingCount'] > 0) {
            $beforePending = array_values(array_filter($status['rows'], static fn (array $r): bool => ! $r['applied']));
            fwrite(STDOUT, "Menjalankan {$status['pendingCount']} migrasi pending...\n");
            $runner->latest($group);
            $after = runnerCollectStatus($runner, $group);
            foreach ($beforePending as $item) {
                fwrite(STDOUT, "  [OK] {$item['version']}_{$item['name']}\n");
            }
            fwrite(STDOUT, "\nSelesai. Batch terakhir: {$after['lastBatch']}, Pending: {$after['pendingCount']}\n");
        } elseif ($cmd === 'status') {
            foreach ($status['rows'] as $row) {
                $flag = $row['applied'] ? "[Batch {$row['batch']}]" : '[PENDING]';
                fwrite(STDOUT, sprintf("  %-12s %s_%s\n", $flag, $row['version'], $row['name']));
            }
        } else {
            fwrite(STDOUT, "Tidak ada migrasi pending.\n");
        }
        exit(0);
    } catch (\Throwable $e) {
        fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
        exit(1);
    }
}

// -----------------------------------------------------------------------------
// Mode Browser
// -----------------------------------------------------------------------------
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

session_name('mpz_migrate_runner');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

if (empty($_SESSION[RUNNER_SESSION_CSRF])) {
    $_SESSION[RUNNER_SESSION_CSRF] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION[RUNNER_SESSION_CSRF];
$accessKey = runnerReadEnvKey($projectDir, 'MIGRATE_RUNNER_KEY') ?? RUNNER_DEFAULT_KEY;
$selfUrl   = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/run.php'), '?') ?: '/run.php';

$noticeType = '';
$noticeText = '';
$ranItems   = [];
$deleted    = false;

// Unlock lewat query ?key=... lalu redirect agar key tidak tertinggal di URL.
if (isset($_GET['key']) && is_string($_GET['key'])) {
    if (hash_equals($accessKey, trim($_GET['key']))) {
        session_regenerate_id(true);
        $_SESSION[RUNNER_SESSION_AUTH] = true;
        header('Location: ' . $selfUrl, true, 303);
        exit;
    }
    $noticeType = 'error';
    $noticeText = 'Kunci akses tidak valid.';
}

$unlocked = ! empty($_SESSION[RUNNER_SESSION_AUTH]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = (string) ($_POST['action'] ?? '');
    $postedTok = (string) ($_POST['csrf_token'] ?? '');

    if (! hash_equals($csrfToken, $postedTok)) {
        $noticeType = 'error';
        $noticeText = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
    } elseif ($action === 'unlock') {
        $inputKey = trim((string) ($_POST['access_key'] ?? ''));
        if ($inputKey !== '' && hash_equals($accessKey, $inputKey)) {
            session_regenerate_id(true);
            $_SESSION[RUNNER_SESSION_AUTH] = true;
            $_SESSION[RUNNER_SESSION_CSRF] = bin2hex(random_bytes(32));
            header('Location: ' . $selfUrl, true, 303);
            exit;
        }
        $noticeType = 'error';
        $noticeText = 'Kunci akses salah.';
    } elseif (! $unlocked) {
        $noticeType = 'error';
        $noticeText = 'Masukkan kunci akses terlebih dahulu.';
    } elseif ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . $selfUrl, true, 303);
        exit;
    } elseif ($action === 'self_delete') {
        if (runnerDeleteSelf($selfFile)) {
            $_SESSION = [];
            session_destroy();
            $deleted    = true;
            $noticeType = 'success';
            $noticeText = 'File public/run.php berhasil dihapus. Jika halaman ini dimuat ulang, server akan menampilkan 404.';
        } else {
            $noticeType = 'error';
            $noticeText = 'Gagal menghapus public/run.php otomatis (kemungkinan izin folder). Silakan hapus manual melalui File Manager / FTP.';
        }
    } elseif ($action === 'migrate') {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        ob_start();
        try {
            ['runner' => $runner, 'group' => $group] = runnerBootMigrations();
            $before = runnerCollectStatus($runner, $group);
            if ($before['pendingCount'] === 0) {
                $noticeType = 'info';
                $noticeText = 'Tidak ada migrasi baru. Database sudah berada di versi terbaru.';
            } else {
                $pendingBefore = array_values(array_filter($before['rows'], static fn (array $r): bool => ! $r['applied']));
                $runner->latest($group);
                $after = runnerCollectStatus($runner, $group);
                foreach ($pendingBefore as $p) {
                    $ranItems[] = $p['version'] . '_' . $p['name'];
                }
                $noticeType = 'success';
                $noticeText = 'Berhasil menjalankan ' . count($ranItems) . ' migrasi (batch ' . $after['lastBatch'] . '). Hapus file run.php setelah selesai.';
            }
        } catch (\Throwable $e) {
            $noticeType = 'error';
            $noticeText = 'Migrasi gagal: ' . $e->getMessage();
        } finally {
            ob_end_clean();
        }
    }
}

$envLabel = '-';
$dbLabel  = '-';
$platform = '-';
$status   = null;

if ($unlocked && ! $deleted) {
    ob_start();
    try {
        ['runner' => $runner, 'db' => $db, 'group' => $group] = runnerBootMigrations();
        $envLabel = ENVIRONMENT;
        $dbLabel  = (string) $db->getDatabase();
        $platform = (string) $db->getPlatform();
        $status   = runnerCollectStatus($runner, $group);
    } catch (\Throwable $e) {
        $noticeType = 'error';
        $noticeText = 'Gagal membaca status migrasi: ' . $e->getMessage();
    } finally {
        ob_end_clean();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Migration Runner — Sistem Layanan MPZ</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            line-height: 1.5;
            padding: 24px 16px;
        }
        .wrap { max-width: 920px; margin: 0 auto; }
        .wrap-narrow { max-width: 440px; margin: 64px auto 0; }
        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .06);
            padding: 24px;
            margin-bottom: 16px;
        }
        h1 { margin: 0 0 4px; font-size: 22px; letter-spacing: -0.02em; }
        h2 { margin: 0 0 12px; font-size: 15px; }
        .sub { margin: 0; font-size: 14px; color: #475569; }
        .warn-bar {
            background: #fef3c7;
            border: 1px solid #fcd34d;
            color: #78350f;
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 13px;
            margin-bottom: 16px;
        }
        .alert {
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 14px;
            margin-bottom: 16px;
        }
        .alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .alert-error { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .alert-info { background: #dbeafe; color: #1e40af; border: 1px solid #93c5fd; }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        .stat {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 14px;
        }
        .stat-label { font-size: 12px; color: #64748b; font-weight: 600; }
        .stat-val { font-size: 20px; font-weight: 700; margin-top: 2px; font-variant-numeric: tabular-nums; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 18px;
            border-radius: 10px;
            border: 1px solid transparent;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: background .15s;
        }
        .btn:disabled { opacity: .45; cursor: not-allowed; }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-primary:hover:not(:disabled) { background: #1d4ed8; }
        .btn-secondary { background: #fff; color: #0f172a; border-color: #cbd5e1; }
        .btn-secondary:hover { background: #f8fafc; }
        .btn-danger { background: #dc2626; color: #fff; margin-left: auto; }
        .btn-danger:hover { background: #b91c1c; }
        .input {
            width: 100%;
            min-height: 44px;
            padding: 8px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font-size: 14px;
            margin: 8px 0 14px;
        }
        .input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, .15); }
        label { font-size: 13px; font-weight: 600; color: #334155; }
        .table-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
        thead { background: #f8fafc; color: #475569; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
        th, td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        tbody tr:last-child td { border-bottom: none; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 12px; }
        .badge {
            display: inline-block;
            padding: 2px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .badge-ok { background: #dcfce7; color: #166534; }
        .badge-pending { background: #fef3c7; color: #92400e; }
        .ran-list { margin: 8px 0 0; padding-left: 20px; font-size: 13px; }
    </style>
</head>
<body>
<?php if ($deleted): ?>
    <div class="wrap-narrow">
        <div class="card">
            <h1>File Dihapus</h1>
            <div class="alert alert-success" style="margin-top:14px; margin-bottom:0;">
                <?= runnerEsc($noticeText) ?>
            </div>
        </div>
    </div>
<?php elseif (! $unlocked): ?>
    <div class="wrap-narrow">
        <div class="card">
            <h1>Migration Runner</h1>
            <p class="sub">Masukkan kunci akses sementara untuk melihat status dan menjalankan migrasi database.</p>
            <?php if ($noticeText !== ''): ?>
                <div class="alert alert-<?= runnerEsc($noticeType === 'error' ? 'error' : 'info') ?>" style="margin-top:14px;">
                    <?= runnerEsc($noticeText) ?>
                </div>
            <?php endif; ?>
            <form method="post" action="<?= runnerEsc($selfUrl) ?>" style="margin-top:14px;">
                <input type="hidden" name="csrf_token" value="<?= runnerEsc($csrfToken) ?>">
                <input type="hidden" name="action" value="unlock">
                <label for="access_key">Kunci Akses</label>
                <input id="access_key" type="password" name="access_key" class="input" placeholder="Masukkan kunci akses..." autocomplete="off" required autofocus>
                <button type="submit" class="btn btn-primary" style="width:100%;">Masuk</button>
            </form>
        </div>
    </div>
<?php else: ?>
    <div class="wrap">
        <div class="warn-bar">
            <strong>File sementara:</strong> <code>public/run.php</code> aman dihapus setelah migrasi selesai. Segera klik <strong>Hapus File run.php</strong> atau hapus manual lewat File Manager/FTP agar tidak tertinggal di server.
        </div>

        <?php if ($noticeText !== ''): ?>
            <div class="alert alert-<?= runnerEsc($noticeType === 'error' ? 'error' : ($noticeType === 'info' ? 'info' : 'success')) ?>">
                <?= runnerEsc($noticeText) ?>
                <?php if ($ranItems !== []): ?>
                    <ul class="ran-list">
                        <?php foreach ($ranItems as $ran): ?>
                            <li class="mono"><?= runnerEsc($ran) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:16px;">
                <div>
                    <h1>Migration Runner</h1>
                    <p class="sub">Menjalankan <code>migrate</code> CodeIgniter 4 tanpa SSH/terminal.</p>
                </div>
                <form method="post" action="<?= runnerEsc($selfUrl) ?>">
                    <input type="hidden" name="csrf_token" value="<?= runnerEsc($csrfToken) ?>">
                    <input type="hidden" name="action" value="logout">
                    <button type="submit" class="btn btn-secondary">Kunci</button>
                </form>
            </div>

            <div class="stats">
                <div class="stat">
                    <div class="stat-label">Environment</div>
                    <div class="stat-val" style="font-size:16px;"><?= runnerEsc($envLabel) ?></div>
                </div>
                <div class="stat">
                    <div class="stat-label">PHP</div>
                    <div class="stat-val" style="font-size:16px;"><?= runnerEsc(PHP_VERSION) ?></div>
                </div>
                <div class="stat">
                    <div class="stat-label">Database</div>
                    <div class="stat-val" style="font-size:16px; word-break:break-word;"><?= runnerEsc($dbLabel) ?> <span style="font-size:12px; color:#64748b; font-weight:500;">(<?= runnerEsc($platform) ?>)</span></div>
                </div>
                <div class="stat">
                    <div class="stat-label">Pending / Total</div>
                    <div class="stat-val" style="color:<?= ($status !== null && $status['pendingCount'] > 0) ? '#b45309' : '#15803d' ?>;">
                        <?= $status !== null ? ($status['pendingCount'] . ' / ' . count($status['rows'])) : '-' ?>
                    </div>
                </div>
            </div>

            <div class="actions">
                <form method="post" action="<?= runnerEsc($selfUrl) ?>" onsubmit="return confirm('Jalankan semua migrasi pending sekarang?');">
                    <input type="hidden" name="csrf_token" value="<?= runnerEsc($csrfToken) ?>">
                    <input type="hidden" name="action" value="migrate">
                    <button type="submit" class="btn btn-primary" <?= ($status === null || $status['pendingCount'] === 0) ? 'disabled' : '' ?>>
                        Jalankan Migrate<?= ($status !== null && $status['pendingCount'] > 0) ? ' (' . $status['pendingCount'] . ')' : '' ?>
                    </button>
                </form>

                <a href="<?= runnerEsc($selfUrl) ?>" class="btn btn-secondary">Refresh Status</a>

                <form method="post" action="<?= runnerEsc($selfUrl) ?>" onsubmit="return confirm('Yakin ingin menghapus file public/run.php dari server?');" style="margin-left:auto;">
                    <input type="hidden" name="csrf_token" value="<?= runnerEsc($csrfToken) ?>">
                    <input type="hidden" name="action" value="self_delete">
                    <button type="submit" class="btn btn-danger">Hapus File run.php</button>
                </form>
            </div>
        </div>

        <?php if ($status !== null): ?>
            <div class="card">
                <h2>Daftar Migrasi (Batch terakhir: <?= (int) $status['lastBatch'] ?>)</h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>Versi</th>
                                <th>Nama Migrasi</th>
                                <th>Namespace</th>
                                <th>Batch</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($status['rows'] === []): ?>
                                <tr><td colspan="5" style="text-align:center; color:#64748b; padding:24px;">Tidak ada file migrasi ditemukan.</td></tr>
                            <?php else: ?>
                                <?php foreach ($status['rows'] as $row): ?>
                                    <tr>
                                        <td>
                                            <?php if ($row['applied']): ?>
                                                <span class="badge badge-ok">Sudah</span>
                                            <?php else: ?>
                                                <span class="badge badge-pending">Pending</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="mono"><?= runnerEsc($row['version']) ?></td>
                                        <td><?= runnerEsc($row['name']) ?></td>
                                        <td class="mono"><?= runnerEsc($row['namespace']) ?></td>
                                        <td class="mono"><?= $row['batch'] !== null ? (int) $row['batch'] : '—' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
</body>
</html>
