<?php
require 'db.php';

$message = '';
$mode = $_GET['mode'] ?? 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action   = $_POST['action'];
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $role     = $_POST['role'] ?? 'user';

    if ($username === '' || $password === '') {
        $message = 'Заполните все поля!';
    } elseif (preg_match('/\d/', $username)) {
        $message = 'Имя не должно содержать цифры!';
    } elseif ($action === 'register') {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $message = 'Имя уже занято.';
        } else {
            $pdo->prepare('INSERT INTO users (username, password, role) VALUES (?, ?, ?)')
                ->execute([$username, $password, in_array($role, ['user','admin']) ? $role : 'user']);
            $message = 'Готово! Войдите.';
        }
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $u = $stmt->fetch();

        if ($u && $u['password'] === $password) {
            $_SESSION['user_id']  = $u['id'];
            $_SESSION['username'] = $u['username'];
            $_SESSION['role']     = $u['role'];
            header('Location: index.php');
            exit;
        }
        $message = 'Неверное имя или пароль.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add']) && ($_SESSION['role'] ?? '') === 'admin') {
    $title = trim($_POST['title'] ?? '');
    $desc  = trim($_POST['description'] ?? '');
    if ($title === '' || $desc === '') {
        $message = 'Заполните все поля!';
    } elseif (preg_match('/\d/', $title)) {
        $message = 'В заголовке не должно быть цифр!';
    } else {
        $pdo->prepare('INSERT INTO projects (title, description) VALUES (?, ?)')
            ->execute([$title, $desc]);
        $projectId = $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO user_projects (user_id, project_id) VALUES (?, ?)')
            ->execute([$_SESSION['user_id'], $projectId]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['take']) && !empty($_SESSION['user_id'])) {
    $pid = (int)$_POST['take'];
    $chk = $pdo->prepare('SELECT 1 FROM user_projects WHERE user_id = ? AND project_id = ?');
    $chk->execute([$_SESSION['user_id'], $pid]);
    if (!$chk->fetch()) {
        $pdo->prepare('INSERT INTO user_projects (user_id, project_id) VALUES (?, ?)')
            ->execute([$_SESSION['user_id'], $pid]);
    }
}

$logged  = !empty($_SESSION['user_id']);
$isAdmin = ($_SESSION['role'] ?? '') === 'admin';

$projects = $pdo->query('
    SELECT p.id, p.title, p.description, p.created_at,
           GROUP_CONCAT(u.username SEPARATOR ", ") AS owners
    FROM projects p
    LEFT JOIN user_projects up ON up.project_id = p.id
    LEFT JOIN users u          ON u.id = up.user_id
    GROUP BY p.id
    ORDER BY p.id DESC
')->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><title>Приложение</title></head>
<body>

<?php if (!$logged): ?>
    <h2>Вход / Регистрация</h2>
    <?php if ($message): ?><p><?= htmlspecialchars($message) ?></p><?php endif; ?>

    <form method="post">
        <table>
            <tr><td>Имя:</td><td><input type="text" name="username"></td></tr>
            <tr><td>Пароль:</td><td><input type="password" name="password"></td></tr>
            <tr><td>Роль:</td><td>
                <select name="role">
                    <option value="user">Пользователь</option>
                    <option value="admin">Администратор</option>
                </select>
            </td></tr>
            <tr><td></td><td>
                <button name="action" value="login">Войти</button>
                <button name="action" value="register">Зарегистрироваться</button>
            </td></tr>
        </table>
    </form>

<?php else: ?>
    <p>
        <?= htmlspecialchars($_SESSION['username'] ?? '') ?>
        (<?= htmlspecialchars($_SESSION['role'] ?? '') ?>)
        — <a href="logout.php">Выйти</a>
    </p>

    <?php if ($message): ?><p><?= htmlspecialchars($message) ?></p><?php endif; ?>

    <?php if ($isAdmin): ?>
        <h3>Добавить проект</h3>
        <form method="post">
            <table>
                <tr><td>Заголовок:</td><td><input type="text" name="title"></td></tr>
                <tr><td>Описание:</td><td><textarea name="description" rows="3"></textarea></td></tr>
                <tr><td></td><td><button name="add" value="1">Добавить</button></td></tr>
            </table>
        </form>
    <?php endif; ?>

    <h3>Проекты</h3>
    <table border="1" cellpadding="5">
        <tr>
            <th>ID</th><th>Заголовок</th><th>Описание</th><th>Дата</th>
            <th>Владельцы</th><th>Действие</th>
        </tr>
        <?php foreach ($projects as $p): ?>
            <tr>
                <td><?= $p['id'] ?></td>
                <td><?= htmlspecialchars($p['title']) ?></td>
                <td><?= htmlspecialchars($p['description']) ?></td>
                <td><?= $p['created_at'] ?></td>
                <td><?= htmlspecialchars($p['owners'] ?? '—') ?></td>
                <td>
                    <form method="post">
                        <button name="take" value="<?= $p['id'] ?>">Взять себе</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

</body>
</html>