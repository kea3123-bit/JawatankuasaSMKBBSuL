<?php
// Dedicated Rebuild roster sync. Authentication stays in jt_user / eKeberadaan.
function rb_roster_name($name): string {
    $s=jt_norm($name);
    $s=preg_replace('/^(?:(?:PN|EN|CIK|HJH|HAJAH|HJ)\.?\s+)+/u','',$s)??$s;
    $s=trim(preg_replace('/\s+/u',' ',$s)??$s);
    // Optional verified aliases live in the private database, not in public source.
    return $GLOBALS['rb_roster_aliases'][$s]??$s;
}
function rb_roster_email($email): string {
    $e=strtolower(trim((string)$email));
    return strlen($e)<=191&&filter_var($e,FILTER_VALIDATE_EMAIL)?$e:'';
}
function rb_roster_system($name): bool {
    return in_array(rb_roster_name($name),['PENTADBIR UTAMA','PENTADBIR SISTEM','SYSTEM ADMIN'],true);
}
function rb_roster_source(string $token): array {
    $r=jt_eke_rpc('getCommitteeRoster',[$token]);
    if(!isset($r['users'],$r['count'])||!is_array($r['users'])||(int)$r['count']!==count($r['users'])||!count($r['users'])||count($r['users'])>5000)
        throw new RuntimeException('Roster eKeberadaan tidak lengkap. Tiada perubahan dibuat.');
    return $r['users'];
}
function rb_roster_job(array $source,?array $local): string {
    $job=trim((string)($source['jobTitle']??''));
    $old=trim((string)($local['jawatan_hakiki']??''));
    // Generic source job does not replace a specific portfolio in the manual.
    if($job===''||in_array(jt_norm($job),['PEGAWAI PERKHIDMATAN PENDIDIKAN','GURU AKADEMIK BIASA','GURU','PPP'],true)){
        if($old!==''&&(!isset($local['kategori_login'])||jt_norm($local['kategori_login'])===jt_norm($source['category']??'')))return $old;
        return $job!==''?$job:'Guru Akademik Biasa';
    }
    return $job;
}
// Pure planner: never use approximate name similarity and never silently pick one of multiple matches.
function rb_roster_plan(array $source,array $local,bool $deactivateInactive): array {
    $byEmail=[];$byName=[];$sourceNames=[];$sourceEmails=[];$rows=[];$used=[];
    $add=function($action,$name,$personId,$detail,$payload=null,$count=0)use(&$rows){
        $rows[]=['action'=>$action,'name'=>$name,'personId'=>$personId,'detail'=>$detail,'payload'=>$payload,'assignments'=>(int)$count];
    };
    foreach($local as $l){
        $mail=rb_roster_email($l['emel']??'');$name=rb_roster_name($l['nama']??'');
        if($mail!=='')$byEmail[$mail][]=$l;
        if($name!=='')$byName[$name][]=$l;
    }
    foreach($source as $s){
        if(!is_array($s))throw new RuntimeException('Format roster tidak sah.');
        $name=rb_roster_name($s['name']??'');
        if(rb_roster_system($name)||($s['active']??null)!==true)continue;
        $email=rb_roster_email($s['email']??'');
        if($name!=='')$sourceNames[$name]=($sourceNames[$name]??0)+1;
        if($email!=='')$sourceEmails[$email]=($sourceEmails[$email]??0)+1;
    }
    $validActive=0;
    foreach($source as $s){
        $name=trim((string)($s['name']??''));$canon=rb_roster_name($name);$email=rb_roster_email($s['email']??'');
        $cat=jt_norm($s['category']??'');$active=$s['active']??null;
        if(rb_roster_system($name)){$add('excluded',$name,null,'Akaun sistem; bukan guru.');continue;}
        if($active===false&&(($sourceNames[$canon]??0)>0||($sourceEmails[$email]??0)>0)){
            $add('excluded',$name,null,'Rekod tidak aktif lama; rekod aktif diutamakan.');continue;
        }
        if($active===false&&($canon===''||$email==='')){$add('excluded',$name,null,'Rekod lama tanpa identiti sah; tidak diubah.');continue;}
        if(!in_array($cat,['PENGURUSAN','PPP'],true)||!is_bool($active)||$canon===''||preg_match('/^.{1,255}$/us',$name)!==1||$email===''){
            $add('conflict',$name,null,'Kategori, nama, emel atau status eKeberadaan tidak sah.');continue;
        }
        if($active)$validActive++;
        $em=$byEmail[$email]??[];$nm=$byName[$canon]??[];
        if(($sourceNames[$canon]??0)>1||($sourceEmails[$email]??0)>1||count($em)>1||count($nm)>1){
            $add('conflict',$name,null,'Nama atau emel tidak unik; semak manual.');continue;
        }
        $e=$em[0]??null;$n=$nm[0]??null;
        if($e&&$n&&$e['person_id']!==$n['person_id']){
            $add('conflict',$name,null,'Emel dan nama merujuk dua individu berlainan.');continue;
        }
        $l=$e??$n;
        if($l){
            $pid=(string)$l['person_id'];$cnt=(int)($l['assignments']??0);
            $used[$pid]=true;
            if($l['kumpulan']!=='Guru'||rb_roster_system($l['nama'])||(!$e&&rb_roster_email($l['emel']??'')!=='')){
                $add('conflict',$name,$pid,'Kategori tempatan berlainan atau emel sedia ada berbeza; semak ID guru '.$pid.' dan emel eKeberadaan '.$email.'.',null,$cnt);continue;
            }
            if(!$active){
                if((int)$l['aktif']===1)$add($deactivateInactive?'deactivate':'inactive',$name,$pid,'eKeberadaan menandakan tidak aktif; pelantikan dikekalkan untuk semakan.',null,$cnt);
                else $add('unchanged',$name,$pid,'Sudah tidak aktif.',null,$cnt);
                continue;
            }
            // Preserve the manual role when eKeberadaan only provides a generic teaching title.
            $payload=['name'=>$name,'normalized'=>$canon,'email'=>$email,'category'=>$cat==='PENGURUSAN'?'Pengurusan':'PPP','job'=>rb_roster_job($s,$l)];
            $changed=(string)$l['nama']!==$name||rb_roster_email($l['emel']??'')!==$email||(string)$l['kategori_login']!==$payload['category']||
                (string)$l['jawatan_hakiki']!==$payload['job']||(string)$l['normalized_name']!==$canon;
            $action=(int)$l['aktif']===0?'reactivate':($changed?'update':'unchanged');
            $add($action,$name,$pid,($action==='reactivate'?'Aktifkan rekod sedia ada; ID dan pelantikan kekal.':($action==='update'?'Selaraskan nama, emel, kategori dan jawatan hakiki.':'Tiada perubahan.')),$payload,$cnt);
        }elseif($active){
            $possible=[];
            foreach($local as $candidate){
                if(!str_starts_with((string)($candidate['catatan']??''),'MANUAL 2027:')||(int)$candidate['aktif']!==0)continue;
                $key=rb_roster_name($candidate['nama']??'');
                if($key!==''&&levenshtein($key,$canon)<=2)$possible[]=$candidate['nama'];
            }
            if($possible){$add('conflict',$name,null,'Nama hampir sama dengan rekod manual: '.implode(', ',$possible).'. Sahkan nama penuh sebelum sync.');continue;}
            $payload=['name'=>$name,'normalized'=>$canon,'email'=>$email,'category'=>$cat==='PENGURUSAN'?'Pengurusan':'PPP','job'=>rb_roster_job($s,null)];
            $add('add',$name,null,'Tambah guru baharu; tiada pelantikan direka.',$payload);
        }
    }
    if($validActive===0)throw new RuntimeException('Tiada guru aktif dalam roster. Sync dibatalkan.');
    foreach($local as $l){
        if($l['kumpulan']!=='Guru'||isset($used[$l['person_id']])||rb_roster_system($l['nama']))continue;
        if((int)$l['aktif']===1||str_starts_with((string)($l['catatan']??''),'MANUAL 2027:')){
            $add('missing',$l['nama'],$l['person_id'],'Tiada padanan sah dalam roster eKeberadaan; tidak diubah.',null,(int)($l['assignments']??0));
        }
    }
    // Stable ordering for preview / apply fingerprint.
    usort($rows,fn($a,$b)=>strcmp(json_encode($a,JSON_UNESCAPED_UNICODE),json_encode($b,JSON_UNESCAPED_UNICODE)));
    $counts=array_fill_keys(['add','update','reactivate','deactivate','inactive','missing','conflict','unchanged','excluded'],0);
    foreach($rows as $r)$counts[$r['action']]++;
    $fingerprint=hash('sha256',json_encode([$deactivateInactive,$rows],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    return ['rows'=>$rows,'counts'=>$counts,'fingerprint'=>$fingerprint,'deactivateInactive'=>$deactivateInactive];
}
function rb_roster_local(bool $lock=false): array {
    // Lock the individuals when applying, including AKP to detect conflicting emails/IDs.
    $local=jt_rows('SELECT person_id,nama,kumpulan,jawatan_hakiki,emel,kategori_login,aktif,normalized_name,catatan FROM guru ORDER BY person_id'.($lock?' FOR UPDATE':''));
    $counts=[];
    foreach(jt_rows('SELECT a.person_id,COUNT(*) n FROM rb_assignments a JOIN rb_roles r ON r.id=a.role_id AND r.active=1 JOIN rb_committees c ON c.id=r.committee_id AND c.active=1 WHERE a.active=1 GROUP BY a.person_id') as $r)$counts[$r['person_id']]=(int)$r['n'];
    foreach($local as &$l)$l['assignments']=$counts[$l['person_id']]??0;unset($l);
    return $local;
}
function rb_roster_sync(array $auth,string $token,array $p,bool $apply): array {
    $source=rb_roster_source($token);
    $GLOBALS['rb_roster_aliases']=[];
    if(jt_one("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='rb_roster_aliases'")){
        foreach(jt_rows('SELECT alias_name,canonical_name FROM rb_roster_aliases') as $a)
            $GLOBALS['rb_roster_aliases'][$a['alias_name']]=$a['canonical_name'];
    }
    $deactivateInactive=($p['deactivateInactive']??false)===true;
    if(!$apply){
        $plan=rb_roster_plan($source,rb_roster_local(),$deactivateInactive);
        foreach($plan['rows'] as &$row){unset($row['payload']);}unset($row);
        return $plan;
    }
    $db=jt_db();$db->beginTransaction();
    try{
        $st=jt_one('SELECT * FROM rb_state WHERE id=1 FOR UPDATE');
        if(!$st||!$st['seeded']||$st['published'])throw new RuntimeException('Buka kunci sesi sebelum Sync Guru.');
        $local=rb_roster_local(true);$plan=rb_roster_plan($source,$local,$deactivateInactive);
        if(!is_string($p['fingerprint']??null)||!hash_equals($plan['fingerprint'],$p['fingerprint']))throw new RuntimeException('Roster berubah selepas pratonton. Sila semak semula.');
        // Any collision blocks APPLY rather than creating partial duplicated identities.
        if($plan['counts']['conflict'])throw new RuntimeException('Selesaikan konflik identiti sebelum menjalankan Sync Guru.');
        $max=0;foreach($local as $l)if(preg_match('/^P(\d+)$/D',$l['person_id'],$m))$max=max($max,(int)$m[1]);
        foreach($plan['rows'] as $row){
            $x=$row['payload'];$pid=$row['personId'];
            if($row['action']==='add'){
                $pid='P'.str_pad((string)++$max,3,'0',STR_PAD_LEFT);
                jt_exec('INSERT INTO guru (person_id,nama,kumpulan,jawatan_hakiki,emel,kategori_login,aktif,normalized_name,catatan,total_mata,bil_tugas) VALUES (?,?,?,?,?,?,1,?,?,0,0)',
                    [$pid,$x['name'],'Guru',$x['job'],$x['email'],$x['category'],$x['normalized'],'Auto sync daripada eKeberadaan']);
            }elseif(in_array($row['action'],['update','reactivate'],true)){
                jt_exec('UPDATE guru SET nama=?,jawatan_hakiki=?,emel=?,kategori_login=?,aktif=1,normalized_name=? WHERE person_id=? AND kumpulan=\'Guru\'',
                    [$x['name'],$x['job'],$x['email'],$x['category'],$x['normalized'],$pid]);
            }elseif($row['action']==='deactivate'){
                jt_exec("UPDATE guru SET aktif=0 WHERE person_id=? AND kumpulan='Guru'",[$pid]);
            }
        }
        jt_audit($auth,'SYNC_GURU_EKEBERADAAN_REBUILD','GURU','ROSTER',$plan['counts']);
        $db->commit();
        return ['ok'=>true,'counts'=>$plan['counts']];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
