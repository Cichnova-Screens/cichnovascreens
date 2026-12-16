<?php
/* Redakce – API. Účty jsou oddělené od administrace (tabulka red_users). */
require_once __DIR__ . '/../kiosk/config.php';
require_once __DIR__ . '/../kiosk/db.php';
session_set_cookie_params(['lifetime'=>defined('ADMIN_SESSION_LIFETIME')?ADMIN_SESSION_LIFETIME:604800,'path'=>'/','httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']),'samesite'=>'Lax']);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out($d,int $c=200){http_response_code($c);echo json_encode($d,JSON_UNESCAPED_UNICODE);exit;}
function fail(string $m,int $c=400){out(['error'=>$m],$c);}
set_exception_handler(function($e){error_log('[redakce] '.$e->getMessage());fail('Chyba serveru.',500);});

$pdo=db();
function q(string $sql,array $a=[]){global $pdo;$s=$pdo->prepare($sql);$s->execute($a);return $s;}
q("CREATE TABLE IF NOT EXISTS red_users (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'redaktor', active TINYINT NOT NULL DEFAULT 1, fails INT NOT NULL DEFAULT 0, locked_until INT NOT NULL DEFAULT 0) DEFAULT CHARSET=utf8mb4");
q("CREATE TABLE IF NOT EXISTS red_items (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, type VARCHAR(10) NOT NULL, title VARCHAR(255) NOT NULL, body MEDIUMTEXT NULL, status VARCHAR(10) NOT NULL DEFAULT 'todo', due DATE NULL, project_id INT UNSIGNED NULL, event_ref VARCHAR(64) NOT NULL DEFAULT '', author_id INT NOT NULL DEFAULT 0, author VARCHAR(120) NOT NULL DEFAULT '', ver INT NOT NULL DEFAULT 1, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) DEFAULT CHARSET=utf8mb4");
q("CREATE TABLE IF NOT EXISTS red_item_users (item_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, PRIMARY KEY (item_id,user_id)) DEFAULT CHARSET=utf8mb4");

q("CREATE TABLE IF NOT EXISTS red_gear (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL) DEFAULT CHARSET=utf8mb4");
q("CREATE TABLE IF NOT EXISTS red_event_gear (item_id INT UNSIGNED NOT NULL, gear_id INT UNSIGNED NOT NULL, user_id INT NOT NULL, PRIMARY KEY (item_id,gear_id)) DEFAULT CHARSET=utf8mb4");
/* Superadmini mají záporné ID, sloupec proto nesmí být UNSIGNED. */
if(stripos(q("SHOW COLUMNS FROM red_item_users LIKE 'user_id'")->fetch()['Type'],'unsigned')!==false) q('ALTER TABLE red_item_users MODIFY user_id INT NOT NULL');

$post=$_SERVER['REQUEST_METHOD']==='POST';
/* Vlastní hlavička = ochrana proti CSRF (cizí web ji bez CORS nepošle). */
if($post && ($_SERVER['HTTP_X_REDAKCE']??'')!=='1') fail('Neplatný požadavek.',403);
$in=$post?(json_decode(file_get_contents('php://input'),true)?:[]):[];
$op=$_GET['op']??'';

function admin_super(){
  if(empty($_SESSION['admin_user_id']))return null;
  $r=q('SELECT label,role FROM admin_users WHERE id=?',[(int)$_SESSION['admin_user_id']])->fetch();
  return $r&&in_array($r['role'],['superadmin','superadmin_developer'],true)?$r:null;
}
function me(){
  if(!empty($_SESSION['redakce_uid'])){
    $u=q('SELECT id,name,role FROM red_users WHERE id=? AND active=1',[$_SESSION['redakce_uid']])->fetch();
    if($u)return ['id'=>(int)$u['id'],'name'=>$u['name'],'chief'=>$u['role']==='sefredaktor'];
  }
  $a=admin_super();
  return $a?['id'=>-(int)$_SESSION['admin_user_id'],'name'=>$a['label']?:'Správce','chief'=>true]:null;
}

if($op==='login'&&$post){
  $u=q('SELECT * FROM red_users WHERE email=? AND active=1',[mb_strtolower(trim($in['email']??''))])->fetch();
  if($u&&$u['locked_until']>time()) fail('Příliš mnoho pokusů. Zkuste to za 10 minut.',429);
  if(!$u||!password_verify((string)($in['password']??''),$u['password_hash'])){
    if($u){$f=$u['fails']+1;q('UPDATE red_users SET fails=?,locked_until=? WHERE id=?',[$f%8,$f>=8?time()+600:0,$u['id']]);}
    usleep(400000);fail('Nesprávný e-mail nebo heslo.',401);
  }
  session_regenerate_id(true);$_SESSION['redakce_uid']=$u['id'];
  q('UPDATE red_users SET fails=0 WHERE id=?',[$u['id']]);out(['ok'=>true]);
}
if($op==='logout'&&$post){unset($_SESSION['redakce_uid']);out(['ok'=>true]);}

/* Správa uživatelů – jen superadmin přihlášený v /admin */
if(strpos($op,'user_')===0){
  if(!admin_super()) fail('Přihlaste se v administraci jako superadmin.',403);
  if($op==='user_list') out(q('SELECT id,name,email,role,active FROM red_users ORDER BY name')->fetchAll());
  if($op==='user_save'&&$post){
    $id=(int)($in['id']??0);$n=trim($in['name']??'');$e=mb_strtolower(trim($in['email']??''));$p=(string)($in['password']??'');
    $role=($in['role']??'')==='sefredaktor'?'sefredaktor':'redaktor';$act=empty($in['active'])?0:1;
    if($n===''||!filter_var($e,FILTER_VALIDATE_EMAIL)) fail('Vyplňte jméno a platný e-mail.');
    if((!$id||$p!=='')&&strlen($p)<8) fail('Heslo musí mít alespoň 8 znaků.');
    if(q('SELECT id FROM red_users WHERE email=? AND id<>?',[$e,$id])->fetch()) fail('Tento e-mail už existuje.');
    if($id){q('UPDATE red_users SET name=?,email=?,role=?,active=? WHERE id=?',[$n,$e,$role,$act,$id]);
      if($p!=='')q('UPDATE red_users SET password_hash=?,fails=0,locked_until=0 WHERE id=?',[password_hash($p,PASSWORD_DEFAULT),$id]);}
    else q('INSERT INTO red_users (name,email,password_hash,role,active) VALUES (?,?,?,?,?)',[$n,$e,password_hash($p,PASSWORD_DEFAULT),$role,$act]);
    out(['ok'=>true]);
  }
}

$me=me(); if(!$me) fail('Nejste přihlášeni.',401);

function people(){
  $p=q('SELECT id,name FROM red_users WHERE active=1')->fetchAll();
  foreach(q("SELECT id,label FROM admin_users WHERE role IN ('superadmin','superadmin_developer')")->fetchAll() as $a)$p[]=['id'=>-(int)$a['id'],'name'=>$a['label']?:'Správce'];
  usort($p,fn($a,$b)=>strcoll($a['name'],$b['name']));return $p;
}

if($op==='state'){
  $items=q('SELECT * FROM red_items ORDER BY due IS NULL, due, updated_at DESC')->fetchAll();
  $map=[];foreach(q('SELECT * FROM red_item_users')->fetchAll() as $r)$map[$r['item_id']][]=(int)$r['user_id'];
  foreach($items as &$i)$i['users']=$map[$i['id']]??[];unset($i);
  out(['me'=>$me,'users'=>people(),'items'=>$items,'gear'=>q('SELECT id,name FROM red_gear ORDER BY name')->fetchAll(),'loans'=>q('SELECT item_id,gear_id,user_id FROM red_event_gear')->fetchAll()]);
}
if($op==='events'){
  session_write_close();
  $key=defined('TEAMUP_API_KEY')?TEAMUP_API_KEY:'4338bc585ba8c2ca24980982ad31b6121467e46650ed36c9acd3ec07f78dc87f';
  $cal=defined('TEAMUP_CALENDAR_ID')?TEAMUP_CALENDAR_ID:'ks8dj7yj9dknc72wca';
  $cache=sys_get_temp_dir().'/redakce_teamup_'.md5($cal.__DIR__).'.json';
  if(is_file($cache)&&filemtime($cache)>time()-300) out(json_decode(file_get_contents($cache),true));
  $url="https://api.teamup.com/$cal/events?startDate=".date('Y-m-d',strtotime('-14 days')).'&endDate='.date('Y-m-d',strtotime('+90 days'));
  $c=curl_init($url);curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>["Teamup-Token: $key"]]);
  $d=json_decode((string)curl_exec($c),true);
  if(!isset($d['events'])){ if(is_file($cache))out(json_decode(file_get_contents($cache),true)); fail('Teamup kalendář teď neodpovídá.',502); }
  $ev=array_map(fn($e)=>['id'=>(string)$e['id'],'title'=>$e['title']??'','date'=>substr($e['start_dt'],0,10),'end'=>substr($e['end_dt'],0,10),'time'=>!empty($e['all_day'])?'':substr($e['start_dt'],11,5),'location'=>$e['location']??''],$d['events']);
  file_put_contents($cache,json_encode($ev,JSON_UNESCAPED_UNICODE));out($ev);
}
if($op==='save'&&$post){
  $id=(int)($in['id']??0);$type=$in['type']??'';$title=trim($in['title']??'');
  if(!in_array($type,['task','project','note','minutes','event'],true)||$title==='') fail('Vyplňte název.');
  $status=in_array($in['status']??'',['todo','doing','done'],true)?$in['status']:'todo';
  $due=preg_match('/^\d{4}-\d\d-\d\d$/',$in['due']??'')?$in['due']:null;
  $v=[mb_substr($title,0,255),(string)($in['body']??''),$status,$due,(int)($in['project_id']??0)?:null,mb_substr((string)($in['event_ref']??''),0,64)];
  if(!$id&&$type==='event'&&$v[5]!==''&&($x=q("SELECT id FROM red_items WHERE type='event' AND event_ref=?",[$v[5]])->fetch())) out(['ok'=>true,'id'=>(int)$x['id']]);
  $pdo->beginTransaction();
  if($id){
    $s=q('UPDATE red_items SET title=?,body=?,status=?,due=?,project_id=?,event_ref=?,ver=ver+1 WHERE id=? AND ver=?',array_merge($v,[$id,(int)($in['ver']??0)]));
    if(!$s->rowCount()){$pdo->rollBack();fail('Záznam mezitím upravil někdo jiný. Zkopírujte si svůj text a otevřete ho znovu.',409);}
  }else{
    q('INSERT INTO red_items (title,body,status,due,project_id,event_ref,type,author_id,author) VALUES (?,?,?,?,?,?,?,?,?)',array_merge($v,[$type,$me['id'],$me['name']]));
    $id=(int)$pdo->lastInsertId();
  }
  if($type!=='event'){ /* lidé u akcí se mění jen přes person_set, ať se navzájem nepřepisují */
    q('DELETE FROM red_item_users WHERE item_id=?',[$id]);
    foreach(array_unique(array_map('intval',(array)($in['users']??[]))) as $u)q('INSERT INTO red_item_users VALUES (?,?)',[$id,$u]);
  }
  $pdo->commit();out(['ok'=>true,'id'=>$id]);
}
if($op==='delete'&&$post){
  $id=(int)($in['id']??0);$r=q('SELECT author_id FROM red_items WHERE id=?',[$id])->fetch();
  if(!$r) fail('Záznam neexistuje.',404);
  if(!$me['chief']&&(int)$r['author_id']!==$me['id']) fail('Mazat může jen autor nebo šéfredaktor.',403);
  q('DELETE FROM red_item_users WHERE item_id=?',[$id]);q('DELETE FROM red_event_gear WHERE item_id=?',[$id]);q('UPDATE red_items SET project_id=NULL WHERE project_id=?',[$id]);q('DELETE FROM red_items WHERE id=?',[$id]);
  out(['ok'=>true]);
}
if(($op==='person_set'||$op==='gear_set')&&$post){
  $id=(int)($in['item_id']??0);$u=(int)($in['user_id']??0);$on=!empty($in['on']);
  $ev=q("SELECT due FROM red_items WHERE id=? AND type='event'",[$id])->fetch();
  if(!$ev) fail('Akce neexistuje.',404);
  if($on&&!in_array($u,array_map(fn($p)=>(int)$p['id'],people()),true)) fail('Uživatel neexistuje.');
  if($op==='person_set'){
    if($on) q('INSERT IGNORE INTO red_item_users VALUES (?,?)',[$id,$u]);
    else{q('DELETE FROM red_item_users WHERE item_id=? AND user_id=?',[$id,$u]);q('DELETE FROM red_event_gear WHERE item_id=? AND user_id=?',[$id,$u]);}
  }else{
    $g=(int)($in['gear_id']??0);
    if(!$on) q('DELETE FROM red_event_gear WHERE item_id=? AND gear_id=?',[$id,$g]);
    else{
      if(!q('SELECT id FROM red_gear WHERE id=?',[$g])->fetch()) fail('Technika neexistuje.');
      $x=q('SELECT i.title FROM red_event_gear l JOIN red_items i ON i.id=l.item_id WHERE l.gear_id=? AND (i.id=? OR i.due=?)',[$g,$id,$ev['due']])->fetch();
      if($x) fail('Tahle technika už je zabraná: '.$x['title']);
      q('INSERT IGNORE INTO red_item_users VALUES (?,?)',[$id,$u]);
      q('INSERT INTO red_event_gear (item_id,gear_id,user_id) VALUES (?,?,?)',[$id,$g,$u]);
    }
  }
  out(['ok'=>true]);
}
if(($op==='gear_add'||$op==='gear_del')&&$post){
  if(!$me['chief']) fail('Seznam techniky upravuje jen šéfredaktor.',403);
  if($op==='gear_add'){$n=mb_substr(trim($in['name']??''),0,120);if($n==='')fail('Napište název.');q('INSERT INTO red_gear (name) VALUES (?)',[$n]);}
  else{$g=(int)($in['id']??0);q('DELETE FROM red_event_gear WHERE gear_id=?',[$g]);q('DELETE FROM red_gear WHERE id=?',[$g]);}
  out(['ok'=>true]);
}
fail('Neznámá operace.',404);
