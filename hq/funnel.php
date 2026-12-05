<?php
declare(strict_types=1);

function mayarRows(string $path,array $params=[]): Generator {
    $key=setting('mayar_key');
    if(!$key)throw new DomainException('Isi API key Mayar di Pengaturan.');
    $params['limit']=100;$seen=[];
    do{
        $page=api('https://api.mayar.id/hl/v2/'.$path.'?'.http_build_query($params),['Authorization: Bearer '.$key]);
        if(!is_array($page['data']??null)||!array_key_exists('hasMore',$page))throw new DomainException('Format laporan Mayar belum dikenali.');
        yield from $page['data'];
        if(!$page['hasMore'])break;
        $cursor=$page['nextStartingAfter']??null;
        if(!$cursor||isset($seen[$cursor]))throw new DomainException('Halaman Mayar belum lengkap. Coba lagi.');
        $seen[$cursor]=true;$params['startingAfter']=$cursor;
    }while(true);
}
function productMap(): array {
    $map=[];
    foreach(['outlook'=>'Market Outlook','exclusive'=>'Exclusive'] as $key=>$product){
        foreach(array_filter(explode(',',setting('ids_'.$key))) as $id)$map[$id]=$product;
    }
    if(!$map)throw new DomainException('Isi ID produk Mayar untuk Market Outlook dan Exclusive di Pengaturan.');
    return $map;
}
function paidMeta($tracking): bool {
    if(is_string($tracking)){
        $decoded=json_decode($tracking,true);
        if(is_array($decoded))$tracking=$decoded;
        else{parse_str(ltrim($tracking,'?'),$parsed);$tracking=$parsed;}
    }
    if(!is_array($tracking))return false;
    $source=strtolower((string)($tracking['utm_source']??''));
    $medium=strtolower((string)($tracking['utm_medium']??''));
    return in_array($source,['meta','facebook','instagram','fb','ig'],true)
        && in_array($medium,['cpc','paid','paid_social','paidsocial','paid-social','cpm'],true);
}
function summarizePayments(iterable $rows,array $map,string $start,string $end): array {
    $groups=[];$seen=[];
    foreach(array_unique($map) as $name)$groups[$name]=['orders'=>0,'credit'=>0,'attributed'=>0,'tagged'=>0,'buyers'=>[],'renewals'=>[]];
    $history=[];
    foreach($rows as $r){
        $product=$map[$r['paymentLinkId']??'']??null;
        if(!$product || !in_array(strtolower($r['status']??''),['paid','settled'],true) || ($r['credit']??0)<=0)continue;
        $id=$r['paymentLinkTransactionId']??$r['transactionId']??null;
        $customer=$r['customerId']??$r['customer']['id']??null;
        if(!$id||!$customer||!is_numeric($r['createdAt']??null))throw new DomainException('Transaksi Mayar belum memiliki identitas atau tanggal lengkap.');
        if(isset($seen[$id]))continue;
        $seen[$id]=true;$day=date('Y-m-d',(int)($r['createdAt']/1000));
        if($day>$end)continue;
        $history[$product][$customer]=($history[$product][$customer]??0)+1;
        if($day<$start)continue;
        $g=&$groups[$product];$g['buyers'][$customer]=true;$g['orders']++;$g['credit']+=(int)$r['credit'];
        if(paidMeta($r['paymentLinkTransaction']['urlParamTrackingData']??null)){
            $g['tagged']++;$g['attributed']+=(int)$r['credit'];
        }
        unset($g);
    }
    foreach($groups as $p=>&$g){
        $g['renewals']=count(array_filter(array_keys($g['buyers']),fn($c)=>$history[$p][$c]>1));
        $g['buyers']=count($g['buyers']);
    }
    return $groups;
}
function importAccessFile(): void {
    $file=$_FILES['roster']??[];
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || $file['size']>2097152)throw new DomainException('Pilih CSV maksimal 2 MB.');
    $fh=fopen($file['tmp_name'],'r');$header=fgetcsv($fh,0,',','"','');
    if($header!==['product','member_id','start_date','end_date'])throw new DomainException('Header CSV harus product,member_id,start_date,end_date.');
    $items=[];$line=1;
    while(($r=fgetcsv($fh,0,',','"',''))!==false){
        $line++;if($r===[null])continue;
        if(count($r)!==4)throw new DomainException("Kolom CSV baris $line tidak lengkap.");
        [$p,$id,$start,$end]=array_map('trim',$r);
        if(!in_array($p,['outlook','exclusive'],true)||$id===''||strlen($id)>200||$end<$start)throw new DomainException("Produk, ID, atau masa akses di baris $line tidak valid.");
        foreach([$start,$end] as $v){
            $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
            if(!$d||$d->format('Y-m-d')!==$v)throw new DomainException("Tanggal di baris $line harus YYYY-MM-DD.");
        }
        $items[]=[$p==='outlook'?'Market Outlook':'Exclusive',hash('sha256',$id),$start,$end];
    }
    if(!$items)throw new DomainException('CSV kosong.');
    transaction(function()use($items){put('access_rows',json_encode($items,JSON_THROW_ON_ERROR));put('access_date',date('d/m/Y H:i'));});
}
function accessCounts(array $items,string $today,string $limit): array {
    $members=[];
    foreach($items as [$p,$id,$start,$end]){
        $members[$p][$id][]=[$start,$end];
    }
    $out=[];
    foreach($members as $p=>$ids){
        $active=0;$expiring=0;
        foreach($ids as $terms){
            sort($terms);$through=null;
            foreach($terms as [$start,$end]){
                if($end<$today)continue;
                if($start>$today && (!$through || $start>date('Y-m-d',strtotime($through.' +1 day'))))break;
                $through=max($through??'',$end);
            }
            if($through){$active++;if($through<=$limit)$expiring++;}
        }
        $out[$p]=['active'=>$active,'expiring'=>$expiring,'due'=>null,'snapshot'=>setting('access_date')];
    }
    return $out;
}
function memberCounts(array $map): array {
    $out=[];$today=new DateTimeImmutable('today');$until=$today->modify('+8 days');
    foreach(array_filter(explode(',',setting('ids_membership'))) as $id){
        if(!isset($map[$id]))continue;
        $name=$map[$id];$out[$name]??=['active'=>[],'due'=>[],'expiring'=>[],'unknown'=>[]];
        foreach(mayarRows('memberships/members',['productId'=>$id]) as $row){
            if(strtolower($row['status']??'')!=='active')continue;
            $customer=$row['customerId']??null;if(!$customer)throw new DomainException('Identitas member tidak tersedia.');
            $out[$name]['active'][$customer]=true;
            foreach(['due'=>'nextPayment','expiring'=>'accessEndsAt'] as $metric=>$field){
                $v=$row[$field]??null;if(!$v){if($metric==='expiring')$out[$name]['unknown'][$customer]=true;continue;}
                $when=is_numeric($v)?(new DateTimeImmutable())->setTimestamp((int)($v/1000)):new DateTimeImmutable($v);
                if($when>=$today && $when<$until)$out[$name][$metric][$customer]=true;
            }
        }
    }
    foreach($out as &$g){$g=array_map('count',$g);if($g['unknown'])$g['expiring']=null;}
    return $out;
}
function funnelSource(string $source,string $start,string $end): array {
    if($source==='ads'){
        $r=metaReport($start,$end,'offsite_conversion.fb_pixel_add_to_cart');
        return $r['totals']+['currency'=>$r['currency']];
    }
    if($source==='site'){
        $db=db();initVisitorTables($db);
        $q=$db->prepare('SELECT COUNT(DISTINCT s.visitor),COUNT(*) FROM page_visits p JOIN visit_sessions s ON s.id=p.session_id WHERE viewed>=? AND viewed<?');
        $dates=[strtotime($start),strtotime($end.' +1 day')];$q->execute($dates);$counts=$q->fetch(PDO::FETCH_NUM);
        $q=$db->prepare('SELECT COUNT(*) FROM checkout_clicks WHERE clicked>=? AND clicked<?');$q->execute($dates);$counts[]=(int)$q->fetchColumn();return $counts;
    }
    if($source==='ig'){
        $id=setting('ig_id');$token=setting('ig_token')?:setting('meta_token');
        if(!$id||!$token)throw new DomainException('Hubungkan Instagram Professional di Pengaturan.');
        $base='https://graph.facebook.com/v25.0/'.$id;$headers=['Authorization: Bearer '.$token];
        $account=api($base.'?fields=followers_count',$headers);
        $views=0;
        for($from=new DateTimeImmutable($start),$stop=new DateTimeImmutable($end.' +1 day');$from<$stop;$from=$to){
            $to=min($from->modify('+28 days'),$stop);
            $r=api($base.'/insights?'.http_build_query(['period'=>'day','metric_type'=>'total_value','metric'=>'views','since'=>$from->getTimestamp(),'until'=>$to->getTimestamp()]),$headers);
            $value=$r['data'][0]['total_value']['value']??null;
            if(!is_numeric($value)){$views=null;break;}$views+=(int)$value;
        }
        return ['followers'=>$account['followers_count']??null,'views'=>$views];
    }
    if($source==='sales'){
        $cache=json_decode(setting('sales_cache','null'),true);
        $key=implode('|',[$start,$end,setting('bridge_version')]);
        if(($cache['key']??'')===$key && $cache['time']>time()-300)return $cache['data'];
        $data=summarizePayments(mayarRows('transactions'),productMap(),$start,$end);
        put('sales_cache',json_encode(['key'=>$key,'time'=>time(),'data'=>$data],JSON_THROW_ON_ERROR));return $data;
    }
    if($source==='members'){
        $roster=json_decode(setting('access_rows','[]'),true);
        $manual=accessCounts($roster,date('Y-m-d'),date('Y-m-d',strtotime('+7 days')));
        if(!setting('ids_membership'))return $manual;
        try{$live=memberCounts(productMap());}catch(DomainException $e){if(!$manual)throw $e;$live=[];}
        foreach($manual as $name=>$counts){
            $counts['due']=$live[$name]['due']??null;$live[$name]=$counts;
        }
        return $live;
    }
    throw new DomainException('Sumber tidak dikenal.');
}
