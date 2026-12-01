<?php
/* Private moderation queue. No pending attachment is stored under a public URL. */
function cs_submission_schema(PDO $pdo): void {
    if($pdo->query("SHOW TABLES LIKE 'cs_submissions'")->fetchColumn())return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS cs_submissions (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
      kind VARCHAR(16) NOT NULL, category VARCHAR(32) NOT NULL DEFAULT '',
      sender VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL DEFAULT '',
      title VARCHAR(180) NOT NULL, body TEXT NOT NULL, targets TEXT NOT NULL,
      date_from DATE NULL,date_to DATE NULL,event_date DATE NULL,
      status VARCHAR(16) NOT NULL DEFAULT 'new', admin_note TEXT NULL,
      attachment MEDIUMBLOB NULL, attachment_mime VARCHAR(32) NULL,
      rate_key CHAR(64) NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      reviewed_by INT UNSIGNED NULL,
      INDEX(kind,status,created_at),INDEX(rate_key,created_at),INDEX(created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cs_submission_targets(PDO $pdo): array {
    $out=['vratnice'=>'TV Vrátnice','infocentrum'=>'TV Infocentrum','domovmladeze'=>'TV Domov mládeže','inavi'=>'Panel iNavi','acko'=>'Panel Áčko','extratouch'=>'Panel Extra touch'];
    foreach($pdo->query('SELECT id,name FROM tvs ORDER BY sort_order,id')->fetchAll() as $r)if(preg_match('/^[a-z0-9_-]{2,32}$/D',$r['id'])&&!isset($out[$r['id']]))$out[$r['id']]=$r['name'];
    return $out;
}
function cs_submission_text(array $d,string $key,int $max,bool $required=false): string {
    $v=$d[$key]??'';if(!is_string($v))fail('Neplatná hodnota formuláře.');
    $v=trim($v);if(!mb_check_encoding($v,'UTF-8')||mb_strlen($v,'UTF-8')>$max||($required&&$v===''))fail('Vyplňte povinná pole a dodržte délku textu.');
    return $v;
}
function cs_submission_date(array $d,string $key): ?string {
    $v=cs_submission_text($d,$key,10);if($v==='')return null;
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))fail('Neplatné datum.');
    return $v;
}
function cs_submission_handle(PDO $pdo,string $op,string $method,array $central): void {
    header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');
    $kind=$_GET['kind']??'';if(!in_array($kind,['feedback','request'],true))fail('Neplatný typ podání.');
    if($op==='token'&&$method==='GET'){
        if(empty($_SESSION['cs_submission_token']))$_SESSION['cs_submission_token']=bin2hex(random_bytes(32));
        respond(['token'=>$_SESSION['cs_submission_token'],'targets'=>$kind==='request'?cs_submission_targets($pdo):new stdClass()]);
    }
    if($op==='create'&&$method==='POST'){
        if((int)($_SERVER['CONTENT_LENGTH']??0)>5*1024*1024)fail('Příloha je příliš velká.',413);
        if(!is_string($_POST['token']??null)||empty($_SESSION['cs_submission_token'])||!hash_equals($_SESSION['cs_submission_token'],$_POST['token']))fail('Formulář vypršel. Obnovte stránku.',403);
        if(!empty($_POST['website']))fail('Podání nebylo přijato.',400);
        if(time()-(int)($_SESSION['cs_submission_last']??0)<20)fail('Mezi podáními počkejte alespoň 20 sekund.',429);
        $sender=cs_submission_text($_POST,'sender',150,true);$email=cs_submission_text($_POST,'email',190,$kind==='request');
        if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))fail('Zadejte platný e-mail.');
        $title=cs_submission_text($_POST,'title',180,true);$body=cs_submission_text($_POST,'body',5000,true);
        $category=cs_submission_text($_POST,'category',32,true);
        if(!in_array($category,$kind==='feedback'?['bug','idea','other']:['poster','announcement','event','other'],true))fail('Neplatná kategorie.');
        $targets=[];$from=$to=$event=null;
        if($kind==='request'){
            $allowed=cs_submission_targets($pdo);$input=$_POST['targets']??[];
            if(!is_array($input)||!$input||count($input)>40)fail('Vyberte alespoň jednu obrazovku.');
            foreach($input as $id){if(!is_string($id)||!isset($allowed[$id]))fail('Neplatná obrazovka.');$targets[$id]=$allowed[$id];}
            $from=cs_submission_date($_POST,'date_from');$to=cs_submission_date($_POST,'date_to');$event=cs_submission_date($_POST,'event_date');
            if($from&&$to&&$from>$to)fail('Datum konce nesmí předcházet začátku.');
        }
        if(($_POST['confirm']??'')!=='1')fail('Potvrďte, že obsah smíte předat škole.');
        cs_submission_schema($pdo);
        // HMAC IP prevents saving raw addresses. Daily rotating key limits repeat spam without a persistent identifier.
        $rate=hash_hmac('sha256',($_SERVER['REMOTE_ADDR']??'unknown').'|'.gmdate('Y-m-d'),(string)DB_PASS);
        $q=$pdo->prepare("SELECT COUNT(*) FROM cs_submissions WHERE rate_key=? AND created_at>=NOW()-INTERVAL 1 HOUR");$q->execute([$rate]);if((int)$q->fetchColumn()>=8)fail('Příliš mnoho podání. Zkuste to později.',429);
        $pdo->exec("UPDATE cs_submissions SET rate_key='' WHERE rate_key<>'' AND created_at<NOW()-INTERVAL 2 DAY");
        if((int)$pdo->query("SELECT COUNT(*) FROM cs_submissions WHERE created_at>=NOW()-INTERVAL 1 DAY")->fetchColumn()>=250)fail('Denní kapacita podání byla vyčerpána.',429);
        $bytes=null;$mime=null;$file=$_FILES['attachment']??null;
        if($file!==null&&(!is_array($file)||is_array($file['error']??null)||is_array($file['size']??null)||is_array($file['tmp_name']??null)))fail('Neplatná příloha.');
        if($file!==null&&($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            if(($file['error']??-1)!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name'])||$file['size']>4*1024*1024)fail('Nahrání selhalo. Maximálně 4 MB.',413);
            $info=@getimagesize($file['tmp_name']);$type=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if(!$info||!in_array($type,['image/jpeg','image/png','image/webp'],true)||($info['mime']??'')!==$type||$info[0]>6000||$info[1]>6000||$info[0]*$info[1]>24000000)fail('Povoleny jsou JPG, PNG a WebP do 4 MB a 24 megapixelů.');
            $bytes=file_get_contents($file['tmp_name']);if($bytes===false)fail('Přílohu nelze přečíst.');$mime=$type;
        }
        $q=$pdo->prepare('INSERT INTO cs_submissions(kind,category,sender,email,title,body,targets,date_from,date_to,event_date,attachment,attachment_mime,rate_key) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $q->execute([$kind,$category,$sender,$email,$title,$body,json_encode($targets,JSON_UNESCAPED_UNICODE),$from,$to,$event,$bytes,$mime,$rate]);
        $_SESSION['cs_submission_last']=time();respond(['ok'=>true,'id'=>(int)$pdo->lastInsertId()],201);
    }
    require_login();require_super(current_perms($pdo));
    if(in_array('admin',$central['targets'],true)&&!cs_developer($pdo))fail('Administrace je v režimu údržby.',503);
    cs_submission_schema($pdo);
    if($op==='list'&&$method==='GET'){
        $q=$pdo->prepare('SELECT id,kind,category,sender,email,title,body,targets,date_from,date_to,event_date,status,admin_note,created_at,updated_at,reviewed_by,attachment_mime FROM cs_submissions WHERE kind=? ORDER BY created_at DESC,id DESC LIMIT 500');$q->execute([$kind]);$rows=$q->fetchAll();
        foreach($rows as &$r)$r['targets']=json_decode($r['targets'],true)?:new stdClass();unset($r);respond(['rows'=>$rows]);
    }
    if($op==='attachment'&&$method==='GET'){
        $q=$pdo->prepare('SELECT attachment,attachment_mime FROM cs_submissions WHERE id=? AND kind=?');$q->execute([(int)($_GET['id']??0),$kind]);$r=$q->fetch();
        if(!$r||!$r['attachment']||!in_array($r['attachment_mime'],['image/jpeg','image/png','image/webp'],true))fail('Příloha nenalezena.',404);
        header('Content-Type: '.$r['attachment_mime']);header("Content-Security-Policy: default-src 'none'; sandbox");header('Content-Disposition: inline; filename="priloha.'.(['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$r['attachment_mime']]).'"');echo $r['attachment'];exit;
    }
    if($op==='update'&&$method==='POST'){
        $d=input();$id=(int)($d['id']??0);$status=cs_submission_text($d,'status',16,true);$note=cs_submission_text($d,'admin_note',2000);
        if(!in_array($status,$kind==='feedback'?['new','working','done','rejected']:['new','working','approved','published','rejected'],true))fail('Neplatný stav.');
        $check=$pdo->prepare('SELECT id FROM cs_submissions WHERE id=? AND kind=?');$check->execute([$id,$kind]);if(!$check->fetchColumn())fail('Podání nebylo nalezeno.',404);
        $q=$pdo->prepare('UPDATE cs_submissions SET status=?,admin_note=?,reviewed_by=? WHERE id=? AND kind=?');$q->execute([$status,$note,(int)$_SESSION['admin_user_id'],$id,$kind]);respond(['ok'=>true]);
    }
    if($op==='delete'&&$method==='POST'){
        $d=input();$q=$pdo->prepare('DELETE FROM cs_submissions WHERE id=? AND kind=?');$q->execute([(int)($d['id']??0),$kind]);if(!$q->rowCount())fail('Podání nebylo nalezeno.',404);respond(['ok'=>true]);
    }
    fail('Neznámá operace.',404);
}
