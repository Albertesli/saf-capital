<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Jakarta');
umask(0077);
const LANDING = 'https://safcapital.id';
const SLOTS = ['market'=>'IHSG View','fundamental'=>'Fundamental','technical'=>'Teknikal','flow'=>'Broker Summary','plan'=>'Trading Plan'];
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function privateDir(): string { return getenv('SAF_HQ_DATA_DIR') ?: dirname(__DIR__,2).'/saf-hq-private'; }
function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    $dir=privateDir();
    if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('Penyimpanan privat belum tersedia.');
    $real=realpath($dir); $web=realpath($_SERVER['DOCUMENT_ROOT'] ?: __DIR__);
    if (!$real || ($web && str_starts_with($real.'/', $web.'/'))) throw new RuntimeException('Penyimpanan harus di luar web root.');
    $pdo=new PDO('sqlite:'.$real.'/hq.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("PRAGMA busy_timeout=5000;
      CREATE TABLE IF NOT EXISTS users(email TEXT PRIMARY KEY, hash TEXT NOT NULL, role TEXT NOT NULL);
      CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT NOT NULL);
      CREATE TABLE IF NOT EXISTS attempts(ip TEXT PRIMARY KEY, n INTEGER, start INTEGER);
      CREATE TABLE IF NOT EXISTS assets(id TEXT PRIMARY KEY, mime TEXT, bytes BLOB, public INTEGER DEFAULT 0);");
    return $pdo;
}
function setting(string $k,string $default=''): string {
    $q=db()->prepare('SELECT v FROM settings WHERE k=?'); $q->execute([$k]); $v=$q->fetchColumn();
    return $v===false?$default:$v;
}
function put(string $k,string $v): void { db()->prepare('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)')->execute([$k,$v]); }
function transaction(callable $fn): void {
    db()->exec('BEGIN IMMEDIATE');
    try {$fn(); db()->exec('COMMIT');} catch(Throwable $e){db()->exec('ROLLBACK');throw $e;}
}
function startHQ(): void {
    header('Cache-Control: private, no-store'); header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' https://safcapital.id blob:; script-src 'self'; style-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self'");
    ini_set('session.use_strict_mode','1');
    session_name('safhq');session_set_cookie_params(['httponly'=>true,'secure'=>($_SERVER['HTTPS']??'')==='on','samesite'=>'Strict','path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']),'/').'/']);session_start();
    if(time()-($_SESSION['seen']??time())>28800){$_SESSION=[];session_regenerate_id(true);}
    $_SESSION['seen']=time(); $_SESSION['csrf']??=bin2hex(random_bytes(32));
}
function user(): ?array {
    $q=db()->prepare('SELECT email,role FROM users WHERE email=?');$q->execute([$_SESSION['email']??'']);return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function csrf(): void {
    if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??'')))throw new DomainException('Sesi formulir berakhir. Muat ulang halaman.');
}
function csrfInput(): string {return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';}
function firstRun(): bool {return !(int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();}
function validAccount(): array {
    $email=strtolower(trim((string)($_POST['email']??''))); $pass=(string)($_POST['password']??'');
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<12||strlen($pass)>72)throw new DomainException('Isi email valid dan kata sandi sepanjang 12–72 byte.');
    return [$email,password_hash($pass,PASSWORD_DEFAULT)];
}
function login(bool $setup): void {
    $ip=hash('sha256',$_SERVER['REMOTE_ADDR']??'');
    $count=0;
    transaction(function()use($ip,&$count){
        $now=time();$q=db()->prepare('SELECT n,start FROM attempts WHERE ip=?');$q->execute([$ip]);$prev=$q->fetch(PDO::FETCH_ASSOC);
        $active=$prev && $prev['start']>$now-600;
        $count=$active?(int)$prev['n']+1:1;
        db()->prepare('INSERT OR REPLACE INTO attempts(ip,n,start) VALUES(?,?,?)')->execute([$ip,$count,$active?$prev['start']:$now]);
    });
    if($count>12)throw new DomainException('Terlalu banyak percobaan. Coba lagi dalam 10 menit.');
    $email=strtolower(trim($_POST['email']??''));
    if($setup){
        if(!hash_equals(trim(file_get_contents(__DIR__.'/setup.sha256')),hash('sha256',trim($_POST['setup_code']??''))))throw new DomainException('Kode aktivasi salah.');
        [$email,$hash]=validAccount();
        transaction(function()use($email,$hash){if(!firstRun())throw new DomainException('Admin sudah dibuat.');db()->prepare("INSERT INTO users VALUES(?,?,'admin')")->execute([$email,$hash]);});
    }else{
        $q=db()->prepare('SELECT hash FROM users WHERE email=?');$q->execute([$email]);
        if(!password_verify($_POST['password']??'',(string)$q->fetchColumn()))throw new DomainException('Email atau kata sandi salah.');
    }
    db()->prepare('DELETE FROM attempts WHERE ip=?')->execute([$ip]);session_regenerate_id(true);$_SESSION=['email'=>$email,'csrf'=>bin2hex(random_bytes(32)),'seen'=>time()];
}
function jsonResponse($data,int $code=200): never {http_response_code($code);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
