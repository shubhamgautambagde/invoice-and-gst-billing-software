<?php
declare(strict_types=1);
/** Run: php tests/run.php  (uses a temp SQLite DB; no config needed) */
$tmp = sys_get_temp_dir() . '/gst_test_' . getmypid() . '.sqlite';
@unlink($tmp);
$GLOBALS['CONFIG'] = ['driver'=>'sqlite','sqlite_path'=>$tmp,'demo'=>true];
// bootstrap would overwrite CONFIG from config.php if present; load Gst + emulate minimal:
// Instead require bootstrap but pre-create no config in test env; if config.php exists, tests still use pure Gst + own PDO.
require_once dirname(__DIR__) . '/app/Gst.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $name): void { global $pass,$fail; $c ? $pass++ : $fail++; echo ($c?'PASS':'FAIL')," $name\n"; }
function eq($a,$b,string $name): void { ok($a===$b, "$name (got ".var_export($a,true).", want ".var_export($b,true).")"); }

// 1. Intra-state exclusive: ₹1000 @18% -> taxable 100000, CGST 9000, SGST 9000
$d = Gst::document([['qty_milli'=>1000,'unit_price_paise'=>100000,'discount_bp'=>0,'tax_rate_bp'=>1800,'includes_tax'=>0]], '27','27');
eq($d['taxable'],100000,'intra taxable'); eq($d['cgst'],9000,'intra CGST 9%'); eq($d['sgst'],9000,'intra SGST 9%');
eq($d['igst'],0,'intra IGST zero'); eq($d['payable'],118000,'intra payable'); eq($d['round_off'],0,'intra round-off');

// 2. Inter-state: IGST full 18%
$d = Gst::document([['qty_milli'=>1000,'unit_price_paise'=>100000,'discount_bp'=>0,'tax_rate_bp'=>1800,'includes_tax'=>0]], '27','29');
eq($d['igst'],18000,'inter IGST 18%'); eq($d['cgst']+$d['sgst'],0,'inter CGST/SGST zero'); ok($d['intra']===false,'inter flag');

// 3. Inclusive: ₹1180 incl 18% -> taxable ₹1000, tax ₹180
$d = Gst::document([['qty_milli'=>1000,'unit_price_paise'=>118000,'discount_bp'=>0,'tax_rate_bp'=>1800,'includes_tax'=>1]], '27','27');
eq($d['taxable'],100000,'inclusive taxable'); eq($d['cgst']+$d['sgst'],18000,'inclusive tax'); eq($d['payable'],118000,'inclusive payable');

// 4. Inclusive awkward: ₹100 incl 18% -> taxable 8475 (10000*100/118=8474.57->8475), tax 1525, total preserved
$d = Gst::document([['qty_milli'=>1000,'unit_price_paise'=>10000,'discount_bp'=>0,'tax_rate_bp'=>1800,'includes_tax'=>1]], '27','29');
eq($d['taxable'],8475,'inclusive awkward taxable'); eq($d['igst'],1525,'inclusive awkward tax'); eq($d['taxable']+$d['igst'],10000,'inclusive total preserved');

// 5. Discount + qty: 2.5 x ₹400, 10% off, 12% excl inter -> gross 100000, after 90000, IGST 10800
$d = Gst::document([['qty_milli'=>2500,'unit_price_paise'=>40000,'discount_bp'=>1000,'tax_rate_bp'=>1200,'includes_tax'=>0]], '27','07');
eq($d['taxable'],90000,'discount taxable'); eq($d['igst'],10800,'discount IGST'); eq($d['payable'],100800,'discount payable');

// 6. Odd paise split: taxable 101 paise @5% -> tax round(5.05)=5, CGST round(2.5)=3, SGST 2, sum=tax
$l = Gst::line(1000,101,0,500,false,true);
eq($l['tax'],5,'odd tax'); eq($l['cgst'],3,'odd CGST half-up'); eq($l['sgst'],2,'odd SGST remainder'); eq($l['cgst']+$l['sgst'],$l['tax'],'split sums to tax');

// 7. Round-off: grand ₹100.49 -> payable ₹100, round_off -49; ₹100.50 -> ₹101, +50
$d = Gst::document([['qty_milli'=>1000,'unit_price_paise'=>10049,'discount_bp'=>0,'tax_rate_bp'=>0,'includes_tax'=>0]], '27','27');
eq($d['payable'],10000,'round down payable'); eq($d['round_off'],-49,'round down off');
$d = Gst::document([['qty_milli'=>1000,'unit_price_paise'=>10050,'discount_bp'=>0,'tax_rate_bp'=>0,'includes_tax'=>0]], '27','27');
eq($d['payable'],10100,'round up payable'); eq($d['round_off'],50,'round up off');

// 8. Multi-line mixed rates sums
$d = Gst::document([
  ['qty_milli'=>1000,'unit_price_paise'=>100000,'discount_bp'=>0,'tax_rate_bp'=>1800,'includes_tax'=>0],
  ['qty_milli'=>2000,'unit_price_paise'=>50000,'discount_bp'=>0,'tax_rate_bp'=>500,'includes_tax'=>0],
], '27','27');
eq($d['taxable'],200000,'multi taxable'); eq($d['cgst'],9000+2500,'multi CGST'); eq($d['payable'],223000,'multi payable');

// 9. GSTIN format
ok(Gst::gstinError('27ABCDE1234F1Z5')===null,'GSTIN valid format');
ok(Gst::gstinError('')===null,'GSTIN empty allowed');
ok(Gst::gstinError('27ABCDE1234F1Z')!==null,'GSTIN short rejected');
ok(Gst::gstinError('99ABCDE1234F1Z5')!==null,'GSTIN bad state rejected');
ok(Gst::gstinError('27abcde1234f1z5')===null,'GSTIN lowercase normalized');

// 10. Money parsing
eq(Gst::rupeesToPaise('1,234.56'),123456,'parse rupees'); eq(Gst::rupeesToPaise('10'),1000,'parse whole');
try { Gst::rupeesToPaise('10.999'); ok(false,'parse 3dp rejected'); } catch (Throwable) { ok(true,'parse 3dp rejected'); }

// 11. DB ownership + numbering uniqueness (temp SQLite via bootstrap functions, isolated)
putenv('GST_TEST_TMP='.$tmp);
// Load bootstrap in a way that uses temp DB: temporarily hide config.php if present is unsafe;
// instead directly test schema-level ownership queries on our own PDO with same DDL.
$pdo = new PDO('sqlite:'.$tmp,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
require_once dirname(__DIR__) . '/app/bootstrap.php'; // defines migrateSqlite/seedDemo (CONFIG may point elsewhere; we use $pdo directly)
migrateSqlite($pdo);
$pdo->exec("INSERT INTO users(name,email,pass_hash) VALUES('A','a@test.local','x'),('B','b@test.local','x')");
$a=(int)$pdo->query("SELECT id FROM users WHERE email='a@test.local'")->fetchColumn();
$b=(int)$pdo->query("SELECT id FROM users WHERE email='b@test.local'")->fetchColumn();
$pdo->prepare("INSERT INTO customers(user_id,name,state_code) VALUES(?,?,?)")->execute([$a,'Cust A','27']);
$custA=(int)$pdo->lastInsertId();
// ownership: B querying A's customer with user_id scope finds nothing
$st=$pdo->prepare('SELECT * FROM customers WHERE id=? AND user_id=?'); $st->execute([$custA,$b]);
ok($st->fetch()===false,'ownership: other user cannot read customer');
$st->execute([$custA,$a]); ok($st->fetch()!==false,'ownership: owner can read customer');
// unique invoice number per user
$ins=$pdo->prepare("INSERT INTO invoices(user_id,customer_id,number,status,issue_date,place_of_supply,seller_state,taxable_paise,cgst_paise,sgst_paise,igst_paise,round_off_paise,payable_paise) VALUES(?,?,'INV-2026-0001','issued','2026-01-01','27','27',100,9,9,0,0,118)");
$ins->execute([$a,$custA]);
try { $ins->execute([$a,$custA]); ok(false,'duplicate invoice number rejected'); }
catch (Throwable) { ok(true,'duplicate invoice number rejected'); }
// same number for different user allowed
$pdo->prepare("INSERT INTO customers(user_id,name,state_code) VALUES(?,?,?)")->execute([$b,'Cust B','29']);
$custB=(int)$pdo->lastInsertId(); $ins->execute([$b,$custB]);
ok(true,'same number allowed for other user');
// payment balance math at SQL level
$iid=(int)$pdo->query("SELECT id FROM invoices WHERE user_id=$a")->fetchColumn();
$pdo->prepare("INSERT INTO payments(user_id,invoice_id,amount_paise,paid_on) VALUES(?,?,50,'2026-01-02')")->execute([$a,$iid]);
$paid=(int)$pdo->query("SELECT SUM(amount_paise) FROM payments WHERE invoice_id=$iid")->fetchColumn();
eq(118-$paid,68,'balance after part payment');

@unlink($tmp);
echo "\n$pass passed, $fail failed\n";
exit($fail?1:0);
