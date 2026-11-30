<?php
// Workload V3: one rubric per committee role; legacy records remain snapshots.
function jt_v3_enabled(int $year): bool {
    try {return (bool)jt_one('SELECT session_year FROM workload_v3_sessions WHERE session_year=?',[$year]);}
    catch(PDOException $e){if($e->getCode()==='42S02')return false;throw $e;}
}
function jt_v3_guard(string $fn,array $a): void {
    $year=0;$p=is_array($a[1]??null)?$a[1]:[];
    if($fn==='jtAdminSetSessionStatus'&&strtoupper((string)($a[2]??''))==='PUBLISHED'&&jt_v3_enabled((int)($a[1]??0))){
        jt_user((string)($a[0]??''),true);$y=(int)$a[1];
        if(jt_one('SELECT p.assignment_id FROM pelantikan p LEFT JOIN committee_role_templates t ON t.template_id=p.role_template_id AND t.session_year=p.session_year AND t.committee_id=p.committee_id AND t.aktif=1 WHERE p.session_year=? AND p.aktif=1 AND (t.template_id IS NULL OR t.base_points IS NULL OR t.frequency_points IS NULL OR p.base_points IS NULL OR p.frequency_points IS NULL OR p.mata<>t.base_points+t.frequency_points) LIMIT 1',[$y]))throw new RuntimeException('Selesaikan rubrik dan pautan semua pelantikan sebelum terbit.');
        return;
    }
    switch($fn){
      case 'jtAdminAddPoint': $year=(int)($a[3]??0);break;
      case 'jtAdminUpdatePoint': $year=(int)($a[4]??0);break;
      case 'jtAdminDeletePoint': $year=(int)($a[2]??0);break;
      case 'jtAdminSaveCommitteeRole': case 'jtAdminSaveCommittee': $year=(int)($p['sessionYear']??0);break;
      case 'jtAdminSaveAssignment': $year=(int)(jt_one('SELECT session_year FROM jawatankuasa WHERE committee_id=?',[$p['committeeId']??''])['session_year']??0);break;
      case 'jtAdminDeleteCommittee': $year=(int)(jt_one('SELECT session_year FROM jawatankuasa WHERE committee_id=?',[$a[1]??''])['session_year']??0);break;
      case 'jtAdminDeleteCommitteeRole': $year=(int)(jt_one('SELECT session_year FROM committee_role_templates WHERE template_id=?',[(int)($a[1]??0)])['session_year']??0);break;
      case 'jtAdminDeactivateAssignment': $year=(int)(jt_one('SELECT session_year FROM pelantikan WHERE assignment_id=?',[$a[1]??''])['session_year']??0);break;
      case 'jtAdminBulkReassign': $year=(int)($a[3]??0);break;
      case 'jtAdminBulkDeactivate': $year=(int)($a[2]??0);break;
      default:return;
    }
    jt_user((string)($a[0]??''),true);
    if(in_array($fn,['jtAdminAddPoint','jtAdminUpdatePoint','jtAdminDeletePoint'],true)&&(strcasecmp(trim((string)($a[1]??'')),'__V3_ROLE__')===0||($fn==='jtAdminUpdatePoint'&&strcasecmp(trim((string)($a[3]??'')),'__V3_ROLE__')===0)))throw new RuntimeException('Kategori dalaman tidak boleh diubah.');
    if($year<=0)$year=jt_admin_session_year();
    if(jt_v3_enabled($year))throw new RuntimeException('Sesi ini menggunakan V3. Buka Pengurusan Beban V3 untuk mengubah data.');
}
function jt_v3_score($b,$f): array {
    if(!is_numeric($b)||!is_numeric($f)||(float)$b!==(float)(int)$b||(float)$f!==(float)(int)$f||$b<0||$b>5||$f<0||$f>4||((int)$b===0&&(int)$f!==0))throw new InvalidArgumentException('Asas 0–5, kekerapan 0–4. Keahlian automatik mesti 0+0.');
    return [(int)$b,(int)$f,(int)$b+(int)$f];
}
function jt_v3_suggest(string $name): array {
    $n=jt_norm($name);
    if(preg_match('/EX.OFFICIO|KEAHLIAN AUTOMATIK/',$n))return [0,0];
    if(preg_match('/PENOLONG|PEN[.]|NAIB/',$n))return [2,2];
    if(preg_match('/PENGERUSI|PENGETUA/',$n))return [4,2];
    if(preg_match('/GURU DATA|SU KURIKULUM|SU HEM|SU KOKURIKULUM|KETUA GURU DISIPLIN/',$n))return [5,4];
    if(preg_match('/GURU KELAS|GURU PSS|KETUA GURU PENGAWAS/',$n))return [4,4];
    if(preg_match('/KETUA PANITIA/',$n))return [4,2];
    if(preg_match('/SU SUKAN|JADUAL WAKTU|PEPERIKSAAN AWAM/',$n))return [5,3];
    if(preg_match('/BILIK KHAS/',$n))return [2,1];
    if(preg_match('/BERTUGAS/',$n))return [1,2];
    if(preg_match('/SETIAUSAHA|^SU |PENYELARAS|BENDAHARI/',$n))return [3,2];
    if(preg_match('/KETUA/',$n))return [4,2];
    return [1,2];
}
function jt_v3_lock(int $year): void {
    $s=jt_one('SELECT status FROM sessions WHERE session_year=? FOR UPDATE',[$year]);
    if(!$s||!in_array($s['status'],['DRAFT','REVIEW'],true))throw new RuntimeException('Sesi dikunci.');
}
function jt_v3_data(int $year): array {
    $comm=jt_rows('SELECT committee_id id,nama_jawatankuasa name,bidang field,component_code component FROM jawatankuasa WHERE session_year=? AND aktif=1 ORDER BY bidang,nama_jawatankuasa',[$year]);
    $roles=jt_rows('SELECT t.template_id id,t.committee_id,t.role_name name,t.base_points,t.frequency_points,t.min_count,t.max_count,t.required_role,t.points_override FROM committee_role_templates t JOIN jawatankuasa j ON j.committee_id=t.committee_id WHERE t.session_year=? AND t.aktif=1 AND j.aktif=1 ORDER BY t.hierarchy_rank,t.role_name',[$year]);
    foreach($roles as &$r){$r['suggestion']=jt_v3_suggest($r['name']);}unset($r);
    $members=jt_rows('SELECT p.assignment_id id,p.person_id,p.nama name,p.committee_id,p.role_template_id,p.peranan role,p.mata points,g.aktif person_active FROM pelantikan p JOIN guru g ON g.person_id=p.person_id WHERE p.session_year=? AND p.aktif=1 ORDER BY p.nama',[$year]);
    $people=jt_rows("SELECT person_id id,nama name,kumpulan team FROM guru WHERE aktif=1 AND kumpulan IN ('Guru','AKP') ORDER BY nama");
    return ['enabled'=>jt_v3_enabled($year),'session'=>jt_session_row($year),'committees'=>$comm,'roles'=>$roles,'members'=>$members,'people'=>$people,'teachers'=>jt_teacher_stats($year)];
}
function jt_v3_prepare(array $u,int $year): array {
    if($year<2026)throw new RuntimeException('V3 tersedia untuk sesi 2026 dan seterusnya.');
    if(jt_v3_enabled($year))throw new RuntimeException('V3 sudah diaktifkan.');
    // Link exact role names, creating missing roles without changing any points.
    $rows=jt_rows('SELECT p.* FROM pelantikan p JOIN jawatankuasa j ON j.committee_id=p.committee_id AND j.aktif=1 AND j.session_year=p.session_year WHERE p.session_year=? AND p.aktif=1 ORDER BY p.assignment_id',[$year]);
    $map=[];$created=0;
    foreach(jt_rows('SELECT * FROM committee_role_templates WHERE session_year=? AND aktif=1',[$year]) as $t)$map[$t['committee_id'].'|'.jt_norm($t['role_name'])]=$t['template_id'];
    foreach($rows as $p){
        $key=$p['committee_id'].'|'.jt_norm($p['peranan']);
        if(!isset($map[$key])){
            $old=jt_one('SELECT template_id FROM committee_role_templates WHERE session_year=? AND committee_id=? AND role_name=?',[$year,$p['committee_id'],$p['peranan']]);
            if($old){$map[$key]=$old['template_id'];jt_exec('UPDATE committee_role_templates SET aktif=1 WHERE template_id=?',[$map[$key]]);}
            else {jt_exec("INSERT INTO committee_role_templates(session_year,committee_id,role_name,role_code,source_type,aktif) VALUES (?,?,?,'__V3_ROLE__','LOCAL',1)",[$year,$p['committee_id'],$p['peranan']]);$map[$key]=jt_db()->lastInsertId();$created++;}
        }
        jt_exec('UPDATE pelantikan SET role_template_id=? WHERE assignment_id=?',[$map[$key],$p['assignment_id']]);
    }
    jt_exec('INSERT INTO workload_v3_sessions(session_year,enabled_by) VALUES (?,?)',[$year,$u['email']]);
    jt_audit($u,'V3_ENABLE','SESSION',(string)$year,['linked'=>count($rows),'createdRoles'=>$created]);
    return ['linked'=>count($rows),'createdRoles'=>$created];
}
function jt_v3_rpc(string $fn,array $a): array {
    $u=jt_user((string)($a[0]??''),true);$year=(int)($a[1]??0);$p=is_array($a[2]??null)?$a[2]:[];
    if(!jt_session_row($year))throw new RuntimeException('Sesi tidak dijumpai.');
    if($fn==='jtV3Data')return jt_v3_data($year);
    $db=jt_db();$db->beginTransaction();
    try{
      jt_v3_lock($year);
      if($fn==='jtV3Enable'){$out=jt_v3_prepare($u,$year);}
      else {
        if(!jt_v3_enabled($year))throw new RuntimeException('Aktifkan V3 dahulu.');
        $id=(int)($p['roleId']??0);$cid=trim((string)($p['committeeId']??''));
        $role=$id?jt_one('SELECT * FROM committee_role_templates WHERE template_id=? AND session_year=? AND aktif=1',[$id,$year]):null;
        if($id&&!$role)throw new RuntimeException('Jawatan tidak dijumpai.');
        if($role)$cid=$role['committee_id'];
        $comm=$cid!==''?jt_one('SELECT * FROM jawatankuasa WHERE committee_id=? AND session_year=? AND aktif=1',[$cid,$year]):null;
        if(!$comm&&$fn!=='jtV3AddCommittee')throw new RuntimeException('Jawatankuasa tidak dijumpai.');
        $out=[];
        switch($fn){
          case 'jtV3SaveRole':
            $name=trim((string)($p['name']??''));if($name===''||preg_match('/^.{1,191}$/us',$name)!==1)throw new InvalidArgumentException('Nama jawatan tidak sah.');
            [$b,$f,$total]=jt_v3_score($p['base']??null,$p['frequency']??null);
            $min=filter_var($p['min']??0,FILTER_VALIDATE_INT);$max=($p['max']??'')===''?null:filter_var($p['max'],FILTER_VALIDATE_INT);
            if($min===false||$min<0||$min>32767||$max===false||($max!==null&&($max<$min||$max>32767)))throw new InvalidArgumentException('Bilangan ahli tidak sah.');
            if(jt_one('SELECT template_id FROM committee_role_templates WHERE session_year=? AND committee_id=? AND role_name=? AND template_id<>?',[$year,$cid,$name,$id]))throw new RuntimeException('Nama jawatan sudah wujud, termasuk arkib.');
            if($id){
                $count=(int)jt_one('SELECT COUNT(*) c FROM pelantikan WHERE session_year=? AND role_template_id=? AND aktif=1',[$year,$id])['c'];
                if($max!==null&&$count>$max)throw new RuntimeException('Had ahli kurang daripada ahli semasa.');
                if($count&&!($p['confirm']??false))throw new RuntimeException('Sahkan perubahan mata ahli dahulu.');
                jt_exec("UPDATE committee_role_templates SET role_name=?,base_points=?,frequency_points=?,points_override=?,min_count=?,max_count=?,required_role=?,role_code='__V3_ROLE__' WHERE template_id=?",[$name,$b,$f,$total,$min,$max,$min>0?1:0,$id]);
                jt_exec("UPDATE pelantikan SET peranan=?,mata=?,base_points=?,frequency_points=?,updated_at=?,updated_by=?,kod_skor='__V3_ROLE__' WHERE session_year=? AND role_template_id=? AND aktif=1",[$name,$total,$b,$f,jt_now(),$u['email'],$year,$id]);
            }else{
                jt_exec("INSERT INTO committee_role_templates(session_year,committee_id,role_name,role_code,base_points,frequency_points,points_override,min_count,max_count,required_role,source_type,aktif) VALUES (?,?,?,'__V3_ROLE__',?,?,?,?,?,?,'LOCAL',1)",[$year,$cid,$name,$b,$f,$total,$min,$max,$min>0?1:0]);
                $id=(int)$db->lastInsertId();
            }
            $out=['roleId'=>$id,'points'=>$total];break;
          case 'jtV3DeleteRole':
            if(!$role)throw new RuntimeException('Pilih jawatan.');
            if(jt_one('SELECT assignment_id FROM pelantikan WHERE session_year=? AND role_template_id=? AND aktif=1 LIMIT 1',[$year,$id]))throw new RuntimeException('Alih atau padam ahli dahulu.');
            jt_exec('UPDATE committee_role_templates SET aktif=0 WHERE template_id=?',[$id]);break;
          case 'jtV3Assign':
            if(!$role||$role['base_points']===null||$role['frequency_points']===null)throw new RuntimeException('Sahkan rubrik jawatan dahulu.');
            $person=jt_one('SELECT * FROM guru WHERE person_id=? AND aktif=1',[(string)($p['personId']??'')]);if(!$person||!in_array($person['kumpulan'],['Guru','AKP'],true))throw new RuntimeException('Individu tidak aktif.');
            $aid=trim((string)($p['assignmentId']??''));
            if($aid!==''&&!jt_one('SELECT assignment_id FROM pelantikan WHERE assignment_id=? AND session_year=? AND aktif=1',[$aid,$year]))throw new RuntimeException('Pelantikan tidak dijumpai.');
            if(jt_one('SELECT assignment_id FROM pelantikan WHERE session_year=? AND person_id=? AND role_template_id=? AND aktif=1 AND assignment_id<>?',[$year,$person['person_id'],$id,$aid]))throw new RuntimeException('Pelantikan berulang.');
            $count=(int)jt_one('SELECT COUNT(*) c FROM pelantikan WHERE session_year=? AND role_template_id=? AND aktif=1 AND assignment_id<>?',[$year,$id,$aid])['c'];
            if($role['max_count']!==null&&$count>=(int)$role['max_count'])throw new RuntimeException('Had ahli dicapai.');
            [$b,$f,$total]=jt_v3_score($role['base_points'],$role['frequency_points']);
            $args=[$person['person_id'],$person['nama'],$person['kumpulan'],$cid,$comm['nama_jawatankuasa'],$role['role_name'],$total,$comm['bidang'],$id,$b,$f,jt_now(),$u['email']];
            if($aid!=='')jt_exec("UPDATE pelantikan SET person_id=?,nama=?,kumpulan=?,committee_id=?,jawatankuasa=?,peranan=?,mata=?,bidang=?,role_template_id=?,base_points=?,frequency_points=?,updated_at=?,updated_by=?,kod_skor='__V3_ROLE__' WHERE assignment_id=?",array_merge($args,[$aid]));
            else {$aid=jt_next_id('pelantikan','assignment_id','A',4);jt_exec("INSERT INTO pelantikan(person_id,nama,kumpulan,committee_id,jawatankuasa,peranan,mata,bidang,role_template_id,base_points,frequency_points,updated_at,updated_by,assignment_id,session_year,kod_skor,aktif) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'__V3_ROLE__',1)",array_merge($args,[$aid,$year]));}
            $out=['assignmentId'=>$aid];break;
          case 'jtV3Remove':
            if(!$role)throw new RuntimeException('Pilih jawatan.');
            $aid=(string)($p['assignmentId']??'');
            if(!jt_one('SELECT assignment_id FROM pelantikan WHERE session_year=? AND role_template_id=? AND assignment_id=? AND aktif=1',[$year,$id,$aid]))throw new RuntimeException('Pelantikan tidak dijumpai.');
            jt_exec('UPDATE pelantikan SET aktif=0,updated_at=?,updated_by=? WHERE assignment_id=?',[jt_now(),$u['email'],$aid]);break;
          case 'jtV3DeleteCommittee':
            if(jt_one('SELECT assignment_id FROM pelantikan WHERE session_year=? AND committee_id=? AND aktif=1 LIMIT 1',[$year,$cid]))throw new RuntimeException('Alih atau padam ahli dahulu.');
            jt_exec('UPDATE jawatankuasa SET parent_committee_id=NULL,hierarchy_level=1 WHERE session_year=? AND parent_committee_id=?',[$year,$cid]);
            jt_exec('UPDATE committee_role_templates SET aktif=0 WHERE session_year=? AND committee_id=?',[$year,$cid]);jt_exec('UPDATE jawatankuasa SET aktif=0 WHERE committee_id=?',[$cid]);break;
          case 'jtV3AddCommittee':
          case 'jtV3RenameCommittee':
            $name=trim((string)($p['name']??''));$field=trim((string)($p['field']??''));
            $components=['Pengurusan & Pentadbiran'=>'PENGURUSAN','Kurikulum'=>'KURIKULUM','Hal Ehwal Murid'=>'HEM','Kokurikulum'=>'KOKURIKULUM','Tugas Khas'=>'TUGAS_KHAS'];
            if($name===''||preg_match('/^.{1,500}$/us',$name)!==1||!isset($components[$field]))throw new InvalidArgumentException('Nama dan bidang diperlukan.');
            if(jt_one('SELECT committee_id FROM jawatankuasa WHERE session_year=? AND aktif=1 AND nama_jawatankuasa=? AND committee_id<>?',[$year,$name,$cid]))throw new RuntimeException('Nama jawatankuasa sudah wujud.');
            if($fn==='jtV3AddCommittee'){$cid=jt_next_id('jawatankuasa','committee_id','J',3);jt_exec('INSERT INTO jawatankuasa(committee_id,nama_jawatankuasa,bidang,component_code,session_year,aktif) VALUES (?,?,?,?,?,1)',[$cid,$name,$field,$components[$field],$year]);break;}
            jt_exec('UPDATE jawatankuasa SET nama_jawatankuasa=?,bidang=?,component_code=? WHERE committee_id=?',[$name,$field,$components[$field],$cid]);
            jt_exec('UPDATE pelantikan SET jawatankuasa=?,bidang=? WHERE session_year=? AND committee_id=?',[$name,$field,$year,$cid]);break;
          default:throw new RuntimeException('Fungsi V3 tidak disokong.');
        }
        jt_audit($u,$fn,'WORKLOAD_V3',(string)($id?:$cid),['year'=>$year,'payload'=>$p]);
      }
      $db->commit();return $out;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
