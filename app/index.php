<?php
declare(strict_types=1);

define('APP_RUNNING', true);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/aws_meta.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function maskHost(string $host): string
{
    if ($host === 'localhost' || $host === '127.0.0.1' || strlen($host) <= 18) {
        return $host;
    }
    $parts = explode('.', $host);
    if (count($parts) >= 3) {
        return $parts[0] . '.' . substr($parts[1], 0, 4) . '***.' . implode('.', array_slice($parts, 2));
    }
    return $host;
}

$db = getDbConnection();
$pdo = $db['pdo'];
$ec2 = getEc2Metadata();

$allowedTiers = ['Epic', 'Legend', 'Mythic', 'Mythical Honor', 'Mythical Glory+'];

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        setFlash('error', 'Sesi formulir tidak valid. Silakan muat ulang halaman.');
        header('Location: index.php');
        exit;
    }

    if (!$db['connected'] || !$pdo) {
        setFlash('error', 'Tidak dapat memproses permintaan karena koneksi ke Amazon RDS belum terhubung.');
        header('Location: index.php');
        exit;
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'register') {
        $teamName     = trim($_POST['team_name'] ?? '');
        $squadTag     = strtoupper(trim($_POST['squad_tag'] ?? ''));
        $captainName  = trim($_POST['captain_name'] ?? '');
        $captainPhone = trim($_POST['captain_phone'] ?? '');
        $captainEmail = trim($_POST['captain_email'] ?? '');
        $rankTier     = trim($_POST['rank_tier'] ?? 'Mythic');
        $player1      = trim($_POST['player1'] ?? '');
        $player2      = trim($_POST['player2'] ?? '');
        $player3      = trim($_POST['player3'] ?? '');
        $player4      = trim($_POST['player4'] ?? '');
        $player5      = trim($_POST['player5'] ?? '');
        $playerSub    = trim($_POST['player_sub'] ?? '');

        $errors = [];
        if ($teamName === '' || mb_strlen($teamName) < 3) {
            $errors[] = 'Nama tim minimal 3 karakter.';
        }
        if ($squadTag === '' || mb_strlen($squadTag) > 10) {
            $errors[] = 'Tag squad wajib diisi (maksimal 10 karakter).';
        }
        if ($captainName === '') {
            $errors[] = 'Nama kapten wajib diisi.';
        }
        if ($captainPhone === '' || !preg_match('/^[0-9+\-\s]{9,20}$/', $captainPhone)) {
            $errors[] = 'Nomor WhatsApp kapten tidak valid.';
        }
        if (!filter_var($captainEmail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email kapten tidak valid.';
        }
        if (!in_array($rankTier, $allowedTiers, true)) {
            $errors[] = 'Tier rank tidak valid.';
        }
        if ($player1 === '' || $player2 === '' || $player3 === '' || $player4 === '' || $player5 === '') {
            $errors[] = 'Seluruh 5 pemain inti wajib diisi (Nickname & ID Server).';
        }

        $totalCount = (int) $pdo->query('SELECT COUNT(*) FROM teams')->fetchColumn();
        if ($totalCount >= MAX_TEAMS) {
            $errors[] = 'Mohon maaf, kuota turnamen (' . MAX_TEAMS . ' tim) sudah penuh.';
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO teams (
                        team_name, squad_tag, captain_name, captain_phone, captain_email,
                        rank_tier, player1, player2, player3, player4, player5, player_sub
                    ) VALUES (
                        :team_name, :squad_tag, :captain_name, :captain_phone, :captain_email,
                        :rank_tier, :player1, :player2, :player3, :player4, :player5, :player_sub
                    )'
                );
                $stmt->execute([
                    ':team_name'     => $teamName,
                    ':squad_tag'     => $squadTag,
                    ':captain_name'  => $captainName,
                    ':captain_phone' => $captainPhone,
                    ':captain_email' => $captainEmail,
                    ':rank_tier'     => $rankTier,
                    ':player1'       => $player1,
                    ':player2'       => $player2,
                    ':player3'       => $player3,
                    ':player4'       => $player4,
                    ':player5'       => $player5,
                    ':player_sub'    => $playerSub !== '' ? $playerSub : null,
                ]);

                setFlash('success', "Tim \"{$teamName}\" [{$squadTag}] berhasil didaftarkan ke Amazon RDS!");
            } catch (PDOException $ex) {
                if ((int) $ex->getCode() === 23000) {
                    setFlash('error', "Nama tim \"{$teamName}\" sudah terdaftar. Gunakan nama tim lain.");
                } else {
                    setFlash('error', 'Gagal menyimpan data: ' . $ex->getMessage());
                }
            }
        } else {
            $_SESSION['old'] = $_POST;
            setFlash('error', implode(' ', $errors));
        }

        header('Location: index.php');
        exit;
    }

    if ($action === 'toggle_status') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare(
                "UPDATE teams
                 SET status = IF(status = 'Pending', 'Terverifikasi', 'Pending')
                 WHERE id = :id"
            );
            $stmt->execute([':id' => $id]);
            setFlash('success', 'Status verifikasi tim berhasil diperbarui.');
        }
        header('Location: index.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('DELETE FROM teams WHERE id = :id');
            $stmt->execute([':id' => $id]);
            setFlash('success', 'Data pendaftaran tim berhasil dihapus.');
        }
        header('Location: index.php');
        exit;
    }

    if ($action === 'seed_demo') {
        try {
            $demoNum = random_int(10, 99);
            $stmt = $pdo->prepare(
                'INSERT INTO teams (
                    team_name, squad_tag, captain_name, captain_phone, captain_email,
                    rank_tier, player1, player2, player3, player4, player5, player_sub, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                "Nusantara Vanguard {$demoNum}",
                "NV{$demoNum}",
                'Bagas Saputra',
                '081298765432',
                "bagas{$demoNum}@mlbb.id",
                'Mythical Honor',
                'NV.Bagas (11223344 / 2021)',
                'NV.Raka (22334455 / 2022)',
                'NV.Dimas (33445566 / 2023)',
                'NV.Fajar (44556677 / 2024)',
                'NV.Aldi (55667788 / 2025)',
                'NV.Zaki (66778899 / 2026)',
                'Terverifikasi',
            ]);
            setFlash('success', "Tim demo \"Nusantara Vanguard {$demoNum}\" berhasil ditambahkan ke RDS!");
        } catch (PDOException $ex) {
            setFlash('error', 'Gagal menambahkan data demo: ' . $ex->getMessage());
        }
        header('Location: index.php');
        exit;
    }
}

$old = $_SESSION['old'] ?? [];
unset($_SESSION['old']);
$flash = getFlash();

// Query data untuk dashboard & filter
$search       = trim($_GET['q'] ?? '');
$filterTier   = trim($_GET['tier'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');

$teams = [];
$stats = [
    'total'    => 0,
    'verified' => 0,
    'pending'  => 0,
    'slots'    => MAX_TEAMS,
];

if ($db['connected'] && $pdo) {
    $rowStats = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(status = 'Terverifikasi') AS verified,
            SUM(status = 'Pending') AS pending
         FROM teams"
    )->fetch();

    $stats['total']    = (int) ($rowStats['total'] ?? 0);
    $stats['verified'] = (int) ($rowStats['verified'] ?? 0);
    $stats['pending']  = (int) ($rowStats['pending'] ?? 0);
    $stats['slots']    = max(0, MAX_TEAMS - $stats['total']);

    $where  = [];
    $params = [];

    if ($search !== '') {
        $where[] = '(team_name LIKE :q1 OR squad_tag LIKE :q2 OR captain_name LIKE :q3)';
        $like = '%' . $search . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }
    if ($filterTier !== '' && in_array($filterTier, $allowedTiers, true)) {
        $where[] = 'rank_tier = :tier';
        $params[':tier'] = $filterTier;
    }
    if ($filterStatus !== '' && in_array($filterStatus, ['Pending', 'Terverifikasi'], true)) {
        $where[] = 'status = :status';
        $params[':status'] = $filterStatus;
    }

    $sql = 'SELECT * FROM teams';
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY created_at DESC, id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $teams = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MLBB Championship 2026 — Pendaftaran Turnamen (AWS VPC + EC2 + RDS)</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <!-- Bar Status Infrastruktur AWS -->
    <div class="aws-bar">
        <div class="container aws-bar-inner">
            <div class="aws-pills">
                <span class="aws-pill">
                    <span class="dot dot-blue"></span>
                    <strong>EC2:</strong> <?= e($ec2['instance_id']) ?>
                    (<?= e($ec2['private_ip']) ?> &bull; <?= e($ec2['az']) ?>)
                </span>
                <span class="aws-pill <?= $db['connected'] ? 'pill-ok' : 'pill-err' ?>">
                    <span class="dot <?= $db['connected'] ? 'dot-green' : 'dot-red' ?>"></span>
                    <strong>RDS MySQL:</strong>
                    <?php if ($db['connected']): ?>
                        Connected (<?= e(maskHost(DB_HOST)) ?> &bull; v<?= e($db['mysql_version']) ?>)
                    <?php else: ?>
                        Disconnected
                    <?php endif; ?>
                </span>
            </div>
            <div class="aws-arch-badge">
                VPC &rarr; Public Subnet (EC2) &rarr; Private Subnet (RDS)
            </div>
        </div>
    </div>

    <header class="hero">
        <div class="container hero-inner">
            <div>
                <span class="hero-tag">MOBILE LEGENDS: BANG BANG TOURNAMENT</span>
                <h1>Pendaftaran Lomba <span class="gold">Mobile Legends</span></h1>
                <p class="hero-desc">
                    Portal registrasi resmi turnamen 5v5 Draft Pick. Data tim tersimpan aman di
                    <strong>Amazon RDS (Private Subnet)</strong> dan dilayani oleh <strong>Amazon EC2 (Public Subnet)</strong>.
                </p>
            </div>
            <div class="stats-grid">
                <div class="stat-card">
                    <span class="stat-label">Total Tim</span>
                    <strong class="stat-val"><?= $stats['total'] ?> / <?= MAX_TEAMS ?></strong>
                </div>
                <div class="stat-card">
                    <span class="stat-label">Terverifikasi</span>
                    <strong class="stat-val cyan"><?= $stats['verified'] ?></strong>
                </div>
                <div class="stat-card">
                    <span class="stat-label">Sisa Slot</span>
                    <strong class="stat-val gold"><?= $stats['slots'] ?></strong>
                </div>
            </div>
        </div>
    </header>

    <main class="container main-layout">
        <?php if ($flash): ?>
            <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error' ?>">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <?php if (!$db['connected']): ?>
            <div class="alert alert-error">
                <strong>Koneksi Amazon RDS Gagal:</strong> <?= e($db['error']) ?><br>
                <small>
                    Pastikan <code>DB_HOST</code>, <code>DB_USER</code>, <code>DB_PASS</code> di <code>/var/www/.env</code> sudah sesuai dengan
                    Endpoint RDS Anda, dan Security Group RDS mengizinkan port <code>3306</code> dari Security Group EC2.
                </small>
            </div>
        <?php endif; ?>

        <div class="grid-two">
            <!-- Kolom Kiri: Form Pendaftaran -->
            <section class="card form-card">
                <div class="card-header">
                    <h2>Formulir Pendaftaran Tim</h2>
                    <span class="badge-gold">5v5 Draft Pick</span>
                </div>

                <form method="POST" action="index.php" class="reg-form" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="register">

                    <div class="form-row">
                        <div class="form-group flex-2">
                            <label for="team_name">Nama Tim *</label>
                            <input type="text" id="team_name" name="team_name" required maxlength="80"
                                placeholder="Contoh: Garuda Esports"
                                value="<?= e($old['team_name'] ?? '') ?>">
                        </div>
                        <div class="form-group flex-1">
                            <label for="squad_tag">Tag Squad *</label>
                            <input type="text" id="squad_tag" name="squad_tag" required maxlength="10"
                                placeholder="GRD"
                                value="<?= e($old['squad_tag'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="captain_name">Nama Kapten *</label>
                            <input type="text" id="captain_name" name="captain_name" required maxlength="80"
                                placeholder="Nama lengkap kapten"
                                value="<?= e($old['captain_name'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="rank_tier">Rata-rata Tier Rank *</label>
                            <select id="rank_tier" name="rank_tier" required>
                                <?php foreach ($allowedTiers as $tier): ?>
                                    <option value="<?= e($tier) ?>" <?= (($old['rank_tier'] ?? 'Mythic') === $tier) ? 'selected' : '' ?>>
                                        <?= e($tier) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="captain_phone">No. WhatsApp Kapten *</label>
                            <input type="text" id="captain_phone" name="captain_phone" required maxlength="25"
                                placeholder="081234567890"
                                value="<?= e($old['captain_phone'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="captain_email">Email Kapten *</label>
                            <input type="email" id="captain_email" name="captain_email" required maxlength="120"
                                placeholder="kapten@tim.id"
                                value="<?= e($old['captain_email'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="roster-section">
                        <h3>Roster Pemain (Nickname + ID / Server)</h3>
                        <p class="hint">Format contoh: <code>GRD.Kyy (10293847 / 2011)</code></p>

                        <div class="form-group">
                            <label for="player1">Pemain 1 (Kapten) *</label>
                            <input type="text" id="player1" name="player1" required maxlength="100"
                                placeholder="Nickname (User ID / Zone ID)"
                                value="<?= e($old['player1'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="player2">Pemain 2 *</label>
                            <input type="text" id="player2" name="player2" required maxlength="100"
                                placeholder="Nickname (User ID / Zone ID)"
                                value="<?= e($old['player2'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="player3">Pemain 3 *</label>
                            <input type="text" id="player3" name="player3" required maxlength="100"
                                placeholder="Nickname (User ID / Zone ID)"
                                value="<?= e($old['player3'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="player4">Pemain 4 *</label>
                            <input type="text" id="player4" name="player4" required maxlength="100"
                                placeholder="Nickname (User ID / Zone ID)"
                                value="<?= e($old['player4'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="player5">Pemain 5 *</label>
                            <input type="text" id="player5" name="player5" required maxlength="100"
                                placeholder="Nickname (User ID / Zone ID)"
                                value="<?= e($old['player5'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="player_sub">Pemain Cadangan (Opsional)</label>
                            <input type="text" id="player_sub" name="player_sub" maxlength="100"
                                placeholder="Nickname (User ID / Zone ID)"
                                value="<?= e($old['player_sub'] ?? '') ?>">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block" <?= !$db['connected'] ? 'disabled' : '' ?>>
                        Daftarkan Tim Sekarang
                    </button>
                </form>
            </section>

            <!-- Kolom Kanan: Daftar Tim Terdaftar -->
            <section class="card list-card">
                <div class="card-header">
                    <h2>Daftar Tim Terdaftar</h2>
                    <form method="POST" action="index.php" style="margin:0;">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="seed_demo">
                        <button type="submit" class="btn btn-outline btn-sm" <?= !$db['connected'] ? 'disabled' : '' ?>>
                            + Tambah Tim Demo
                        </button>
                    </form>
                </div>

                <!-- Filter & Pencarian -->
                <form method="GET" action="index.php" class="filter-bar">
                    <input type="text" name="q" placeholder="Cari nama tim / tag / kapten..." value="<?= e($search) ?>">
                    <select name="tier">
                        <option value="">Semua Rank</option>
                        <?php foreach ($allowedTiers as $tier): ?>
                            <option value="<?= e($tier) ?>" <?= $filterTier === $tier ? 'selected' : '' ?>>
                                <?= e($tier) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <select name="status">
                        <option value="">Semua Status</option>
                        <option value="Pending" <?= $filterStatus === 'Pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="Terverifikasi" <?= $filterStatus === 'Terverifikasi' ? 'selected' : '' ?>>Terverifikasi</option>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm">Filter</button>
                    <?php if ($search !== '' || $filterTier !== '' || $filterStatus !== ''): ?>
                        <a href="index.php" class="btn btn-outline btn-sm">Reset</a>
                    <?php endif; ?>
                </form>

                <?php if (empty($teams)): ?>
                    <div class="empty-state">
                        <p>Belum ada tim yang terdaftar atau cocok dengan pencarian.</p>
                        <small>Isi formulir di samping atau klik <strong>+ Tambah Tim Demo</strong> untuk menguji penyimpanan ke RDS.</small>
                    </div>
                <?php else: ?>
                    <div class="team-list">
                        <?php foreach ($teams as $team): ?>
                            <article class="team-item">
                                <div class="team-main">
                                    <div class="team-title-row">
                                        <span class="squad-badge">[<?= e($team['squad_tag']) ?>]</span>
                                        <h3><?= e($team['team_name']) ?></h3>
                                        <span class="status-badge <?= $team['status'] === 'Terverifikasi' ? 'status-verified' : 'status-pending' ?>">
                                            <?= e($team['status']) ?>
                                        </span>
                                    </div>
                                    <div class="team-meta">
                                        <span>Kapten: <strong><?= e($team['captain_name']) ?></strong></span>
                                        <span>&bull; Tier: <strong><?= e($team['rank_tier']) ?></strong></span>
                                        <span>&bull; Daftar: <?= e(date('d M Y H:i', strtotime($team['created_at']))) ?></span>
                                    </div>
                                </div>

                                <div class="team-actions">
                                    <button type="button"
                                        class="btn btn-secondary btn-sm btn-detail"
                                        data-team='<?= e(json_encode($team, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'>
                                        Roster
                                    </button>

                                    <form method="POST" action="index.php" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="id" value="<?= (int) $team['id'] ?>">
                                        <button type="submit" class="btn btn-outline btn-sm" title="Ubah Status Verifikasi">
                                            <?= $team['status'] === 'Pending' ? 'Verifikasi' : 'Set Pending' ?>
                                        </button>
                                    </form>

                                    <form method="POST" action="index.php" class="inline-form"
                                        onsubmit="return confirm('Hapus tim ' + <?= e(json_encode($team['team_name'])) ?> + '?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $team['id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                    </form>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <!-- Modal Detail Roster -->
    <div id="rosterModal" class="modal" aria-hidden="true">
        <div class="modal-backdrop"></div>
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Detail Roster Tim</h3>
                <button type="button" id="modalClose" class="modal-close">&times;</button>
            </div>
            <div id="modalBody" class="modal-body"></div>
        </div>
    </div>

    <footer class="footer">
        <div class="container">
            <p>Proyek Cloud Computing &mdash; Integrasi <strong>AWS VPC</strong>, <strong>Amazon EC2</strong>, dan <strong>Amazon RDS</strong> (AWS Learner Lab)</p>
        </div>
    </footer>

    <script src="assets/app.js"></script>
</body>
</html>
