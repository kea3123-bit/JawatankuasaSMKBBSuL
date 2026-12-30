<?php
// Rebuild uses the existing authenticated eKeberadaan identity and roster.
require_once __DIR__.'/roster-sync.php';
// All mutations use a transaction and lock rb_state to serialize writes.
function rb_fields(): array {return ['Pentadbiran','Kurikulum','Hal Ehwal Murid','Kokurikulum','Tugas Khas'];}
function rb_text($v,int $max): string {
    $s=trim((string)$v);if($s===''||preg_match('/^.{1,'.$max.'}$/us',$s)!==1)throw new InvalidArgumentException('Nama tidak sah.');return $s;
}
function rb_rank($v): ?int {
    if($v===null||$v==='')return null;
    $n=filter_var($v,FILTER_VALIDATE_INT);if($n===false||$n<1||$n>11)throw new InvalidArgumentException('Kategori jawatan tidak sah.');return $n;
}
function rb_int($v,int $min,int $max): int {$n=filter_var($v,FILTER_VALIDATE_INT);if($n===false||$n<$min||$n>$max)throw new InvalidArgumentException('Nilai tidak sah.');return $n;}
function rb_state(): array {return jt_one('SELECT * FROM rb_state WHERE id=1')??throw new RuntimeException('Import migration rebuild dahulu.');}
// Shared tasks are linked per individual appointment, never by category alone.
function rb_link_ready(): bool {
    try {jt_rows('SELECT shared_task_id FROM rb_assignments LIMIT 0');return true;}
    catch(PDOException $e){if($e->getCode()==='42S22')return false;throw $e;}
}
function rb_apply_linked_points(array $members): array {
    $groups=[];
    foreach($members as $i=>&$m){
        $m['original_points']=$m['points'];$m['primary_assignment_id']=null;
        if(!empty($m['shared_task_id']))$groups[(string)$m['person_id'].'|'.$m['shared_task_id']][]=$i;
    }unset($m);
    foreach($groups as $indices){
        usort($indices,fn($a,$b)=>(int)$members[$a]['id']<=>(int)$members[$b]['id']);
        $primary=$indices[0];
        foreach($indices as $i)if((int)$members[$i]['id']===(int)$members[$i]['shared_task_id']){$primary=$i;break;}
        foreach($indices as $i){
            $members[$i]['primary_assignment_id']=$members[$primary]['id'];
            if($i!==$primary)$members[$i]['points']=0;
        }
    }
    return $members;
}
function rb_direct_ready(): bool {
    try {jt_rows('SELECT direct_points FROM rb_roles LIMIT 0');return true;}
    catch(PDOException $e){if($e->getCode()==='42S22')return false;throw $e;}
}
function rb_direct_value($v): ?int {
    return $v===null||$v===''?null:rb_int($v,0,100);
}
function rb_catalog_ready(): bool {
    try {jt_rows('SELECT c.id,r.catalog_id FROM rb_role_catalog c LEFT JOIN rb_roles r ON r.catalog_id=c.id LIMIT 0');return !jt_one('SELECT id FROM rb_roles WHERE catalog_id IS NULL LIMIT 1');}
    catch(PDOException $e){if(in_array($e->getCode(),['42S02','42S22'],true))return false;throw $e;}
}
function rb_catalog(int $id): array {
    return jt_one('SELECT id,title,points,needs_review FROM rb_role_catalog WHERE id=?',[$id])??throw new RuntimeException('Jawatan tidak wujud dalam Nilai Mata Jawatan.');
}
function rb_catalog_find(string $title): ?array {return jt_one('SELECT id,title,points,needs_review FROM rb_role_catalog WHERE title=?',[$title]);}
function rb_catalog_update_points(int $id,?int $points): void {
    rb_catalog($id);
    jt_exec('UPDATE rb_role_catalog SET points=?,needs_review=0 WHERE id=?',[$points,$id]);
}
function rb_load(array $u): array {
    $st=rb_state();$admin=!empty($u['isAdmin']);
    $result=['user'=>jt_user_public($u),'published'=>(bool)$st['published'],'seeded'=>(bool)$st['seeded'],'committees'=>[],'roles'=>[],'members'=>[]];
    if(!$admin&&!$st['published'])return $result;
    $result['committees']=jt_rows('SELECT id,field,group_name,name FROM rb_committees WHERE active=1 ORDER BY field,group_name,name');
    $direct=rb_direct_ready();$catalog=rb_catalog_ready();if($admin){$result['directPointsReady']=$direct;$result['catalogReady']=$catalog;}
    $result['roles']=jt_rows('SELECT r.id,r.committee_id,'.($catalog?'rc.title,r.catalog_id':'r.title').($admin?($catalog?',rc.points':($direct?',r.direct_points points':',w.points points')):'').' FROM rb_roles r JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 '.($catalog?'JOIN rb_role_catalog rc ON rc.id=r.catalog_id':'LEFT JOIN rb_weights w ON w.rank_no=r.rank_no').' WHERE r.active=1 ORDER BY '.($catalog?'rc.title':'r.title'));
    $ready=$admin&&rb_link_ready();if($admin)$result['linkingReady']=$ready;
    $result['members']=jt_rows('SELECT a.id,a.role_id,a.person_id,g.nama name'.($admin?',g.aktif person_active,'.($catalog?'rc.points':($direct?'r.direct_points':'w.points')).' points':'').($ready?',a.shared_task_id':'').' FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id AND r.active=1 JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 JOIN guru g ON g.person_id=a.person_id '.($catalog?'JOIN rb_role_catalog rc ON rc.id=r.catalog_id':'LEFT JOIN rb_weights w ON w.rank_no=r.rank_no').' WHERE a.active=1'.($admin?'':' AND g.aktif=1').' ORDER BY g.nama');
    if($admin){
        if($ready)$result['members']=rb_apply_linked_points($result['members']);
        if($catalog)$result['catalog']=jt_rows('SELECT id,title,points,needs_review FROM rb_role_catalog ORDER BY title');
        // Legacy weights are retained for historical rollback only.
        $result['people']=jt_rows("SELECT person_id id,nama name,kumpulan team FROM guru WHERE aktif=1 AND kumpulan IN ('Guru','AKP') ORDER BY nama");
    }
    return $result;
}
function rb_role(int $id): array {return jt_one('SELECT r.* FROM rb_roles r JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 WHERE r.id=? AND r.active=1',[$id])??throw new RuntimeException('Jawatan tidak dijumpai.');}
function rb_committee(int $id): array {return jt_one('SELECT * FROM rb_committees WHERE id=? AND active=1',[$id])??throw new RuntimeException('Jawatankuasa tidak dijumpai.');}
function rb_rpc(string $fn,array $args): array {
    $u=jt_user((string)($args[0]??''),$fn!=='jtRbLoad');$p=is_array($args[1]??null)?$args[1]:[];
    if($fn==='jtRbLoad')return rb_load($u);
    if($fn==='jtRbSyncPreview'||$fn==='jtRbSyncApply')return rb_roster_sync($u,(string)($args[0]??''),$p,$fn==='jtRbSyncApply');
    $db=jt_db();$db->beginTransaction();
    try{
        $st=jt_one('SELECT * FROM rb_state WHERE id=1 FOR UPDATE');if(!$st)throw new RuntimeException('Import migration rebuild dahulu.');
        if($fn==='jtRbPublish'){
            if(!empty($p['published'])){
                if(!$st['seeded'])throw new RuntimeException('Import jawatankuasa dahulu.');
                if(!rb_catalog_ready())throw new RuntimeException('Import migrasi daftar induk jawatan dahulu.');
                if(jt_one('SELECT a.id FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id AND r.active=1 JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 JOIN rb_role_catalog rc ON rc.id=r.catalog_id LEFT JOIN guru g ON g.person_id=a.person_id WHERE a.active=1 AND (g.person_id IS NULL OR g.aktif=0 OR rc.points IS NULL OR rc.needs_review=1) LIMIT 1'))throw new RuntimeException('Semak individu tidak aktif dan nilai mata jawatan belum ditetapkan.');
            }
            jt_exec('UPDATE rb_state SET published=? WHERE id=1',[!empty($p['published'])?1:0]);
        }else{
            if($st['published'])throw new RuntimeException('Buka kunci dahulu.');
            if($fn!=='jtRbSeed'&&!$st['seeded'])throw new RuntimeException('Import jawatankuasa dahulu.');
            if(!rb_catalog_ready())throw new RuntimeException('Import migrasi daftar induk jawatan dahulu.');
            switch($fn){
              case 'jtRbSeed':
                if($st['seeded'])throw new RuntimeException('Katalog telah diimport.');
                foreach(require __DIR__.'/rebuild-seed.php' as $c){
                    jt_exec('INSERT INTO rb_committees(field,group_name,name) VALUES (?,?,?)',[$c['field'],$c['group'],$c['name']]);
                    $cid=(int)$db->lastInsertId();
                    foreach($c['roles'] as $r){
                        $master=rb_catalog_find($r['name']);
                        $w=$r['rank']===null?null:jt_one('SELECT points FROM rb_weights WHERE rank_no=?',[$r['rank']]);
                        $points=$w['points']??null;
                        if(!$master){jt_exec('INSERT INTO rb_role_catalog(title,points) VALUES (?,?)',[$r['name'],$points]);$master=rb_catalog((int)$db->lastInsertId());}
                        elseif(!$master['needs_review']&&($master['points']===null?null:(int)$master['points'])!==($points===null?null:(int)$points)){jt_exec('UPDATE rb_role_catalog SET points=NULL,needs_review=1 WHERE id=?',[$master['id']]);}
                        jt_exec('INSERT INTO rb_roles(committee_id,title,catalog_id) VALUES (?,?,?)',[$cid,$master['title'],$master['id']]);
                    }
                }
                jt_exec('UPDATE rb_state SET seeded=1 WHERE id=1');break;
              case 'jtRbSaveCatalog':
                $id=(int)($p['id']??0);$title=rb_text($p['title']??'',191);
                if(!array_key_exists('points',$p))throw new InvalidArgumentException('Masukkan nilai mata jawatan.');
                $points=rb_direct_value($p['points']);$existing=rb_catalog_find($title);
                if($existing&&(int)$existing['id']!==$id)throw new RuntimeException('Nama jawatan sudah wujud dalam daftar. Pilih jawatan sedia ada; penggabungan tidak dibuat secara automatik.');
                if($id){
                    rb_catalog($id);
                    jt_exec('UPDATE rb_role_catalog SET title=?,points=?,needs_review=0 WHERE id=?',[$title,$points,$id]);
                    // Keep legacy title mirror in sync for the existing unique committee/title index.
                    jt_exec('UPDATE rb_roles SET title=? WHERE catalog_id=?',[$title,$id]);
                }else jt_exec('INSERT INTO rb_role_catalog(title,points) VALUES (?,?)',[$title,$points]);
                break;
              case 'jtRbSaveCatalogPoints':
                $changes=$p['changes']??null;
                if(!is_array($changes)||!$changes||count($changes)>1000)throw new InvalidArgumentException('Pilih 1 hingga 1000 jawatan.');
                $seen=[];
                foreach($changes as $change){
                    if(!is_array($change)||!array_key_exists('points',$change))throw new InvalidArgumentException('Nilai mata tidak sah.');
                    $id=rb_int($change['id']??null,1,2147483647);
                    if(isset($seen[$id]))throw new InvalidArgumentException('Jawatan berulang dalam perubahan.');
                    $seen[$id]=true;rb_catalog_update_points($id,rb_direct_value($change['points']));
                }
                break;
              case 'jtRbCommittee':
                $id=(int)($p['id']??0);$name=rb_text($p['name']??'',255);$field=(string)($p['field']??'');$group=trim((string)($p['group']??''));
                if(!in_array($field,rb_fields(),true)||strlen($group)>100)throw new InvalidArgumentException('Bidang/kumpulan tidak sah.');
                if($id){rb_committee($id);jt_exec('UPDATE rb_committees SET name=?,field=?,group_name=? WHERE id=?',[$name,$field,$group,$id]);}
                else jt_exec('INSERT INTO rb_committees(field,group_name,name) VALUES (?,?,?)',[$field,$group,$name]);break;
              case 'jtRbDeleteCommittee':
                $id=(int)($p['id']??0);rb_committee($id);
                if(jt_one('SELECT a.id FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id WHERE r.committee_id=? AND a.active=1 LIMIT 1',[$id]))throw new RuntimeException('Alih atau padam pelantikan dahulu.');
                jt_exec('UPDATE rb_roles SET active=0 WHERE committee_id=?',[$id]);jt_exec('UPDATE rb_committees SET active=0 WHERE id=?',[$id]);break;
              case 'jtRbLinkAssignments':
                if(!rb_link_ready())throw new RuntimeException('Import migrasi pautan dahulu.');
                $ids=array_values(array_unique(array_map(fn($v)=>rb_int($v,1,2147483647),is_array($p['ids']??null)?$p['ids']:[])));
                $primary=rb_int($p['primaryId']??null,1,2147483647);
                if(count($ids)<2||count($ids)>200||!in_array($primary,$ids,true))throw new InvalidArgumentException('Pilih sekurang-kurangnya dua pelantikan dan satu pelantikan utama.');
                $rows=[];
                foreach($ids as $id){
                    $row=jt_one('SELECT a.id,a.person_id,a.shared_task_id,r.committee_id,rc.points FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id AND r.active=1 JOIN rb_role_catalog rc ON rc.id=r.catalog_id JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 WHERE a.id=? AND a.active=1',[$id]);
                    if(!$row||$row['points']===null||!empty($row['shared_task_id']))throw new RuntimeException('Pelantikan tidak aktif, belum mempunyai mata atau sudah dipautkan.');
                    $rows[]=$row;
                }
                if(count(array_unique(array_column($rows,'person_id')))!==1||count(array_unique(array_column($rows,'committee_id')))!==count($rows))throw new RuntimeException('Pilih individu yang sama dalam jawatankuasa berlainan.');
                // Group token is the selected primary assignment ID; never reuse an existing group.
                if(jt_one('SELECT id FROM rb_assignments WHERE shared_task_id=? LIMIT 1',[$primary]))throw new RuntimeException('ID pautan masih digunakan. Nyahpaut kumpulan lama dahulu.');
                foreach($ids as $id)jt_exec('UPDATE rb_assignments SET shared_task_id=? WHERE id=?',[$primary,$id]);
                break;
              case 'jtRbUnlinkAssignments':
                if(!rb_link_ready())throw new RuntimeException('Import migration pautan jawatan dahulu.');
                $id=rb_int($p['id']??null,1,2147483647);
                $row=jt_one('SELECT person_id,shared_task_id FROM rb_assignments WHERE id=? AND active=1',[$id]);
                if(!$row||empty($row['shared_task_id']))throw new RuntimeException('Pautan tidak dijumpai.');
                jt_exec('UPDATE rb_assignments SET shared_task_id=NULL WHERE person_id=? AND shared_task_id=?',[$row['person_id'],$row['shared_task_id']]);break;
              case 'jtRbRole':
                $id=(int)($p['id']??0);
                $master=rb_catalog(rb_int($p['catalogId']??null,1,2147483647));
                $old=$id?rb_role($id):null;
                $cid=$old?(int)$old['committee_id']:(int)($p['committeeId']??0);rb_committee($cid);
                $existing=jt_one('SELECT id,active FROM rb_roles WHERE committee_id=? AND catalog_id=? AND id<>?',[$cid,$master['id'],$id]);
                if($existing&&$existing['active'])throw new RuntimeException('Jawatan ini sudah wujud dalam jawatankuasa.');
                if($existing&&$id)throw new RuntimeException('Jawatan ini pernah wujud dalam jawatankuasa. Tambah semula jawatan tersebut dan pindahkan pelantikan jika perlu.');
                if($id){
                    if((int)$old['catalog_id']!==(int)$master['id']&&rb_link_ready())jt_exec('UPDATE rb_assignments SET shared_task_id=NULL WHERE role_id=?',[$id]);
                    jt_exec('UPDATE rb_roles SET title=?,catalog_id=? WHERE id=?',[$master['title'],$master['id'],$id]);
                }elseif($existing){
                    jt_exec('UPDATE rb_roles SET active=1,title=? WHERE id=?',[$master['title'],$existing['id']]);
                }else jt_exec('INSERT INTO rb_roles(committee_id,title,catalog_id) VALUES (?,?,?)',[$cid,$master['title'],$master['id']]);
                break;
              case 'jtRbDeleteRole':
                $id=(int)($p['id']??0);rb_role($id);
                if(jt_one('SELECT id FROM rb_assignments WHERE role_id=? AND active=1 LIMIT 1',[$id]))throw new RuntimeException('Alih atau padam pelantikan dahulu.');
                jt_exec('UPDATE rb_roles SET active=0 WHERE id=?',[$id]);break;
              case 'jtRbAssign':
                $rid=(int)($p['roleId']??0);$r=rb_role($rid);$pid=(string)($p['personId']??'');// Legacy automatic flag is retained for database compatibility only.
                if(rb_catalog((int)$r['catalog_id'])['points']===null)throw new RuntimeException('Tetapkan nilai mata dalam daftar induk dahulu.');
                if(!jt_one("SELECT person_id FROM guru WHERE person_id=? AND aktif=1 AND kumpulan IN ('Guru','AKP')",[$pid]))throw new RuntimeException('Individu tidak aktif.');
                $old=(int)($p['id']??0);if($old&&!jt_one('SELECT id FROM rb_assignments WHERE id=? AND active=1',[$old]))throw new RuntimeException('Pelantikan tidak dijumpai.');
                $dup=jt_one('SELECT id,active FROM rb_assignments WHERE role_id=? AND person_id=?',[$rid,$pid]);
                if($dup&&$dup['active']&&(int)$dup['id']!==$old)throw new RuntimeException('Pelantikan sudah wujud.');
                $linked=rb_link_ready();
                if($old&&(!$dup||(int)$dup['id']!==$old))jt_exec('UPDATE rb_assignments SET active=0'.($linked?',shared_task_id=NULL':'').' WHERE id=?',[$old]);
                if($linked&&$dup&&!$dup['active'])jt_exec('UPDATE rb_assignments SET shared_task_id=NULL WHERE id=?',[$dup['id']]);
                jt_exec('INSERT INTO rb_assignments(role_id,person_id,automatic,active) VALUES (?,?,0,1) ON DUPLICATE KEY UPDATE active=1,automatic=0',[$rid,$pid]);break;
              case 'jtRbRemove':
                jt_exec('UPDATE rb_assignments SET active=0'.(rb_link_ready()?',shared_task_id=NULL':'').' WHERE id=?',[(int)($p['id']??0)]);break;
              default:throw new InvalidArgumentException('Fungsi tidak disokong.');
            }
        }
        jt_audit($u,$fn,'REBUILD_2027','1',$p);$db->commit();return ['ok'=>true];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

