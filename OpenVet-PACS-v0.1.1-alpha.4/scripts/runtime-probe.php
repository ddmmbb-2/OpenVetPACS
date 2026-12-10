<?php
declare(strict_types=1);
// Served only by the loopback-only Phase 1 test Apache via an explicit Alias.
if (PHP_SAPI !== 'cli' && (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true) || !preg_match('/^(127\.0\.0\.1|localhost)(:\d+)?$/D', $_SERVER['HTTP_HOST'] ?? ''))) { http_response_code(404); exit; }
if (PHP_SAPI !== 'cli') { header('Content-Type: application/json'); header('Cache-Control: no-store'); }
try {
    if (PHP_VERSION_ID < 80500 || PHP_VERSION_ID >= 80600 || PHP_INT_SIZE !== 8 || !PHP_ZTS) throw new RuntimeException('PHP 8.5 x64 Thread Safe required');
    foreach (['pdo_sqlite','sqlite3','zip','session'] as $ext) if (!extension_loaded($ext)) throw new RuntimeException('Missing extension: '.$ext);
    foreach (['proc_open','proc_get_status','proc_close','proc_terminate'] as $fn) if (!function_exists($fn)) throw new RuntimeException('Missing function: '.$fn);
    if (php_ini_scanned_files()) throw new RuntimeException('Unexpected additional INI files');
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE test (n INTEGER); INSERT INTO test VALUES (42)');
    if ((int)$db->query('SELECT n FROM test')->fetchColumn() !== 42) throw new RuntimeException('PDO SQLite test failed');
    $temp = tempnam(sys_get_temp_dir(), 'ovp');
    if ($temp === false) throw new RuntimeException('Temp file failed');
    try {
        $z = new ZipArchive();
        if ($z->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('ZIP create failed');
        $z->addFromString('probe.txt','OK'); $z->close();
        if ($z->open($temp) !== true) throw new RuntimeException('ZIP read failed');
        $ok = $z->getFromName('probe.txt') === 'OK'; $z->close();
        if (!$ok) throw new RuntimeException('ZIP content mismatch');
    } finally { @unlink($temp); }
    if (PHP_SAPI !== 'cli') {
        session_name('OVP_RUNTIME_TEST');
        if (!session_start()) throw new RuntimeException('Session failed');
        $_SESSION['probe'] = 1; session_destroy();
    }
    $root = dirname(__DIR__);
    $php = $root.'/php/php.exe'; $ini = php_ini_loaded_file(); $ext = ini_get('extension_dir');
    if (!$ini || !is_file($php)) throw new RuntimeException('Missing isolated runtime path');
    $stdout = tempnam(sys_get_temp_dir(), 'ovp-out'); $stderr = tempnam(sys_get_temp_dir(), 'ovp-err');
    if ($stdout === false || $stderr === false) throw new RuntimeException('Child log creation failed');
    try {
        $p = proc_open([$php,'-c',$ini,'-d','extension_dir='.$ext,'-f',$root.'/core/service-php-probe.php'], [0=>['file','NUL','r'],1=>['file',$stdout,'w'],2=>['file',$stderr,'w']], $pipes, $root, null, ['bypass_shell'=>true]);
        if (!is_resource($p)) throw new RuntimeException('Child launch failed');
        $deadline = microtime(true) + 15;
        do { $status = proc_get_status($p); if (!$status['running']) break; usleep(50000); } while (microtime(true) < $deadline);
        if ($status['running']) { proc_terminate($p); proc_close($p); throw new RuntimeException('Child timed out'); }
        $closed = proc_close($p); $code = $status['exitcode'] >= 0 ? $status['exitcode'] : $closed;
        $out = file_get_contents($stdout); $err = file_get_contents($stderr);
        if ($code !== 0 || trim((string)$out) !== 'PACS_PHP_OK' || trim((string)$err) !== '') throw new RuntimeException('PHP child test failed: '.$err.' '.$out);
    } finally { @unlink($stdout); @unlink($stderr); }
    $privateWrite=null;
    if (PHP_SAPI !== 'cli' && is_dir($root.'/scripts/full-config')) {
        foreach ([$root.'/scripts/full-config',$root.'/OpenVet-PACS-data'] as $privateDir) {
            $file=$privateDir.'/.probe-'.bin2hex(random_bytes(12));
            try { if (file_put_contents($file,'OK',LOCK_EX)!==2 || file_get_contents($file)!=='OK') throw new RuntimeException('Private directory write probe failed: '.$privateDir); }
            finally { if (is_file($file) && !unlink($file)) throw new RuntimeException('Private probe cleanup failed'); }
        }
        $privateWrite=true;
    }
    echo json_encode(['private_write'=>$privateWrite,'ok'=>true,'sapi'=>PHP_SAPI,'version'=>PHP_VERSION,'ini'=>$ini,'ext'=>$ext,'sqlite'=>true,'zip'=>true,'child'=>true],JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    error_log('OpenVet runtime probe: '.$e->getMessage());
    if (PHP_SAPI !== 'cli') http_response_code(500);
    echo json_encode(['ok'=>false,'error'=>$e->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
    exit(1);
}
