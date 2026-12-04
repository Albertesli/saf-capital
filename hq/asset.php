<?php
declare(strict_types=1);
require __DIR__.'/core.php';
$id=$_GET['id']??'';
if(!preg_match('/^[a-f0-9]{64}$/D',$id)||!is_file(privateDir().'/hq.sqlite')){http_response_code(404);exit;}
$q=db()->prepare('SELECT bytes,mime,public FROM assets WHERE id=?');$q->execute([$id]);$a=$q->fetch(PDO::FETCH_ASSOC);
if(!$a){http_response_code(404);exit;}
if(!$a['public']){startHQ();if(!user()){http_response_code(404);exit;}}else{header('Cache-Control: public, max-age=604800, immutable');}
header('Content-Type: '.$a['mime']);header('X-Content-Type-Options: nosniff');echo $a['bytes'];
