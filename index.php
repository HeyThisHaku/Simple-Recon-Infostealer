<?php
session_start();

define('AUTH_USER', 'hacker');
define('AUTH_PASS', 'hackeronly');
define('STORAGE_DIR', __DIR__ . '/json_files');

if (!is_dir(STORAGE_DIR)) {
    mkdir(STORAGE_DIR, 0755, true);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isLoggedIn = !empty($_SESSION['logged_in']);

function sanitizeJsonFilename(string $name): ?string
{
    $base = basename($name);
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $base)) {
        return null;
    }
    if (!str_ends_with(strtolower($base), '.json')) {
        $base .= '.json';
    }
    if (strlen($base) <= 5) {
        return null;
    }
    return $base;
}

function beautifyJson(string $rawJson): array
{
    $decoded = json_decode($rawJson, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return ['ok' => false, 'error' => 'Invalid JSON: ' . json_last_error_msg(), 'pretty' => null];
    }
    $pretty = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return ['ok' => true, 'error' => null, 'pretty' => $pretty];
}

// Login via GET (?action=login&username=...&password=... atau ?username=...&password=...)
$loginError = null;
if ($method === 'GET' && (isset($_GET['username']) || isset($_GET['password']) || (($_GET['action'] ?? '') === 'login'))) {
    $user = (string)($_GET['username'] ?? '');
    $pass = (string)($_GET['password'] ?? '');
    if (hash_equals(AUTH_USER, $user) && hash_equals(AUTH_PASS, $pass)) {
        session_regenerate_id(true);
        $_SESSION['logged_in'] = true;
        $_SESSION['username'] = $user;
        $isLoggedIn = true;
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
        exit;
    } else {
        $loginError = 'Invalid username or password.';
    }
}

if ($method === 'GET' && isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

if ($method === 'POST') {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $rawBody = file_get_contents('php://input');
    if (str_contains(strtolower($contentType), 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');

        $beautified = beautifyJson($rawBody);
        if (!$beautified['ok']) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => $beautified['error']]);
            exit;
        }

        $requestedName = $_GET['file'] ?? 'data.json';
        $filename = sanitizeJsonFilename((string)$requestedName);
        if ($filename === null) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid file name.']);
            exit;
        }

        $targetPath = STORAGE_DIR . '/' . $filename;
        if (file_put_contents($targetPath, $beautified['pretty']) === false) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'Failed to save JSON file.']);
            exit;
        }

        echo json_encode([
            'status' => 'success',
            'file' => $filename,
            'beautified' => $beautified['pretty']
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

$files = glob(STORAGE_DIR . '/*.json') ?: [];
usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));

$selectedFile = null;
$selectedBeautified = null;
$readError = null;

if ($isLoggedIn && !empty($_GET['file'])) {
    $safeName = sanitizeJsonFilename((string)$_GET['file']);
    $fullPath = $safeName ? STORAGE_DIR . '/' . $safeName : null;
    if ($fullPath && is_file($fullPath)) {
        $selectedFile = $safeName;
        $rawContent = file_get_contents($fullPath);
        $res = beautifyJson($rawContent);
        if ($res['ok']) {
            $selectedBeautified = $res['pretty'];
        } else {
            $readError = $res['error'];
        }
    } else {
        $readError = 'File not found.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>JSON Reader & Beautifier</title>
    <style>
        * {
            box-sizing: border-box;
            font-family: system-ui, -apple-system, sans-serif;
        }

        body {
            margin: 0;
            background: #0f172a;
            color: #e2e8f0;
            padding: 24px;
        }

        .container {
            max-width: 960px;
            margin: 0 auto;
        }

        .card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }

        h1,
        h2,
        h3 {
            margin-top: 0;
            color: #f8fafc;
        }

        label {
            display: block;
            margin-bottom: 6px;
            font-size: 14px;
            color: #cbd5e1;
        }

        input,
        textarea,
        select {
            width: 100%;
            padding: 10px 12px;
            border-radius: 6px;
            border: 1px solid #475569;
            background: #0f172a;
            color: #f8fafc;
            margin-bottom: 14px;
        }

        textarea {
            min-height: 120px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        }

        button,
        .btn {
            display: inline-block;
            background: #2563eb;
            color: #fff;
            border: none;
            padding: 10px 16px;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            font-size: 14px;
        }

        button:hover,
        .btn:hover {
            background: #1d4ed8;
        }

        .btn-danger {
            background: #dc2626;
        }

        .btn-danger:hover {
            background: #b91c1c;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .error {
            background: #450a0a;
            border: 1px solid #dc2626;
            color: #fecaca;
            padding: 10px 14px;
            border-radius: 6px;
            margin-bottom: 14px;
        }

        .file-list {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .file-list a {
            background: #334155;
            color: #f8fafc;
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
        }

        .file-list a.active,
        .file-list a:hover {
            background: #2563eb;
        }

        pre {
            background: #020617;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 16px;
            overflow-x: auto;
            color: #86efac;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 13px;
            line-height: 1.5;
        }

        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        @media (max-width: 720px) {
            .grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <?php if (!$isLoggedIn): ?>
            <div class="card" style="max-width: 420px; margin: 60px auto;">
                <h2>Login (GET)</h2>
                <?php if (!empty($loginError)): ?>
                    <div class="error"><?= htmlspecialchars($loginError) ?></div>
                <?php endif; ?>
                <form method="GET">
                    <input type="hidden" name="action" value="login">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required autofocus>
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                    <button type="submit">Sign In</button>
                </form>
            </div>
        <?php else: ?>
            <div class="topbar">
                <h1>JSON Reader & Beautifier</h1>
                <a class="btn btn-danger" href="?logout=1">Logout</a>
            </div>

            <div class="card">
                <h2>JSON Files (*.json)</h2>
                <?php if (empty($files)): ?>
                    <p>No JSON files found in <code>json_files/</code>.</p>
                <?php else: ?>
                    <ul class="file-list">
                        <?php foreach ($files as $f): ?>
                            <?php $fname = basename($f); ?>
                            <li>
                                <a class="<?= $selectedFile === $fname ? 'active' : '' ?>" href="?file=<?= urlencode($fname) ?>">
                                    <?= htmlspecialchars($fname) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if ($readError): ?>
                    <div class="error" style="margin-top: 14px;"><?= htmlspecialchars($readError) ?></div>
                <?php elseif ($selectedBeautified !== null): ?>
                    <h3 style="margin-top: 18px;">Beautified Content: <?= htmlspecialchars($selectedFile) ?></h3>
                    <pre><?= htmlspecialchars($selectedBeautified) ?></pre>
                <?php endif; ?>
            </div>

            <div class="card">
                <h2>Create JSON via POST (Raw JSON)</h2>
                <div class="grid">
                    <div>
                        <label for="jsonName">File Name (?file=...)</label>
                        <input type="text" id="jsonName" value="data.json" placeholder="example: data.json">
                        <label for="rawJson">Raw JSON (sent directly as body)</label>
                        <textarea id="rawJson">{"name":"Alex","role":"admin","active":true}</textarea>
                        <button type="button" onclick="sendJsonPost()">Send JSON POST</button>
                    </div>
                    <div>
                        <label>Sent POST Payload</label>
                        <pre id="payloadPreview">-</pre>
                        <label>Response & Beautified Output</label>
                        <pre id="resultPreview">Waiting for request...</pre>
                    </div>
                </div>
            </div>

            <script>
                async function sendJsonPost() {
                    const name = document.getElementById('jsonName').value.trim() || 'data.json';
                    const rawJson = document.getElementById('rawJson').value;

                    document.getElementById('payloadPreview').textContent = rawJson;

                    const url = window.location.pathname + '?file=' + encodeURIComponent(name);
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: rawJson
                    });

                    const data = await res.json();
                    document.getElementById('resultPreview').textContent = JSON.stringify(data, null, 2);

                    if (res.ok && data.file) {
                        setTimeout(() => {
                            window.location.href = '?file=' + encodeURIComponent(data.file);
                        }, 600);
                    }
                }
            </script>
        <?php endif; ?>
    </div>
</body>

</html>
