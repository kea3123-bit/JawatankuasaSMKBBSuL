<?php
// Rebuild uses the existing authenticated eKeberadaan identity and roster.
// All mutations use a transaction and lock rb_state to serialize writes.
function rb_fields(): array {return ['Pentadbiran','Kurikulum','Hal Ehwal Murid','Kokurikulum','Tugas Khas'];}
function rb_text($v,int $max): string {
    $s=trim((string)$v);if($s===''||preg_match('/^.{1,'.$max.'}$/us',$s)!==1)throw new InvalidArgumentException('Nama tidak sah.');return $s;
}
function rb_rank($v): ?int {
    if($v===null||$v==='')return null;
    $n=filter_var($v,FILTER_VALIDATE_INT);if($n===false||$n<1||$n>8)throw new InvalidArgumentException('Kategori jawatan tidak sah.');return $n;
}
function rb_int($v,int $min,int $max): int {$n=filter_var($v,FILTER_VALIDATE_INT);if($n===false||$n<$min||$n>$max)throw new InvalidArgumentException('Nilai tidak sah.');return $n;}
function rb_state(): array {return jt_one('SELECT * FROM rb_state WHERE id=1')??throw new RuntimeException('Import migration rebuild dahulu.');}
function rb_load(array $u): array {
    $st=rb_state();$admin=!empty($u['isAdmin']);
    $result=['user'=>jt_user_public($u),'published'=>(bool)$st['published'],'seeded'=>(bool)$st['seeded'],'committees'=>[],'roles'=>[],'members'=>[]];
    if(!$admin&&!$st['published'])return $result;
    $result['committees']=jt_rows('SELECT id,field,group_name,name FROM rb_committees WHERE active=1 ORDER BY field,group_name,name');
    $result['roles']=jt_rows('SELECT r.id,r.committee_id,r.title,r.rank_no FROM rb_roles r JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 WHERE r.active=1 ORDER BY CASE WHEN r.rank_no=8 THEN 5 ELSE COALESCE(r.rank_no,99) END,r.title');
    $result['members']=jt_rows('SELECT a.id,a.role_id,a.person_id,g.nama name'.($admin?',g.aktif person_active,a.automatic,CASE WHEN a.automatic=1 THEN 0 ELSE w.points END points':'').' FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id AND r.active=1 JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 JOIN guru g ON g.person_id=a.person_id LEFT JOIN rb_weights w ON w.rank_no=CASE WHEN r.rank_no=8 THEN 5 ELSE r.rank_no END WHERE a.active=1 ORDER BY g.nama');
    if($admin){
        $result['weights']=jt_rows('SELECT w.rank_no,w.label,CASE WHEN w.rank_no=8 THEN su.points ELSE w.points END points FROM rb_weights w JOIN rb_weights su ON su.rank_no=5 ORDER BY CASE WHEN w.rank_no=8 THEN 5.5 ELSE w.rank_no END');
        $result['people']=jt_rows("SELECT person_id id,nama name,kumpulan team FROM guru WHERE aktif=1 AND kumpulan IN ('Guru','AKP') ORDER BY nama");
    }
    return $result;
}
function rb_role(int $id): array {return jt_one('SELECT r.* FROM rb_roles r JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 WHERE r.id=? AND r.active=1',[$id])??throw new RuntimeException('Jawatan tidak dijumpai.');}
function rb_committee(int $id): array {return jt_one('SELECT * FROM rb_committees WHERE id=? AND active=1',[$id])??throw new RuntimeException('Jawatankuasa tidak dijumpai.');}
function rb_rpc(string $fn,array $args): array {
    $u=jt_user((string)($args[0]??''),$fn!=='jtRbLoad');$p=is_array($args[1]??null)?$args[1]:[];
    if($fn==='jtRbLoad')return rb_load($u);
    $db=jt_db();$db->beginTransaction();
    try{
        $st=jt_one('SELECT * FROM rb_state WHERE id=1 FOR UPDATE');if(!$st)throw new RuntimeException('Import migration rebuild dahulu.');
        if($fn==='jtRbPublish'){
            if(!empty($p['published'])){
                if(!$st['seeded'])throw new RuntimeException('Import jawatankuasa dahulu.');
                if(jt_one('SELECT a.id FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id JOIN guru g ON g.person_id=a.person_id WHERE a.active=1 AND (g.aktif=0 OR (a.automatic=0 AND r.rank_no IS NULL)) LIMIT 1'))throw new RuntimeException('Semak individu tidak aktif dan kategori jawatan belum disahkan.');
            }
            jt_exec('UPDATE rb_state SET published=? WHERE id=1',[!empty($p['published'])?1:0]);
        }else{
            if($st['published'])throw new RuntimeException('Buka kunci dahulu.');
            if($fn!=='jtRbSeed'&&!$st['seeded'])throw new RuntimeException('Import jawatankuasa dahulu.');
            switch($fn){
              case 'jtRbSeed':
                if($st['seeded'])throw new RuntimeException('Katalog telah diimport.');
                foreach(require __DIR__.'/rebuild-seed.php' as $c){
                    jt_exec('INSERT INTO rb_committees(field,group_name,name) VALUES (?,?,?)',[$c['field'],$c['group'],$c['name']]);
                    $cid=(int)$db->lastInsertId();
                    foreach($c['roles'] as $r)jt_exec('INSERT INTO rb_roles(committee_id,title,rank_no) VALUES (?,?,?)',[$cid,$r['name'],$r['rank']]);
                }
                jt_exec('UPDATE rb_state SET seeded=1 WHERE id=1');break;
              case 'jtRbWeight':
                $rank=rb_rank($p['rank']??null);if($rank===null)throw new InvalidArgumentException('Pilih kategori.');
                $points=rb_int($p['points']??null,0,100);
                if($rank===8)throw new RuntimeException('Mata Ketua Panitia mengikut Setiausaha. Ubah nilai Setiausaha.');
                jt_exec('UPDATE rb_weights SET points=? WHERE rank_no=? OR (rank_no=8 AND ?=5)',[$points,$rank,$rank]);break;
              case 'jtRbCommittee':
                $id=(int)($p['id']??0);$name=rb_text($p['name']??'',255);$field=(string)($p['field']??'');$group=trim((string)($p['group']??''));
                if(!in_array($field,rb_fields(),true)||strlen($group)>100)throw new InvalidArgumentException('Bidang/kumpulan tidak sah.');
                if($id){rb_committee($id);jt_exec('UPDATE rb_committees SET name=?,field=?,group_name=? WHERE id=?',[$name,$field,$group,$id]);}
                else jt_exec('INSERT INTO rb_committees(field,group_name,name) VALUES (?,?,?)',[$field,$group,$name]);break;
              case 'jtRbDeleteCommittee':
                $id=(int)($p['id']??0);rb_committee($id);
                if(jt_one('SELECT a.id FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id WHERE r.committee_id=? AND a.active=1 LIMIT 1',[$id]))throw new RuntimeException('Alih atau padam pelantikan dahulu.');
                jt_exec('UPDATE rb_roles SET active=0 WHERE committee_id=?',[$id]);jt_exec('UPDATE rb_committees SET active=0 WHERE id=?',[$id]);break;
              case 'jtRbBulkRank':
                $title=rb_text($p['title']??'',191);$rank=rb_rank($p['rank']??null);
                if(preg_match('/^Ketua\\s+Panitia(?:\\s|$)/iu',$title))$rank=8;
                if($rank===null)throw new InvalidArgumentException('Pilih kategori.');
                jt_exec('UPDATE rb_roles SET rank_no=? WHERE active=1 AND rank_no IS NULL AND title=?',[$rank,$title]);break;
              case 'jtRbRole':
                $id=(int)($p['id']??0);$title=rb_text($p['title']??'',191);$rank=rb_rank($p['rank']??null);
                if(preg_match('/^Ketua\\s+Panitia(?:\\s|$)/iu',$title))$rank=8;
                if($id){rb_role($id);jt_exec('UPDATE rb_roles SET title=?,rank_no=? WHERE id=?',[$title,$rank,$id]);}
                else {$cid=(int)($p['committeeId']??0);rb_committee($cid);jt_exec('INSERT INTO rb_roles(committee_id,title,rank_no) VALUES (?,?,?)',[$cid,$title,$rank]);}break;
              case 'jtRbDeleteRole':
                $id=(int)($p['id']??0);rb_role($id);
                if(jt_one('SELECT id FROM rb_assignments WHERE role_id=? AND active=1 LIMIT 1',[$id]))throw new RuntimeException('Alih atau padam pelantikan dahulu.');
                jt_exec('UPDATE rb_roles SET active=0 WHERE id=?',[$id]);break;
              case 'jtRbAssign':
                $rid=(int)($p['roleId']??0);$r=rb_role($rid);$pid=(string)($p['personId']??'');$auto=!empty($p['automatic'])?1:0;
                if(!$auto&&$r['rank_no']===null)throw new RuntimeException('Tetapkan kategori jawatan dahulu.');
                if(!jt_one("SELECT person_id FROM guru WHERE person_id=? AND aktif=1 AND kumpulan IN ('Guru','AKP')",[$pid]))throw new RuntimeException('Individu tidak aktif.');
                $old=(int)($p['id']??0);if($old&&!jt_one('SELECT id FROM rb_assignments WHERE id=? AND active=1',[$old]))throw new RuntimeException('Pelantikan tidak dijumpai.');
                $dup=jt_one('SELECT id,active FROM rb_assignments WHERE role_id=? AND person_id=?',[$rid,$pid]);
                if($dup&&$dup['active']&&(int)$dup['id']!==$old)throw new RuntimeException('Pelantikan sudah wujud.');
                if($old&&(!$dup||(int)$dup['id']!==$old))jt_exec('UPDATE rb_assignments SET active=0 WHERE id=?',[$old]);
                jt_exec('INSERT INTO rb_assignments(role_id,person_id,automatic,active) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE active=1,automatic=VALUES(automatic)',[$rid,$pid,$auto]);break;
              case 'jtRbRemove':
                jt_exec('UPDATE rb_assignments SET active=0 WHERE id=?',[(int)($p['id']??0)]);break;
              default:throw new InvalidArgumentException('Fungsi tidak disokong.');
            }
        }
        jt_audit($u,$fn,'REBUILD_2027','1',$p);$db->commit();return ['ok'=>true];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
