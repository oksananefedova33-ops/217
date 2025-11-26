<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

$error = '';

if (isset($_POST['action']) && $_POST['action'] === 'login') {
    $login    = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!admin_login($login, $password)) {
        $error = 'Неверный логин или пароль';
    } else {
        header('Location: index.php');
        exit;
    }
}

if (!admin_is_logged_in()) {
    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
        <meta charset="UTF-8">
        <title>Вход в админ‑панель</title>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="assets/admin.css">
    </head>
    <body class="admin-login-body">
    <div class="admin-login-box">
        <h1>Админ‑панель</h1>
        <?php if ($error): ?>
            <div class="admin-alert admin-alert_error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="action" value="login">
            <div class="admin-field">
                <label>Логин</label>
                <input type="text" name="login" required>
            </div>
            <div class="admin-field">
                <label>Пароль</label>
                <input type="password" name="password" required>
            </div>
            <button type="submit" class="admin-btn">Войти</button>
        </form>
    </div>
    </body>
    </html>
    <?php
    exit;
}

$page = $_GET['page'] ?? 'dashboard';
$page = is_string($page) ? $page : 'dashboard';

switch ($page) {
    case 'settings':
        handle_settings_page();
        break;
    case 'replace_files':
        handle_replace_files_page();
        break;
    case 'replace_links':
        handle_replace_links_page();
        break;
    case 'stats':
        handle_stats_page();
        break;
    default:
        handle_dashboard_page();
        break;
}

function handle_dashboard_page(): void
{
    $page = 'dashboard';
    $pdo  = admin_db();

    $total     = (int)$pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
    $downloads = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type = 'file_download'")->fetchColumn();
    $clicks    = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type = 'link_click'")->fetchColumn();
    $views     = (int)$pdo->query("SELECT COUNT(*) FROM events WHERE event_type = 'page_view'")->fetchColumn();

    include __DIR__ . '/templates/header.php';
    ?>
    <h1>Главная</h1>
    <p>Краткая статистика по сайту:</p>
    <div class="admin-stats-grid">
        <div class="admin-stat">
            <div class="admin-stat__label">Всего событий</div>
            <div class="admin-stat__value"><?= $total ?></div>
        </div>
        <div class="admin-stat">
            <div class="admin-stat__label">Просмотры страниц</div>
            <div class="admin-stat__value"><?= $views ?></div>
        </div>
        <div class="admin-stat">
            <div class="admin-stat__label">Скачивания файлов</div>
            <div class="admin-stat__value"><?= $downloads ?></div>
        </div>
        <div class="admin-stat">
            <div class="admin-stat__label">Переходы по ссылкам</div>
            <div class="admin-stat__value"><?= $clicks ?></div>
        </div>
    </div>
    <p>Детальная статистика — во вкладке «Статистика».</p>
    <?php
    include __DIR__ . '/templates/footer.php';
}

function handle_settings_page(): void
{
    $page    = 'settings';
    $message = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $tgToken = trim((string)($_POST['tg_bot_token'] ?? ''));
        $tgChat  = trim((string)($_POST['tg_chat_id'] ?? ''));

        admin_set_setting('tg_bot_token', $tgToken);
        admin_set_setting('tg_chat_id', $tgChat);

        $newLogin    = trim((string)($_POST['admin_login'] ?? ''));
        $newPassword = (string)($_POST['admin_password'] ?? '');

        if ($newLogin !== '') {
            admin_set_setting('admin_login', $newLogin);
        }
        if ($newPassword !== '') {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            admin_set_setting('admin_password_hash', $hash);
        }

        $message = 'Настройки сохранены';
    }

    $currentLogin = admin_get_setting('admin_login', 'admin');
    $tgToken      = admin_get_setting('tg_bot_token', '');
    $tgChat       = admin_get_setting('tg_chat_id', '');

    include __DIR__ . '/templates/header.php';
    ?>
    <h1>Настройки</h1>
    <?php if ($message): ?>
        <div class="admin-alert admin-alert_success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <form method="post">
        <div class="admin-field">
            <label>Логин администратора</label>
            <input type="text" name="admin_login" value="<?= htmlspecialchars($currentLogin, ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="admin-field">
            <label>Новый пароль (если нужно сменить)</label>
            <input type="password" name="admin_password">
        </div>

        <hr>

        <div class="admin-field">
            <label>Telegram Bot Token</label>
            <input type="text" name="tg_bot_token" value="<?= htmlspecialchars($tgToken, ENT_QUOTES, 'UTF-8') ?>">
            <small>Токен бота, вида <code>123456:ABC-DEF...</code></small>
        </div>
        <div class="admin-field">
            <label>Telegram Chat ID</label>
            <input type="text" name="tg_chat_id" value="<?= htmlspecialchars($tgChat, ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <button type="submit" class="admin-btn">Сохранить</button>
    </form>
    <?php
    include __DIR__ . '/templates/footer.php';
}

function handle_replace_files_page(): void
{
    $page    = 'replace_files';
    $message = '';
    $error   = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $search = trim((string)($_POST['search'] ?? ''));

        if ($search === '') {
            $error = 'Нужно указать, что заменять';
        } elseif (!isset($_FILES['new_file']) || $_FILES['new_file']['error'] !== UPLOAD_ERR_OK) {
            $error = 'Ошибка загрузки файла';
        } else {
            $fileName  = basename($_FILES['new_file']['name']);
            $targetDir = SITE_ROOT . '/files';

            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0775, true);
            }

            $targetPath = $targetDir . '/' . $fileName;
            if (!move_uploaded_file($_FILES['new_file']['tmp_name'], $targetPath)) {
                $error = 'Не удалось сохранить файл';
            } else {
                $relativePath = '/files/' . $fileName;
                $count = admin_search_and_replace_in_site($search, $relativePath);
                $message = "Файл сохранён как {$relativePath}. Заменено вхождений: {$count}.";
            }
        }
    }

    include __DIR__ . '/templates/header.php';
    ?>
    <h1>Замена файлов в кнопке «файл»</h1>
    <p>Массово заменяет путь к файлу в HTML/PHP/JS/CSS. Укажите строку/путь, который нужно заменить, и загрузите новый файл.</p>

    <?php if ($error): ?>
        <div class="admin-alert admin-alert_error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="admin-alert admin-alert_success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
        <div class="admin-field">
            <label>Что заменить (часть href или полный путь)</label>
            <input type="text" name="search" required placeholder="/old/file.pdf">
        </div>
        <div class="admin-field">
            <label>Новый файл</label>
            <input type="file" name="new_file" required>
        </div>
        <button type="submit" class="admin-btn">Заменить</button>
    </form>
    <?php
    include __DIR__ . '/templates/footer.php';
}

function handle_replace_links_page(): void
{
    $page    = 'replace_links';
    $message = '';
    $error   = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $search  = trim((string)($_POST['search'] ?? ''));
        $replace = trim((string)($_POST['replace'] ?? ''));

        if ($search === '' || $replace === '') {
            $error = 'Нужно указать обе строки';
        } else {
            $count   = admin_search_and_replace_in_site($search, $replace);
            $message = "Заменено вхождений: {$count}.";
        }
    }

    include __DIR__ . '/templates/header.php';
    ?>
    <h1>Замена ссылок в кнопке «ссылка»</h1>
    <p>Массовая замена любых ссылок/фрагментов текста в файлах сайта (HTML, PHP, JS и т.д.).</p>

    <?php if ($error): ?>
        <div class="admin-alert admin-alert_error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>
    <?php if ($message): ?>
        <div class="admin-alert admin-alert_success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="admin-field">
            <label>Что заменить (старый URL или его часть)</label>
            <input type="text" name="search" required placeholder="https://old-site.ru">
        </div>
        <div class="admin-field">
            <label>На что заменить (новый URL)</label>
            <input type="text" name="replace" required placeholder="https://new-site.ru">
        </div>
        <button type="submit" class="admin-btn">Заменить</button>
    </form>
    <?php
    include __DIR__ . '/templates/footer.php';
}

function handle_stats_page(): void
{
    $page = 'stats';
    $pdo  = admin_db();

    $stmt = $pdo->query("SELECT event_type, COUNT(*) AS cnt FROM events GROUP BY event_type");
    $counters = [
        'page_view'    => 0,
        'file_download'=> 0,
        'link_click'   => 0,
    ];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $type          = (string)$row['event_type'];
        $cnt           = (int)$row['cnt'];
        $counters[$type] = $cnt;
    }

    $stmt   = $pdo->query("SELECT * FROM events ORDER BY id DESC LIMIT 100");
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

    include __DIR__ . '/templates/header.php';
    ?>
    <h1>Статистика</h1>

    <div class="admin-stats-grid">
        <div class="admin-stat">
            <div class="admin-stat__label">Просмотры страниц</div>
            <div class="admin-stat__value"><?= (int)$counters['page_view'] ?></div>
        </div>
        <div class="admin-stat">
            <div class="admin-stat__label">Скачивания файлов</div>
            <div class="admin-stat__value"><?= (int)$counters['file_download'] ?></div>
        </div>
        <div class="admin-stat">
            <div class="admin-stat__label">Переходы по ссылкам</div>
            <div class="admin-stat__value"><?= (int)$counters['link_click'] ?></div>
        </div>
    </div>

    <h2>Последние события</h2>
    <table class="admin-table">
        <thead>
        <tr>
            <th>ID</th>
            <th>Тип</th>
            <th>Страница</th>
            <th>Цель</th>
            <th>Текст</th>
            <th>IP</th>
            <th>Дата</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($events as $event): ?>
            <tr>
                <td><?= (int)$event['id'] ?></td>
                <td><?= htmlspecialchars((string)$event['event_type'], ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                    <?php if (!empty($event['page_url'])): ?>
                        <a href="<?= htmlspecialchars((string)$event['page_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank">страница</a>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if (!empty($event['target_url'])): ?>
                        <a href="<?= htmlspecialchars((string)$event['target_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank">ссылка</a>
                    <?php endif; ?>
                </td>
                <td><?= htmlspecialchars((string)$event['link_text'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$event['ip'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$event['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    include __DIR__ . '/templates/footer.php';
}

/**
 * Массовый поиск/замена по файлам сайта.
 * Возвращает количество заменённых вхождений.
 */
function admin_search_and_replace_in_site(string $search, string $replace): int
{
    $countTotal = 0;

    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(SITE_ROOT, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );

    foreach ($it as $file) {
        /** @var SplFileInfo $file */
        if ($file->isDir()) {
            continue;
        }

        $path = $file->getPathname();

        // Не лезем в админку
        if (strpos($path, DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR) !== false) {
            continue;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['html', 'htm', 'php', 'txt', 'js', 'css'], true)) {
            continue;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            continue;
        }

        $newContents = str_replace($search, $replace, $contents, $count);
        if ($count > 0) {
            file_put_contents($path, $newContents);
            $countTotal += $count;
        }
    }

    return $countTotal;
}
