<?php
// Simple bulletin board app (pure PHP + MySQL, no framework).
// Educational comments explain each step.

// Start session to keep login state.
session_start();

// --- DB settings (edit for your environment) ---
$dbHost = '127.0.0.1';
$dbName = 'bulletin_board';
$dbUser = 'root';
$dbPass = '';
$dbCharset = 'utf8mb4';

// Connect to MySQL using PDO.
// Using PDO + prepared statements helps prevent SQL injection.
$dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";
$pdo = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Utility: get logged-in user id (or null).
function current_user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

// Utility: simple HTML escaping to prevent XSS.
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// Handle POST actions (login/register/post/like/logout)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'register') {
        // Register a new user (username + password).
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($username !== '' && $password !== '') {
            // Hash password before storing.
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
            try {
                $stmt->execute([$username, $hash]);
                $_SESSION['user_id'] = (int)$pdo->lastInsertId();
                $_SESSION['username'] = $username;
            } catch (PDOException $e) {
                // Likely duplicate username (unique constraint).
                $error = 'ユーザー名が既に存在します。';
            }
        } else {
            $error = 'ユーザー名とパスワードを入力してください。';
        }
    }

    if ($action === 'login') {
        // Log in with username + password.
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = $username;
        } else {
            $error = 'ログインに失敗しました。';
        }
    }

    if ($action === 'logout') {
        // Log out: clear session.
        session_destroy();
        header('Location: index.php');
        exit;
    }

    if ($action === 'post') {
        // Create a new post (only for logged-in users).
        $userId = current_user_id();
        $content = trim($_POST['content'] ?? '');

        if ($userId && $content !== '') {
            $stmt = $pdo->prepare('INSERT INTO posts (user_id, content) VALUES (?, ?)');
            $stmt->execute([$userId, $content]);
        } else {
            $error = '投稿内容を入力してください。';
        }
    }

    if ($action === 'like') {
        // Like a post (only for logged-in users).
        $userId = current_user_id();
        $postId = (int)($_POST['post_id'] ?? 0);

        if ($userId && $postId > 0) {
            // Insert like; UNIQUE constraint prevents duplicates.
            $stmt = $pdo->prepare('INSERT IGNORE INTO likes (user_id, post_id) VALUES (?, ?)');
            $stmt->execute([$userId, $postId]);
        }
    }
}

// Fetch posts with author and like counts.
$posts = $pdo->query(
    'SELECT p.id, p.content, p.created_at, u.username,
            (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS like_count
     FROM posts p
     JOIN users u ON u.id = p.user_id
     ORDER BY p.created_at DESC'
)->fetchAll();

$userId = current_user_id();
$username = $_SESSION['username'] ?? '';
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simple Bulletin Board</title>
    <style>
        /* Minimal styling for readability */
        body { font-family: sans-serif; max-width: 800px; margin: 20px auto; padding: 0 12px; }
        .box { border: 1px solid #ddd; padding: 12px; margin-bottom: 16px; }
        .post { border-bottom: 1px solid #eee; padding: 8px 0; }
        .post:last-child { border-bottom: none; }
        .error { color: #c00; }
        input, textarea { width: 100%; padding: 6px; margin: 4px 0; }
        button { padding: 6px 10px; }
        .meta { color: #666; font-size: 12px; }
        .actions { display: flex; gap: 8px; align-items: center; }
    </style>
</head>
<body>
    <h1>掲示板</h1>

    <?php if (!empty($error)): ?>
        <div class="error box"><?php echo h($error); ?></div>
    <?php endif; ?>

    <?php if ($userId): ?>
        <div class="box">
            <div class="meta">ログイン中: <?php echo h($username); ?></div>
            <form method="post">
                <input type="hidden" name="action" value="logout">
                <button type="submit">ログアウト</button>
            </form>
        </div>

        <div class="box">
            <h2>新規投稿</h2>
            <form method="post">
                <input type="hidden" name="action" value="post">
                <textarea name="content" rows="3" placeholder="コメントを書く"></textarea>
                <button type="submit">投稿</button>
            </form>
        </div>
    <?php else: ?>
        <div class="box">
            <h2>ログイン</h2>
            <form method="post">
                <input type="hidden" name="action" value="login">
                <input name="username" placeholder="ユーザー名">
                <input name="password" type="password" placeholder="パスワード">
                <button type="submit">ログイン</button>
            </form>
        </div>

        <div class="box">
            <h2>新規登録</h2>
            <form method="post">
                <input type="hidden" name="action" value="register">
                <input name="username" placeholder="ユーザー名">
                <input name="password" type="password" placeholder="パスワード">
                <button type="submit">登録</button>
            </form>
        </div>
    <?php endif; ?>

    <div class="box">
        <h2>投稿一覧</h2>
        <?php foreach ($posts as $post): ?>
            <div class="post">
                <div><?php echo h($post['content']); ?></div>
                <div class="meta">by <?php echo h($post['username']); ?> / <?php echo h($post['created_at']); ?></div>
                <div class="actions">
                    <div>いいね: <?php echo (int)$post['like_count']; ?></div>
                    <?php if ($userId): ?>
                        <form method="post" style="margin: 0;">
                            <input type="hidden" name="action" value="like">
                            <input type="hidden" name="post_id" value="<?php echo (int)$post['id']; ?>">
                            <button type="submit">いいね</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</body>
</html>
