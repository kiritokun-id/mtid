<?php require 'inc.php';if(!dev_on()){http_response_code(404);exit('Not found');}$me=need_perm('menu.dev');$D=can('dev.deploy');
const DEP_EXT=['php','css','js','sql','json','txt','md','html','png','jpg','jpeg','gif','svg','ico','webp','woff','woff2'];
const BK_TABLES=['orgs','roles','role_perms','users','settings','history','subnets','ips','user_2fa','user_2fa_recovery'];
define('DEP_BK',getenv('DEPLOY_BK')?:'/var/log/php/deploy-backups');
function dep_clean($p){$p=ltrim(str_replace('\\','/',$p),'/');if($p===''||strlen($p)>200||!preg_match('~^[A-Za-z0-9_./-]+$~',$p))return false;
 foreach(explode('/',$p) as $s)if($s===''||$s==='.'||$s==='..'||$s[0]==='.')return false;return $p;}
function dep_ok($p){return in_array(strtolower(pathinfo($p,PATHINFO_EXTENSION)),DEP_EXT,true);}
function fsz($b){return $b>=1048576?round($b/1048576,1).' MB':round($b/1024,1).' KB';}
/* ---------- paket UPDATE (.zip isi folder html) ---------- */
function dep_read($zip,&$err){
 $tmp=sys_get_temp_dir().'/ipam_rd_'.bin2hex(random_bytes(6)).'.zip';if(!@copy($zip,$tmp)){$err='Tidak bisa membaca file';return false;}
 $raw=[];$tot=0;
 try{$ph=new PharData($tmp);$base='phar://'.$tmp.'/';
  foreach(new RecursiveIteratorIterator($ph) as $f){$rel=str_replace('\\','/',substr($f->getPathname(),strlen($base)));
   if(preg_match('~(^|/)(__MACOSX|\.DS_Store)(/|$)~',$rel))continue;
   if(count($raw)>=500){$err='Maksimal 500 file per paket';return false;}
   $tot+=$f->getSize();if($tot>20*1048576){$err='Ukuran total melebihi 20 MB';return false;}
   $raw[$rel]=file_get_contents($f->getPathname());}
 }catch(Throwable $e){$err='File bukan zip yang valid';return false;}finally{@unlink($tmp);}
 if(!$raw){$err='Zip kosong, atau semua isinya berpath tidak valid (mis. berisi ..)';return false;}
 foreach(['nginx/html/','html/'] as $pre)if(count(array_filter(array_keys($raw),function($p)use($pre){return strpos($p,$pre)===0;}))===count($raw)){$n=[];foreach($raw as $p=>$c)$n[substr($p,strlen($pre))]=$c;$raw=$n;break;}
 $out=[];foreach($raw as $p=>$c){$q=dep_clean($p);if($q===false){$err='Path tidak valid / bukan isi folder html: '.mb_substr($p,0,80).' — Developments hanya menerima isi folder html (file seperti .env atau docker-compose.yml harus diubah lewat SSH)';return false;}
  if(!dep_ok($q)){$err='Jenis file tidak diizinkan: '.$q;return false;}$out[$q]=$c;}
 ksort($out);return $out;}
function dep_diff($files){$r=[];foreach($files as $p=>$c){$f=__DIR__.'/'.$p;$r[$p]=!is_file($f)?'new':(md5_file($f)===md5($c)?'same':'chg');}return $r;}
function dep_auth($u){$r=q("SELECT pass FROM users WHERE id=?",[$u['id']])->fetch();if(!password_verify($_POST['cur']??'',$r['pass']))return 'Password salah';
 if(tfa_on($u['id'])){$v=tfa_verify($u['id'],$_POST['code']??'');if($v==='lock')return 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.';if($v!==true)return 'Kode 2FA salah';}return '';}
/* tulis ke file sementara lalu rename (semua atau tidak sama sekali). Tanpa backup otomatis. */
function dep_apply($files){$root=__DIR__;$chg=[];foreach(dep_diff($files) as $p=>$s)if($s!=='same')$chg[$p]=$files[$p];
 if(!$chg)return ['n'=>0];
 $tmps=[];$fail=function($m)use(&$tmps){foreach($tmps as $t=>$f)@unlink($t);return ['err'=>$m];};
 foreach($chg as $p=>$c){$f="$root/$p";$d=dirname($f);if(!is_dir($d)&&!@mkdir($d,0755,true))return $fail("Tidak bisa membuat folder untuk $p — periksa izin folder html");
  $t=$f.'.new'.bin2hex(random_bytes(3));if(@file_put_contents($t,$c)===false)return $fail("Tidak bisa menulis $p — periksa izin folder html");$tmps[$t]=$f;}
 foreach($tmps as $t=>$f){@chmod($t,0644);rename($t,$f);}
 if(function_exists('opcache_reset'))@opcache_reset();
 return ['n'=>count($chg)];}
/* ---------- BACKUP LENGKAP (source + database) ---------- */
function bk_manifest($zip){try{new PharData($zip);$j=@file_get_contents('phar://'.$zip.'/manifest.json');}catch(Throwable $e){return null;}
 $m=$j?json_decode($j,true):null;if(!is_array($m)||($m['type']??'')!=='full-backup'||!is_array($m['tables']??null))return null;
 $m['tables']=array_map('intval',$m['tables']);return $m+['label'=>'manual','created'=>'','by'=>'?','files'=>0];}
function bk_prune(){$bs=glob(DEP_BK.'/*.zip')?:[];rsort($bs);foreach(array_slice($bs,10) as $o)@unlink($o);}
function bk_make($label,&$err){global $db;@set_time_limit(300);
 if(!is_dir(DEP_BK)&&!@mkdir(DEP_BK,0775,true)){$err='Folder backup tidak bisa dibuat: '.DEP_BK;return false;}
 $name=date('Ymd-His').'-'.bin2hex(random_bytes(2)).'.zip';$path=DEP_BK.'/'.$name;$dbf=tempnam(sys_get_temp_dir(),'ipamdb');$fh=fopen($dbf,'w');$cnt=[];
 foreach(BK_TABLES as $t){if(!$db->query("SHOW TABLES LIKE '$t'")->fetch())continue;$n=0;
  foreach($db->query("SELECT * FROM `$t`") as $r){$x=[];foreach($r as $k=>$v)if(!is_int($k))$x[$k]=$v;fwrite($fh,json_encode(['t'=>$t,'r'=>$x],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)."\n");$n++;}$cnt[$t]=$n;}
 fclose($fh);
 $files=[];$skip=0;$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__,FilesystemIterator::SKIP_DOTS));
 foreach($it as $f){$rel=str_replace('\\','/',substr($f->getPathname(),strlen(__DIR__)+1));$c=dep_clean($rel);if($c!==false&&dep_ok($c))$files[$c]=$f->getPathname();else $skip++;}
 $u=me();$man=['type'=>'full-backup','version'=>1,'app'=>APP,'label'=>$label,'created'=>date('c'),'by'=>$u['username'],'files'=>count($files),'tables'=>$cnt,'schema'=>@md5_file(__DIR__.'/schema.sql')];
 try{$z=new PharData($path);$z->addFromString('manifest.json',json_encode($man,JSON_PRETTY_PRINT));$z->addFile($dbf,'database.jsonl');foreach($files as $rel=>$abs)$z->addFile($abs,'source/'.$rel);
  try{$z->compressFiles(Phar::GZ);}catch(Throwable $e){}unset($z);
 }catch(Throwable $e){@unlink($dbf);@unlink($path);$err='Backup gagal: '.$e->getMessage();return false;}
 @unlink($dbf);bk_prune();return ['name'=>$name,'files'=>count($files),'rows'=>array_sum($cnt)];}
function bk_load($zip,&$err,$withDb){$m=bk_manifest($zip);if(!$m){$err='Bukan file backup lengkap yang valid';return false;}
 $src=[];$tot=0;$dbf=null;
 try{$ph=new PharData($zip);$base='phar://'.$zip.'/';
  foreach(new RecursiveIteratorIterator($ph) as $f){$rel=str_replace('\\','/',substr($f->getPathname(),strlen($base)));
   if($rel==='manifest.json')continue;
   if($rel==='database.jsonl'){if($withDb){if($f->getSize()>200*1048576){$err='Database di backup terlalu besar (maks 200 MB)';return false;}$dbf=tempnam(sys_get_temp_dir(),'ipamdb');if(!@copy($f->getPathname(),$dbf)){$err='Database di backup tidak terbaca';return false;}}continue;}
   if(strpos($rel,'source/')!==0){$err='Entri tidak dikenal di backup: '.mb_substr($rel,0,80);return false;}
   if(count($src)>=2000){$err='Terlalu banyak file di backup';return false;}
   $tot+=$f->getSize();if($tot>40*1048576){$err='Source di backup terlalu besar';return false;}
   $p=dep_clean(substr($rel,7));if($p===false||!dep_ok($p)){$err='Path / jenis file tidak valid di backup: '.mb_substr($rel,0,80);return false;}
   $src[$p]=file_get_contents($f->getPathname());}
 }catch(Throwable $e){$err='Backup tidak bisa dibaca';return false;}
 if($withDb&&!$dbf){$err='Backup tidak berisi database';return false;}
 return ['man'=>$m,'src'=>$src,'dbf'=>$dbf];}
/* restore database: HANYA tabel & kolom yang dikenal, lewat prepared statement, dalam satu transaksi (gagal = batal total) */
function bk_db_restore($file,$tables){global $db;$cols=[];
 foreach(BK_TABLES as $t)if(isset($tables[$t])&&$db->query("SHOW TABLES LIKE '$t'")->fetch())$cols[$t]=array_column($db->query("SHOW COLUMNS FROM `$t`")->fetchAll(),'Field');
 $fh=@fopen($file,'r');if(!$fh)return 'File database tidak terbaca';$ps=[];
 try{$db->beginTransaction();$db->exec("SET FOREIGN_KEY_CHECKS=0");foreach($cols as $t=>$_)$db->exec("DELETE FROM `$t`");
  while(($ln=fgets($fh))!==false){$ln=trim($ln);if($ln==='')continue;$o=json_decode($ln,true);
   if(!is_array($o)||!isset($cols[$o['t']??''])||!is_array($o['r']??null))throw new Exception('baris database tidak valid');
   $t=$o['t'];$r=array_intersect_key($o['r'],array_flip($cols[$t]));if(!$r)continue;foreach($r as $v)if(is_array($v))throw new Exception('nilai tidak valid');
   $k=array_keys($r);$sig=$t.'|'.implode(',',$k);
   if(!isset($ps[$sig]))$ps[$sig]=$db->prepare("INSERT INTO `$t`(`".implode('`,`',$k)."`) VALUES(".implode(',',array_fill(0,count($k),'?')).")");
   $ps[$sig]->execute(array_values($r));}
  $db->exec("SET FOREIGN_KEY_CHECKS=1");$db->commit();return true;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();try{$db->exec("SET FOREIGN_KEY_CHECKS=1");}catch(Throwable $x){}return 'Restore database dibatalkan, data lama utuh ('.$e->getMessage().')';}finally{fclose($fh);}}
function bk_restore($zip,$doSrc,$doDb){@set_time_limit(300);$man=bk_manifest($zip);$dbf=null;
 if($man){$d=bk_load($zip,$err,$doDb);if(!$d)return ['err'=>$err];$src=$d['src'];$dbf=$d['dbf'];}
 else{if($doDb)return ['err'=>'Backup lama hanya berisi source code'];$src=dep_read($zip,$err);if($src===false)return ['err'=>$err];}
 if($doSrc&&!is_writable(__DIR__))return ['err'=>'Folder html tidak bisa ditulis oleh PHP (chown -R 82:82 nginx/html)'];
 $snap=bk_make('pre-restore',$e2);if($snap===false){if($dbf)@unlink($dbf);return ['err'=>'Snapshot pengaman gagal, pemulihan dibatalkan: '.$e2];}
 $res=['snap'=>$snap['name'],'db'=>false,'n'=>0];
 if($doDb){$r=bk_db_restore($dbf,$man['tables']);@unlink($dbf);if($r!==true)return ['err'=>$r,'snap'=>$snap['name']];$res['db']=true;}
 if($doSrc){$r=dep_apply($src);if(isset($r['err']))return ['err'=>$r['err'].($res['db']?' (database sudah dipulihkan)':''),'snap'=>$snap['name']];$res['n']=$r['n'];}
 return $res;}
function bk_opts($man){echo '<label class="ck"><input type="checkbox" name="src" value="1" checked>Pulihkan source code</label>';
 if($man)echo '<label class="ck"><input type="checkbox" name="db" value="1" checked>Pulihkan database <small class="mut">(data saat ini DIGANTI isi backup)</small></label>';
 else echo '<small class="mut">Backup lama: hanya source code.</small>';}
foreach(glob(sys_get_temp_dir().'/ipam_pkg_*.zip')?:[] as $f)if(filemtime($f)<time()-3600)@unlink($f);
if($_SERVER['REQUEST_METHOD']==='POST'){chk();if(!$D){flash('Anda tidak punya izin',false);go('/developments.php');}$do=$_POST['do']??'';
 $tok=$_SESSION['dep']['tok']??'';$pkg=sys_get_temp_dir().'/ipam_pkg_'.$tok.'.zip';
 $bnv=function(){$b=basename($_POST['bk']??'');return preg_match('/^\d{8}-\d{6}-[a-f0-9]{4}\.zip$/',$b)&&is_file(DEP_BK.'/'.$b)?$b:'';};
 if($do==='upload'){$f=$_FILES['pkg']??null;
  if(!$f||$f['error']!==UPLOAD_ERR_OK)flash('Upload gagal (kode '.($f['error']??'?').'). Batas upload PHP saat ini: '.ini_get('upload_max_filesize'),false);
  elseif(strtolower(pathinfo($f['name'],PATHINFO_EXTENSION))!=='zip')flash('Hanya file .zip',false);
  else{$t=bin2hex(random_bytes(8));$dst=sys_get_temp_dir().'/ipam_pkg_'.$t.'.zip';
   if(!move_uploaded_file($f['tmp_name'],$dst))flash('Gagal menyimpan upload',false);
   else{$isb=bk_manifest($dst)!==null;
    if($isb?bk_load($dst,$err,false)===false:dep_read($dst,$err)===false){@unlink($dst);flash($err,false);}
    else{if($tok)@unlink($pkg);$_SESSION['dep']=['tok'=>$t,'name'=>mb_substr(basename($f['name']),0,80),'kind'=>$isb?'backup':'update'];}}}}
 elseif($do==='cancel'){if($tok)@unlink($pkg);unset($_SESSION['dep']);flash('Dibatalkan');}
 elseif($do==='apply'){
  if(!$tok||!is_file($pkg))flash('Paket tidak ditemukan / kedaluwarsa. Unggah ulang.',false);
  elseif($e=dep_auth($me))flash($e,false);
  elseif(($_SESSION['dep']['kind']??'')==='backup'){$s=!empty($_POST['src']);$b=!empty($_POST['db']);
   if(!$s&&!$b)flash('Pilih minimal satu: source code atau database',false);
   else{$r=bk_restore($pkg,$s,$b);if(isset($r['err']))flash($r['err'].(isset($r['snap'])?' · snapshot pengaman: '.$r['snap']:''),false);
    else{$nm=$_SESSION['dep']['name'];@unlink($pkg);unset($_SESSION['dep']);hist($me['id'],$me['username'],'DEPLOY_RESTORE',"Pulihkan dari upload $nm".($b?' | database':'').($s?" | {$r['n']} file":'')." | snapshot {$r['snap']}");flash('Pemulihan selesai'.($b?' · database':'').($s?" · {$r['n']} file source":'').' · snapshot pengaman: '.$r['snap']);}}}
  elseif(($files=dep_read($pkg,$err))===false)flash($err,false);
  else{$r=dep_apply($files);if(isset($r['err']))flash($r['err'],false);elseif(!$r['n'])flash('Tidak ada perubahan: semua file sudah sama',false);
   else{$nm=$_SESSION['dep']['name'];@unlink($pkg);unset($_SESSION['dep']);hist($me['id'],$me['username'],'DEPLOY',"Terapkan $nm: {$r['n']} file");flash("Berhasil: {$r['n']} file diperbarui");}}}
 elseif($do==='backup'){$r=bk_make('manual',$err);if($r===false)flash($err,false);else{hist($me['id'],$me['username'],'BACKUP',"Backup {$r['name']}: {$r['files']} file, {$r['rows']} baris database");flash("Backup dibuat: {$r['name']} ({$r['files']} file source, {$r['rows']} baris database)");}}
 elseif($do==='restore'){$bn=$bnv();$s=!empty($_POST['src']);$b=!empty($_POST['db']);
  if(!$bn)flash('Backup tidak ditemukan',false);
  elseif(!$s&&!$b)flash('Pilih minimal satu: source code atau database',false);
  elseif($e=dep_auth($me))flash($e,false);
  else{$r=bk_restore(DEP_BK.'/'.$bn,$s,$b);if(isset($r['err']))flash($r['err'].(isset($r['snap'])?' · snapshot pengaman: '.$r['snap']:''),false);
   else{hist($me['id'],$me['username'],'DEPLOY_RESTORE',"Pulihkan $bn".($b?' | database':'').($s?" | {$r['n']} file":'')." | snapshot {$r['snap']}");flash("Dipulihkan dari $bn".($b?' · database':'').($s?" · {$r['n']} file source":'').' · snapshot pengaman: '.$r['snap']);}}}
 elseif($do==='dl'){$bn=$bnv();
  if(!$bn)flash('Backup tidak ditemukan',false);
  elseif($e=dep_auth($me))flash($e,false);
  else{hist($me['id'],$me['username'],'BACKUP','Unduh backup '.$bn);while(ob_get_level())ob_end_clean();header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="ipam-backup-'.$bn.'"');header('Content-Length: '.filesize(DEP_BK.'/'.$bn));readfile(DEP_BK.'/'.$bn);exit;}}
 elseif($do==='delbk'){$bn=$bnv();
  if(!$bn)flash('Backup tidak ditemukan',false);
  elseif(!@unlink(DEP_BK.'/'.$bn))flash('Backup tidak bisa dihapus (periksa izin folder)',false);
  else{hist($me['id'],$me['username'],'BACKUP',"Hapus backup $bn");flash("Backup $bn dihapus");}}
 go('/developments.php');}
$prev=null;$pn='';$pk='';$pm=null;
if(!empty($_SESSION['dep'])){$pkg=sys_get_temp_dir().'/ipam_pkg_'.$_SESSION['dep']['tok'].'.zip';$pn=$_SESSION['dep']['name'];$pk=$_SESSION['dep']['kind']??'update';
 if(is_file($pkg)){if($pk==='backup'){$d=bk_load($pkg,$err,false);if($d){$pm=$d['man'];$prev=dep_diff($d['src']);}}elseif(($pf=dep_read($pkg,$err))!==false)$prev=dep_diff($pf);}
 if($prev===null)unset($_SESSION['dep']);}
$bks=glob(DEP_BK.'/*.zip')?:[];rsort($bks);$tfa=tfa_on($me['id']);
head('Development');?>
<style>/* === Baris tombol aksi tabel: Rollback | Download | Delete === */
.acts{display:flex;align-items:center;gap:8px;flex-wrap:nowrap}
.acts form{display:block;margin:0;padding:0}
.acts .abtn{appearance:none;-webkit-appearance:none;box-sizing:border-box;display:inline-flex;align-items:center;justify-content:center;
  height:38px;min-width:92px;padding:0 16px;margin:0;border:1px solid var(--bd,#d9ddf3);border-radius:12px;
  background:var(--card,#fff);color:var(--tx,#1b1d3a);font:inherit;font-size:13px;font-weight:600;line-height:1;
  text-decoration:none;white-space:nowrap;cursor:pointer;vertical-align:middle}
.acts .abtn:hover{filter:brightness(.97)}
.acts .abtn.danger{background:#ff4d6d;border-color:#ff4d6d;color:#fff}
.acts .abtn[disabled]{opacity:.45;cursor:not-allowed}
td.acts-cell{vertical-align:middle;white-space:nowrap}
@media(max-width:820px){.acts{flex-wrap:wrap}.acts .abtn{flex:1}.rt td.acts-cell{justify-content:flex-end}.rt td.acts-cell::before{content:none}}</style>
<h2>🛠️ Development</h2><p class="mut">Unggah update source tanpa scp/ssh, serta backup &amp; rollback source code + database.</p>
<?php if(!is_writable(__DIR__)):?><div class="msg er">Folder aplikasi tidak bisa ditulis oleh PHP. Jalankan di host: <code>chown -R 82:82 nginx/html</code> (atau <code>chmod -R a+rwX nginx/html</code>).</div><?php endif;?>
<?php if($D&&!$prev):?><div class="card"><h3>⬆️ Unggah Update</h3><form method="post" enctype="multipart/form-data"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="upload">
<label>File .zip — paket update (isi folder <code>html</code>; boleh berprefix <code>html/</code> atau <code>nginx/html/</code>) <b>atau</b> file backup lengkap hasil tombol Backup (dikenali otomatis)</label><input type="file" name="pkg" accept=".zip" required>
<small class="mut">Paket update: <?=h(implode(', ',DEP_EXT))?> · maks 500 file / 20 MB. File tersembunyi (.env, .htaccess), path <code>..</code>, dan jenis lain ditolak. Batas upload PHP saat ini: <b><?=h(ini_get('upload_max_filesize'))?></b>. Tidak ada backup otomatis saat menerapkan update.</small><div class="btns"><button>⇪ Unggah &amp; pratinjau</button></div></form></div><?php endif;?>
<?php if($prev&&$pk==='update'):$c=array_count_values($prev);?><div class="card"><h3>Pratinjau update — <?=h($pn)?></h3><p><span class="pill okp">baru <?=$c['new']??0?></span> <span class="pill wn">berubah <?=$c['chg']??0?></span> <span class="pill v">sama <?=$c['same']??0?></span></p>
<table><thead><tr><th>File</th><th>Status</th></tr></thead><tbody><?php foreach($prev as $p=>$s){if($s==='same')continue;echo '<tr><td><code>'.h($p).'</code></td><td>'.($s==='new'?'<span class="pill okp">baru</span>':'<span class="pill wn">berubah</span>').'</td></tr>';}if(!($c['new']??0)&&!($c['chg']??0))echo '<tr><td colspan="2" class="mut">Tidak ada perubahan</td></tr>';?></tbody></table>
<form method="post" onsubmit="return confirm('Timpa file aplikasi sekarang?')"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="apply">
<label>Konfirmasi password Anda</label><input type="password" name="cur" required autocomplete="current-password"><?php if($tfa):?><label>Kode 2FA</label><input name="code" inputmode="numeric" required autocomplete="one-time-code"><?php endif;?>
<div class="btns"><button>🚀 Terapkan</button></div></form>
<form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="cancel"><button class="btn">Batal</button></form></div><?php endif;?>
<?php if($prev&&$pk==='backup'):$c=array_count_values($prev);?><div class="card"><h3>Pratinjau backup lengkap — <?=h($pn)?></h3>
<p class="mut">Dibuat <?=h(($pm['created']?date('d-m-Y H:i',strtotime($pm['created'])):'-'))?> oleh <b><?=h($pm['by'])?></b> · jenis: <?=h($pm['label'])?> · <?=count($prev)?> file source (<span class="pill okp">baru <?=$c['new']??0?></span> <span class="pill wn">berubah <?=$c['chg']??0?></span> <span class="pill v">sama <?=$c['same']??0?></span>)</p>
<p>Database: <?php foreach($pm['tables'] as $t=>$n)echo '<span class="tag">'.h($t).' '.(int)$n.'</span> ';?></p>
<form method="post" onsubmit="return confirm('Pulihkan dari backup ini? Sebelumnya dibuat snapshot pengaman otomatis.')"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="apply"><?php bk_opts($pm);?>
<label>Konfirmasi password Anda</label><input type="password" name="cur" required autocomplete="current-password"><?php if($tfa):?><label>Kode 2FA</label><input name="code" inputmode="numeric" required autocomplete="one-time-code"><?php endif;?>
<div class="btns"><button>♻ Rollback</button></div></form>
<form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="cancel"><button class="btn">Batal</button></form></div><?php endif;?>
<div class="card"><div class="row" style="justify-content:space-between"><h3 style="margin:0">♻ Backup &amp; Rollback</h3><?php if($D):?><form method="post" style="margin:0"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="backup"><button>💾 Backup</button></form><?php endif;?></div>
<p class="mut">Tombol Backup menyimpan <b>seluruh source code dan database</b> menjadi satu file .zip (10 terakhir disimpan). File ini bisa diunduh, lalu diunggah kembali lewat <b>⬆️ Unggah Update</b> untuk dipulihkan. Setiap pemulihan otomatis membuat snapshot pengaman terlebih dulu.</p>
<?php if(!$bks):?><p class="mut">Belum ada backup.</p><?php else:?>
<table><thead><tr><th>Backup</th><th>Jenis</th><th>Waktu</th><th>Ukuran</th><th></th></tr></thead><tbody><?php foreach($bks as $b):$bn=basename($b);$m=bk_manifest($b);$jn=$m?($m['label']==='pre-restore'?'Lengkap · sebelum pemulihan':'Lengkap · manual'):'Source saja (format lama)';?><tr><td><code><?=h($bn)?></code></td><td><?=h($jn)?><?=$m?'<br><small class="mut">'.(int)$m['files'].' file · '.array_sum($m['tables']).' baris DB</small>':''?></td><td class="nw"><?=date('d-m-Y H:i:s',filemtime($b))?></td><td class="nw"><?=fsz(filesize($b))?></td>
<td class="acts-cell"><?php if($D):?><div class="acts">
<button type="button" class="abtn" onclick="openRb('<?=h($bn)?>',<?=$m?'false':'true'?>)">Rollback</button>
<?php if($m):?><button type="button" class="abtn" onclick="openDl('<?=h($bn)?>')">Download</button><?php else:?><button type="button" class="abtn" disabled title="Backup format lama tidak bisa diunduh">Download</button><?php endif;?>
<form method="post" onsubmit="return confirm('Hapus backup ini?')"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="delbk"><input type="hidden" name="bk" value="<?=h($bn)?>"><button class="abtn danger">Delete</button></form>
</div><?php endif;?></td></tr><?php endforeach;?></tbody></table><?php endif;?>
<?php if($D&&$bks):?>
<dialog id="drb"><form method="post" id="frb"><h3>Rollback</h3><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="restore"><input type="hidden" name="bk" id="rbk">
<p class="mut">Backup: <code id="rbn"></code></p>
<label class="ck"><input type="checkbox" name="src" value="1" id="rbs" checked>Pulihkan source code</label>
<label class="ck" id="rbdl"><input type="checkbox" name="db" value="1" id="rbd" checked>Pulihkan database <small class="mut">(data saat ini DIGANTI isi backup)</small></label>
<small class="mut" id="rbl" hidden>Backup lama: hanya source code.</small>
<label>Konfirmasi password Anda</label><input type="password" name="cur" required autocomplete="current-password"><?php if($tfa):?><label>Kode 2FA</label><input name="code" inputmode="numeric" required autocomplete="one-time-code"><?php endif;?>
<div class="row" style="margin-top:18px;justify-content:flex-end"><button type="button" class="btn" onclick="drb.close()">Batal</button><button>Rollback</button></div></form></dialog>
<dialog id="ddl"><form method="post"><h3>Download</h3><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="dl"><input type="hidden" name="bk" id="dbk">
<p class="mut">Backup: <code id="dbn"></code></p><small class="mut">Berisi hash password &amp; data sensitif — simpan dengan aman.</small>
<label>Konfirmasi password Anda</label><input type="password" name="cur" required autocomplete="current-password"><?php if($tfa):?><label>Kode 2FA</label><input name="code" inputmode="numeric" required autocomplete="one-time-code"><?php endif;?>
<div class="row" style="margin-top:18px;justify-content:flex-end"><button type="button" class="btn" onclick="ddl.close()">Batal</button><button>Download</button></div></form></dialog>
<script>const drb=document.getElementById('drb'),ddl=document.getElementById('ddl');[drb,ddl].forEach(d=>d.onclick=e=>{if(e.target===d)d.close()});
function openRb(n,legacy){rbk.value=n;rbn.textContent=n;rbs.checked=true;rbd.checked=!legacy;rbdl.hidden=legacy;rbl.hidden=!legacy;drb.showModal()}
function openDl(n){dbk.value=n;dbn.textContent=n;ddl.showModal()}
document.getElementById('frb').onsubmit=e=>{const p=[];if(rbs.checked)p.push('source');if(!rbdl.hidden&&rbd.checked)p.push('database');if(!p.length){alert('Pilih minimal satu: source code atau database');return false}
 return confirm('Rollback '+p.join(' + ')+' ke backup ini? Perubahan setelahnya akan hilang (snapshot pengaman dibuat otomatis).')}</script>
<?php endif;?>
<small class="mut">Disimpan di <code><?=h(DEP_BK)?></code> (di luar web root). Berisi hash password &amp; data sensitif — simpan file unduhan dengan aman.</small></div><?php foot();
