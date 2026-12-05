<?php
declare(strict_types=1);
require __DIR__.'/core.php';require __DIR__.'/integrations.php';require __DIR__.'/visitors.php';require __DIR__.'/funnel.php';
startHQ();
if(!user())jsonResponse(['error'=>'Masuk ke HQ untuk membuka laporan.'],401);
session_write_close();
try{
    $start=$_GET['start']??'';$end=$_GET['end']??'';
    foreach([$start,$end] as $v){
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
        if(!$d||$d->format('Y-m-d')!==$v)throw new DomainException('Tanggal tidak valid.');
    }
    if($start>$end||strtotime($end)-strtotime($start)>89*86400)throw new DomainException('Pilih rentang 1–90 hari.');
    $result=$_GET['result']??'landing_page_view';
    if(!isset(RESULTS[$result]))throw new DomainException('Jenis hasil tidak valid.');
    if(($_GET['type']??'')==='funnel')jsonResponse(funnelSource($_GET['part']??'',$start,$end));
    if(($_GET['type']??'')==='meta')jsonResponse(metaReport($start,$end,$result));
    if(($_GET['type']??'')==='web'){
        if(($_GET['source']??'site')==='ga4')jsonResponse(gaReport($start,$end));
        jsonResponse(visitorReport($start,$end));
    }
    jsonResponse(['error'=>'Laporan tidak ditemukan.'],404);
}catch(DomainException $e){jsonResponse(['error'=>$e->getMessage()],422);}catch(Throwable $e){jsonResponse(['error'=>'Laporan belum tersedia. Periksa koneksi layanan.'],502);}
