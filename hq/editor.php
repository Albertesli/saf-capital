<?php
declare(strict_types=1);
function draft(): array {
    $seed=file_get_contents(__DIR__.'/seed.json');
    $draft=json_decode(setting('draft',$seed),true,512,JSON_THROW_ON_ERROR);
    $draft['panels'] += json_decode($seed,true,512,JSON_THROW_ON_ERROR)['panels'];
    return $draft;
}
function field(string $key,int $max): string {
    $v=trim((string)($_POST[$key]??''));
    if($v===''||mb_strlen($v)>$max)throw new DomainException('Lengkapi isian dan periksa panjang teks.');
    return $v;
}
function imageField(string $slot,string $old): string {
    $f=$_FILES[$slot]??[];
    if(($f['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return $old;
    if($f['error']!==UPLOAD_ERR_OK||$f['size']>4*1024*1024)throw new DomainException('Batas tiap gambar 4 MB. Periksa ukuran unggahan.');
    $size=@getimagesize($f['tmp_name']);
    if(!$size || !in_array($size['mime'],['image/png','image/jpeg','image/webp'],true) || $size[0]*$size[1]>12000000)throw new DomainException('Gunakan PNG, JPG atau WebP hingga 12 megapiksel.');
    $img=@imagecreatefromstring(file_get_contents($f['tmp_name']));
    if(!$img)throw new DomainException('Gambar tidak dapat dibaca.');
    imagealphablending($img,false);imagesavealpha($img,true);
    ob_start();$ok=imagewebp($img,null,90);$bytes=ob_get_clean();
    if(!$ok||!$bytes)throw new DomainException('Gambar gagal disimpan.');
    $id=hash('sha256',$bytes);
    $q=db()->prepare("INSERT OR IGNORE INTO assets(id,mime,bytes) VALUES(?,'image/webp',?)");
    $q->bindValue(1,$id);$q->bindValue(2,$bytes,PDO::PARAM_LOB);$q->execute();return $id;
}
function imageUrl(string $image): string {
    return preg_match('/^[a-f0-9]{64}$/D',$image)?'asset.php?id='.$image:LANDING.'/'.rawurlencode($image);
}
function editEdition(bool $publish): void {
    transaction(function()use($publish){
        $d=draft();
        if((int)($_POST['revision']??-1)!==($d['revision']??0))throw new DomainException('Draf sudah diubah anggota tim lain. Muat ulang sebelum menyimpan.');
        $date=field('edition',10);$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if(!$parsed||$parsed->format('Y-m-d')!==$date)throw new DomainException('Tanggal edisi tidak valid.');
        $d['edition']=$date;$d['intro']=field('intro',320);
        foreach(SLOTS as $key=>$label){
            $p=&$d['panels'][$key];$p['title']=field($key.'_title',140);
            $p['body']=$key==='flow' && trim($_POST['flow_body']??'')===''?'':field($key.'_body',1600);
            $p['image']=imageField($key,$p['image']);unset($p);
        }
        $d['revision']=($d['revision']??0)+1;
        $json=json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);put('draft',$json);
        if($publish){
            $q=db()->prepare('UPDATE assets SET public=1 WHERE id=?');
            foreach($d['panels'] as $p)$q->execute([$p['image']]);
            put('live',$json);
        }
    });
}
