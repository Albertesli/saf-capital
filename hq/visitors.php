<?php
declare(strict_types=1);

const VISITOR_PAGES = ['/' => 'Homepage', '/market-outlook.html' => 'Market Outlook', '/market-outlook-v2.html' => 'Market Outlook V2', '/market-outlook-v3.html' => 'Market Outlook V3', '/exclusive.html' => 'Exclusive'];
const UTM_FIELDS = ['source', 'medium', 'campaign', 'term', 'content'];

function initVisitorTables(PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS checkout_clicks(event TEXT PRIMARY KEY, clicked INTEGER NOT NULL);
    CREATE INDEX IF NOT EXISTS checkout_dates ON checkout_clicks(clicked);
    CREATE TABLE IF NOT EXISTS visit_sessions (
        id INTEGER PRIMARY KEY, visitor TEXT NOT NULL, started INTEGER NOT NULL,
        last_seen INTEGER NOT NULL, landing TEXT NOT NULL, utm TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS visit_session_lookup ON visit_sessions(visitor, last_seen);
    CREATE INDEX IF NOT EXISTS visit_session_dates ON visit_sessions(started);
    CREATE TABLE IF NOT EXISTS page_visits (
        event TEXT PRIMARY KEY, session_id INTEGER NOT NULL, viewed INTEGER NOT NULL,
        page TEXT NOT NULL, previous TEXT
    );
    CREATE INDEX IF NOT EXISTS page_visit_dates ON page_visits(viewed);');
}

function recordPage(array $hit): void {
    $page=$hit['page']??'';
    $visitor=$hit['visitor']??null;
    $event=$hit['event']??null;
    if(!is_string($page) || !isset(VISITOR_PAGES[$page]) || !is_string($visitor) || !is_string($event)
        || !preg_match('/^[a-f0-9]{32}$/D',$visitor) || !preg_match('/^[a-f0-9]{32}$/D',$event)){
        throw new DomainException('Kunjungan tidak valid.');
    }
    if(($hit['kind']??'view')==='checkout'){
        if(!in_array($page,['/market-outlook.html','/market-outlook-v2.html','/market-outlook-v3.html'],true))throw new DomainException('Halaman checkout tidak valid.');
        $db=db();initVisitorTables($db);
        $db->prepare('INSERT OR IGNORE INTO checkout_clicks(event,clicked) VALUES(?,?)')->execute([$event,time()]);
        return;
    }
    $previous=$hit['previous']??null;
    if(!is_string($previous) || !isset(VISITOR_PAGES[$previous]))$previous=null;
    $tags=[];
    foreach(UTM_FIELDS as $key){
        $v=$hit['utm'][$key]??'';
        if(!is_string($v))throw new DomainException('UTM tidak valid.');
        $tags[]=mb_substr(trim($v),0,128);
    }
    $utm=json_encode($tags,JSON_THROW_ON_ERROR);
    $tagged=count(array_filter($tags,fn($v)=>$v!==''))>0;
    $db=db();initVisitorTables($db);
    transaction(function()use($db,$page,$visitor,$event,$previous,$utm,$tagged){
        $exists=$db->prepare('SELECT 1 FROM page_visits WHERE event=?');
        $exists->execute([$event]);
        if($exists->fetchColumn())return;
        $now=time();
        $q=$db->prepare('SELECT id,utm FROM visit_sessions WHERE visitor=? AND last_seen>? ORDER BY last_seen DESC,id DESC LIMIT 1');
        $q->execute([$visitor,$now-1800]);$session=$q->fetch(PDO::FETCH_ASSOC);
        if(!$session || ($previous===null && $tagged && $utm!==$session['utm'])){
            $db->prepare('INSERT INTO visit_sessions(visitor,started,last_seen,landing,utm) VALUES(?,?,?,?,?)')
               ->execute([$visitor,$now,$now,$page,$utm]);
            $sid=$db->lastInsertId();
        }else{
            $sid=$session['id'];
            $db->prepare('UPDATE visit_sessions SET last_seen=? WHERE id=?')->execute([$now,$sid]);
        }
        $db->prepare('INSERT INTO page_visits(event,session_id,viewed,page,previous) VALUES(?,?,?,?,?)')
           ->execute([$event,$sid,$now,$page,$previous]);
    });
}

function visitorReport(string $start,string $end): array {
    $db=db();initVisitorTables($db);
    $range=[(new DateTimeImmutable($start))->getTimestamp(),(new DateTimeImmutable($end))->modify('+1 day')->getTimestamp()];
    $rows=function(string $sql)use($db,$range){
        $q=$db->prepare($sql);$q->execute($range);return $q->fetchAll(PDO::FETCH_NUM);
    };
    $visits=' FROM page_visits p JOIN visit_sessions s ON s.id=p.session_id WHERE p.viewed>=? AND p.viewed<? ';
    $sessions=' FROM visit_sessions WHERE started>=? AND started<? ';
    $next=$visits.' AND p.previous IS NOT NULL AND p.previous<>p.page ';
    $pages=$rows('SELECT p.page,COUNT(DISTINCT s.visitor),COUNT(*)'.$visits.'GROUP BY p.page');
    $landings=$rows('SELECT landing,COUNT(DISTINCT visitor),COUNT(*)'.$sessions.'GROUP BY landing');
    $transitions=$rows('SELECT p.previous,p.page,COUNT(DISTINCT s.visitor)'.$next.'GROUP BY p.previous,p.page');
    $onward=$rows('SELECT p.previous,COUNT(DISTINCT s.visitor)'.$next.'GROUP BY p.previous');
    $groups=$rows('SELECT utm,COUNT(DISTINCT visitor),COUNT(*)'.$sessions.'GROUP BY utm');
    $utm=[];
    foreach($groups as [$json,$people,$count]){
        $tags=array_map(fn($v)=>$v===''?'—':$v,json_decode($json,true,512,JSON_THROW_ON_ERROR));
        $utm[]=array_merge($tags,[(int)$people,(int)$count]);
    }
    return compact('pages','landings','transitions','onward','utm')+['source'=>'first_party'];
}
