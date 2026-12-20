<?php
error_reporting(E_ALL); ini_set('display_errors','1');
$cfg = require __DIR__.'/config.php';
$pdo = new PDO('mysql:host='.$cfg['db_host'].';dbname='.$cfg['db_name'].';charset=utf8mb4', $cfg['db_user'], $cfg['db_pass']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "1. Cek tabel...<br>";
print_r($pdo->query("SHOW CREATE TABLE wbm_regions")->fetch());

echo "<br><br>2. Coba insert...<br>";
$s = $pdo->prepare('INSERT INTO wbm_regions(name,keyword) VALUES(?,?) ON DUPLICATE KEY UPDATE keyword=VALUES(keyword)');
$s->execute(['Kp. Muncang TEST','Kp. Muncang']);
echo "BERHASIL, id: ".$pdo->lastInsertId();

echo "<br><br>3. Isi tabel...<br>";
print_r($pdo->query("SELECT * FROM wbm_regions")->fetchAll());