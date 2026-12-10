<?php
declare(strict_types=1);

session_start();

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(): never
{
    header('Location: /');
    exit;
}

$platforms = ['PC', 'PS5', 'Mobile', 'Nintendo Switch'];
$statuses = ['Wishlist', 'Playing', 'Completed'];
$error = '';
$games = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    $dbHost = getenv('DB_HOST');
    $dbName = getenv('DB_NAME');
    $dbUser = getenv('DB_USER');
    $dbPass = getenv('DB_PASS');

    if ($dbHost === false || $dbName === false || $dbUser === false || $dbPass === false) {
        http_response_code(500);
        throw new RuntimeException('Konfigurasi database belum lengkap. Pastikan DB_HOST, DB_NAME, DB_USER, dan DB_PASS tersedia.');
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $mysqli = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
    $mysqli->set_charset('utf8mb4');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
        if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(400);
            throw new RuntimeException('Permintaan tidak valid. Muat ulang halaman lalu coba kembali.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'add') {
            $title = trim((string) ($_POST['title'] ?? ''));
            $titleLength = preg_match_all('/./us', $title);
            $platform = (string) ($_POST['platform'] ?? '');
            $status = (string) ($_POST['status'] ?? '');

            if ($title === '' || $titleLength === false || $titleLength > 100) {
                throw new RuntimeException('Judul wajib diisi dan maksimal 100 karakter.');
            }
            if (!in_array($platform, $platforms, true)) {
                throw new RuntimeException('Pilih platform yang tersedia.');
            }
            if (!in_array($status, $statuses, true)) {
                throw new RuntimeException('Pilih status yang tersedia.');
            }

            $statement = $mysqli->prepare('INSERT INTO games (title, platform, status) VALUES (?, ?, ?)');
            $statement->bind_param('sss', $title, $platform, $status);
            $statement->execute();
            redirect();
        }

        if ($action === 'rate') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $ratingValue = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT);

            if ($id === false || $id < 1 || $ratingValue === false || $ratingValue < 1 || $ratingValue > 10) {
                throw new RuntimeException('Rating harus berupa angka antara 1 dan 10.');
            }

            $statement = $mysqli->prepare("UPDATE games SET rating = ? WHERE id = ? AND rating = 0 AND status = 'Completed'");
            $statement->bind_param('ii', $ratingValue, $id);
            $statement->execute();
            if ($statement->affected_rows !== 1) {
                throw new RuntimeException('Rating hanya bisa diberikan untuk game yang sudah selesai dan belum memiliki rating.');
            }
            redirect();
        }

        if ($action === 'status') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            $status = (string) ($_POST['status'] ?? '');

            if ($id === false || $id < 1 || !in_array($status, $statuses, true)) {
                throw new RuntimeException('Data perubahan status tidak valid.');
            }

            $statement = $mysqli->prepare("UPDATE games SET status = ? WHERE id = ? AND status <> 'Completed'");
            $statement->bind_param('si', $status, $id);
            $statement->execute();
            if ($statement->affected_rows !== 1) {
                throw new RuntimeException('Status game yang sudah selesai tidak dapat diubah.');
            }
            redirect();
        }

        if ($action === 'delete') {
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new RuntimeException('Game yang akan dihapus tidak valid.');
            }

            $statement = $mysqli->prepare('DELETE FROM games WHERE id = ?');
            $statement->bind_param('i', $id);
            $statement->execute();
            redirect();
        }

        throw new RuntimeException('Aksi tidak dikenali.');
    }

    $result = $mysqli->query('SELECT id, title, platform, status, rating, created_at FROM games ORDER BY created_at DESC, id DESC');
    $games = $result->fetch_all(MYSQLI_ASSOC);
} catch (mysqli_sql_exception $exception) {
    error_log('Database error: ' . $exception->getMessage());
    http_response_code(500);
    $error = 'Tidak dapat memproses data database. Periksa koneksi dan konfigurasi database, lalu coba lagi.';
} catch (RuntimeException $exception) {
    if (http_response_code() < 400) {
        http_response_code(422);
    }
    $error = $exception->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#10121b">
    <title>NextStage — Game Backlog &amp; Progress Tracker</title>
    <style>
        :root {
            color-scheme: dark;
            --bg: #10121b;
            --surface: #191c28;
            --surface-raised: #202432;
            --border: #2b3040;
            --text: #f3f4f8;
            --muted: #9da3b5;
            --accent: #a78bfa;
            --accent-strong: #8b5cf6;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: radial-gradient(ellipse at 50% -20%, #282044 0, var(--bg) 52%);
            color: var(--text);
            font: 15px/1.5 Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        .shell { width: min(1120px, calc(100% - 40px)); margin: 0 auto; padding: 46px 0 64px; }
        .topline { display: flex; align-items: center; gap: 12px; color: var(--accent); font-size: 13px; font-weight: 700; letter-spacing: .13em; text-transform: uppercase; }
        .mark { display: grid; width: 34px; height: 34px; place-items: center; border: 1px solid #554083; border-radius: 11px; background: #281e3d; font-size: 17px; }
        h1 { margin: 22px 0 7px; font-size: clamp(32px, 5vw, 48px); letter-spacing: -.045em; line-height: 1.1; }
        .subtitle { margin: 0; color: var(--muted); font-size: 16px; }
        .content { display: grid; grid-template-columns: minmax(270px, 340px) minmax(0, 1fr); gap: 22px; margin-top: 34px; align-items: start; }
        .card { border: 1px solid var(--border); border-radius: 16px; background: rgb(25 28 40 / 92%); box-shadow: 0 16px 40px rgb(0 0 0 / 15%); }
        .form-card { padding: 23px; }
        .section-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 20px; }
        h2 { margin: 0; font-size: 17px; letter-spacing: -.015em; }
        .count { color: var(--muted); font-size: 13px; }
        .field { margin-top: 15px; }
        label { display: block; margin-bottom: 7px; color: #c6cad5; font-size: 13px; font-weight: 600; }
        input, select {
            width: 100%; min-height: 43px; padding: 10px 12px; border: 1px solid var(--border); border-radius: 9px;
            outline: none; background: #131620; color: var(--text); font: inherit;
        }
        input:focus, select:focus { border-color: var(--accent-strong); box-shadow: 0 0 0 3px rgb(139 92 246 / 17%); }
        input::placeholder { color: #73798a; }
        .button { display: inline-flex; min-height: 36px; align-items: center; justify-content: center; padding: 7px 11px; border: 1px solid transparent; border-radius: 8px; cursor: pointer; font: inherit; font-size: 12px; font-weight: 700; text-decoration: none; transition: background .15s, border-color .15s, transform .15s; }
        .button:hover { transform: translateY(-1px); }
        .button-primary { width: 100%; min-height: 44px; margin-top: 20px; background: var(--accent-strong); color: white; }
        .button-primary:hover { background: #7c3aed; }
        .button-playing { border-color: #3a4773; background: #202b49; color: #a9bbff; }
        .button-completed { border-color: #285d4f; background: #173a32; color: #82e0bd; }
        .button-delete { border-color: #50313b; background: #332129; color: #ff9aab; }
        .button:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .alert { margin-top: 20px; padding: 12px 14px; border: 1px solid #75404b; border-radius: 10px; background: #321f28; color: #ffc0c8; }
        .list-card { overflow: hidden; }
        .list-card .section-head { margin: 0; padding: 20px 22px; border-bottom: 1px solid var(--border); }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; text-align: left; }
        th { padding: 12px 14px; color: #858b9c; font-size: 11px; font-weight: 700; letter-spacing: .09em; text-transform: uppercase; white-space: nowrap; }
        td { padding: 14px; border-top: 1px solid #252938; vertical-align: middle; }
        tbody tr:first-child td { border-top: 0; }
        .game-title { display: block; min-width: 120px; font-weight: 700; }
        .game-date { display: block; margin-top: 3px; color: #858b9c; font-size: 11px; white-space: nowrap; }
        .platform { color: #c3c6d1; white-space: nowrap; }
        .badge { display: inline-flex; align-items: center; padding: 4px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap; }
        .badge-wishlist { background: #36303e; color: #d3b7fa; }
        .badge-playing { background: #202b49; color: #a9bbff; }
        .badge-completed { background: #173a32; color: #82e0bd; }
        .rating { color: #f6cf76; font-weight: 700; white-space: nowrap; }
        .rating-empty { color: #858b9c; font-weight: 400; }
        .rating-hint { display: block; margin-top: 4px; color: #858b9c; font-size: 11px; }
        .rating-control { display: flex; align-items: center; gap: 5px; margin-top: 6px; }
        .rating-control select { width: 62px; min-height: 32px; padding: 4px 6px; font-size: 12px; }
        .button-rate { min-height: 32px; padding: 5px 8px; background: #28213d; border-color: #554083; color: #d3b7fa; }
        .actions { display: flex; flex-wrap: wrap; gap: 6px; min-width: 120px; }
        .empty { padding: 46px 20px; color: var(--muted); text-align: center; }
        .empty strong { display: block; margin-bottom: 4px; color: var(--text); font-size: 15px; }
        footer { padding-top: 22px; color: #73798a; font-size: 12px; text-align: center; }
        @media (max-width: 820px) {
            .content { grid-template-columns: 1fr; }
            .form-card { order: 0; }
            .list-card { order: 1; }
        }
        @media (max-width: 560px) {
            .shell { width: min(100% - 24px, 1120px); padding-top: 28px; }
            .list-card .section-head { padding: 17px; }
            td, th { padding: 12px 10px; }
        }
    </style>
</head>
<body>
<main class="shell">
    <div class="topline"><span class="mark" aria-hidden="true">✦</span> NextStage</div>
    <h1>Game Backlog &amp; Progress Tracker</h1>
    <p class="subtitle">Simpan wishlist, catat progres, dan rayakan setiap game yang kamu tuntaskan.</p>

    <?php if ($error !== ''): ?>
        <div class="alert" role="alert"><?= escape($error) ?></div>
    <?php endif; ?>

    <div class="content">
        <section class="card form-card" aria-labelledby="add-heading">
            <div class="section-head">
                <h2 id="add-heading">Tambah game</h2>
                <span class="count">Mulai perjalanan baru</span>
            </div>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="add">
                <div class="field">
                    <label for="title">Judul game</label>
                    <input id="title" name="title" type="text" maxlength="100" placeholder="Contoh: The Witcher 3" required>
                </div>
                <div class="field">
                    <label for="platform">Platform</label>
                    <select id="platform" name="platform" required>
                        <?php foreach ($platforms as $platform): ?>
                            <option value="<?= escape($platform) ?>"><?= escape($platform) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="status">Status</label>
                    <select id="status" name="status" required>
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= escape($status) ?>"><?= escape($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="button button-primary" type="submit">＋ &nbsp; Tambahkan ke backlog</button>
            </form>
        </section>

        <section class="card list-card" aria-labelledby="list-heading">
            <div class="section-head">
                <h2 id="list-heading">Backlog kamu</h2>
                <span class="count"><?= count($games) ?> game</span>
            </div>
            <?php if ($games === []): ?>
                <div class="empty"><strong>Backlog masih kosong</strong>Tambahkan game pertamamu untuk mulai melacak progres.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                        <tr>
                            <th>Game</th>
                            <th>Platform</th>
                            <th>Status</th>
                            <th>Rating</th>
                            <th>Aksi</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($games as $game): ?>
                            <?php
                                $statusClass = match ($game['status']) {
                                    'Playing' => 'badge-playing',
                                    'Completed' => 'badge-completed',
                                    default => 'badge-wishlist',
                                };
                            ?>
                            <tr>
                                <td>
                                    <span class="game-title"><?= escape((string) $game['title']) ?></span>
                                    <span class="game-date">Ditambahkan <?= escape(date('d M Y', strtotime((string) $game['created_at']))) ?></span>
                                </td>
                                <td class="platform"><?= escape((string) $game['platform']) ?></td>
                                <td><span class="badge <?= $statusClass ?>"><?= escape((string) $game['status']) ?></span></td>
                                <td>
                                    <?php if ((int) $game['rating'] === 0 && $game['status'] === 'Completed'): ?>
                                        <span class="rating rating-empty">—</span>
                                        <form class="rating-control" method="post">
                                            <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="rate">
                                            <input type="hidden" name="id" value="<?= (int) $game['id'] ?>">
                                            <select id="rating-<?= (int) $game['id'] ?>" name="rating" aria-label="Pilih rating untuk <?= escape((string) $game['title']) ?>" required>
                                                <option value="" selected disabled>1–10</option>
                                                <?php for ($rating = 1; $rating <= 10; $rating++): ?>
                                                    <option value="<?= $rating ?>"><?= $rating ?></option>
                                                <?php endfor; ?>
                                            </select>
                                            <button class="button button-rate" type="submit">Simpan</button>
                                        </form>
                                    <?php elseif ((int) $game['rating'] === 0): ?>
                                        <span class="rating rating-empty">—</span>
                                        <span class="rating-hint">Beri rating setelah selesai</span>
                                    <?php else: ?>
                                        <span class="rating">★ <?= (int) $game['rating'] ?>/10</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="actions">
                                        <?php if ($game['status'] !== 'Completed' && $game['status'] !== 'Playing'): ?>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="status">
                                                <input type="hidden" name="id" value="<?= (int) $game['id'] ?>">
                                                <input type="hidden" name="status" value="Playing">
                                                <button class="button button-playing" type="submit">Playing</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($game['status'] !== 'Completed'): ?>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="status">
                                                <input type="hidden" name="id" value="<?= (int) $game['id'] ?>">
                                                <input type="hidden" name="status" value="Completed">
                                                <button class="button button-completed" type="submit">Selesai</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" onsubmit="return confirm('Hapus game ini dari backlog?');">
                                            <input type="hidden" name="csrf_token" value="<?= escape($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $game['id'] ?>">
                                            <button class="button button-delete" type="submit">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <footer>NextStage &mdash; Satu game lagi, satu stage lebih jauh.</footer>
</main>
</body>
</html>
