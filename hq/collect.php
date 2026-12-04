<?php
declare(strict_types=1);
require __DIR__.'/core.php';
require __DIR__.'/visitors.php';

header('Cache-Control: no-store');
if($_SERVER['REQUEST_METHOD']!=='POST'){
    header('Allow: POST');http_response_code(405);exit;
}
$origin=$_SERVER['HTTP_ORIGIN']??'';
$local=PHP_SAPI==='cli-server' && $origin==='http://'.($_SERVER['HTTP_HOST']??'');
if(!$local && !in_array($origin,['https://safcapital.id','https://www.safcapital.id'],true)){
    http_response_code(403);exit;
}
if(($_SERVER['HTTP_DNT']??'')==='1' || ($_SERVER['HTTP_SEC_GPC']??'')==='1'){
    http_response_code(204);exit;
}
if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json')){
    http_response_code(415);exit;
}
$raw=file_get_contents('php://input',false,null,0,8193);
if(strlen($raw)>8192){http_response_code(413);exit;}
try{
    $hit=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($hit) || !is_array($hit['utm']??[]))throw new DomainException();
    recordPage($hit);
    http_response_code(204);
}catch(DomainException|JsonException $e){http_response_code(400);}
catch(Throwable $e){http_response_code(503);}

