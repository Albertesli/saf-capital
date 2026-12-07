<?php
declare(strict_types=1);
require __DIR__.'/core.php';
require __DIR__.'/editor.php';require __DIR__.'/funnel.php';
require __DIR__.'/integrations.php';
startHQ();
$me=user();$first=firstRun();$page=$_GET['p']??'funnel';$error='';
$nav=['funnel'=>'Funnel','meta'=>'Meta Ads','web'=>'Pengunjung'];
if(in_array($me['role']??'',['admin','editor'],true))$nav['editor']='Sneak peek';
if(($me['role']??'')==='admin')$nav['settings']='Pengaturan';
if(!isset($nav[$page]))$page='funnel';
function done(string $page,string $message=''): never {
    $_SESSION['message']=$message;header('Location: ./?p='.$page,true,303);exit;
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        csrf();$action=$_POST['action']??'';
        if(!$me){login($first);done('funnel');}
        if($action==='logout'){$_SESSION=[];session_destroy();header('Location: ./',true,303);exit;}
        if(isset($nav['editor']) && in_array($action,['save','publish'],true)){
            editEdition($action==='publish');done('editor',$action==='publish'?'Edisi sudah terbit di Market Outlook V1, V2, dan V3.':'Draf tersimpan.');
        }
        if($me['role']!=='admin')throw new DomainException('Akses terbatas.');
        if($action==='team'){
            [$email,$hash]=validAccount();$role=$_POST['role']??'';
            if(!in_array($role,['viewer','editor'],true))throw new DomainException('Peran tidak valid.');
            $q=db()->prepare('INSERT OR IGNORE INTO users VALUES(?,?,?)');$q->execute([$email,$hash,$role]);
            if(!$q->rowCount())throw new DomainException('Email sudah memiliki akses.');
            done('settings','Akun tim siap digunakan.');
        }
        if($action==='remove'){
            db()->prepare("DELETE FROM users WHERE email=? AND role!='admin'")->execute([$_POST['member']??'']);done('settings','Akses anggota dicabut.');
        }
        if($action==='access_file'){importAccessFile();done('settings','Daftar masa akses diperbarui.');}
        if($action==='bridge'){
            $values=[];
            foreach(['ids_outlook','ids_exclusive','ids_membership'] as $k){
                $ids=preg_split('/[\s,]+/',strtolower(trim($_POST[$k]??'')),-1,PREG_SPLIT_NO_EMPTY);
                foreach($ids as $id)if(!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id))throw new DomainException('ID produk Mayar harus berupa UUID.');
                $values[$k]=implode(',',array_unique($ids));
            }
            $outlook=array_filter(explode(',',$values['ids_outlook']));$exclusive=array_filter(explode(',',$values['ids_exclusive']));
            if(array_intersect($outlook,$exclusive)||array_diff(array_filter(explode(',',$values['ids_membership'])),array_merge($outlook,$exclusive)))throw new DomainException('Periksa pemetaan ID produk dan membership.');
            $ig=trim($_POST['ig_id']??'');
            if($ig!==''&&!ctype_digit($ig))throw new DomainException('Isi ID numerik akun Instagram.');
            $values['ig_id']=$ig;
            foreach(['mayar_key','ig_token'] as $k){
                $v=trim($_POST[$k]??'');if($v==='')continue;
                if(strlen($v)>8192||preg_match('/[[:cntrl:]]/',$v))throw new DomainException('Format token tidak valid.');
                $values[$k]=$v;
            }
            transaction(function()use($values){foreach($values as $k=>$v)put($k,$v);put('bridge_version',bin2hex(random_bytes(8)));});
            done('settings','Koneksi funnel tersimpan.');
        }
        if(in_array($action,['ga','meta'],true)){
            $id=trim($_POST['id']??'');$secret=trim($_POST['secret']??'');
            if(!preg_match('/^[0-9]{1,30}$/D',$id))throw new DomainException('Isi ID numerik yang benar.');
            $secretName=$action==='ga'?'ga_key':'meta_token';
            if(!$secret&&!setting($secretName))throw new DomainException('Kredensial diperlukan untuk koneksi pertama.');
            if($secret && $action==='ga'){
                $s=json_decode($secret,true);
                if(($s['type']??'')!=='service_account'||!filter_var($s['client_email']??'',FILTER_VALIDATE_EMAIL)||!openssl_pkey_get_private($s['private_key']??''))throw new DomainException('Masukkan JSON service account Google yang valid.');
                $secret=json_encode(['client_email'=>$s['client_email'],'private_key'=>$s['private_key']],JSON_THROW_ON_ERROR);
            }
            if($secret && $action==='meta' && !preg_match('/^[a-zA-Z0-9_.|-]{12,4096}$/D',$secret))throw new DomainException('Format token Meta tidak valid.');
            transaction(function()use($action,$id,$secret,$secretName){put($action.'_id',$id);if($secret!=='')put($secretName,$secret);});
            done('settings','Konfigurasi tersimpan. Buka laporan untuk menguji koneksi.');
        }
        throw new DomainException('Aksi tidak dikenal.');
    }catch(DomainException $e){$error=$e->getMessage();}catch(Throwable $e){$error='Perubahan gagal disimpan. Periksa layanan dan coba lagi.';}
}
$message=$_SESSION['message']??'';unset($_SESSION['message']);
function inputField(string $label,string $name,string $type='text',string $value='',bool $required=true): void { ?>
<label><?=h($label)?><input type="<?=h($type)?>" name="<?=h($name)?>" value="<?=h($value)?>" <?=$required?'required':''?>></label><?php }
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?=h($me?$nav[$page]:'Masuk')?> · SAF HQ</title><link rel="stylesheet" href="hq.css?v=funnel1"><script defer src="hq.js?v=funnel1"></script></head>
<body><?php if(!$me): ?><main class="auth"><div class="wordmark"><b>SAF</b> HQ</div><h1><?=$first?'Aktifkan SAF HQ':'Masuk ke HQ'?></h1><?php if($error):?><p class="alert" role="alert"><?=h($error)?></p><?php endif;?><form method="post"><?=csrfInput()?><?php if($first)inputField('Kode aktivasi','setup_code','password');inputField('Email','email','email');inputField($first?'Buat kata sandi (min. 12 karakter)':'Kata sandi','password','password');?><button><?=$first?'Buat akun admin':'Masuk'?> ↗</button></form></main>
<?php else: ?><aside><div class="wordmark"><b>SAF</b> HQ</div><nav><?php foreach($nav as $k=>$v):?><a href="?p=<?=$k?>" <?=$page===$k?'aria-current="page"':''?>><?=h($v)?></a><?php endforeach;?></nav><form method="post"><?=csrfInput()?><small><?=h($me['email'])?></small><button class="quiet" name="action" value="logout">Keluar</button></form></aside>
<main class="desk"><h1><?=h($nav[$page])?></h1>
<?php if($error||$message):?><p class="alert" role="status"><?=h($error?:$message)?></p><?php endif;?>
<?php if(in_array($page,['funnel','meta','web'],true)):?>
<p class="lead"><?=$page==='meta'?'Biaya dan hasil kampanye dari akun iklan Meta.':($page==='funnel'?'Dari jangkauan iklan hingga pembayaran dan perpanjangan member.':'Kunjungan, sumber traffic, dan halaman berikutnya di safcapital.id.')?></p>
<form id="filters" class="filters" data-report="<?=$page?>"><?php inputField('Dari','start','date',date('Y-m-d',strtotime('-6 days')));inputField('Sampai','end','date',date('Y-m-d'));if($page==='meta'):?><label>Hasil untuk CPR<select name="result"><?php foreach(RESULTS as $k=>$v):?><option value="<?=h($k)?>"><?=h($v)?></option><?php endforeach;?></select></label><?php elseif($page==='web'):?><label>Sumber data<select name="source"><option value="site">Situs SAF · langsung</option><?php if(setting('ga_id')):?><option value="ga4">Google Analytics 4</option><?php endif;?></select></label><?php endif;?><button>Tampilkan</button></form>
<div id="status" role="status"></div><div id="report"></div>
<?php elseif($page==='editor'): $d=draft();$live=json_decode(setting('live','null'),true);?>
<p class="lead">Terbitkan satu edisi untuk semua landing page Market Outlook. Lihat cuplikan di <a href="<?=LANDING?>/market-outlook.html#contoh" target="_blank" rel="noopener">V1</a>, <a href="<?=LANDING?>/market-outlook-v2.html#contoh" target="_blank" rel="noopener">V2</a>, atau <a href="<?=LANDING?>/market-outlook-v3.html#contoh" target="_blank" rel="noopener">V3</a>.</p>
<p class="status">Edisi di landing page · <?=h($live['edition']??'2026-11-16')?></p>
<form method="post" enctype="multipart/form-data" id="edition"><?=csrfInput()?><input type="hidden" name="revision" value="<?=$d['revision']??0?>">
<section class="panel"><h2>Edisi</h2><?php inputField('Tanggal terbit','edition','date',$d['edition']);?><label>Pengantar<textarea name="intro" maxlength="320" required><?=h($d['intro'])?></textarea></label></section>
<?php foreach(SLOTS as $key=>$label):$p=$d['panels'][$key];?><section class="panel slot" data-slot="<?=$key?>"><div><h2><?=h($label)?></h2><?php inputField('Judul',$key.'_title','text',$p['title']);?><label>Pembahasan<?=$key==='flow'?' (opsional)':''?><textarea name="<?=$key?>_body" maxlength="1600" <?=$key==='flow'?'':'required'?>><?=h($p['body'])?></textarea></label><label>Ganti gambar (maks. 4 MB)<input type="file" name="<?=$key?>" accept="image/png,image/jpeg,image/webp"></label></div><img class="sample" src="<?=h(imageUrl($p['image']))?>" alt="Cuplikan <?=h($label)?>"></section><?php endforeach;?>
<div class="actions"><button name="action" value="save" class="quiet">Simpan draf</button><button type="button" id="preview" class="quiet">Pratinjau</button><button name="action" value="publish">Terbitkan edisi ↗</button></div></form>
<dialog id="previewDialog"><button type="button" id="dismiss" class="quiet">Tutup</button><div id="previewBody"></div></dialog>
<?php elseif($page==='settings'):?>
<p class="lead">Kelola sumber laporan dan akses tim SAF.</p>
<div class="pair"><?php foreach(['meta'=>'Meta Ads','ga'=>'Google Analytics 4 (opsional)'] as $key=>$label):?><form method="post" class="panel"><?=csrfInput()?><h2><?=h($label)?></h2><p><?=$key==='meta'?'Gunakan token dengan izin ads_read pada akun iklan SAF.':'Aktifkan Analytics Data API dan beri email service account peran Viewer pada properti GA4 SAF.'?></p><?php inputField($key==='meta'?'Ad account ID (angka)':'Property ID (angka)','id','text',setting($key.'_id'));?><label><?=$key==='meta'?'Access token':'JSON service account'?><textarea name="secret" autocomplete="off" spellcheck="false" placeholder="<?=setting($key==='meta'?'meta_token':'ga_key')?'Tersimpan · isi untuk mengganti':''?>"></textarea></label><button name="action" value="<?=$key?>">Simpan koneksi</button></form><?php endforeach;?></div>
<form method="post" class="panel"><?=csrfInput()?><h2>Mayar &amp; Instagram</h2><p>Salin ID produk dari Mayar. Pisahkan beberapa ID dengan koma. Isi ID membership hanya untuk produk bertipe Membership.</p><?php
inputField(setting('mayar_key')?'Ganti API key Mayar (sudah tersimpan)':'API key Mayar produksi','mayar_key','password','',false);
foreach(['ids_outlook'=>'ID produk Market Outlook','ids_exclusive'=>'ID produk Exclusive','ids_membership'=>'ID produk bertipe Membership','ig_id'=>'Instagram Professional Account ID'] as $key=>$label)inputField($label,$key,'text',setting($key),false);
inputField('Token Instagram (opsional, default token Meta Ads)','ig_token','password','',false);?><p>Token Graph Facebook perlu akses insights ke akun Instagram Professional SAF.</p><button name="action" value="bridge">Simpan koneksi funnel</button></form>
<form method="post" class="panel" enctype="multipart/form-data"><?=csrfInput()?><h2>Masa akses paket</h2><p>Untuk paket yang dikelola via payment link atau WhatsApp, unggah daftar akses lengkap. Setiap impor mengganti daftar sebelumnya. Untuk produk dalam file, HQ memakai daftar ini untuk menghitung aktif dan habis masa akses.</p><p>Header CSV: <code>product,member_id,start_date,end_date</code>. Gunakan <code>outlook</code> atau <code>exclusive</code>, ID member yang konsisten, dan tanggal YYYY-MM-DD.</p><label>File CSV<input type="file" name="roster" accept=".csv,text/csv" required></label><button name="action" value="access_file">Impor daftar akses</button></form>
<section class="panel"><h2>Akses tim</h2><p>Viewer dapat membaca laporan. Editor juga bisa menerbitkan sneak peek.</p>
<?php foreach(db()->query('SELECT email,role FROM users ORDER BY email') as $member):?><div class="member"><span><?=h($member['email'])?> · <?=h($member['role'])?></span><?php if($member['role']!=='admin'):?><form method="post"><?=csrfInput()?><input type="hidden" name="member" value="<?=h($member['email'])?>"><button class="quiet" name="action" value="remove">Cabut akses</button></form><?php endif;?></div><?php endforeach;?>
<form method="post"><?=csrfInput()?><?php inputField('Email anggota','email','email');inputField('Kata sandi anggota (min. 12 karakter)','password','password');?><label>Peran<select name="role"><option>viewer</option><option>editor</option></select></label><button name="action" value="team">Tambah anggota</button></form></section>
<?php endif;?></main><?php endif;?></body></html>
