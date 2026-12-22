<?php
declare(strict_types=1);
// One-time installer: creates config.php + imports schema + first admin.
// Locked automatically once config.php exists. Delete install/ after use.
$root = dirname(__DIR__);
if (is_file($root . '/config.php')) { http_response_code(403); exit('Already installed (config.php exists). Delete the install/ folder.'); }
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        foreach (['pdo_mysql','mbstring','json'] as $ext) if (!extension_loaded($ext)) throw new RuntimeException("Missing PHP extension: $ext");
        if (version_compare(PHP_VERSION, '8.1', '<')) throw new RuntimeException('PHP 8.1+ required (8.3 recommended).');
        $cfg = ['host'=>$_POST['host']??'localhost','port'=>(int)($_POST['port']??3306),'dbname'=>$_POST['dbname']??'',
                'username'=>$_POST['username']??'','password'=>$_POST['password']??''];
        $adminEmail = strtolower(trim($_POST['admin_email']??'')); $adminPass = $_POST['admin_password']??'';
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 10) throw new RuntimeException('Admin email + password (10+ chars) required.');
        $pdo = new PDO("mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['dbname']};charset=utf8mb4",
            $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        foreach (array_filter(array_map('trim', explode(";\n", file_get_contents($root.'/database/schema.sql')))) as $stmt) {
            if (!str_starts_with($stmt, '--')) $pdo->exec($stmt);
        }
        $pdo->prepare("INSERT INTO users(name,email,pass_hash,role) VALUES(?,?,?,'admin')")
            ->execute([trim($_POST['admin_name']??'Admin'), $adminEmail, password_hash($adminPass, PASSWORD_DEFAULT)]);
        $out = "<?php\nreturn " . var_export(['driver'=>'mysql'] + $cfg + ['demo'=>false], true) . ";\n";
        if (file_put_contents($root.'/config.php', $out) === false) throw new RuntimeException('Cannot write config.php — check permissions.');
        $msg = 'Installed. Now DELETE the install/ folder, then open the app and log in as admin.';
    } catch (Throwable $e) { $msg = 'Error: ' . $e->getMessage(); }
}
?><!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Install</title>
<link rel="stylesheet" href="../public/assets/style.css"></head><body><main>
<h1>Install Invoice &amp; GST Billing</h1>
<p>PHP <?= PHP_VERSION ?> · pdo_mysql: <?= extension_loaded('pdo_mysql') ? 'yes' : 'NO' ?></p>
<?php if ($msg) echo '<p class="flash">' . htmlspecialchars($msg) . '</p>'; ?>
<form method="post" class="form">
<label>DB host<input name="host" value="localhost" required></label>
<label>DB port<input name="port" type="number" value="3306" required></label>
<label>DB name<input name="dbname" required></label>
<label>DB user<input name="username" required></label>
<label>DB password<input name="password" type="password"></label>
<label>Admin name<input name="admin_name" required></label>
<label>Admin email<input name="admin_email" type="email" required></label>
<label>Admin password (10+ chars)<input name="admin_password" type="password" required></label>
<button class="btn">Install</button></form>
<p class="muted">Never re-runs over an existing config.php; never wipes data.</p>
</main></body></html>
