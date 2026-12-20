<?php
declare(strict_types=1);
// VERSI FINAL AWEBSERVER - TANPA session, TANPA AJAX, TANPA rowCount()
$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) { http_response_code(500); exit('Buat config.php dari config.example.php terlebih dahulu.'); }
$cfg = require $configFile;

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function db(): PDO {
    global $cfg;
    static $pdo = null;
    if ($pdo) return $pdo;
    $dsn = 'mysql:host='.$cfg['db_host'].';dbname='.$cfg['db_name'].';charset='.($cfg['db_charset'] ?? 'utf8mb4');
    $pdo = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    return $pdo;
}
function csrf(): string {
    if (!empty($_COOKIE['wbm_csrf'])) return $_COOKIE['wbm_csrf'];
    $t = bin2hex(random_bytes(24));
    setcookie('wbm_csrf', $t, time()+86400, '/');
    $_COOKIE['wbm_csrf'] = $t;
    return $t;
}
function checkCsrf(): void { if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Token keamanan tidak valid. Muat ulang halaman.'); } }
function flash(string $m): void { setcookie('wbm_flash', $m, time()+10, '/'); }
function getFlash(): string { $m = $_COOKIE['wbm_flash'] ?? ''; if ($m!=='') setcookie('wbm_flash','',time()-3600,'/'); return $m; }
function go(string $anchor='') { header('Location: '.$_SERVER['PHP_SELF'].$anchor); exit; }
function normPhone(string $p): string {
    $p = preg_replace('/\D+/', '', $p) ?? '';
    if ($p === '') return '';
    if (substr($p, 0, 2) === '62') return $p;
    if (substr($p, 0, 1) === '0') return '62' . substr($p, 1);
    if (substr($p, 0, 1) === '8') return '62' . $p;
    return $p;
}
function isTestMode(): bool { global $cfg; return !empty($cfg['test_mode']); }
function testNumber(): string { global $cfg; return normPhone((string)($cfg['test_number'] ?? '')); }
function sendFonnte(string $phone, string $message): array {
    global $cfg;
    if (!function_exists('curl_init')) return ['ok'=>false,'body'=>'Ekstensi cURL PHP belum aktif'];
    $token = trim((string)($cfg['fonnte_token'] ?? ''));
    if ($token === '' || $token === 'ISI_TOKEN_FONNTE') return ['ok'=>false,'body'=>'Token Fonnte belum dikonfigurasi'];
    if ($phone === '') return ['ok'=>false,'body'=>'Nomor tujuan kosong'];
    $ch = curl_init('https://api.fonnte.com/send');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>['target'=>$phone,'message'=>$message], CURLOPT_HTTPHEADER=>['Authorization: '.$token], CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_TIMEOUT=>45]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) return ['ok'=>false,'body'=>$err];
    $decoded = json_decode($body,true);
    $ok = ($code >= 200 && $code < 300 && is_array($decoded) && !empty($decoded['status']));
    return ['ok'=>$ok,'body'=>$body];
}
function noticeText(array $incident, bool $recovery=false): string {
    $region = $incident['region_name'];
    if ($recovery) return "✅ *INFORMASI PEMULIHAN JARINGAN WBM.NET*\n\nYth. Pelanggan WBM.NET wilayah *{$region}*,\n\nGangguan jaringan yang sebelumnya terjadi di wilayah Anda telah ditangani. Silakan periksa kembali koneksi internet.\n\nJika masih mengalami kendala, silakan hubungi teknisi WBM.NET.\n\nTerima kasih atas kesabaran Anda.\n*WBM.NET – Wibawamulia Network*";
    return "📢 *INFORMASI GANGGUAN JARINGAN WBM.NET*\n\nYth. Pelanggan WBM.NET wilayah *{$region}*,\n\nSaat ini terdapat gangguan jaringan: *{$incident['incident_type']}*.\n\nKeterangan: {$incident['description']}\n\nTim teknisi sedang melakukan penanganan. Estimasi pemulihan akan diinformasikan jika sudah tersedia.\n\nMohon maaf atas ketidaknyamanannya.\n*WBM.NET – Wibawamulia Network*";
}
function importHtml(string $path): int {
    $raw = file_get_contents($path);
    if ($raw === false || stripos($raw,'<table') === false) throw new RuntimeException('File tidak berisi tabel HTML yang dikenali.');
    libxml_use_internal_errors(true);
    $dom = new DOMDocument(); $dom->loadHTML('<?xml encoding="UTF-8">'.$raw);
    $xp = new DOMXPath($dom);
    $tables = $xp->query('//table'); $table = null;
    foreach ($tables as $t) { if ($xp->query('.//tr[1]/th|.//tr[1]/td',$t)->length > 10) { $table=$t; break; } }
    if (!$table) throw new RuntimeException('Tabel data pelanggan tidak ditemukan.');
    $rows = $xp->query('.//tr',$table); if (!$rows || $rows->length < 2) throw new RuntimeException('Tidak ada baris pelanggan.');
    $headers=[]; foreach ($xp->query('./th|./td',$rows->item(0)) as $cell) $headers[trim($cell->textContent)] = count($headers);
    $map = ['ID Pelanggan'=>'customer_code','Nama Pelanggan'=>'customer_name','Tlp'=>'phone','Tlp2'=>'phone2','Alamat'=>'address','Nama Lokasi'=>'site_name','Status Langganan'=>'subscription_status','Nama OLT'=>'olt_name','Nama ODC'=>'odc_name','Nama ODP'=>'odp_name','Titik Koordinat Lokasi'=>'coordinates'];
    foreach (['ID Pelanggan','Nama Pelanggan'] as $required) if (!isset($headers[$required])) throw new RuntimeException('Kolom wajib tidak ditemukan: '.$required);
    $pdo=db(); $stmt=$pdo->prepare("INSERT INTO wbm_customers (customer_code,customer_name,phone,phone2,address,site_name,subscription_status,olt_name,odc_name,odp_name,latitude,longitude) VALUES (?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE customer_name=VALUES(customer_name),phone=VALUES(phone),phone2=VALUES(phone2),address=VALUES(address),site_name=VALUES(site_name),subscription_status=VALUES(subscription_status),olt_name=VALUES(olt_name),odc_name=VALUES(odc_name),odp_name=VALUES(odp_name),latitude=VALUES(latitude),longitude=VALUES(longitude)");
    $count=0;
    for($i=1;$i<$rows->length;$i++){
        $cells=$xp->query('./th|./td',$rows->item($i)); $vals=[];
        foreach($map as $header=>$field){ $idx=$headers[$header]??null; $cell = ($idx !== null) ? $cells->item($idx) : null; $vals[$field] = ($cell !== null) ? trim($cell->textContent) : ''; }
        if($vals['customer_code']==='' || $vals['customer_name']==='') continue;
        $lat=$lon=null;
        if(preg_match('/(-?\d{1,2}[.,]\d+)\s*[,; ]+\s*(-?\d{1,3}[.,]\d+)/',$vals['coordinates'],$m)){ $lat=(float)str_replace(',','.',$m[1]); $lon=(float)str_replace(',','.',$m[2]); }
        $stmt->execute([$vals['customer_code'],$vals['customer_name'],normPhone($vals['phone']),normPhone($vals['phone2']),$vals['address'],$vals['site_name'],$vals['subscription_status'],$vals['olt_name'],$vals['odc_name'],$vals['odp_name'],$lat,$lon]);
        $count++;
    }
    return $count;
}
// AUTO BUAT WILAYAH DARI ALAMAT - jalan otomatis kalau wilayah masih kosong
function autoCreateRegionsFromAddresses(PDO $pdo): int {
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM wbm_regions")->fetchColumn();
    if ($cnt > 0) return 0;
    $rows = $pdo->query("SELECT address, site_name FROM wbm_customers")->fetchAll();
    $found = [];
    foreach ($rows as $row) {
        $text = $row['address'].' '.$row['site_name'];
        if (preg_match_all('/Blok\.?\s*([A-Z0-9]+)/i', $text, $m)) {
            foreach ($m[0] as $x) $found[trim($x)] = trim($x);
        }
        if (preg_match_all('/Kp\.?\s*([A-Za-z ]+)/', $text, $m2)) {
            foreach ($m2[0] as $x) { $x = trim(preg_replace('/\s+/', ' ', $x)); if (strlen($x) > 4 && strlen($x) < 30) $found[$x] = $x; }
        }
        if (preg_match_all('/Perumahan\s+([A-Za-z ]+)/i', $text, $m3)) {
            foreach ($m3[0] as $x) $found[trim($x)] = trim($x);
        }
        if (preg_match_all('/Server\s*([0-9]+)/i', $text, $m4)) {
            foreach ($m4[0] as $x) $found[trim($x)] = trim($x);
        }
    }
    $baru = 0;
    foreach ($found as $name) {
        $cek = $pdo->prepare('SELECT id FROM wbm_regions WHERE name=?'); $cek->execute([$name]);
        if (!$cek->fetch()) {
            $s = $pdo->prepare('INSERT INTO wbm_regions(name,keyword) VALUES(?,?)'); $s->execute([$name, $name]); $baru++;
        }
    }
    return $baru;
}
$pdo=db();
$flash = '';
try {
    // PAKAI fetch(), JANGAN rowCount() - rowCount() di awebserver sering salah baca jadi 0 dan install.sql jalan terus + hapus data
    $needInstall = false;
    foreach (['wbm_customers','wbm_regions','wbm_incidents','wbm_incident_recipients'] as $t) {
        $check = $pdo->query("SHOW TABLES LIKE '".$t."'");
        if (!$check || !$check->fetch()) { $needInstall = true; break; }
    }
    if ($needInstall) {
        $sqlFile = __DIR__.'/install.sql';
        if (is_file($sqlFile)) $pdo->exec(file_get_contents($sqlFile));
    }
} catch (Throwable $e) { $flash='DB Error: '.$e->getMessage(); }

if ($_SERVER['REQUEST_METHOD']==='POST') {
    checkCsrf();
    try {
        $action=$_POST['action']??'';
        if($action==='import'){
            if(empty($_FILES['datafile']['tmp_name']) || $_FILES['datafile']['error']!==UPLOAD_ERR_OK) throw new RuntimeException('Pilih file ekspor e-Billing terlebih dahulu.');
            $n=importHtml($_FILES['datafile']['tmp_name']); flash("Import selesai. {$n} baris pelanggan diproses."); go('#bagian1');
        } elseif($action==='region'){
            $name=trim($_POST['name']??''); $keyword=trim($_POST['keyword']??'');
            if($name==='') throw new RuntimeException('Nama wilayah wajib diisi.');
            $cek=$pdo->prepare('SELECT id FROM wbm_regions WHERE name=?'); $cek->execute([$name]);
            if($cek->fetch()){ $s=$pdo->prepare('UPDATE wbm_regions SET keyword=? WHERE name=?'); $s->execute([$keyword?:null,$name]); }
            else { $s=$pdo->prepare('INSERT INTO wbm_regions(name,keyword) VALUES(?,?)'); $s->execute([$name,$keyword?:null]); }
            flash('Wilayah berhasil disimpan: '.$name); go('#bagian2');
        } elseif($action==='auto_create_regions'){
            // Paksa buat ulang dari alamat, walau sudah ada wilayah
            $pdo->exec("DELETE FROM wbm_regions WHERE id NOT IN (SELECT DISTINCT region_id FROM wbm_customers WHERE region_id IS NOT NULL)");
            $rows=$pdo->query("SELECT address, site_name FROM wbm_customers")->fetchAll(); $found=[];
            foreach($rows as $row){
                $text=$row['address'].' '.$row['site_name'];
                if(preg_match_all('/Blok\.?\s*([A-Z0-9]+)/i',$text,$m)) foreach($m[0] as $x) $found[trim($x)]=trim($x);
                if(preg_match_all('/Kp\.?\s*([A-Za-z ]+)/',$text,$m2)) foreach($m2[0] as $x){ $x=trim(preg_replace('/\s+/',' ',$x)); if(strlen($x)>4 && strlen($x)<30) $found[$x]=$x; }
                if(preg_match_all('/Perumahan\s+([A-Za-z ]+)/i',$text,$m3)) foreach($m3[0] as $x) $found[trim($x)]=trim($x);
                if(preg_match_all('/Server\s*([0-9]+)/i',$text,$m4)) foreach($m4[0] as $x) $found[trim($x)]=trim($x);
            }
            $baru=0; foreach($found as $name){ $cek=$pdo->prepare('SELECT id FROM wbm_regions WHERE name=?'); $cek->execute([$name]); if(!$cek->fetch()){ $s=$pdo->prepare('INSERT INTO wbm_regions(name,keyword) VALUES(?,?)'); $s->execute([$name,$name]); $baru++; } }
            flash("Wilayah otomatis dibuat: {$baru} wilayah baru dari alamat. Total terdeteksi: ".count($found)."."); go('#bagian2');
        } elseif($action==='assign'){
            $id=(int)($_POST['customer_id']??0); $rid=(int)($_POST['region_id']??0);
            $newRegion = trim($_POST['new_region'] ?? '');
            if($newRegion!==''){
                $cek=$pdo->prepare('SELECT id FROM wbm_regions WHERE name=?'); $cek->execute([$newRegion]);
                $row=$cek->fetch();
                if($row){ $rid=(int)$row['id']; }
                else { $s=$pdo->prepare('INSERT INTO wbm_regions(name,keyword) VALUES(?,?)'); $s->execute([$newRegion,$newRegion]); $rid=(int)$pdo->lastInsertId(); }
                flash('Wilayah baru dibuat & dipakai: '.$newRegion);
            } else {
                flash('Wilayah pelanggan diperbarui.');
            }
            $s=$pdo->prepare('UPDATE wbm_customers SET region_id=? WHERE id=?'); $s->execute([$rid?:null,$id]);
            go('#bagian3');
        } elseif($action==='auto_map'){
            $regions=$pdo->query('SELECT id,keyword FROM wbm_regions WHERE keyword IS NOT NULL AND keyword<>""')->fetchAll(); $changed=0;
            foreach($regions as $r){
                $u=$pdo->prepare('UPDATE wbm_customers SET region_id=? WHERE region_id IS NULL AND (address LIKE ? OR site_name LIKE ?)');
                $u->execute([$r['id'],"%".$r['keyword']."%","%".$r['keyword']."%"]);
                $changed += $u->rowCount();
            }
            flash("Pemetaan otomatis selesai: {$changed} pelanggan cocok."); go('#bagian2');
        } elseif($action==='incident'){
            $rid=(int)($_POST['region_id'] ?? 0); $title=trim($_POST['title']??'Gangguan jaringan'); $type=trim($_POST['incident_type']??'Gangguan jaringan'); $desc=trim($_POST['description']??'Tim teknisi sedang melakukan pengecekan dan penanganan.');
            if(!$rid || !$title) throw new RuntimeException('Pilih wilayah dan isi judul gangguan.');
            if (isTestMode() && testNumber() === '') throw new RuntimeException('MODE UJI aktif tapi test_number di config.php kosong.');
            $q=$pdo->prepare("SELECT COUNT(*) FROM wbm_customers WHERE region_id=? AND phone<>'' AND subscription_status NOT IN ('Off','Nonaktif','Tidak Aktif')"); $q->execute([$rid]); $total=(int)$q->fetchColumn();
            if(!$total) throw new RuntimeException('Tidak ada pelanggan aktif dengan nomor utama pada wilayah tersebut.');
            $s=$pdo->prepare("INSERT INTO wbm_incidents(title,region_id,incident_type,description) VALUES(?,?,?,?)"); $s->execute([$title,$rid,$type,$desc]); $iid=(int)$pdo->lastInsertId();
            $q=$pdo->prepare("SELECT id,customer_name,phone FROM wbm_customers WHERE region_id=? AND phone<>'' AND subscription_status NOT IN ('Off','Nonaktif','Tidak Aktif')"); $q->execute([$rid]); $recipients=$q->fetchAll();
            $rname=$pdo->prepare('SELECT name FROM wbm_regions WHERE id=?'); $rname->execute([$rid]); $rn=$rname->fetchColumn();
            $incident=['region_name'=>$rn,'incident_type'=>$type,'description'=>$desc];
            $ins=$pdo->prepare("INSERT INTO wbm_incident_recipients(incident_id,customer_id,phone,customer_name,notice_type) VALUES(?,?,?,?, 'incident')");
            $sent=0;$failed=0;$queued=0; $testSent=false;
            foreach($recipients as $r){
                $phone=normPhone($r['phone']); $ins->execute([$iid,$r['id'],$phone,$r['customer_name']]);
                if(isTestMode()){
                    if ($testSent) { $status='queued'; $body='Mode uji: hanya 1 pesan contoh dikirim ke nomor uji.'; $queued++; }
                    else { $result=sendFonnte(testNumber(), noticeText($incident)); $status=$result['ok']?'sent':'failed'; $body=$result['body']; $testSent=true; if($status==='sent') $sent++; else $failed++; }
                } else {
                    $result=sendFonnte($phone, noticeText($incident)); $status=$result['ok']?'sent':'failed'; $body=$result['body'];
                    if($status==='sent') $sent++; else $failed++;
                }
                $up=$pdo->prepare("UPDATE wbm_incident_recipients SET send_status=?,provider_response=?,sent_at=IF(?='sent',NOW(),NULL) WHERE incident_id=? AND customer_id=? AND notice_type='incident'");
                $up->execute([$status,substr($body,0,4000),$status,$iid,$r['id']]);
                if($status==='sent') usleep(800000);
            }
            flash("Gangguan dibuat. Target {$total}; berhasil {$sent}; gagal {$failed}; antre {$queued}. ".(isTestMode()?'MODE UJI AKTIF: hanya 1 pesan dikirim ke nomor uji.':''));
            go('#bagian4');
        } elseif($action==='resolve'){
            $iid=(int)($_POST['incident_id'] ?? 0);
            if (isTestMode() && testNumber() === '') throw new RuntimeException('MODE UJI aktif tapi test_number di config.php kosong.');
            $s=$pdo->prepare("SELECT i.*,r.name AS region_name FROM wbm_incidents i JOIN wbm_regions r ON r.id=i.region_id WHERE i.id=?"); $s->execute([$iid]); $inc=$s->fetch();
            if(!$inc) throw new RuntimeException('Laporan gangguan tidak ditemukan.');
            $s=$pdo->prepare("SELECT * FROM wbm_incident_recipients WHERE incident_id=? AND notice_type='incident' AND send_status='sent'"); $s->execute([$iid]); $list=$s->fetchAll();
            $sent=0;$failed=0;$queued=0; $testSent=false;
            foreach($list as $r){
                if (isTestMode() && $testSent) { $status='queued'; $body='Mode uji: hanya 1 pesan pemulihan dikirim ke nomor uji.'; $queued++; }
                else {
                    $phone=isTestMode()?testNumber():$r['phone']; $result=sendFonnte($phone,noticeText($inc,true)); $status=$result['ok']?'sent':'failed'; $body=$result['body'];
                    if (isTestMode()) $testSent=true; if($status==='sent') $sent++; else $failed++;
                }
                $ins=$pdo->prepare("INSERT INTO wbm_incident_recipients(incident_id,customer_id,phone,customer_name,notice_type,send_status,provider_response,sent_at) VALUES(?,?,?,?, 'recovery',?,?,IF(?='sent',NOW(),NULL)) ON DUPLICATE KEY UPDATE send_status=VALUES(send_status),provider_response=VALUES(provider_response),sent_at=VALUES(sent_at)");
                $ins->execute([$iid,$r['customer_id'],$r['phone'],$r['customer_name'],$status,substr($body,0,4000),$status]);
                if($status==='sent') usleep(800000);
            }
            $pdo->prepare("UPDATE wbm_incidents SET status='resolved',resolved_at=NOW() WHERE id=?")->execute([$iid]);
            flash("Pemulihan diproses. Berhasil {$sent}; gagal {$failed}; antre {$queued}.".(isTestMode()?' MODE UJI AKTIF: hanya 1 pesan ke nomor uji.':''));
            go('#bagian5');
        }
    } catch(Throwable $e){ flash('Gagal: '.$e->getMessage()); go(); }
    go();
}
// Auto-create jalan di sini, sebelum dropdown dibaca
autoCreateRegionsFromAddresses($pdo);
$regions=$pdo->query('SELECT * FROM wbm_regions ORDER BY name')->fetchAll();
$total=(int)$pdo->query('SELECT COUNT(*) FROM wbm_customers')->fetchColumn();
$unmapped=(int)$pdo->query('SELECT COUNT(*) FROM wbm_customers WHERE region_id IS NULL')->fetchColumn();
$incidents=$pdo->query("SELECT i.*,r.name region_name,(SELECT COUNT(*) FROM wbm_incident_recipients x WHERE x.incident_id=i.id AND x.notice_type='incident') target,(SELECT COUNT(*) FROM wbm_incident_recipients x WHERE x.incident_id=i.id AND x.notice_type='incident' AND x.send_status='sent') sent FROM wbm_incidents i JOIN wbm_regions r ON r.id=i.region_id ORDER BY i.id DESC LIMIT 30")->fetchAll();
$page = max(1,(int)($_GET['page']??1));
$perPage = 20; $offset = ($page-1)*$perPage;
$search = trim($_GET['q']??'');
$where=''; $params=[];
if($search!==''){ $where="WHERE c.customer_name LIKE ? OR c.customer_code LIKE ? OR c.address LIKE ?"; $params=["%$search%","%$search%","%$search%"]; }
$cntStmt=$pdo->prepare("SELECT COUNT(*) FROM wbm_customers c $where"); $cntStmt->execute($params); $totalFiltered=(int)$cntStmt->fetchColumn();
$totalPages = max(1,(int)ceil($totalFiltered/$perPage));
if($page>$totalPages){ $page=$totalPages; $offset=($page-1)*$perPage; }
$st=$pdo->prepare("SELECT c.*,r.name region_name FROM wbm_customers c LEFT JOIN wbm_regions r ON r.id=c.region_id $where ORDER BY c.customer_name LIMIT $perPage OFFSET $offset");
$st->execute($params); $customers=$st->fetchAll();
if($flash==='') $flash=getFlash();
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($cfg['app_name']??'WBM.NET')?></title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f3f6fb;color:#172033;font:14px Arial,sans-serif}.wrap{max-width:1250px;margin:auto;padding:20px}.head{background:linear-gradient(120deg,#0f2747,#1456a0);color:white;padding:22px;border-radius:16px;margin-bottom:18px}.head h1{margin:0 0 6px;font-size:23px}.muted{color:#718096}.head .muted{color:#dbeafe}.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px}.stat,.card{background:white;border:1px solid #e3eaf3;border-radius:14px;padding:16px}.stat b{display:block;font-size:25px;margin-top:6px}.card{margin-bottom:16px;overflow:visible}.card h2{font-size:17px;margin:0 0 14px}.row{display:flex;gap:10px;flex-wrap:wrap}.field{display:flex;flex-direction:column;gap:6px;flex:1;min-width:170px;margin-bottom:10px}input,select,textarea{border:1px solid #cbd5e1;border-radius:8px;padding:10px;font:inherit;width:100%;background:#fff}textarea{min-height:78px}.btn{border:0;border-radius:8px;padding:10px 14px;background:#1764bd;color:white;font-weight:bold;cursor:pointer}.btn.green{background:#16834b}.btn.gray{background:#475569}.btn:disabled{opacity:.6}.notice{padding:12px;background:#eaf3ff;border-radius:9px;margin-bottom:14px}.warn{background:#fff7df;color:#805b00}.tablewrap{overflow:auto;max-height:520px;border:1px solid #e8edf4;border-radius:10px}.tablewrap table{margin:0}.tablewrap th{position:sticky;top:0;z-index:2;background:#f7f9fc}table{border-collapse:collapse;width:100%;min-width:760px}th,td{padding:9px;border-bottom:1px solid #e8edf4;text-align:left;font-size:13px}th{background:#f7f9fc}.tag{padding:4px 8px;border-radius:20px;background:#e8f1ff;color:#1456a0;display:inline-block;margin:2px}.small{font-size:12px}.inline{display:inline}
.cust-card{display:none;border:1px solid #e3eaf3;border-radius:12px;padding:12px;margin-bottom:10px;background:#f8fafc}
.cust-card b{font-size:14px}.cust-card .muted{font-size:12px}.cust-card select{margin:8px 0}
@media(max-width:700px){.wrap{padding:12px}.grid{grid-template-columns:1fr 1fr}.head h1{font-size:20px}.tablewrap{display:none}.cust-card{display:block}}
</style></head><body><div class="wrap">
<div class="head"><h1>WBM.NET · Notifikasi Gangguan</h1><div class="muted">Import data e-Billing, kelompokkan wilayah, dan kirim pemberitahuan WhatsApp.</div></div>
<?php if($flash):?><div class="notice"><?=h($flash)?></div><?php endif;?>
<?php if(isTestMode()):?><div class="notice warn"><b>MODE UJI AKTIF.</b> Hanya 1 pesan dikirim ke nomor uji <?=h(testNumber()?:'belum diisi')?>, sisanya antre.</div><?php endif;?>
<div class="grid"><div class="stat">Data pelanggan<b><?=number_format($total)?></b></div><div class="stat">Wilayah terdaftar<b><?=count($regions)?></b></div><div class="stat">Belum dipetakan<b><?=number_format($unmapped)?></b></div></div>

<section class="card" id="bagian1"><h2>1. Import ekspor e-Billing (.bin / HTML)</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="import"><div class="row"><div class="field"><input type="file" name="datafile" accept=".bin,.html,.htm" required></div><button class="btn">Import / Perbarui Data</button></div></form></section>

<section class="card" id="bagian2"><h2>2. Wilayah - Otomatis dari Alamat</h2>
<p class="muted small">Tidak wajib isi manual lagi. Wilayah sudah dibuat otomatis dari alamat pelanggan (Blok. / Kp. / Perumahan / Server). Kalau ada yang kurang, tambahkan manual di bawah atau langsung dari kartu pelanggan.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="auto_create_regions"><button class="btn green">Buat Ulang Wilayah Otomatis dari Alamat</button></form><br>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="region"><div class="row"><div class="field"><label>Nama wilayah (manual, opsional)</label><input name="name" placeholder="Contoh: Blok. 05"></div><div class="field"><label>Kata kunci untuk pemetaan otomatis</label><input name="keyword" placeholder="Contoh: Blok. 05"></div><button class="btn">Simpan Wilayah</button></div></form>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="auto_map"><button class="btn gray">Jalankan Pemetaan Otomatis</button> <span class="muted small">Pasangkan pelanggan ke wilayah berdasarkan kata kunci.</span></form>
<?php if($regions):?><p><?php foreach($regions as $r):?><span class="tag"><?=h($r['name'])?></span> <?php endforeach;?></p><?php else:?><p class="muted small">Belum ada wilayah. Klik tombol hijau di atas.</p><?php endif;?></section>

<section class="card" id="bagian3"><h2>3. Periksa dan petakan pelanggan</h2>
<form method="get" class="row"><input name="q" value="<?=h($search)?>" placeholder="Cari nama / ID / alamat..." style="flex:1"><button class="btn">Cari</button><?php if($search!==''):?><a href="?"><button type="button" class="btn gray">Reset</button></a><?php endif;?></form>
<div class="muted small">Halaman <?=$page?> dari <?=$totalPages?> • Menampilkan <?=count($customers)?> dari <?=$totalFiltered?> pelanggan • 20 per halaman.</div>
<div class="row" style="margin:10px 0">
<?php if($page>1):?><a href="?page=<?=$page-1?>&q=<?=urlencode($search)?>#bagian3"><button class="btn gray" type="button">← Sebelumnya</button></a><?php endif;?>
<?php if($page<$totalPages):?><a href="?page=<?=$page+1?>&q=<?=urlencode($search)?>#bagian3"><button class="btn" type="button">Berikutnya →</button></a><?php endif;?>
</div>

<div class="tablewrap"><table><thead><tr><th>ID</th><th>Nama</th><th>Telepon</th><th>Alamat / Lokasi</th><th>ODP</th><th>Wilayah</th><th>Simpan</th></tr></thead><tbody>
<?php foreach($customers as $c):?><tr><td><?=h($c['customer_code'])?></td><td><?=h($c['customer_name'])?></td><td><?=h($c['phone'])?></td><td><?=h($c['address'])?> / <?=h($c['site_name'])?></td><td><?=h($c['odp_name'])?></td><td colspan="2"><form method="post" class="inline"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="assign"><input type="hidden" name="customer_id" value="<?=$c['id']?>"><select name="region_id"><option value="0">Belum dipetakan</option><?php foreach($regions as $r):?><option value="<?=$r['id']?>" <?=$c['region_id']==$r['id']?'selected':''?>><?=h($r['name'])?></option><?php endforeach;?></select> <button class="btn">Simpan</button></form></td></tr><?php endforeach;?>
</tbody></table></div>

<?php foreach($customers as $c):?>
<div class="cust-card">
  <b><?=h($c['customer_name'])?></b> <span class="muted">(<?=h($c['customer_code'])?>)</span><br>
  <span class="muted"><?=h($c['phone'])?> • <?=h($c['odp_name'])?></span><br>
  <span class="small"><?=h($c['address'])?> / <?=h($c['site_name'])?></span><br>
  <span class="small"><b>Wilayah sekarang:</b> <?=h($c['region_name'] ?: 'Belum dipetakan')?></span>
  <form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="assign"><input type="hidden" name="customer_id" value="<?=$c['id']?>"><select name="region_id"><option value="0">Belum dipetakan</option><?php foreach($regions as $r):?><option value="<?=$r['id']?>" <?=$c['region_id']==$r['id']?'selected':''?>><?=h($r['name'])?></option><?php endforeach;?></select><input name="new_region" placeholder="Atau ketik wilayah baru, contoh: Blok. 12"><button class="btn" style="width:100%">Simpan Wilayah</button><span class="muted small">Kalau isi kolom wilayah baru di atas, wilayah itu langsung dibuat & dipakai.</span></form>
</div>
<?php endforeach;?>
<div class="row" style="margin-top:10px">
<?php if($page>1):?><a href="?page=<?=$page-1?>&q=<?=urlencode($search)?>#bagian3"><button class="btn gray" type="button">← Sebelumnya</button></a><?php endif;?>
<?php if($page<$totalPages):?><a href="?page=<?=$page+1?>&q=<?=urlencode($search)?>#bagian3"><button class="btn" type="button">Berikutnya →</button></a><?php endif;?>
</div>
</section>

<section class="card" id="bagian4"><h2>4. Buat gangguan dan kirim WhatsApp</h2><form method="post" onsubmit="return confirm('Pastikan wilayah dan jumlah pelanggan sudah benar. Lanjutkan pengiriman?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="incident"><div class="row"><div class="field"><label>Judul</label><input name="title" value="Gangguan jaringan internet" required></div><div class="field"><label>Wilayah terdampak</label><select name="region_id" required><option value="">Pilih wilayah</option><?php foreach($regions as $r):?><option value="<?=$r['id']?>"><?=h($r['name'])?></option><?php endforeach;?></select></div><div class="field"><label>Jenis gangguan</label><select name="incident_type"><option>Gangguan kabel FO</option><option>Gangguan ODP</option><option>Gangguan perangkat jaringan</option><option>Gangguan upstream/provider</option><option>Gangguan listrik</option><option>Gangguan jaringan lainnya</option></select></div></div><div class="field"><label>Keterangan</label><textarea name="description">Tim teknisi sedang melakukan pengecekan dan penanganan.</textarea></div><button class="btn green">Buat Gangguan & Kirim WhatsApp</button></form></section>

<section class="card" id="bagian5"><h2>5. Riwayat gangguan</h2><div class="tablewrap"><table><thead><tr><th>Tanggal</th><th>Gangguan</th><th>Wilayah</th><th>Status</th><th>Target</th><th>Berhasil</th><th>Aksi</th></tr></thead><tbody><?php foreach($incidents as $i):?><tr><td><?=h($i['created_at'])?></td><td><?=h($i['title'])?></td><td><?=h($i['region_name'])?></td><td><?=h($i['status'])?></td><td><?=$i['target']?></td><td><?=$i['sent']?></td><td><?php if($i['status']==='active'):?><form method="post" onsubmit="return confirm('Kirim pesan pemulihan kepada pelanggan yang berhasil menerima pesan gangguan?')"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="resolve"><input type="hidden" name="incident_id" value="<?=$i['id']?>"><button class="btn green">Kirim Pemulihan</button></form><?php else:?>Selesai<?php endif;?></td></tr><?php endforeach;?></tbody></table></div></section>
</div>
</body></html>