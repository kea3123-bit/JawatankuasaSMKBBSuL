<?php
// Run: php php/tests/roster-sync-test.php. No live database/API required.
require_once __DIR__.'/../_lib.php';
require_once __DIR__.'/../roster-sync.php';
function check($v,string $message): void {if(!$v)throw new RuntimeException($message);}
function src($n,$e,$active=true,$category='PPP',$job='Pegawai Perkhidmatan Pendidikan'): array {
    return ['name'=>$n,'email'=>$e,'active'=>$active,'category'=>$category,'jobTitle'=>$job];
}
function local($id,$n,$e,$active=1,$job='Guru Akademik Biasa',$note='', $group='Guru'): array {
    return ['person_id'=>$id,'nama'=>$n,'normalized_name'=>jt_norm($n),'emel'=>$e,'aktif'=>$active,'kumpulan'=>$group,
        'kategori_login'=>'PPP','jawatan_hakiki'=>$job,'catatan'=>$note,'assignments'=>2];
}
$l=[local('P001','GURU SATU','one@example.com'),local('P002','GURU DUA',null,0,'Guru Bimbingan dan Kaunseling','MANUAL 2027: menunggu'),
    local('P003','GURU TIGA','three@example.com'),local('P004','GURU EMPAT','four@example.com'),local('P005','PENTADBIR UTAMA','admin@example.com')];
$s=[src('GURU SATU','one@example.com'),src('GURU DUA','two@example.com'),src('GURU TIGA','three@example.com',false),
    src('GURU LIMA','five@example.com'),src('PENTADBIR UTAMA','admin@example.com')];
$p=rb_roster_plan($s,$l,false);
check($p['counts']['reactivate']===1,'Pending person must reactivate, not duplicate');
check($p['counts']['add']===1,'New person should be added');
check($p['counts']['inactive']===1&&$p['counts']['deactivate']===0,'No implicit deactivation');
check($p['counts']['missing']===1,'Missing source person kept');
check($p['counts']['excluded']===1,'System account excluded');
$p2=rb_roster_plan(array_reverse($s),array_reverse($l),false);
check($p2['fingerprint']===$p['fingerprint'],'Preview stable despite row order');
check(rb_roster_plan($s,$l,true)['counts']['deactivate']===1,'Explicit deactivation allowed');
$p3=rb_roster_plan([src('GURU SATU','other@example.com')],$l,false);
check($p3['counts']['conflict']===1,'Different valid email on same name must conflict');
$p4=rb_roster_plan([src('GURU SATU','one@example.com'),src('GURU SATU','another@example.com')],$l,false);
check($p4['counts']['conflict']===2,'Duplicate active identity must conflict');
$p5=rb_roster_plan([src('GURU DUA','two@example.com')],$l,false);
$react=array_values(array_filter($p5['rows'],fn($x)=>$x['action']==='reactivate'))[0];
check($react['personId']==='P002'&&$react['payload']['job']==='Guru Bimbingan dan Kaunseling','Keep manual ID/specific job');
try{rb_roster_plan([],[],false);throw new LogicException('Empty source accepted');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'Tiada guru aktif'),'Empty source blocked');}
echo "roster-sync-test: OK\n";
