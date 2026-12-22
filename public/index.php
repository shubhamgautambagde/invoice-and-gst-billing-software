<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
startSession();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
$r = $_GET['r'] ?? 'home';
$pdo = db();

function layout(string $title, string $body, ?array $user = null): void
{
    $flash = '';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) $flash .= '<p class="flash ' . e($t) . '">' . e($m) . '</p>';
    $_SESSION['flash'] = [];
    $nav = $user
        ? '<a href="?r=dashboard">Dashboard</a><a href="?r=customers">Customers</a><a href="?r=products">Products</a>'
          . '<a href="?r=estimates">Estimates</a><a href="?r=invoices">Invoices</a><a href="?r=reports">Tax Reports</a>'
          . '<a href="?r=settings">Settings</a>' . ($user['role'] === 'admin' ? '<a href="?r=admin">Admin</a>' : '')
          . '<form method="post" action="?r=logout" class="inline">' . csrfField() . '<button class="linkbtn">Logout (' . e($user['name']) . ')</button></form>'
        : '<a href="?r=home">Home</a><a href="?r=login">Login</a><a href="?r=register">Register</a>';
    $demo = IS_DEMO ? '<p class="demobar">DEMO MODE — SQLite demo database with fictional sample data. Production uses MySQL (see README). GST portal / e-invoice IRN / e-way bill / payment gateway / email-SMS are <strong>not connected</strong>.</p>' : '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="' . ($user ? 'noindex' : 'index') . '"><title>' . e($title) . ' · Invoice &amp; GST Billing</title>'
        . '<meta name="description" content="Create GST invoices, estimates, credit notes and tax summaries for Indian businesses.">'
        . '<link rel="stylesheet" href="assets/style.css"></head><body>'
        . '<header><a class="brand" href="?r=home">🧾 Invoice &amp; GST Billing</a><nav>' . $nav . '</nav></header>'
        . $demo . '<main>' . $flash . $body . '</main>'
        . '<footer>Original Core PHP app. Not connected to GST portal/e-invoicing — exports are for your accountant/CA review, not filing.</footer>'
        . '<script src="assets/app.js" defer></script></body></html>';
}
function err(string $m): void { flash($m, 'err'); }
function go(string $route): void { header('Location: ?r=' . $route); exit; }
function stateOptions(string $sel): string
{
    $h = '';
    foreach (Gst::STATES as $code => $name) $h .= '<option value="' . $code . '"' . ($code === $sel ? ' selected' : '') . '>' . $code . ' — ' . e($name) . '</option>';
    return $h;
}
function parseItems(): array
{
    $items = [];
    $n = count($_POST['description'] ?? []);
    for ($i = 0; $i < $n; $i++) {
        $desc = trim($_POST['description'][$i] ?? '');
        if ($desc === '') continue;
        $qty = (float)($_POST['qty'][$i] ?? 0);
        if ($qty <= 0) throw new InvalidArgumentException('Quantity must be > 0 for "' . $desc . '"');
        $items[] = [
            'description' => $desc, 'hsn' => trim($_POST['hsn'][$i] ?? ''),
            'qty_milli' => (int)round($qty * 1000),
            'unit_price_paise' => Gst::rupeesToPaise((string)($_POST['price'][$i] ?? '0')),
            'discount_bp' => (int)round((float)($_POST['discount'][$i] ?? 0) * 100),
            'tax_rate_bp' => (int)round((float)($_POST['tax_rate'][$i] ?? 18) * 100),
            'includes_tax' => (($_POST['includes_tax'][$i] ?? '0') === '1') ? 1 : 0,
        ];
    }
    if (!$items) throw new InvalidArgumentException('Add at least one line item.');
    return $items;
}
function itemsForm(array $products, array $prefill = []): string
{
    $opts = '<option value="">— pick product (optional) —</option>';
    foreach ($products as $p) {
        $opts .= '<option value="' . (int)$p['id'] . '" data-name="' . e($p['name']) . '" data-hsn="' . e($p['hsn'])
            . '" data-price="' . number_format($p['price_paise'] / 100, 2, '.', '') . '" data-tax="' . ($p['tax_rate_bp'] / 100)
            . '" data-inc="' . (int)$p['includes_tax'] . '">' . e($p['name']) . ' (HSN ' . e($p['hsn']) . ', ' . ($p['tax_rate_bp'] / 100) . '%)</option>';
    }
    $rows = '';
    $lines = $prefill ?: [['description'=>'','hsn'=>'','qty_milli'=>1000,'unit_price_paise'=>0,'discount_bp'=>0,'tax_rate_bp'=>1800,'includes_tax'=>0]];
    foreach ($lines as $l) {
        $rows .= '<tr class="itemrow"><td><input name="description[]" required value="' . e($l['description']) . '" aria-label="Description"></td>'
            . '<td><input name="hsn[]" value="' . e($l['hsn']) . '" size="8" aria-label="HSN/SAC"></td>'
            . '<td><input name="qty[]" type="number" step="0.001" min="0.001" required value="' . ($l['qty_milli'] / 1000) . '" aria-label="Quantity"></td>'
            . '<td><input name="price[]" type="number" step="0.01" min="0" required value="' . number_format($l['unit_price_paise'] / 100, 2, '.', '') . '" aria-label="Unit price rupees"></td>'
            . '<td><input name="discount[]" type="number" step="0.01" min="0" max="100" value="' . ($l['discount_bp'] / 100) . '" aria-label="Discount percent"></td>'
            . '<td><input name="tax_rate[]" type="number" step="0.01" min="0" max="100" required value="' . ($l['tax_rate_bp'] / 100) . '" aria-label="GST percent"></td>'
            . '<td><select name="includes_tax[]" aria-label="Price includes tax"><option value="0"' . (!$l['includes_tax'] ? ' selected' : '') . '>Excl. tax</option><option value="1"' . ($l['includes_tax'] ? ' selected' : '') . '>Incl. tax</option></select></td>'
            . '<td class="linetotal">—</td><td><button type="button" class="delrow" aria-label="Remove line">×</button></td></tr>';
    }
    return '<label>Fill first line from catalog <select id="productpick">' . $opts . '</select></label>'
        . '<div class="scroll"><table id="items"><thead><tr><th>Description*</th><th>HSN/SAC</th><th>Qty</th><th>Unit price ₹</th><th>Disc %</th><th>GST %</th><th>Tax mode</th><th>Line total</th><th></th></tr></thead><tbody>'
        . $rows . '</tbody></table></div><button type="button" id="addrow">+ Add line</button>'
        . '<p id="livecalc" class="muted" aria-live="polite"></p>'
        . '<p class="muted">Same state as seller → CGST+SGST (half each). Different place of supply → IGST. Server recalculates in paise; browser preview is indicative.</p>';
}
function ownCustomer(int $uid, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM customers WHERE id=? AND user_id=?'); $st->execute([$id, $uid]);
    return $st->fetch() ?: null;
}
function createDocument(int $uid, string $kind, int $customerId, array $items, string $issue, string $dueOrValid, string $pos, string $notes, string $status = 'issued', ?int $estimateId = null): int
{
    $pdo = db(); $set = settings($uid);
    $calc = Gst::document($items, $set['state_code'], $pos);
    $dueOrValid = $dueOrValid !== '' ? $dueOrValid : null; // MySQL DATE: '' is invalid
    $prefix = $kind === 'invoice' ? $set['invoice_prefix'] : $set['estimate_prefix'];
    $pdo->beginTransaction();
    try {
        $number = nextNumber($uid, $prefix);
        if ($kind === 'invoice') {
            $pdo->prepare('INSERT INTO invoices(user_id,customer_id,number,status,issue_date,due_date,place_of_supply,seller_state,taxable_paise,cgst_paise,sgst_paise,igst_paise,round_off_paise,payable_paise,notes,estimate_id) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$uid,$customerId,$number,$status,$issue,$dueOrValid,$pos,$set['state_code'],$calc['taxable'],$calc['cgst'],$calc['sgst'],$calc['igst'],$calc['round_off'],$calc['payable'],$notes,$estimateId]);
        } else {
            $pdo->prepare('INSERT INTO estimates(user_id,customer_id,number,status,issue_date,valid_until,place_of_supply,seller_state,taxable_paise,cgst_paise,sgst_paise,igst_paise,round_off_paise,payable_paise,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$uid,$customerId,$number,$status,$issue,$dueOrValid,$pos,$set['state_code'],$calc['taxable'],$calc['cgst'],$calc['sgst'],$calc['igst'],$calc['round_off'],$calc['payable'],$notes]);
        }
        $id = (int)$pdo->lastInsertId();
        $table = $kind === 'invoice' ? 'invoice_items' : 'estimate_items';
        $fk = $kind === 'invoice' ? 'invoice_id' : 'estimate_id';
        $ins = $pdo->prepare("INSERT INTO $table($fk,description,hsn,qty_milli,unit_price_paise,discount_bp,tax_rate_bp,includes_tax,taxable_paise,cgst_paise,sgst_paise,igst_paise) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($items as $i => $it) {
            $l = $calc['lines'][$i];
            $ins->execute([$id,$it['description'],$it['hsn'],$it['qty_milli'],$it['unit_price_paise'],$it['discount_bp'],$it['tax_rate_bp'],$it['includes_tax'],$l['taxable'],$l['cgst'],$l['sgst'],$l['igst']]);
        }
        $pdo->commit();
    } catch (Throwable $ex) { $pdo->rollBack(); throw $ex; }
    audit($uid, 'create', $kind, $id);
    return $id;
}

// ---------------- public / auth ----------------
if ($r === 'home') {
    $u = currentUser();
    layout('Home', '<section class="hero"><h1>GST invoices without the spreadsheet headache</h1>'
        . '<p>Customers &amp; products with HSN/SAC, estimates that convert to invoices, CGST/SGST vs IGST decided by place of supply, payments, credit notes, printable invoices and period tax exports for your CA.</p>'
        . '<p><a class="btn" href="?r=register">Create account</a> <a class="btn alt" href="?r=login">Login</a></p></section>'
        . '<section class="grid"><div class="card"><h2>Correct GST math</h2><p>Integer-paise calculation, tax-inclusive &amp; exclusive pricing, line discounts, round-off to the nearest rupee.</p></div>'
        . '<div class="card"><h2>Quote → Invoice → Payment</h2><p>Convert an estimate in one click (original preserved), record part-payments, issue credit notes instead of editing issued invoices.</p></div>'
        . '<div class="card"><h2>Tax-ready exports</h2><p>Rate-wise CGST/SGST/IGST summary and invoice CSV for a period.</p></div></section>'
        . '<section class="card"><h2>Sample pricing (illustrative only — not real pricing)</h2><p>Free ₹0/month · Starter ₹999/month · Business ₹2,499/month. <em>Sample figures for demo; owner sets real plans.</em> No payment gateway is connected.</p></section>'
        . '<section class="card"><h2>FAQ</h2><p><strong>Does it file GSTR or generate IRN/e-way bills?</strong> No — GST portal, e-invoicing (IRN) and e-way bill are <strong>not connected</strong>. Nothing here fakes an IRN or a filing.</p>'
        . '<p><strong>Demo login?</strong> ' . (IS_DEMO ? 'demo@demo.local / Demo@12345 (fictional sample data).' : 'Register your own account.') . '</p></section>'
        . '<p class="muted">Privacy/Terms: placeholder pages for owner/legal review before public launch.</p>', $u);
    exit;
}
if ($r === 'register' || $r === 'login') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        $email = strtolower(trim($_POST['email'] ?? '')); $pass = $_POST['password'] ?? '';
        try {
            if ($r === 'register') {
                $name = trim($_POST['name'] ?? '');
                if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Valid name and email required.');
                if (strlen($pass) < 8) throw new InvalidArgumentException('Password must be at least 8 characters.');
                $pdo->prepare('INSERT INTO users(name,email,pass_hash) VALUES(?,?,?)')->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
                $uid = (int)$pdo->lastInsertId(); settings($uid);
                foreach ([['GST 0%',0],['GST 5%',500],['GST 12%',1200],['GST 18%',1800],['GST 28%',2800]] as $t)
                    $pdo->prepare('INSERT INTO tax_rates(user_id,name,rate_bp) VALUES(?,?,?)')->execute([$uid,$t[0],$t[1]]);
                audit($uid, 'register');
                flash('Account created. Set your business state/GSTIN in Settings before invoicing.');
            } else {
                // simple rate limit via session attempts
                $_SESSION['login_tries'] = ($_SESSION['login_tries'] ?? 0) + 1;
                if ($_SESSION['login_tries'] > 20) throw new InvalidArgumentException('Too many attempts. Try later.');
                $st = $pdo->prepare('SELECT * FROM users WHERE email=? AND active=1'); $st->execute([$email]);
                $user = $st->fetch();
                if (!$user || !password_verify($pass, $user['pass_hash'])) throw new InvalidArgumentException('Invalid email or password.');
                $uid = (int)$user['id']; $_SESSION['login_tries'] = 0; audit($uid, 'login');
            }
            session_regenerate_id(true); $_SESSION['uid'] = $uid; go('dashboard');
        } catch (Throwable $ex) { err($ex->getMessage()); go($r); }
    }
    $extra = $r === 'register' ? '<label>Your name<input name="name" required autocomplete="name"></label>' : '';
    layout(ucfirst($r), '<h1>' . ucfirst($r) . '</h1><form method="post" class="form">' . csrfField() . $extra
        . '<label>Email<input name="email" type="email" required autocomplete="email"></label>'
        . '<label>Password<input name="password" type="password" required autocomplete="' . ($r === 'register' ? 'new' : 'current') . '-password"></label>'
        . '<button class="btn">' . ucfirst($r) . '</button></form>'
        . (IS_DEMO && $r === 'login' ? '<p class="muted">Demo: demo@demo.local / Demo@12345 · Admin: admin@demo.local / Demo@12345 (sample only)</p>' : ''));
    exit;
}
if ($r === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf(); $_SESSION = []; session_destroy(); header('Location: ?r=home'); exit;
}

$user = requireUser(); $uid = (int)$user['id'];

// ---------------- dashboard / settings / admin ----------------
if ($r === 'dashboard') {
    $q = fn($sql) => (function() use ($sql, $uid) { $s = db()->prepare($sql); $s->execute([$uid]); return $s->fetchColumn(); })();
    $month = date('Y-m');
    $s = $pdo->prepare("SELECT COALESCE(SUM(payable_paise),0) FROM invoices WHERE user_id=? AND status='issued' AND substr(issue_date,1,7)=?");
    $s->execute([$uid, $month]); $monthSales = (int)$s->fetchColumn();
    $s = $pdo->prepare("SELECT COALESCE(SUM(cgst_paise+sgst_paise+igst_paise),0) FROM invoices WHERE user_id=? AND status='issued' AND substr(issue_date,1,7)=?");
    $s->execute([$uid, $month]); $monthTax = (int)$s->fetchColumn();
    $outstanding = 0;
    $s = $pdo->prepare("SELECT * FROM invoices WHERE user_id=? AND status='issued'"); $s->execute([$uid]);
    foreach ($s->fetchAll() as $inv) $outstanding += max(0, (int)$inv['payable_paise'] - invoicePaid((int)$inv['id']) - invoiceCredited((int)$inv['id']));
    $body = '<h1>Dashboard</h1><section class="grid">'
        . '<div class="card stat"><span>' . Gst::fmt($monthSales) . '</span>Sales this month (issued)</div>'
        . '<div class="card stat"><span>' . Gst::fmt($monthTax) . '</span>GST collected this month</div>'
        . '<div class="card stat"><span>' . Gst::fmt($outstanding) . '</span>Outstanding balance</div>'
        . '<div class="card stat"><span>' . (int)$q('SELECT COUNT(*) FROM customers WHERE user_id=?') . '</span>Customers</div>'
        . '<div class="card stat"><span>' . (int)$q('SELECT COUNT(*) FROM invoices WHERE user_id=?') . '</span>Invoices</div>'
        . '<div class="card stat"><span>' . (int)$q("SELECT COUNT(*) FROM estimates WHERE user_id=? AND status='draft'") . '</span>Open estimates</div></section>'
        . '<p><a class="btn" href="?r=invoice_new">+ New invoice</a> <a class="btn alt" href="?r=estimate_new">+ New estimate</a></p>';
    layout('Dashboard', $body, $user); exit;
}
if ($r === 'settings') {
    $set = settings($uid);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        try {
            $gstin = strtoupper(trim($_POST['gstin'] ?? ''));
            if ($e = Gst::gstinError($gstin)) throw new InvalidArgumentException($e);
            $state = $_POST['state_code'] ?? '27';
            if (!isset(Gst::STATES[$state])) throw new InvalidArgumentException('Invalid state.');
            if ($gstin !== '' && substr($gstin, 0, 2) !== $state) throw new InvalidArgumentException('GSTIN state code does not match selected state.');
            $prefix = fn($k, $d) => preg_match('/^[A-Za-z]{1,8}$/', trim($_POST[$k] ?? '')) ? strtoupper(trim($_POST[$k])) : $d;
            $pdo->prepare('UPDATE settings SET business_name=?,gstin=?,state_code=?,address=?,invoice_prefix=?,estimate_prefix=?,credit_prefix=?,terms=? WHERE user_id=?')
                ->execute([trim($_POST['business_name'] ?? ''), $gstin, $state, trim($_POST['address'] ?? ''),
                           $prefix('invoice_prefix','INV'), $prefix('estimate_prefix','EST'), $prefix('credit_prefix','CN'),
                           trim($_POST['terms'] ?? ''), $uid]);
            audit($uid, 'settings_update'); flash('Settings saved.');
        } catch (Throwable $ex) { err($ex->getMessage()); }
        go('settings');
    }
    // tax rates mini-CRUD
    $trs = $pdo->prepare('SELECT * FROM tax_rates WHERE user_id=? ORDER BY rate_bp'); $trs->execute([$uid]);
    $trHtml = '';
    foreach ($trs->fetchAll() as $t) $trHtml .= '<li>' . e($t['name']) . ' — ' . ($t['rate_bp'] / 100) . '%</li>';
    layout('Settings', '<h1>Business settings</h1><form method="post" class="form">' . csrfField()
        . '<label>Business name<input name="business_name" value="' . e($set['business_name']) . '"></label>'
        . '<label>Your GSTIN (format-checked only, not portal-verified)<input name="gstin" value="' . e($set['gstin']) . '" maxlength="15" placeholder="27ABCDE1234F1Z5"></label>'
        . '<label>Your state (seller state decides CGST/SGST vs IGST)<select name="state_code">' . stateOptions($set['state_code']) . '</select></label>'
        . '<label>Address<textarea name="address">' . e($set['address']) . '</textarea></label>'
        . '<label>Invoice prefix<input name="invoice_prefix" value="' . e($set['invoice_prefix']) . '"></label>'
        . '<label>Estimate prefix<input name="estimate_prefix" value="' . e($set['estimate_prefix']) . '"></label>'
        . '<label>Credit-note prefix<input name="credit_prefix" value="' . e($set['credit_prefix']) . '"></label>'
        . '<label>Invoice terms<textarea name="terms">' . e($set['terms']) . '</textarea></label>'
        . '<button class="btn">Save</button></form>'
        . '<section class="card"><h2>Configured tax rates</h2><ul>' . $trHtml . '</ul>'
        . '<form method="post" action="?r=tax_rate_add" class="inline-form">' . csrfField()
        . '<input name="name" required placeholder="GST 18%" aria-label="Rate name"><input name="rate" type="number" step="0.01" min="0" max="100" required placeholder="18" aria-label="Rate percent"><button>Add rate</button></form>'
        . '<p class="muted">Rates are also editable per product/line. Integrations: GST portal/e-invoice IRN/e-way bill, payment gateway, email/SMS — <strong>not connected</strong>.</p></section>', $user);
    exit;
}
if ($r === 'tax_rate_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $pdo->prepare('INSERT INTO tax_rates(user_id,name,rate_bp) VALUES(?,?,?)')
        ->execute([$uid, trim($_POST['name'] ?? 'GST'), (int)round((float)($_POST['rate'] ?? 0) * 100)]);
    flash('Tax rate added.'); go('settings');
}
if ($r === 'admin') {
    if ($user['role'] !== 'admin') { http_response_code(403); layout('Forbidden', '<h1>403</h1><p>Admin only.</p>', $user); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf(); $target = (int)($_POST['user_id'] ?? 0);
        if ($target !== $uid) {
            $pdo->prepare('UPDATE users SET active=1-active WHERE id=?')->execute([$target]);
            audit($uid, 'admin_toggle_user', 'user', $target); flash('User active flag toggled.');
        }
        go('admin');
    }
    $rows = '';
    foreach ($pdo->query('SELECT u.*,(SELECT COUNT(*) FROM invoices i WHERE i.user_id=u.id) inv FROM users u ORDER BY u.id')->fetchAll() as $u2) {
        $rows .= '<tr><td>' . (int)$u2['id'] . '</td><td>' . e($u2['name']) . '</td><td>' . e($u2['email']) . '</td><td>' . e($u2['role'])
            . '</td><td>' . (int)$u2['inv'] . '</td><td>' . ($u2['active'] ? 'active' : 'disabled') . '</td>'
            . '<td><form method="post" class="inline">' . csrfField() . '<input type="hidden" name="user_id" value="' . (int)$u2['id'] . '"><button>Toggle active</button></form></td></tr>';
    }
    $logs = '';
    foreach ($pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 30')->fetchAll() as $l)
        $logs .= '<li>' . e($l['created_at']) . ' · user ' . e($l['user_id'] ?? '-') . ' · ' . e($l['action']) . ' ' . e($l['entity']) . ' #' . e($l['entity_id'] ?? '') . '</li>';
    layout('Admin', '<h1>Admin</h1><p class="muted">Admins manage accounts only — other users\' invoices/customers are not exposed here.</p>'
        . '<div class="scroll"><table><thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Invoices</th><th>Status</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        . '<h2>Recent audit log</h2><ul>' . $logs . '</ul>', $user);
    exit;
}

// ---------------- customers / products ----------------
if ($r === 'customers' || $r === 'products') {
    $isCust = $r === 'customers'; $table = $isCust ? 'customers' : 'products';
    $q = trim($_GET['q'] ?? ''); $page = max(1, (int)($_GET['page'] ?? 1)); $per = 10; $off = ($page - 1) * $per;
    $where = 'user_id=?'; $args = [$uid];
    if ($q !== '') { $where .= $isCust ? ' AND (name LIKE ? OR email LIKE ? OR gstin LIKE ?)' : ' AND (name LIKE ? OR hsn LIKE ?)';
        $args = array_merge($args, array_fill(0, $isCust ? 3 : 2, '%' . $q . '%')); }
    $st = $pdo->prepare("SELECT COUNT(*) FROM $table WHERE $where"); $st->execute($args); $total = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT $per OFFSET $off"); $st->execute($args);
    $rows = '';
    foreach ($st->fetchAll() as $row) {
        if ($isCust) $rows .= '<tr><td>' . e($row['name']) . '</td><td>' . e($row['gstin'] ?: '—') . '</td><td>' . e(Gst::STATES[$row['state_code']] ?? $row['state_code']) . '</td><td>' . e($row['email']) . '</td>';
        else $rows .= '<tr><td>' . e($row['name']) . '</td><td>' . e($row['hsn']) . '</td><td>' . Gst::fmt((int)$row['price_paise']) . ($row['includes_tax'] ? ' (incl. tax)' : '') . '</td><td>' . ($row['tax_rate_bp'] / 100) . '%</td>';
        $rows .= '<td><a href="?r=' . ($isCust ? 'customer' : 'product') . '_edit&id=' . (int)$row['id'] . '">Edit</a> '
            . '<form method="post" action="?r=' . ($isCust ? 'customer' : 'product') . '_delete" class="inline" onsubmit="return confirm(\'Delete?\')">' . csrfField()
            . '<input type="hidden" name="id" value="' . (int)$row['id'] . '"><button class="linkbtn danger">Delete</button></form></td></tr>';
    }
    $head = $isCust ? '<th>Name</th><th>GSTIN</th><th>State</th><th>Email</th>' : '<th>Name</th><th>HSN/SAC</th><th>Price</th><th>GST</th>';
    layout(ucfirst($r), '<h1>' . ucfirst($r) . '</h1><p><a class="btn" href="?r=' . ($isCust ? 'customer' : 'product') . '_edit">+ Add</a></p>'
        . '<form method="get" class="inline-form"><input type="hidden" name="r" value="' . $r . '"><input name="q" value="' . e($q) . '" placeholder="Search…" aria-label="Search"><button>Search</button></form>'
        . ($rows ? '<div class="scroll"><table><thead><tr>' . $head . '<th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>' : '<p class="card">Nothing here yet. Add your first ' . ($isCust ? 'customer' : 'product') . '.</p>')
        . pagination($total, $page, $per, '?r=' . $r . '&q=' . urlencode($q)), $user);
    exit;
}
if ($r === 'customer_edit' || $r === 'product_edit') {
    $isCust = str_starts_with($r, 'customer'); $table = $isCust ? 'customers' : 'products';
    $id = (int)($_GET['id'] ?? 0); $row = null;
    if ($id) { $st = $pdo->prepare("SELECT * FROM $table WHERE id=? AND user_id=?"); $st->execute([$id, $uid]); $row = $st->fetch() ?: null;
        if (!$row) { http_response_code(404); layout('Not found', '<h1>Not found</h1>', $user); exit; } }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        try {
            $name = trim($_POST['name'] ?? ''); if ($name === '') throw new InvalidArgumentException('Name required.');
            if ($isCust) {
                $gstin = strtoupper(trim($_POST['gstin'] ?? ''));
                if ($e = Gst::gstinError($gstin)) throw new InvalidArgumentException($e);
                $state = $_POST['state_code'] ?? '27';
                if (!isset(Gst::STATES[$state])) throw new InvalidArgumentException('Invalid state.');
                $vals = [$name, trim($_POST['email'] ?? ''), trim($_POST['phone'] ?? ''), $gstin, $state, trim($_POST['address'] ?? '')];
                if ($id) $pdo->prepare('UPDATE customers SET name=?,email=?,phone=?,gstin=?,state_code=?,address=? WHERE id=? AND user_id=?')->execute([...$vals, $id, $uid]);
                else $pdo->prepare('INSERT INTO customers(user_id,name,email,phone,gstin,state_code,address) VALUES(?,?,?,?,?,?,?)')->execute([$uid, ...$vals]);
            } else {
                $vals = [$name, trim($_POST['hsn'] ?? ''), trim($_POST['unit'] ?? 'pcs') ?: 'pcs',
                         Gst::rupeesToPaise((string)($_POST['price'] ?? '0')),
                         (int)round((float)($_POST['tax_rate'] ?? 18) * 100), !empty($_POST['includes_tax']) ? 1 : 0];
                if ($id) $pdo->prepare('UPDATE products SET name=?,hsn=?,unit=?,price_paise=?,tax_rate_bp=?,includes_tax=? WHERE id=? AND user_id=?')->execute([...$vals, $id, $uid]);
                else $pdo->prepare('INSERT INTO products(user_id,name,hsn,unit,price_paise,tax_rate_bp,includes_tax) VALUES(?,?,?,?,?,?,?)')->execute([$uid, ...$vals]);
            }
            flash('Saved.'); go($isCust ? 'customers' : 'products');
        } catch (Throwable $ex) { err($ex->getMessage()); go($r . ($id ? '&id=' . $id : '')); }
    }
    $v = fn($k, $d = '') => e($row[$k] ?? $d);
    $fields = $isCust
        ? '<label>Name*<input name="name" required value="' . $v('name') . '"></label><label>Email<input name="email" type="email" value="' . $v('email') . '"></label>'
          . '<label>Phone<input name="phone" value="' . $v('phone') . '"></label><label>GSTIN (optional; format check only)<input name="gstin" maxlength="15" value="' . $v('gstin') . '"></label>'
          . '<label>State (place of supply default)<select name="state_code">' . stateOptions($row['state_code'] ?? '27') . '</select></label>'
          . '<label>Address<textarea name="address">' . $v('address') . '</textarea></label>'
        : '<label>Name*<input name="name" required value="' . $v('name') . '"></label><label>HSN/SAC<input name="hsn" value="' . $v('hsn') . '"></label>'
          . '<label>Unit<input name="unit" value="' . $v('unit', 'pcs') . '"></label><label>Price ₹<input name="price" type="number" step="0.01" min="0" required value="' . number_format(($row['price_paise'] ?? 0) / 100, 2, '.', '') . '"></label>'
          . '<label>GST %<input name="tax_rate" type="number" step="0.01" min="0" max="100" required value="' . (($row['tax_rate_bp'] ?? 1800) / 100) . '"></label>'
          . '<label class="check"><input type="checkbox" name="includes_tax" value="1"' . (!empty($row['includes_tax']) ? ' checked' : '') . '> Price includes GST</label>';
    layout(($id ? 'Edit ' : 'Add ') . ($isCust ? 'customer' : 'product'),
        '<h1>' . ($id ? 'Edit ' : 'Add ') . ($isCust ? 'customer' : 'product') . '</h1><form method="post" class="form">' . csrfField() . $fields . '<button class="btn">Save</button></form>', $user);
    exit;
}
if (($r === 'customer_delete' || $r === 'product_delete') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf(); $table = str_starts_with($r, 'customer') ? 'customers' : 'products';
    try {
        $pdo->prepare("DELETE FROM $table WHERE id=? AND user_id=?")->execute([(int)($_POST['id'] ?? 0), $uid]);
        flash('Deleted.');
    } catch (Throwable) { err('Cannot delete: record is referenced by documents.'); }
    go($table); 
}

// ---------------- estimates & invoices ----------------
if ($r === 'estimates' || $r === 'invoices') {
    $isInv = $r === 'invoices'; $table = $isInv ? 'invoices' : 'estimates';
    $q = trim($_GET['q'] ?? ''); $status = trim($_GET['status'] ?? '');
    $page = max(1, (int)($_GET['page'] ?? 1)); $per = 10; $off = ($page - 1) * $per;
    $where = "d.user_id=?"; $args = [$uid];
    if ($q !== '') { $where .= ' AND (d.number LIKE ? OR c.name LIKE ?)'; $args[] = "%$q%"; $args[] = "%$q%"; }
    if ($status !== '' && !$isInv) { $where .= ' AND d.status=?'; $args[] = $status; }
    $st = $pdo->prepare("SELECT COUNT(*) FROM $table d JOIN customers c ON c.id=d.customer_id WHERE $where"); $st->execute($args); $total = (int)$st->fetchColumn();
    $st = $pdo->prepare("SELECT d.*,c.name cname FROM $table d JOIN customers c ON c.id=d.customer_id WHERE $where ORDER BY d.id DESC LIMIT $per OFFSET $off");
    $st->execute($args); $rows = '';
    foreach ($st->fetchAll() as $d) {
        $stt = $isInv ? invoiceStatus($d) : $d['status'];
        if ($isInv && $status !== '' && $stt !== $status) continue;
        $bal = $isInv ? (int)$d['payable_paise'] - invoicePaid((int)$d['id']) - invoiceCredited((int)$d['id']) : null;
        $rows .= '<tr><td><a href="?r=' . ($isInv ? 'invoice' : 'estimate') . '_view&id=' . (int)$d['id'] . '">' . e($d['number']) . '</a></td>'
            . '<td>' . e($d['cname']) . '</td><td>' . e($d['issue_date']) . '</td><td>' . Gst::fmt((int)$d['payable_paise']) . '</td>'
            . ($isInv ? '<td>' . Gst::fmt(max(0, $bal)) . '</td>' : '')
            . '<td><span class="badge">' . e(str_replace('_', ' ', $stt)) . '</span></td></tr>';
    }
    $statusOpts = '<option value="">All statuses</option>';
    foreach (($isInv ? ['issued','partially_paid','paid','overdue','draft','cancelled'] : ['draft','converted','cancelled']) as $s)
        $statusOpts .= '<option' . ($status === $s ? ' selected' : '') . ' value="' . $s . '">' . str_replace('_', ' ', $s) . '</option>';
    layout(ucfirst($r), '<h1>' . ucfirst($r) . '</h1><p><a class="btn" href="?r=' . ($isInv ? 'invoice' : 'estimate') . '_new">+ New</a> '
        . ($isInv ? '<a class="btn alt" href="?r=export_invoices">Export CSV</a>' : '') . '</p>'
        . '<form method="get" class="inline-form"><input type="hidden" name="r" value="' . $r . '"><input name="q" value="' . e($q) . '" placeholder="Number or customer…" aria-label="Search">'
        . '<select name="status" aria-label="Status">' . $statusOpts . '</select><button>Filter</button></form>'
        . ($rows ? '<div class="scroll"><table><thead><tr><th>Number</th><th>Customer</th><th>Date</th><th>Total</th>' . ($isInv ? '<th>Balance</th>' : '') . '<th>Status</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
                 : '<p class="card">No records match.</p>')
        . pagination($total, $page, $per, '?r=' . $r . '&q=' . urlencode($q) . '&status=' . urlencode($status)), $user);
    exit;
}
if ($r === 'estimate_new' || $r === 'invoice_new') {
    $isInv = $r === 'invoice_new';
    $custs = $pdo->prepare('SELECT * FROM customers WHERE user_id=? ORDER BY name'); $custs->execute([$uid]); $custs = $custs->fetchAll();
    $prods = $pdo->prepare('SELECT * FROM products WHERE user_id=? AND active=1 ORDER BY name'); $prods->execute([$uid]); $prods = $prods->fetchAll();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        try {
            $cid = (int)($_POST['customer_id'] ?? 0);
            if (!ownCustomer($uid, $cid)) throw new InvalidArgumentException('Choose one of your customers.');
            $pos = $_POST['place_of_supply'] ?? '';
            $id = createDocument($uid, $isInv ? 'invoice' : 'estimate', $cid, parseItems(),
                $_POST['issue_date'] ?: date('Y-m-d'), $_POST['due_date'] ?? '', $pos,
                trim($_POST['notes'] ?? ''), $isInv ? (($_POST['as_draft'] ?? '') ? 'draft' : 'issued') : 'draft');
            flash(($isInv ? 'Invoice' : 'Estimate') . ' created.');
            go(($isInv ? 'invoice' : 'estimate') . '_view&id=' . $id);
        } catch (Throwable $ex) { err($ex->getMessage()); go($r); }
    }
    if (!$custs) { layout('New', '<h1>New ' . ($isInv ? 'invoice' : 'estimate') . '</h1><p class="card">Add a <a href="?r=customer_edit">customer</a> first.</p>', $user); exit; }
    $opts = '';
    foreach ($custs as $c) $opts .= '<option value="' . (int)$c['id'] . '" data-state="' . e($c['state_code']) . '">' . e($c['name']) . ' (' . e(Gst::STATES[$c['state_code']] ?? '') . ')</option>';
    layout('New ' . ($isInv ? 'invoice' : 'estimate'),
        '<h1>New ' . ($isInv ? 'invoice' : 'estimate') . '</h1><form method="post" class="form wide">' . csrfField()
        . '<label>Customer<select name="customer_id" id="custpick" required>' . $opts . '</select></label>'
        . '<label>Place of supply (state)<select name="place_of_supply" id="pos">' . stateOptions($custs[0]['state_code']) . '</select></label>'
        . '<label>Issue date<input name="issue_date" type="date" required value="' . date('Y-m-d') . '"></label>'
        . '<label>' . ($isInv ? 'Due date' : 'Valid until') . '<input name="due_date" type="date" value="' . date('Y-m-d', strtotime('+15 days')) . '"></label>'
        . itemsForm($prods)
        . '<label>Notes<textarea name="notes"></textarea></label>'
        . ($isInv ? '<label class="check"><input type="checkbox" name="as_draft" value="1"> Save as draft (not issued)</label>' : '')
        . '<button class="btn">Create ' . ($isInv ? 'invoice' : 'estimate') . '</button></form>', $user);
    exit;
}
function docView(string $kind, int $uid, int $id): ?array
{
    $table = $kind === 'invoice' ? 'invoices' : 'estimates';
    $st = db()->prepare("SELECT d.*,c.name cname,c.gstin cgstin,c.address caddress,c.email cemail,c.phone cphone FROM $table d JOIN customers c ON c.id=d.customer_id WHERE d.id=? AND d.user_id=?");
    $st->execute([$id, $uid]); $doc = $st->fetch();
    if (!$doc) return null;
    $it = db()->prepare('SELECT * FROM ' . ($kind === 'invoice' ? 'invoice_items' : 'estimate_items') . ' WHERE ' . ($kind === 'invoice' ? 'invoice_id' : 'estimate_id') . '=? ORDER BY id');
    $it->execute([$id]); $doc['items'] = $it->fetchAll();
    return $doc;
}
function docHtml(array $d, array $set, string $kind): string
{
    $intra = $d['seller_state'] === $d['place_of_supply'];
    $rows = '';
    foreach ($d['items'] as $i) {
        $rows .= '<tr><td>' . e($i['description']) . '</td><td>' . e($i['hsn']) . '</td><td>' . ($i['qty_milli'] / 1000) . '</td>'
            . '<td>' . Gst::fmt((int)$i['unit_price_paise']) . ($i['includes_tax'] ? ' incl.' : '') . '</td>'
            . '<td>' . ($i['discount_bp'] / 100) . '%</td><td>' . Gst::fmt((int)$i['taxable_paise']) . '</td>'
            . '<td>' . ($i['tax_rate_bp'] / 100) . '%</td>'
            . ($intra ? '<td>' . Gst::fmt((int)$i['cgst_paise']) . '</td><td>' . Gst::fmt((int)$i['sgst_paise']) . '</td>'
                      : '<td>' . Gst::fmt((int)$i['igst_paise']) . '</td>')
            . '<td>' . Gst::fmt((int)$i['taxable_paise'] + (int)$i['cgst_paise'] + (int)$i['sgst_paise'] + (int)$i['igst_paise']) . '</td></tr>';
    }
    return '<div class="doc"><div class="dochead"><div><h2>' . e($set['business_name'] ?: 'Your Business') . '</h2>'
        . '<p>' . nl2br(e($set['address'])) . ($set['gstin'] ? '<br>GSTIN: ' . e($set['gstin']) : '') . '<br>State: ' . e(Gst::STATES[$d['seller_state']] ?? '') . ' (' . e($d['seller_state']) . ')</p></div>'
        . '<div class="docmeta"><h1>' . ($kind === 'invoice' ? 'TAX INVOICE' : 'ESTIMATE') . '</h1><p>No: <strong>' . e($d['number']) . '</strong><br>Date: ' . e($d['issue_date'])
        . '<br>' . ($kind === 'invoice' ? 'Due: ' . e($d['due_date'] ?: '—') : 'Valid until: ' . e($d['valid_until'] ?: '—')) . '</p></div></div>'
        . '<p><strong>Bill to:</strong> ' . e($d['cname']) . ($d['cgstin'] ? ' · GSTIN ' . e($d['cgstin']) : '') . '<br>' . nl2br(e($d['caddress']))
        . '<br>Place of supply: ' . e(Gst::STATES[$d['place_of_supply']] ?? '') . ' (' . e($d['place_of_supply']) . ') — ' . ($intra ? 'Intra-state: CGST + SGST' : 'Inter-state: IGST') . '</p>'
        . '<div class="scroll"><table><thead><tr><th>Description</th><th>HSN/SAC</th><th>Qty</th><th>Unit price</th><th>Disc</th><th>Taxable</th><th>GST</th>'
        . ($intra ? '<th>CGST</th><th>SGST</th>' : '<th>IGST</th>') . '<th>Line total</th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
        . '<table class="totals"><tr><td>Taxable value</td><td>' . Gst::fmt((int)$d['taxable_paise']) . '</td></tr>'
        . ($intra ? '<tr><td>CGST</td><td>' . Gst::fmt((int)$d['cgst_paise']) . '</td></tr><tr><td>SGST</td><td>' . Gst::fmt((int)$d['sgst_paise']) . '</td></tr>'
                  : '<tr><td>IGST</td><td>' . Gst::fmt((int)$d['igst_paise']) . '</td></tr>')
        . '<tr><td>Round-off</td><td>' . Gst::fmt((int)$d['round_off_paise']) . '</td></tr>'
        . '<tr class="grand"><td>Total payable</td><td>' . Gst::fmt((int)$d['payable_paise']) . '</td></tr></table>'
        . ($d['notes'] ? '<p>' . nl2br(e($d['notes'])) . '</p>' : '')
        . ($set['terms'] ? '<p class="muted">' . nl2br(e($set['terms'])) . '</p>' : '')
        . '<p class="muted">No IRN/e-way bill: e-invoicing is not connected in this app.</p></div>';
}
if ($r === 'estimate_view' || $r === 'invoice_view' || $r === 'invoice_print') {
    $kind = str_starts_with($r, 'invoice') ? 'invoice' : 'estimate';
    $d = docView($kind, $uid, (int)($_GET['id'] ?? 0));
    if (!$d) { http_response_code(404); layout('Not found', '<h1>Not found</h1><p>Record does not exist or belongs to another account.</p>', $user); exit; }
    $set = settings($uid);
    if ($r === 'invoice_print') {
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . e($d['number']) . '</title><link rel="stylesheet" href="assets/style.css"></head><body class="print">'
            . docHtml($d, $set, $kind) . '<script>window.addEventListener("load",()=>setTimeout(()=>window.print(),300))</script></body></html>';
        exit;
    }
    $actions = '';
    if ($kind === 'estimate' && $d['status'] === 'draft') {
        $actions = '<form method="post" action="?r=estimate_convert" class="inline">' . csrfField()
            . '<input type="hidden" name="id" value="' . (int)$d['id'] . '"><button class="btn">Convert to invoice</button></form>';
    }
    if ($kind === 'invoice') {
        $paid = invoicePaid((int)$d['id']); $cred = invoiceCredited((int)$d['id']);
        $bal = (int)$d['payable_paise'] - $paid - $cred;
        $actions = '<p>Status: <span class="badge">' . e(str_replace('_', ' ', invoiceStatus($d))) . '</span> Paid: ' . Gst::fmt($paid)
            . ' · Credit notes: ' . Gst::fmt($cred) . ' · <strong>Balance: ' . Gst::fmt(max(0, $bal)) . '</strong></p>'
            . '<p><a class="btn" href="?r=invoice_print&id=' . (int)$d['id'] . '" target="_blank" rel="noopener">Print / Save PDF</a></p>';
        if ($d['status'] === 'issued' && $bal > 0) {
            $actions .= '<section class="card"><h2>Record payment</h2><form method="post" action="?r=payment_add" class="inline-form">' . csrfField()
                . '<input type="hidden" name="invoice_id" value="' . (int)$d['id'] . '">'
                . '<input name="amount" type="number" step="0.01" min="0.01" required placeholder="Amount ₹" aria-label="Amount rupees">'
                . '<input name="paid_on" type="date" required value="' . date('Y-m-d') . '" aria-label="Paid on">'
                . '<select name="method" aria-label="Method"><option>Bank transfer</option><option>UPI</option><option>Cash</option><option>Cheque</option><option>Card (recorded manually)</option></select>'
                . '<input name="reference" placeholder="Reference / UTR" aria-label="Reference"><button class="btn">Add payment</button></form>'
                . '<p class="muted">Manual recording only — no payment gateway is connected, nothing is charged here.</p></section>';
        }
        if ($d['status'] === 'issued') {
            $actions .= '<section class="card"><h2>Credit note</h2><p class="muted">Issued invoices are immutable — correct them with a credit note, not an edit.</p>'
                . '<form method="post" action="?r=credit_new" class="inline-form">' . csrfField()
                . '<input type="hidden" name="invoice_id" value="' . (int)$d['id'] . '">'
                . '<input name="taxable" type="number" step="0.01" min="0.01" required placeholder="Taxable amount ₹" aria-label="Taxable amount">'
                . '<input name="tax_rate" type="number" step="0.01" min="0" max="100" required value="18" aria-label="GST percent">'
                . '<input name="reason" required placeholder="Reason (e.g. goods returned)" aria-label="Reason">'
                . '<button class="btn alt">Issue credit note</button></form></section>'
                . '<form method="post" action="?r=invoice_cancel" onsubmit="return confirm(\'Cancel this invoice?\')">' . csrfField()
                . '<input type="hidden" name="id" value="' . (int)$d['id'] . '"><button class="linkbtn danger">Cancel invoice</button></form>';
        }
        if ($d['status'] === 'draft') {
            $actions .= '<form method="post" action="?r=invoice_issue" class="inline">' . csrfField()
                . '<input type="hidden" name="id" value="' . (int)$d['id'] . '"><button class="btn">Issue invoice</button></form>';
        }
        // payments + credit notes history
        $hist = '';
        $st = $pdo->prepare('SELECT * FROM payments WHERE invoice_id=? AND user_id=? ORDER BY id'); $st->execute([$d['id'], $uid]);
        foreach ($st->fetchAll() as $p) $hist .= '<li>Payment ' . Gst::fmt((int)$p['amount_paise']) . ' · ' . e($p['paid_on']) . ' · ' . e($p['method']) . ' ' . e($p['reference']) . '</li>';
        $st = $pdo->prepare('SELECT * FROM credit_notes WHERE invoice_id=? AND user_id=? ORDER BY id'); $st->execute([$d['id'], $uid]);
        foreach ($st->fetchAll() as $cn) $hist .= '<li>Credit note ' . e($cn['number']) . ' ' . Gst::fmt((int)$cn['total_paise']) . ' · ' . e($cn['reason']) . '</li>';
        if ($hist) $actions .= '<h2>History</h2><ul>' . $hist . '</ul>';
    }
    layout($d['number'], docHtml($d, $set, $kind) . $actions, $user);
    exit;
}
if ($r === 'estimate_convert' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf(); $d = docView('estimate', $uid, (int)($_POST['id'] ?? 0));
    try {
        if (!$d || $d['status'] !== 'draft') throw new InvalidArgumentException('Only a draft estimate can be converted.');
        $items = array_map(fn($i) => ['description'=>$i['description'],'hsn'=>$i['hsn'],'qty_milli'=>(int)$i['qty_milli'],
            'unit_price_paise'=>(int)$i['unit_price_paise'],'discount_bp'=>(int)$i['discount_bp'],
            'tax_rate_bp'=>(int)$i['tax_rate_bp'],'includes_tax'=>(int)$i['includes_tax']], $d['items']);
        $iid = createDocument($uid, 'invoice', (int)$d['customer_id'], $items, date('Y-m-d'),
            date('Y-m-d', strtotime('+15 days')), $d['place_of_supply'], $d['notes'], 'issued', (int)$d['id']);
        $pdo->prepare("UPDATE estimates SET status='converted',converted_invoice_id=? WHERE id=? AND user_id=?")->execute([$iid, $d['id'], $uid]);
        audit($uid, 'convert_estimate', 'invoice', $iid);
        flash('Estimate converted. Original estimate preserved.'); go('invoice_view&id=' . $iid);
    } catch (Throwable $ex) { err($ex->getMessage()); go('estimates'); }
}
if ($r === 'invoice_issue' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $pdo->prepare("UPDATE invoices SET status='issued' WHERE id=? AND user_id=? AND status='draft'")->execute([(int)($_POST['id'] ?? 0), $uid]);
    flash('Invoice issued.'); go('invoice_view&id=' . (int)($_POST['id'] ?? 0));
}
if ($r === 'invoice_cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $pdo->prepare("UPDATE invoices SET status='cancelled' WHERE id=? AND user_id=?")->execute([(int)($_POST['id'] ?? 0), $uid]);
    audit($uid, 'cancel', 'invoice', (int)($_POST['id'] ?? 0));
    flash('Invoice cancelled (record preserved).'); go('invoices');
}
if ($r === 'payment_add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf(); $iid = (int)($_POST['invoice_id'] ?? 0);
    $d = docView('invoice', $uid, $iid);
    try {
        if (!$d || $d['status'] !== 'issued') throw new InvalidArgumentException('Payments only on issued invoices you own.');
        $amt = Gst::rupeesToPaise((string)($_POST['amount'] ?? '0'));
        $bal = (int)$d['payable_paise'] - invoicePaid($iid) - invoiceCredited($iid);
        if ($amt <= 0) throw new InvalidArgumentException('Amount must be > 0.');
        if ($amt > $bal) throw new InvalidArgumentException('Amount exceeds balance ' . Gst::fmt($bal) . '.');
        $pdo->prepare('INSERT INTO payments(user_id,invoice_id,amount_paise,paid_on,method,reference) VALUES(?,?,?,?,?,?)')
            ->execute([$uid, $iid, $amt, $_POST['paid_on'] ?: date('Y-m-d'), trim($_POST['method'] ?? 'Bank transfer'), trim($_POST['reference'] ?? '')]);
        audit($uid, 'payment', 'invoice', $iid); flash('Payment recorded.');
    } catch (Throwable $ex) { err($ex->getMessage()); }
    go('invoice_view&id=' . $iid);
}
if ($r === 'credit_new' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf(); $iid = (int)($_POST['invoice_id'] ?? 0);
    $d = docView('invoice', $uid, $iid);
    try {
        if (!$d || $d['status'] !== 'issued') throw new InvalidArgumentException('Credit notes only against issued invoices you own.');
        $taxable = Gst::rupeesToPaise((string)($_POST['taxable'] ?? '0'));
        $rateBp = (int)round((float)($_POST['tax_rate'] ?? 0) * 100);
        if ($taxable <= 0 || $taxable > (int)$d['taxable_paise']) throw new InvalidArgumentException('Taxable amount must be > 0 and ≤ invoice taxable value.');
        $tax = Gst::divRound($taxable * $rateBp, 10000);
        $intra = $d['seller_state'] === $d['place_of_supply'];
        $cgst = $intra ? Gst::divRound($tax, 2) : 0; $sgst = $intra ? $tax - $cgst : 0; $igst = $intra ? 0 : $tax;
        $pdo->beginTransaction();
        $number = nextNumber($uid, settings($uid)['credit_prefix']);
        $pdo->prepare('INSERT INTO credit_notes(user_id,invoice_id,number,reason,taxable_paise,cgst_paise,sgst_paise,igst_paise,total_paise) VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$uid, $iid, $number, trim($_POST['reason'] ?? ''), $taxable, $cgst, $sgst, $igst, $taxable + $tax]);
        $pdo->commit();
        audit($uid, 'credit_note', 'invoice', $iid); flash('Credit note ' . $number . ' issued.');
    } catch (Throwable $ex) { if ($pdo->inTransaction()) $pdo->rollBack(); err($ex->getMessage()); }
    go('invoice_view&id=' . $iid);
}

// ---------------- reports & exports ----------------
function period(): array
{
    $from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');
    return [$from, $to];
}
function taxSummary(int $uid, string $from, string $to): array
{
    $st = db()->prepare("SELECT i.tax_rate_bp,SUM(i.taxable_paise) taxable,SUM(i.cgst_paise) cgst,SUM(i.sgst_paise) sgst,SUM(i.igst_paise) igst
        FROM invoice_items i JOIN invoices d ON d.id=i.invoice_id
        WHERE d.user_id=? AND d.status='issued' AND d.issue_date BETWEEN ? AND ? GROUP BY i.tax_rate_bp ORDER BY i.tax_rate_bp");
    $st->execute([$uid, $from, $to]);
    return $st->fetchAll();
}
if ($r === 'reports') {
    [$from, $to] = period();
    $rows = ''; $tot = ['taxable'=>0,'cgst'=>0,'sgst'=>0,'igst'=>0];
    foreach (taxSummary($uid, $from, $to) as $t) {
        foreach ($tot as $k => $_) $tot[$k] += (int)$t[$k];
        $rows .= '<tr><td>' . ($t['tax_rate_bp'] / 100) . '%</td><td>' . Gst::fmt((int)$t['taxable']) . '</td><td>' . Gst::fmt((int)$t['cgst'])
            . '</td><td>' . Gst::fmt((int)$t['sgst']) . '</td><td>' . Gst::fmt((int)$t['igst']) . '</td></tr>';
    }
    $st = $pdo->prepare("SELECT COALESCE(SUM(total_paise),0),COALESCE(SUM(cgst_paise+sgst_paise+igst_paise),0) FROM credit_notes WHERE user_id=? AND substr(created_at,1,10) BETWEEN ? AND ?");
    $st->execute([$uid, $from, $to]); [$cnTotal, $cnTax] = $st->fetch(PDO::FETCH_NUM);
    $st = $pdo->prepare("SELECT COALESCE(SUM(amount_paise),0) FROM payments WHERE user_id=? AND paid_on BETWEEN ? AND ?");
    $st->execute([$uid, $from, $to]); $collected = (int)$st->fetchColumn();
    layout('Tax reports', '<h1>Tax summary (issued invoices)</h1>'
        . '<form method="get" class="inline-form"><input type="hidden" name="r" value="reports">'
        . '<label>From<input type="date" name="from" value="' . e($from) . '"></label><label>To<input type="date" name="to" value="' . e($to) . '"></label><button>Run</button></form>'
        . ($rows ? '<div class="scroll"><table><thead><tr><th>GST rate</th><th>Taxable</th><th>CGST</th><th>SGST</th><th>IGST</th></tr></thead><tbody>' . $rows
            . '<tr class="grand"><td>Total</td><td>' . Gst::fmt($tot['taxable']) . '</td><td>' . Gst::fmt($tot['cgst']) . '</td><td>' . Gst::fmt($tot['sgst']) . '</td><td>' . Gst::fmt($tot['igst']) . '</td></tr></tbody></table></div>'
            : '<p class="card">No issued invoices in this period.</p>')
        . '<p>Credit notes in period: ' . Gst::fmt((int)$cnTotal) . ' (tax ' . Gst::fmt((int)$cnTax) . ') — subtract from above for net liability estimate.</p>'
        . '<p>Payments collected in period: ' . Gst::fmt($collected) . '</p>'
        . '<p><a class="btn" href="?r=export_tax&from=' . e($from) . '&to=' . e($to) . '">Export tax summary CSV</a> '
        . '<a class="btn alt" href="?r=export_invoices&from=' . e($from) . '&to=' . e($to) . '">Export invoices CSV</a></p>'
        . '<p class="muted">For CA review only — this is not a GSTR filing and nothing is submitted to the GST portal.</p>', $user);
    exit;
}
if ($r === 'export_tax' || $r === 'export_invoices') {
    [$from, $to] = period();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $r . '-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    if ($r === 'export_tax') {
        fputcsv($out, ['gst_rate_percent','taxable_rupees','cgst_rupees','sgst_rupees','igst_rupees']);
        foreach (taxSummary($uid, $from, $to) as $t)
            fputcsv($out, [$t['tax_rate_bp']/100, number_format($t['taxable']/100,2,'.',''), number_format($t['cgst']/100,2,'.',''),
                           number_format($t['sgst']/100,2,'.',''), number_format($t['igst']/100,2,'.','')]);
    } else {
        fputcsv($out, ['number','date','customer','customer_gstin','place_of_supply','taxable','cgst','sgst','igst','round_off','payable','paid','credited','balance','status']);
        $st = $pdo->prepare('SELECT d.*,c.name cname,c.gstin cgstin FROM invoices d JOIN customers c ON c.id=d.customer_id WHERE d.user_id=? AND d.issue_date BETWEEN ? AND ? ORDER BY d.issue_date,d.id');
        $st->execute([$uid, $from, $to]);
        foreach ($st->fetchAll() as $d) {
            $paid = invoicePaid((int)$d['id']); $cred = invoiceCredited((int)$d['id']);
            $f = fn($p) => number_format($p/100, 2, '.', '');
            fputcsv($out, [$d['number'],$d['issue_date'],$d['cname'],$d['cgstin'],$d['place_of_supply'],$f($d['taxable_paise']),$f($d['cgst_paise']),
                           $f($d['sgst_paise']),$f($d['igst_paise']),$f($d['round_off_paise']),$f($d['payable_paise']),$f($paid),$f($cred),
                           $f(max(0,(int)$d['payable_paise']-$paid-$cred)),invoiceStatus($d)]);
        }
    }
    fclose($out); exit;
}
http_response_code(404);
layout('Not found', '<h1>404</h1><p>Page not found.</p>', $user);
