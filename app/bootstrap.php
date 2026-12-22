<?php
declare(strict_types=1);
require_once __DIR__ . '/Gst.php';

define('APP_ROOT', dirname(__DIR__));
$GLOBALS['CONFIG'] = is_file(APP_ROOT . '/config.php')
    ? require APP_ROOT . '/config.php'
    : ['driver' => 'sqlite', 'sqlite_path' => APP_ROOT . '/storage/demo.sqlite', 'demo' => true];
define('IS_DEMO', !empty($GLOBALS['CONFIG']['demo']));

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = $GLOBALS['CONFIG'];
    if (($c['driver'] ?? 'sqlite') === 'mysql') {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $c['host'] ?? 'localhost', $c['port'] ?? 3306, $c['dbname'] ?? '');
        $pdo = new PDO($dsn, $c['username'] ?? '', $c['password'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } else {
        // DEMO ONLY fallback (labeled in UI). Production = MySQL via config.php.
        $path = $c['sqlite_path'] ?? (APP_ROOT . '/storage/demo.sqlite');
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0775, true);
        $fresh = !is_file($path);
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        migrateSqlite($pdo);
        if ($fresh) seedDemo($pdo);
    }
    return $pdo;
}

function migrateSqlite(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,email TEXT NOT NULL UNIQUE,pass_hash TEXT NOT NULL,role TEXT NOT NULL DEFAULT 'user',active INTEGER NOT NULL DEFAULT 1,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS settings(user_id INTEGER PRIMARY KEY,business_name TEXT NOT NULL DEFAULT '',gstin TEXT NOT NULL DEFAULT '',state_code TEXT NOT NULL DEFAULT '27',address TEXT NOT NULL DEFAULT '',invoice_prefix TEXT NOT NULL DEFAULT 'INV',estimate_prefix TEXT NOT NULL DEFAULT 'EST',credit_prefix TEXT NOT NULL DEFAULT 'CN',terms TEXT NOT NULL DEFAULT '');
CREATE TABLE IF NOT EXISTS customers(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,name TEXT NOT NULL,email TEXT NOT NULL DEFAULT '',phone TEXT NOT NULL DEFAULT '',gstin TEXT NOT NULL DEFAULT '',state_code TEXT NOT NULL DEFAULT '27',address TEXT NOT NULL DEFAULT '',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS products(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,name TEXT NOT NULL,hsn TEXT NOT NULL DEFAULT '',unit TEXT NOT NULL DEFAULT 'pcs',price_paise INTEGER NOT NULL DEFAULT 0,tax_rate_bp INTEGER NOT NULL DEFAULT 1800,includes_tax INTEGER NOT NULL DEFAULT 0,active INTEGER NOT NULL DEFAULT 1);
CREATE TABLE IF NOT EXISTS tax_rates(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,name TEXT NOT NULL,rate_bp INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS sequences(user_id INTEGER NOT NULL,kind TEXT NOT NULL,yr INTEGER NOT NULL,next_no INTEGER NOT NULL,PRIMARY KEY(user_id,kind,yr));
CREATE TABLE IF NOT EXISTS estimates(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,customer_id INTEGER NOT NULL,number TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'draft',issue_date TEXT NOT NULL,valid_until TEXT NOT NULL DEFAULT '',place_of_supply TEXT NOT NULL,seller_state TEXT NOT NULL,taxable_paise INTEGER NOT NULL,cgst_paise INTEGER NOT NULL,sgst_paise INTEGER NOT NULL,igst_paise INTEGER NOT NULL,round_off_paise INTEGER NOT NULL,payable_paise INTEGER NOT NULL,notes TEXT NOT NULL DEFAULT '',converted_invoice_id INTEGER,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(user_id,number));
CREATE TABLE IF NOT EXISTS estimate_items(id INTEGER PRIMARY KEY AUTOINCREMENT,estimate_id INTEGER NOT NULL,description TEXT NOT NULL,hsn TEXT NOT NULL DEFAULT '',qty_milli INTEGER NOT NULL,unit_price_paise INTEGER NOT NULL,discount_bp INTEGER NOT NULL DEFAULT 0,tax_rate_bp INTEGER NOT NULL,includes_tax INTEGER NOT NULL DEFAULT 0,taxable_paise INTEGER NOT NULL,cgst_paise INTEGER NOT NULL,sgst_paise INTEGER NOT NULL,igst_paise INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS invoices(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,customer_id INTEGER NOT NULL,number TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'issued',issue_date TEXT NOT NULL,due_date TEXT NOT NULL DEFAULT '',place_of_supply TEXT NOT NULL,seller_state TEXT NOT NULL,taxable_paise INTEGER NOT NULL,cgst_paise INTEGER NOT NULL,sgst_paise INTEGER NOT NULL,igst_paise INTEGER NOT NULL,round_off_paise INTEGER NOT NULL,payable_paise INTEGER NOT NULL,notes TEXT NOT NULL DEFAULT '',estimate_id INTEGER,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(user_id,number));
CREATE TABLE IF NOT EXISTS invoice_items(id INTEGER PRIMARY KEY AUTOINCREMENT,invoice_id INTEGER NOT NULL,description TEXT NOT NULL,hsn TEXT NOT NULL DEFAULT '',qty_milli INTEGER NOT NULL,unit_price_paise INTEGER NOT NULL,discount_bp INTEGER NOT NULL DEFAULT 0,tax_rate_bp INTEGER NOT NULL,includes_tax INTEGER NOT NULL DEFAULT 0,taxable_paise INTEGER NOT NULL,cgst_paise INTEGER NOT NULL,sgst_paise INTEGER NOT NULL,igst_paise INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS payments(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,invoice_id INTEGER NOT NULL,amount_paise INTEGER NOT NULL,paid_on TEXT NOT NULL,method TEXT NOT NULL DEFAULT 'Bank transfer',reference TEXT NOT NULL DEFAULT '',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS credit_notes(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL,invoice_id INTEGER NOT NULL,number TEXT NOT NULL,reason TEXT NOT NULL,taxable_paise INTEGER NOT NULL,cgst_paise INTEGER NOT NULL,sgst_paise INTEGER NOT NULL,igst_paise INTEGER NOT NULL,total_paise INTEGER NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(user_id,number));
CREATE TABLE IF NOT EXISTS audit_logs(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER,action TEXT NOT NULL,entity TEXT NOT NULL DEFAULT '',entity_id INTEGER,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE INDEX IF NOT EXISTS idx_cust_user ON customers(user_id);
CREATE INDEX IF NOT EXISTS idx_inv_user ON invoices(user_id,status,issue_date);
CREATE INDEX IF NOT EXISTS idx_pay_inv ON payments(invoice_id);
SQL);
}

function seedDemo(PDO $pdo): void
{
    // Fictional demo data only. No real business/GSTIN.
    $hash = password_hash('Demo@12345', PASSWORD_DEFAULT);
    $ins = $pdo->prepare('INSERT INTO users(name,email,pass_hash,role) VALUES(?,?,?,?)');
    $ins->execute(['Demo Admin', 'admin@demo.local', $hash, 'admin']);
    $ins->execute(['Demo Seller', 'demo@demo.local', $hash, 'user']);
    $uid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO settings(user_id,business_name,gstin,state_code,address,terms) VALUES(?,?,?,?,?,?)')
        ->execute([$uid, 'Sample Traders (Demo)', '27ABCDE1234F1Z5', '27', 'Demo address, Pune, Maharashtra', 'Payment due within 15 days. (Sample terms)']);
    $c = $pdo->prepare('INSERT INTO customers(user_id,name,email,phone,gstin,state_code,address) VALUES(?,?,?,?,?,?,?)');
    $c->execute([$uid, 'Sample Customer Maharashtra', 'buyer-mh@example.com', '9000000001', '27PQRSX6789K1Z2', '27', 'Demo address, Mumbai']);
    $mh = (int)$pdo->lastInsertId();
    $c->execute([$uid, 'Sample Customer Karnataka', 'buyer-ka@example.com', '9000000002', '29LMNOP3456Q1Z8', '29', 'Demo address, Bengaluru']);
    $p = $pdo->prepare('INSERT INTO products(user_id,name,hsn,unit,price_paise,tax_rate_bp,includes_tax) VALUES(?,?,?,?,?,?,?)');
    $p->execute([$uid, 'Sample Consulting Service', '998313', 'hour', 150000, 1800, 0]);
    $p->execute([$uid, 'Sample Widget', '847130', 'pcs', 499900, 1800, 1]);
    foreach ([['GST 0%',0],['GST 5%',500],['GST 12%',1200],['GST 18%',1800],['GST 28%',2800]] as $t) {
        $pdo->prepare('INSERT INTO tax_rates(user_id,name,rate_bp) VALUES(?,?,?)')->execute([$uid, $t[0], $t[1]]);
    }
    // One sample issued invoice (intra-state) via the real calc engine.
    $calc = Gst::document([['qty_milli'=>2000,'unit_price_paise'=>150000,'discount_bp'=>0,'tax_rate_bp'=>1800,'includes_tax'=>0]], '27', '27');
    $pdo->prepare('INSERT INTO invoices(user_id,customer_id,number,status,issue_date,due_date,place_of_supply,seller_state,taxable_paise,cgst_paise,sgst_paise,igst_paise,round_off_paise,payable_paise,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$uid,$mh,'INV-'.date('Y').'-0001','issued',date('Y-m-d'),date('Y-m-d',strtotime('+15 days')),'27','27',
                   $calc['taxable'],$calc['cgst'],$calc['sgst'],$calc['igst'],$calc['round_off'],$calc['payable'],'Sample demo invoice']);
    $iid = (int)$pdo->lastInsertId();
    $l = $calc['lines'][0];
    $pdo->prepare('INSERT INTO invoice_items(invoice_id,description,hsn,qty_milli,unit_price_paise,tax_rate_bp,taxable_paise,cgst_paise,sgst_paise,igst_paise) VALUES(?,?,?,?,?,?,?,?,?,?)')
        ->execute([$iid,'Sample Consulting Service','998313',2000,150000,1800,$l['taxable'],$l['cgst'],$l['sgst'],$l['igst']]);
    $pdo->prepare('INSERT INTO sequences(user_id,kind,yr,next_no) VALUES(?,?,?,?)')->execute([$uid,'INV',(int)date('Y'),2]);
}

// ---------- session / helpers ----------
function startSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax',
        'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { startSession(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrfField(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function checkCsrf(): void
{
    startSession();
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('CSRF token mismatch. Go back and retry.'); }
}
function flash(string $msg, string $type = 'ok'): void { startSession(); $_SESSION['flash'][] = [$type, $msg]; }
function currentUser(): ?array
{
    startSession();
    if (empty($_SESSION['uid'])) return null;
    $st = db()->prepare('SELECT * FROM users WHERE id=? AND active=1');
    $st->execute([$_SESSION['uid']]);
    return $st->fetch() ?: null;
}
function requireUser(): array
{
    $u = currentUser();
    if (!$u) { header('Location: ?r=login'); exit; }
    return $u;
}
function audit(?int $uid, string $action, string $entity = '', ?int $eid = null): void
{
    try { db()->prepare('INSERT INTO audit_logs(user_id,action,entity,entity_id) VALUES(?,?,?,?)')->execute([$uid,$action,$entity,$eid]); } catch (Throwable) {}
}
function settings(int $uid): array
{
    $st = db()->prepare('SELECT * FROM settings WHERE user_id=?'); $st->execute([$uid]);
    $s = $st->fetch();
    if (!$s) {
        db()->prepare('INSERT INTO settings(user_id) VALUES(?)')->execute([$uid]);
        $st->execute([$uid]); $s = $st->fetch();
    }
    return $s;
}
/** Allocate next document number inside caller's transaction. Unique constraint is the backstop. */
function nextNumber(int $uid, string $prefix): string
{
    $yr = (int)date('Y'); $pdo = db();
    $st = $pdo->prepare('SELECT next_no FROM sequences WHERE user_id=? AND kind=? AND yr=?');
    $st->execute([$uid, $prefix, $yr]);
    $n = $st->fetchColumn();
    if ($n === false) {
        $pdo->prepare('INSERT INTO sequences(user_id,kind,yr,next_no) VALUES(?,?,?,2)')->execute([$uid,$prefix,$yr]);
        $n = 1;
    } else {
        $pdo->prepare('UPDATE sequences SET next_no=next_no+1 WHERE user_id=? AND kind=? AND yr=?')->execute([$uid,$prefix,$yr]);
    }
    return sprintf('%s-%d-%04d', $prefix, $yr, (int)$n);
}
function invoicePaid(int $invoiceId): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(amount_paise),0) FROM payments WHERE invoice_id=?');
    $st->execute([$invoiceId]); return (int)$st->fetchColumn();
}
function invoiceCredited(int $invoiceId): int
{
    $st = db()->prepare('SELECT COALESCE(SUM(total_paise),0) FROM credit_notes WHERE invoice_id=?');
    $st->execute([$invoiceId]); return (int)$st->fetchColumn();
}
/** Derived display status (stored status is draft/issued/cancelled). */
function invoiceStatus(array $inv): string
{
    if ($inv['status'] !== 'issued') return $inv['status'];
    $bal = (int)$inv['payable_paise'] - invoicePaid((int)$inv['id']) - invoiceCredited((int)$inv['id']);
    if ($bal <= 0) return 'paid';
    if (invoicePaid((int)$inv['id']) > 0) return 'partially_paid';
    if (!empty($inv['due_date']) && $inv['due_date'] < date('Y-m-d')) return 'overdue';
    return 'issued';
}
function pagination(int $total, int $page, int $per, string $base): string
{
    $pages = max(1, (int)ceil($total / $per)); $h = '<nav class="pager" aria-label="Pagination">';
    for ($i = 1; $i <= $pages; $i++) {
        $h .= $i === $page ? "<strong>$i</strong>" : '<a href="' . e($base . '&page=' . $i) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}
