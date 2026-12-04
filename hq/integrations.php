<?php
declare(strict_types=1);
const RESULTS=['landing_page_view'=>'Landing page view','link_click'=>'Klik tautan','offsite_conversion.fb_pixel_add_to_cart'=>'Add to cart','offsite_conversion.fb_pixel_purchase'=>'Purchase','lead'=>'Lead'];
function api(string $url,array $headers=[],?string $body=null): array {
    $c=curl_init($url);
    curl_setopt_array($c,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>6,CURLOPT_TIMEOUT=>22]);
    if($body!==null)curl_setopt($c,CURLOPT_POSTFIELDS,$body);
    $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);
    if($raw===false || $status<200 || $status>=300){
        $source=parse_url($url,PHP_URL_HOST);
        throw new DomainException("$source mengembalikan HTTP $status. Periksa kredensial, izin baca, kuota, dan ID di Pengaturan.");
    }
    return json_decode($raw,true,512,JSON_THROW_ON_ERROR);
}
function metaReport(string $start,string $end,string $result): array {
    $id=setting('meta_id');$token=setting('meta_token');
    if(!$id||!$token)throw new DomainException('Hubungkan akun iklan Meta di Pengaturan.');
    $args=['level'=>'campaign','fields'=>'campaign_id,campaign_name,account_currency,spend,impressions,clicks,inline_link_clicks,actions','limit'=>250,'time_range'=>json_encode(['since'=>$start,'until'=>$end])];
    $rows=[];$seen=[];$totals=array_fill_keys(['spend','impressions','clicks','links','lpv','results'],0);$currency=null;
    do {
        $page=api('https://graph.facebook.com/v25.0/act_'.$id.'/insights?'.http_build_query($args),['Authorization: Bearer '.$token]);
        if(!isset($page['data']))throw new DomainException('Laporan kampanye tidak tersedia.');
        foreach($page['data'] as $r){
            $a=array_column($r['actions']??[],'value','action_type');
            $n=['spend'=>(float)$r['spend'],'impressions'=>(int)$r['impressions'],'clicks'=>(int)$r['clicks'],'links'=>(int)($r['inline_link_clicks']??0),'lpv'=>(int)($a['landing_page_view']??0),'results'=>(int)($result==='link_click'?($r['inline_link_clicks']??0):($a[$result]??0))];
            foreach($n as $k=>$v)$totals[$k]+=$v;
            $rows[]=['name'=>$r['campaign_name']]+$n;
            $currency=$r['account_currency'];
        }
        if(empty($page['paging']['next']))break;
        $after=$page['paging']['cursors']['after']??'';
        if(!$after||isset($seen[$after]))throw new DomainException('Meta belum mengembalikan laporan lengkap.');
        $seen[$after]=true;$args['after']=$after;
    }while(true);
    usort($rows,fn($a,$b)=>$b['spend']<=>$a['spend']);
    return compact('rows','totals','currency');
}
function googleToken(): string {
    $sa=json_decode(setting('ga_key','{}'),true);
    if(empty($sa['private_key'])||!setting('ga_id'))throw new DomainException('Hubungkan properti GA4 di Pengaturan.');
    $enc=fn($v)=>rtrim(strtr(base64_encode($v),'+/','-_'),'=');
    $aud='https://oauth2.googleapis.com/token';
    $payload=$enc('{"alg":"RS256","typ":"JWT"}').'.'.$enc(json_encode(['iss'=>$sa['client_email'],'scope'=>'https://www.googleapis.com/auth/analytics.readonly','aud'=>$aud,'iat'=>time(),'exp'=>time()+3600]));
    if(!openssl_sign($payload,$sig,$sa['private_key'],OPENSSL_ALGO_SHA256))throw new DomainException('Kunci Google tidak valid.');
    $r=api($aud,['Content-Type: application/x-www-form-urlencoded'],http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$payload.'.'.$enc($sig)]));
    return $r['access_token'];
}
function gaFilter(string $dim,string $value,string $match='EXACT'): array {
    return ['filter'=>['fieldName'=>$dim,'stringFilter'=>['matchType'=>$match,'value'=>$value]]];
}
function gaRows(string $token,string $start,string $end,array $dims,array $metrics,array $filters): array {
    $named=fn($n)=>['name'=>$n];$filters[]=gaFilter('hostName','(www[.])?safcapital[.]id','FULL_REGEXP');
    $req=['dateRanges'=>[['startDate'=>$start,'endDate'=>$end]],'dimensions'=>array_map($named,$dims),'metrics'=>array_map($named,$metrics),'dimensionFilter'=>['andGroup'=>['expressions'=>$filters]],'limit'=>10000];
    $rows=[];
    do {
        $req['offset']=count($rows);
        $r=api('https://analyticsdata.googleapis.com/v1beta/properties/'.setting('ga_id').':runReport',['Authorization: Bearer '.$token,'Content-Type: application/json'],json_encode($req));
        foreach($r['rows']??[] as $row)$rows[]=array_merge(array_column($row['dimensionValues']??[],'value'),array_map('intval',array_column($row['metricValues'],'value')));
        if(count($rows)>=($r['rowCount']??0))break;
        if(empty($r['rows']))throw new DomainException('GA4 belum mengembalikan semua baris.');
    }while(true);
    return $rows;
}
function gaReport(string $start,string $end): array {
    $t=googleToken();$get=fn($d,$m,$f=[])=>gaRows($t,$start,$end,$d,$m,$f);
    $pv=gaFilter('eventName','page_view');
    $pages=$get(['pagePath'],['totalUsers','screenPageViews'],[$pv]);
    $landings=$get(['landingPage'],['totalUsers','sessions']);
    $utm=$get(['sessionManualSource','sessionManualMedium','sessionManualCampaignName','sessionManualTerm','sessionManualAdContent'],['totalUsers','sessions']);
    $paths=['Homepage'=>'/(index[.]html|homepage[.]html)?','Market Outlook'=>'/market-outlook[.]html','Exclusive'=>'/exclusive[.]html'];
    $transitions=[];$onward=[];
    foreach($paths as $name=>$path){
        $filters=[$pv,gaFilter('pageReferrer','https?://(www[.])?safcapital[.]id'.$path.'([?#].*)?','FULL_REGEXP'),['notExpression'=>gaFilter('pagePath',$path,'FULL_REGEXP')]];
        foreach($get(['pagePath'],['totalUsers'],$filters) as $row)$transitions[]=[$name,$row[0],$row[1]];
        $sum=$get([],['totalUsers'],$filters);$onward[]=[$name,$sum[0][0]??0];
    }
    return compact('pages','landings','utm','transitions','onward');
}
