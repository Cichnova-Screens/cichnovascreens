<?php
/* Central maintenance is independent of local PIN/service flags. */
function cs_central_keys(): array {return ['vratnice','infocentrum','domovmladeze','inavi','acko','extratouch','app','admin'];}
function cs_central_state(PDO $pdo,bool $lock=false): array {
    $q=$pdo->query("SELECT `value` FROM settings WHERE `key`='cs_central_maintenance'".($lock?' FOR UPDATE':''));
    $j=json_decode((string)$q->fetchColumn(),true);
    return ['rev'=>(int)($j['rev']??0),'targets'=>array_values(array_intersect(cs_central_keys(),is_array($j['targets']??null)?$j['targets']:[]))];
}
function cs_central_on(PDO $pdo,string $key): bool {return in_array($key,cs_central_state($pdo)['targets'],true);}
function cs_developer(PDO $pdo,?int $id=null): bool {
    $id=$id??(int)($_SESSION['admin_user_id']??0);if(!$id)return false;
    $q=$pdo->prepare('SELECT role,email FROM admin_users WHERE id=?');$q->execute([$id]);$u=$q->fetch();
    if(!$u)return false;if($u['role']==='superadmin_developer')return true;
    return $u['role']==='superadmin' && defined('MAIN_ADMIN_EMAIL') && strcasecmp((string)$u['email'],(string)MAIN_ADMIN_EMAIL)===0;
}
function cs_super_role(string $r): bool {return in_array($r,['superadmin','superadmin_developer'],true);}
