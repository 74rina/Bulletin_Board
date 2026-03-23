<?php
// Simple API-based bulletin board (pure PHP + MySQL, no framework).
// This file works as a small API router and returns JSON only.
// Educational comments are included to explain the flow.

session_start();

// --- DB settings (edit for your environment) ---
$dbHost = '127.0.0.1';
$dbName = 'bulletin_board';
$dbUser = 'bb_user';
$dbPass = 'bb_pass_1234';
$dbCharset = 'utf8mb4';

$dsn = "mysql:host={$dbHost};dbname={$dbName};charset={$dbCharset}";
$pdo = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Utility: JSON response helper.
function json_response(int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Utility: read JSON body (for POST).
function read_json_body(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

// Utility: current logged-in user id (or null).
function current_user_id(): ?int {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

// --- Routing ---
// We use PATH_INFO to get the endpoint path like /login or /posts.
$path = $_SERVER['PATH_INFO'] ?? '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Simple routing table
if ($path === '/register' && $method === 'POST') {
    $data = read_json_body();
    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';

    if ($username === '' || $password === '') {
        json_response(400, ['error' => 'username と password は必須です']);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
    try {
        $stmt->execute([$username, $hash]);
        $_SESSION['user_id'] = (int)$pdo->lastInsertId();
        $_SESSION['username'] = $username;
        json_response(201, ['message' => 'registered', 'user' => ['id' => $_SESSION['user_id'], 'username' => $username]]);
    } catch (PDOException $e) {
        json_response(409, ['error' => 'username が既に存在します']);
    }
}

if ($path === '/login' && $method === 'POST') {
    $data = read_json_body();
    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';

    $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $username;
        json_response(200, ['message' => 'logged_in', 'user' => ['id' => $_SESSION['user_id'], 'username' => $username]]);
    }

    json_response(401, ['error' => 'ログインに失敗しました']);
}

if ($path === '/logout' && $method === 'POST') {
    // Destroy session and return success.
    session_destroy();
    json_response(200, ['message' => 'logged_out']);
}

if ($path === '/posts' && $method === 'GET') {
    // List posts with author + like count.
    $posts = $pdo->query(
        'SELECT p.id, p.content, p.created_at, u.username,
                (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS like_count
         FROM posts p
         JOIN users u ON u.id = p.user_id
         ORDER BY p.created_at DESC'
    )->fetchAll();

    json_response(200, ['posts' => $posts]);
}

if ($path === '/posts' && $method === 'POST') {
    // Create a post (login required).
    $userId = current_user_id();
    if (!$userId) {
        json_response(401, ['error' => 'ログインが必要です']);
    }

    $data = read_json_body();
    $content = trim($data['content'] ?? '');
    if ($content === '') {
        json_response(400, ['error' => 'content は必須です']);
    }

    $stmt = $pdo->prepare('INSERT INTO posts (user_id, content) VALUES (?, ?)');
    $stmt->execute([$userId, $content]);

    json_response(201, ['message' => 'posted', 'post_id' => (int)$pdo->lastInsertId()]);
}

if ($path === '/likes' && $method === 'POST') {
    // Like a post (login required).
    $userId = current_user_id();
    if (!$userId) {
        json_response(401, ['error' => 'ログインが必要です']);
    }

    $data = read_json_body();
    $postId = (int)($data['post_id'] ?? 0);
    if ($postId <= 0) {
        json_response(400, ['error' => 'post_id は必須です']);
    }

    $stmt = $pdo->prepare('INSERT IGNORE INTO likes (user_id, post_id) VALUES (?, ?)');
    $stmt->execute([$userId, $postId]);

    json_response(200, ['message' => 'liked']);
}

// If no route matched, return 404.
json_response(404, ['error' => 'not_found']);
