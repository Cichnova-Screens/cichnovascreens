<?php
/* Audit for explicitly allowlisted content only. Never stores passwords, tokens or votes. */
function cs_audit_init(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS cs_audit (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, actor INT UNSIGNED NOT NULL, scope VARCHAR(64) NOT NULL, action VARCHAR(64) NOT NULL, before_data LONGTEXT NULL, after_data LONGTEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function cs_audit_json($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR); }
function cs_audit_write(PDO $pdo, string $scope, string $action, $before, $after): void {
    if ($before === $after && $before !== null) return;
    $pdo->prepare('INSERT INTO cs_audit (actor, scope, action, before_data, after_data) VALUES (?, ?, ?, ?, ?)')->execute([(int)($_SESSION['admin_user_id'] ?? 0),$scope,$action,$before===null?null:cs_audit_json($before),$after===null?null:cs_audit_json($after)]);
}
function cs_audit_tables(): array { return ['tvs'=>['id','name','current_mode','custom_url','settings','sort_order'],'news'=>['id','title','body','image','type','tv_ids','created_at'],'photos'=>['id','album','url','desc','created_at'],'tv_modes'=>['id','name','url','created_by','sort_order']]; }
function cs_audit_keys(): array { return ['screens_state','panel_cfg','prez_cfg','screen_maint','dod_content','hitparada_schedule']; }
function cs_audit_rows(PDO $pdo,string $table): array {
    $cols=cs_audit_tables()[$table]; $out=[];
    foreach($pdo->query('SELECT `'.implode('`,`',$cols).'` FROM `'.$table.'` ORDER BY id FOR UPDATE')->fetchAll() as $row) $out[(string)$row['id']]=$row;
    return $out;
}
function cs_audit_diff(array $before,array $after): array {
    $b=[];$a=[];foreach(array_unique(array_merge(array_keys($before),array_keys($after))) as $id){$x=$before[$id]??null;$y=$after[$id]??null;if($x!==$y){$b[$id]=$x;$a[$id]=$y;}}
    return [$b,$a];
}
function cs_audit_setting(PDO $pdo,string $key): ?string { $q=$pdo->prepare('SELECT `value` FROM settings WHERE `key`=? FOR UPDATE');$q->execute([$key]);$v=$q->fetchColumn();return $v===false?null:(string)$v; }
function cs_audit_super(PDO $pdo): bool { $q=$pdo->prepare('SELECT role FROM admin_users WHERE id=?');$q->execute([(int)($_SESSION['admin_user_id']??0)]);return in_array($q->fetchColumn(),['superadmin','superadmin_developer'],true); }
function cs_audit_restore(PDO $pdo,int $id): void {
    $pdo->beginTransaction();
    try {
        $q=$pdo->prepare('SELECT * FROM cs_audit WHERE id=? FOR UPDATE');$q->execute([$id]);$log=$q->fetch();
        if(!$log||$log['before_data']===null||$log['after_data']===null)throw new RuntimeException('Tuto operaci nelze vrátit.');
        $b=json_decode($log['before_data'],true,512,JSON_THROW_ON_ERROR);$a=json_decode($log['after_data'],true,512,JSON_THROW_ON_ERROR);$scope=$log['scope'];
        if(isset(cs_audit_tables()[$scope])){
            $cols=cs_audit_tables()[$scope];$now=cs_audit_rows($pdo,$scope);
            foreach($a as $k=>$v)if(($now[$k]??null)!==$v)throw new RuntimeException('Obsah se od této změny již změnil. Nejprve vraťte novější změny.');
            foreach($b as $k=>$row){
                if($row===null){$pdo->prepare('DELETE FROM `'.$scope.'` WHERE id=?')->execute([$k]);continue;}
                $updates=array_map(function($x){return '`'.$x.'`=VALUES(`'.$x.'`)';},array_slice($cols,1));
                $pdo->prepare('INSERT INTO `'.$scope.'` (`'.implode('`,`',$cols).'`) VALUES ('.implode(',',array_fill(0,count($cols),'?')).') ON DUPLICATE KEY UPDATE '.implode(',',$updates))->execute(array_map(function($x)use($row){return $row[$x];},$cols));
            }
            $actual=cs_audit_rows($pdo,$scope);[$old,$new]=cs_audit_diff($now,$actual);cs_audit_write($pdo,$scope,'restore #'.$id,$old,$new);
        } elseif(strpos($scope,'settings:')===0&&in_array($key=substr($scope,9),cs_audit_keys(),true)){
            $now=cs_audit_setting($pdo,$key);
            $versioned=in_array($key,['screens_state','panel_cfg','prez_cfg','dod_content'],true);
            $currentComparable=$now;$expectedComparable=$a['value']??null;
            if($versioned){$currentComparable=json_decode((string)$now,true);$expectedComparable=json_decode((string)($a['value']??null),true);if(is_array($currentComparable))unset($currentComparable['rev']);if(is_array($expectedComparable))unset($expectedComparable['rev']);}
            if($currentComparable!==$expectedComparable)throw new RuntimeException('Nastavení se od této změny již změnilo.');
            $value=$b['value']??null;
            if(in_array($key,['screens_state','panel_cfg','prez_cfg','dod_content'],true)){
                $cur=json_decode((string)$now,true);$old=json_decode((string)$value,true);
                if(!is_array($old))$old=['rev'=>0]+($key==='panel_cfg'?['panels'=>[]]:($key==='prez_cfg'||$key==='dod_content'?['cfg'=>null]:['state'=>null]));
                $old['rev']=(int)($cur['rev']??0)+1;$value=cs_audit_json($old);
            }
            if($value===null)$pdo->prepare('DELETE FROM settings WHERE `key`=?')->execute([$key]);
            else $pdo->prepare('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=VALUES(`value`)')->execute([$key,$value]);
            cs_audit_write($pdo,$scope,'restore #'.$id,['value'=>$now],['value'=>$value]);
        } else throw new RuntimeException('Tuto operaci nelze vrátit.');
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
