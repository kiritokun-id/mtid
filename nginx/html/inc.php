<?php
date_default_timezone_set('Asia/Jakarta');
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax']);
session_start();
define('APP',getenv('APP_NAME')?:'IP Address Management');
$db=new PDO('mysql:host=mariadb;dbname='.getenv('DB_NAME').';charset=utf8mb4',getenv('DB_USER'),getenv('DB_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);

/* ===== Registry izin (satu sumber kebenaran): [file, ikon, label, izin-lihat, izin-ubah|null] ===== */
const MENU=[
 ['dashboard.php','▦','Dashboard','menu.dashboard',null,''],
 ['ips.php','🌐','Manage IP','menu.ips','ips.write',''],
 ['configure.php','🔧','Configure','menu.configure','configure.write',''],
 ['profile.php','👤','Profile','menu.profile',null,''],
 ['users.php','👥','User','menu.users','users.write','System'],
 ['roles.php','🛡️','Roles','menu.roles','roles.write','System'],
 ['config.php','☁','Setting','menu.config','config.write','System'],
 ['history.php','📜','Audit Log','menu.history',null,'System'],
 ['orgs.php','🏢','Organization','menu.orgs','orgs.write','System'],
 ['developments.php','🛠️','Development','menu.dev','dev.deploy','System'],
];
const EXTRA=['ips.sync'=>'Menjalankan Sync (cek online/offline)','history.all'=>'Melihat audit log semua user','scope.all_orgs'=>'Akses semua organisasi (pindah organisasi)','security.2fa_reset'=>'Reset 2FA milik user lain','security.2fa_policy'=>'Mewajibkan / mencabut 2FA pada user'];
const ACTS=['LOGIN','LOGIN_FAIL','LOGOUT','IP_ADD','IP_EDIT','IP_NOTE','IP_DEL','SUBNET_ADD','SUBNET_DEL','IMPORT','SYNC','USER_SAVE','USER_DEL','USER_STATUS','ROLE_SAVE','ROLE_DEL','ROLE_ASSIGN','PASSWORD','CONFIG','ORG','TWOFA_ENABLE','TWOFA_DISABLE','TWOFA_FAIL','TWOFA_RECOVERY','TWOFA_RESET','LOG_ROTATE','DEPLOY','DEPLOY_RESTORE','BACKUP'];
/* menu Developments hanya aktif bila .env: DEVELOPMENT=ENABLE */
function dev_on(){return strtoupper(trim((string)getenv('DEVELOPMENT')))==='ENABLE';}
function perm_all(){$a=[];foreach(MENU as $m){$a[]=$m[3];if($m[4])$a[]=$m[4];}return array_merge($a,array_keys(EXTRA));}

/* ===== helper inti ===== */
function q($s,$p=[]){global $db;$t=$db->prepare($s);$t->execute($p);return $t;}
function h($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function me(){return $_SESSION['u']??null;}
function csrf(){return $_SESSION['t']??=bin2hex(random_bytes(16));}
function chk(){if(!hash_equals(csrf(),(string)($_POST['t']??''))){http_response_code(400);exit('CSRF');}}
function flash($m=null,$ok=true){if($m){$_SESSION['f']=[$m,$ok];return;}$f=$_SESSION['f']??null;unset($_SESSION['f']);return $f;}
function go($u){header('Location: '.$u);exit;}
function hist($uid,$un,$a,$d,$org=null){q("INSERT INTO history(user_id,username,action,detail,org_id) VALUES(?,?,?,?,?)",[$uid,$un,$a,mb_substr($d,0,250),$org??oid()]);}
function col_has($t,$c){return (bool)q("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?",[$t,$c])->fetch();}
function try_q($s){try{q($s);}catch(Exception $e){}}
function pw_ok($p,$un=''){
  if(strlen($p)<8)return 'Password minimal 8 karakter';
  if(!preg_match('/[A-Z]/',$p))return 'Harus ada huruf besar';
  if(!preg_match('/[a-z]/',$p))return 'Harus ada huruf kecil';
  if(!preg_match('/\d/',$p))return 'Harus ada angka';
  if(!preg_match('/[^A-Za-z0-9]/',$p))return 'Harus ada karakter spesial (!@#$%^&* dst)';
  if($un&&stripos($p,$un)!==false)return 'Password tidak boleh mengandung username';
  return '';
}
function cfg_o($o,$k,$d=''){$r=q("SELECT v FROM settings WHERE k=?",["$o:$k"])->fetch();return $r?$r['v']:$d;}
function cfg($k,$d=''){return cfg_o(oid(),$k,$d);}
function cfg_set($k,$v,$o=null){q("REPLACE INTO settings(k,v) VALUES(?,?)",[($o??oid()).":$k",$v]);}
function appkey(){$k=(string)getenv('APP_KEY');if($k==='')throw new RuntimeException('APP_KEY belum diisi di .env (jalankan: bash setup.sh)');return hash('sha256',$k,true);}
function enc($s){$k=appkey();$iv=random_bytes(16);return base64_encode($iv.openssl_encrypt($s,'aes-256-cbc',$k,OPENSSL_RAW_DATA,$iv));}
function dec($s){$k=appkey();$b=base64_decode($s);return openssl_decrypt(substr($b,16),'aes-256-cbc',$k,OPENSSL_RAW_DATA,substr($b,0,16));}

/* ===== RBAC dinamis ===== */
function perms(){static $p=null;$u=me();if(!$u)return [];if($p===null)$p=array_column(q("SELECT perm FROM role_perms WHERE role_id=(SELECT role_id FROM users WHERE id=?)",[$u['id']])->fetchAll(),'perm');return $p;}
function can($x){$p=perms();return in_array('*',$p,true)||in_array($x,$p,true);}
function role_perms_of($rid){return array_column(q("SELECT perm FROM role_perms WHERE role_id=?",[$rid])->fetchAll(),'perm');}
/* role boleh diberikan hanya jika semua izinnya juga dimiliki si pemberi (cegah eskalasi hak) */
function role_ok($rid){if(!q("SELECT 1 FROM roles WHERE id=?",[$rid])->fetch())return false;foreach(role_perms_of($rid) as $p)if(!can($p))return false;return true;}
function need(){$u=me();if(!$u)go('/');
 $d=q("SELECT u.active,u.must_change,u.org_id,u.role_id,u.tfa_req,u.pw_changed_at,r.name role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?",[$u['id']])->fetch();
 if(!$d||!$d['active']){session_destroy();go('/');}
 $u['role']=$d['role'];$u['org']=(int)$d['org_id'];$u['rid']=(int)$d['role_id'];$_SESSION['u']=$u;
 $f=basename($_SERVER['SCRIPT_NAME']);
 /* urutan: 2FA wajib (diatur admin) -> ganti password (akun baru / dipaksa / kedaluwarsa) -> aplikasi */
 if($d['tfa_req']&&!tfa_on($u['id'])){if(!in_array($f,['enroll.php','logout.php'],true))go('/enroll.php');}
 elseif($d['must_change']||pw_expired($u['org'],$d['pw_changed_at'])){if(!in_array($f,['profile.php','logout.php'],true))go('/profile.php');}
 return $u;}
function need_perm($x){$u=need();if(!can($x)){http_response_code(403);exit('Forbidden');}return $u;}
function oid(){if(isset($GLOBALS['ORGX']))return $GLOBALS['ORGX'];$u=me();if(!$u)return 1;
 if(can('scope.all_orgs')){if(empty($_SESSION['org'])||!q("SELECT 1 FROM orgs WHERE id=?",[$_SESSION['org']])->fetch())$_SESSION['org']=(int)(q("SELECT id FROM orgs WHERE id=?",[(int)($u['org']??0)])->fetchColumn()?:q("SELECT MIN(id) FROM orgs")->fetchColumn());return (int)$_SESSION['org'];}
 return (int)($u['org']??1);}
function orgs_all(){return q("SELECT * FROM orgs ORDER BY name")->fetchAll();}
function org_name(){return q("SELECT name FROM orgs WHERE id=?",[oid()])->fetch()['name']??'-';}

/* ===== 2FA / TOTP (RFC 6238) ===== */
const B32='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
function b32e($s){$b='';foreach(str_split($s) as $c)$b.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT);$o='';foreach(str_split($b,5) as $x)$o.=B32[bindec(str_pad($x,5,'0'))];return $o;}
function b32d($s){$b='';foreach(str_split(strtoupper($s)) as $c){$p=strpos(B32,$c);if($p===false)continue;$b.=str_pad(decbin($p),5,'0',STR_PAD_LEFT);}$o='';foreach(str_split($b,8) as $x)if(strlen($x)===8)$o.=chr(bindec($x));return $o;}
function totp($sec,$step){$h=hash_hmac('sha1',pack('J',$step),b32d($sec),true);$o=ord($h[19])&15;$n=((ord($h[$o])&0x7f)<<24)|(ord($h[$o+1])<<16)|(ord($h[$o+2])<<8)|ord($h[$o+3]);return str_pad((string)($n%1000000),6,'0',STR_PAD_LEFT);}
function tfa_on($uid){return (bool)q("SELECT 1 FROM user_2fa WHERE user_id=? AND confirmed_at IS NOT NULL",[$uid])->fetch();}
function tfa_verify($uid,$code){$r=q("SELECT * FROM user_2fa WHERE user_id=? AND confirmed_at IS NOT NULL",[$uid])->fetch();if(!$r)return false;
 if($r['locked_until']&&strtotime($r['locked_until'])>time())return 'lock';
 $sec=dec($r['secret_enc']);$st=(int)floor(time()/30);$c=preg_replace('/\D/','',$code);
 if(strlen($c)===6)for($i=-1;$i<=1;$i++){$s=$st+$i;if(hash_equals(totp($sec,$s),$c)&&$s>(int)$r['last_step']){q("UPDATE user_2fa SET last_step=?,fail_count=0,locked_until=NULL WHERE user_id=?",[$s,$uid]);return true;}}
 $fc=(int)$r['fail_count']+1;$lock=$fc>=5;q("UPDATE user_2fa SET fail_count=?,locked_until=? WHERE user_id=?",[$lock?0:$fc,$lock?date('Y-m-d H:i:s',time()+300):null,$uid]);
 $u=q("SELECT username,org_id FROM users WHERE id=?",[$uid])->fetch();hist($uid,$u['username'],'TWOFA_FAIL','Kode 2FA salah'.($lock?' (akun dikunci 5 menit)':''),$u['org_id']);return false;}
function tfa_recover($uid,$code){$n=strtoupper(preg_replace('/[^A-Za-z0-9]/','',$code));if(strlen($n)!==10)return false;
 foreach(q("SELECT id,code_hash FROM user_2fa_recovery WHERE user_id=? AND used_at IS NULL",[$uid])->fetchAll() as $r)if(password_verify($n,$r['code_hash'])){q("UPDATE user_2fa_recovery SET used_at=NOW() WHERE id=?",[$r['id']]);return true;}return false;}
function tfa_codes($uid){q("DELETE FROM user_2fa_recovery WHERE user_id=?",[$uid]);$o=[];for($i=0;$i<10;$i++){$c=strtoupper(bin2hex(random_bytes(5)));q("INSERT INTO user_2fa_recovery(user_id,code_hash) VALUES(?,?)",[$uid,password_hash($c,PASSWORD_DEFAULT)]);$o[]=substr($c,0,5).'-'.substr($c,5);}return $o;}

function pw_expired($org,$changed){$d=(int)cfg_o($org,'pw_rotate_days','0');return $d>0&&$changed&&strtotime($changed)<time()-$d*86400;}
function log_rotate($org){$d=(int)cfg_o($org,'log_keep_days','0');if($d<1)return 0;
 $n=q("DELETE FROM history WHERE org_id=? AND created_at < NOW() - INTERVAL $d DAY",[$org])->rowCount();if($n)hist(null,'system','LOG_ROTATE',"Hapus $n baris log lebih dari $d hari",$org);return $n;}

/* ===== IP math ===== */
function ip_in_cidr($ip,$c){[$n,$p]=explode('/',$c);$a=@inet_pton($ip);$b=@inet_pton($n);if($a===false||$b===false||strlen($a)!==strlen($b))return false;$p=(int)$p;$by=intdiv($p,8);$bi=$p%8;
 if($by&&substr($a,0,$by)!==substr($b,0,$by))return false;if($bi){$m=(0xFF<<(8-$bi))&0xFF;if((ord($a[$by])&$m)!==(ord($b[$by])&$m))return false;}return true;}
function ip_canon($s){$s=trim((string)$s);if(filter_var($s,FILTER_VALIDATE_IP)===false)return false;return inet_ntop(inet_pton($s));}
function ip_ver($ip){return strpos($ip,':')!==false?6:4;}
/* "192.168.1.0/24" => ['cidr','ver','list'=>[[ip,kind],...]]; IPv4 /16-/32, IPv6 /112-/128 */
function cidr_expand($s,&$err){$s=trim((string)$s);
 if(!preg_match('~^([0-9a-fA-F:.]+)/(\d{1,3})$~',$s,$m)||filter_var($m[1],FILTER_VALIDATE_IP)===false){$err='Format harus IP/prefix, mis. 192.168.1.0/24 atau 2001:db8::/120';return false;}
 $p=(int)$m[2];$list=[];
 if(strpos($m[1],':')===false){
  if($p<16||$p>32){$err='Prefix IPv4 harus antara /16 dan /32';return false;}
  $size=1<<(32-$p);$net=ip2long($m[1])&((~($size-1))&0xFFFFFFFF);
  if($p>=31){for($i=0;$i<$size;$i++)$list[]=[long2ip($net+$i),'host'];}
  else{$list[]=[long2ip($net),'network'];for($i=1;$i<$size-1;$i++)$list[]=[long2ip($net+$i),'host'];$list[]=[long2ip($net+$size-1),'broadcast'];}
  return ['cidr'=>long2ip($net).'/'.$p,'ver'=>4,'list'=>$list];}
 if($p<112||$p>128){$err='Prefix IPv6 harus antara /112 dan /128 (maks 65.536 alamat)';return false;}
 $bin=inet_pton($m[1]);$size=1<<(128-$p);$lo=unpack('n',substr($bin,14,2))[1]&(~($size-1)&0xFFFF);$pre=substr($bin,0,14);
 for($i=0;$i<$size;$i++)$list[]=[inet_ntop($pre.pack('n',$lo+$i)),'host'];
 return ['cidr'=>inet_ntop($pre.pack('n',$lo)).'/'.$p,'ver'=>6,'list'=>$list];}
/* ping paralel via ICMP (iputils); $list = id=>ip, hasil id=>online|offline */
function ping_many($list,$to=1){$to=max(1,min(5,(int)$to));$pr=[];$res=[];
 foreach($list as $id=>$ip){if(filter_var($ip,FILTER_VALIDATE_IP)===false){$res[$id]='unknown';continue;}
  $p=@proc_open(['ping',strpos($ip,':')!==false?'-6':'-4','-c','1','-W',(string)$to,$ip],[1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pp);
  if(is_resource($p))$pr[$id]=$p;else $res[$id]='unknown';}
 foreach($pr as $id=>$p)$res[$id]=proc_close($p)===0?'online':'offline';return $res;}

/* ===== migrasi otomatis + seed ===== */
$db->exec("CREATE TABLE IF NOT EXISTS settings(k VARCHAR(80) PRIMARY KEY,v TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$sv=md5_file(__DIR__.'/schema.sql');
if(cfg_o(0,'schema')!==$sv){
 foreach(array_filter(array_map('trim',explode(";\n",file_get_contents(__DIR__.'/schema.sql')))) as $s)$db->exec($s);
 if(!col_has('users','tfa_req'))try_q("ALTER TABLE users ADD tfa_req TINYINT(1) NOT NULL DEFAULT 0");
 if(!col_has('users','pw_changed_at'))try_q("ALTER TABLE users ADD pw_changed_at DATETIME NULL");
 try_q("UPDATE users SET pw_changed_at=NOW() WHERE pw_changed_at IS NULL");
 if(!$db->query("SELECT 1 FROM orgs LIMIT 1")->fetch())$db->exec("INSERT INTO orgs(name) VALUES('Default')");
 if(!$db->query("SELECT 1 FROM roles LIMIT 1")->fetch()){
  $db->exec("INSERT INTO roles(name,label,is_system) VALUES('admin','Administrator',1),('operator','Operator',1),('user','User',1)");
  $seed=['admin'=>['*'],'operator'=>['menu.dashboard','menu.ips','ips.write','ips.sync','menu.profile','menu.history'],'user'=>['menu.dashboard','menu.ips','menu.profile']];
  foreach($seed as $n=>$ps){$rid=(int)$db->query("SELECT id FROM roles WHERE name='$n'")->fetchColumn();foreach($ps as $p)q("INSERT INTO role_perms(role_id,perm) VALUES(?,?)",[$rid,$p]);}
 }
 if(!$db->query("SELECT 1 FROM users LIMIT 1")->fetch()){if(!getenv('ADMIN_PASS')){http_response_code(500);exit('ADMIN_PASS belum diisi di .env (jalankan: bash setup.sh)');}q("INSERT INTO users(username,pass,role_id,org_id,must_change,pw_changed_at) VALUES('admin',?,(SELECT id FROM roles WHERE name='admin'),(SELECT MIN(id) FROM orgs),1,NOW())",[password_hash((string)getenv('ADMIN_PASS'),PASSWORD_DEFAULT)]);}
 cfg_set('schema',$sv,0);
}

/* migrasi bertahap (v2): menu System -> Profile, sinkronkan flag 2FA yang sudah aktif */
if((int)cfg_o(0,'mig','0')<2){
 try_q("UPDATE IGNORE role_perms SET perm='menu.profile' WHERE perm='menu.system'");try_q("DELETE FROM role_perms WHERE perm='menu.system'");
 try_q("UPDATE users SET tfa_req=1 WHERE id IN (SELECT user_id FROM user_2fa WHERE confirmed_at IS NOT NULL)");
 cfg_set('mig','2',0);}
/* migrasi v3: pengaturan Sync dipindah ke menu Configure -> role yang tadinya punya Configuration diberi akses yang setara */
if((int)cfg_o(0,'mig','0')<3){
 try_q("INSERT IGNORE INTO role_perms(role_id,perm) SELECT role_id,'menu.configure' FROM role_perms WHERE perm='menu.config'");
 try_q("INSERT IGNORE INTO role_perms(role_id,perm) SELECT role_id,'configure.write' FROM role_perms WHERE perm='config.write'");
 cfg_set('mig','3',0);}
/* rotasi log audit: sekali per hari, per organisasi (retensi diatur di Configuration) */
if(cfg_o(0,'rot_last')!==date('Y-m-d')){cfg_set('rot_last',date('Y-m-d'),0);foreach(q("SELECT id FROM orgs")->fetchAll() as $o)log_rotate((int)$o['id']);}

/* ===== layout ===== */
function head($t){$u=me();$cur=basename($_SERVER['SCRIPT_NAME']);$v=function($f){return '?v='.@filemtime(__DIR__."/assets/$f");};
 echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>'.h($t).' · '.APP.'</title><script src="/assets/theme.js'.$v('theme.js').'"></script><link rel="stylesheet" href="/assets/style.css'.$v('style.css').'"></head><body><div class="orb o1"></div><div class="orb o2"></div><div class="bd" onclick="document.body.classList.remove(\'so\')"></div><aside>';
 echo '<div class="me"><span class="av">'.h(strtoupper($u['username'][0])).'</span><div><b>'.h($u['username']).'</b><br><small>'.h($u['role']).'</small></div></div>';
 if(can('scope.all_orgs')){echo '<form method="post" action="/switch_org.php" class="osw"><input type="hidden" name="t" value="'.csrf().'"><label>🏢 Organisasi</label><select name="org" onchange="this.form.submit()">';foreach(orgs_all() as $o)echo '<option value="'.$o['id'].'"'.($o['id']==oid()?' selected':'').'>'.h($o['name']).'</option>';echo '</select></form>';}
 else echo '<div class="osw"><label>🏢 Organisasi</label><b>'.h(org_name()).'</b></div>';
 $nvl=function($m)use($cur){return '<a class="nv'.($cur===$m[0]?' on':'').'" href="/'.$m[0].'"><i>'.$m[1].'</i>'.$m[2].'</a>';};$grp=[];
 foreach(MENU as $m){if(!can($m[3])||($m[0]==='developments.php'&&!dev_on()))continue;if($m[5]==='')echo $nvl($m);else $grp[$m[5]][]=$m;}
 foreach($grp as $g=>$ms){$open=in_array($cur,array_column($ms,0),true);echo '<details class="ng"'.($open?' open':'').'><summary class="nv"><i>⚙</i>'.h($g).'</summary><div class="sub">';foreach($ms as $m)echo $nvl($m);echo '</div></details>';}
 echo '<script>(function(){document.querySelectorAll("aside .ng").forEach(function(d){var sm=d.querySelector("summary"),k="ng_"+sm.textContent.trim(),v=null;try{v=localStorage.getItem(k)}catch(e){}if(v!==null)d.open=v==="1";sm.addEventListener("click",function(){setTimeout(function(){try{localStorage.setItem(k,d.open?"1":"0")}catch(e){}},0)})})})()</script>';
 echo '<span class="sp"></span><button class="tgx" onclick="tg()">◐ &nbsp;Dark / Light</button><a class="nv out" href="/logout.php"><i>⏻</i>Logout</a></aside>';
 echo '<div class="wrap"><header><button class="hb" onclick="document.body.classList.toggle(\'so\')">☰</button><b>'.APP.'</b></header><main>';
 if($f=flash())echo '<div class="msg '.($f[1]?'ok':'er').'">'.h($f[0]).'</div>';}
function foot(){echo '</main></div></body></html>';}

/* ===== tabel audit log: 500 baris terakhir, filter + paging di JavaScript ===== */
function hist_view($uid=null,$cap=500){
 $rows=q("SELECT * FROM history WHERE org_id=? ".($uid?"AND user_id=? ":"")."ORDER BY id DESC LIMIT $cap",$uid?[oid(),$uid]:[oid()])->fetchAll();
 $o='<option value="">Semua aksi</option>';foreach(ACTS as $x)$o.="<option>$x</option>";
 echo '<table id="ht" class="hist"><colgroup><col style="width:175px"><col style="width:150px"><col style="width:150px"><col></colgroup><thead><tr><th class="nw">Waktu</th><th>Aksi</th><th>User</th><th>Detail</th></tr><tr class="fr"><th></th><th><select class="hf" name="a">'.$o.'</select></th><th>'.($uid?'':'<input class="hf" name="u" placeholder="🔍 cari user" autocomplete="off">').'</th><th><input class="hf" name="d" placeholder="🔍 cari detail" autocomplete="off"></th></tr></thead><tbody>';
 foreach($rows as $r)echo '<tr data-u="'.h(strtolower($r['username'])).'" data-a="'.h($r['action']).'" data-d="'.h(strtolower($r['detail'])).'"><td class="nw">'.h($r['created_at']).'</td><td><span class="tag">'.h($r['action']).'</span></td><td>'.h($r['username']).'</td><td>'.h($r['detail']).'</td></tr>';
 echo '<tr id="hno" hidden><td colspan="4" class="mut">Tidak ada data</td></tr></tbody></table><div class="pager"><small class="mut" id="hin"></small><span id="hpg"></span></div>';
 echo <<<'JS'
<script>(function(){const per=15,rs=[...document.querySelectorAll('#ht tbody tr[data-u]')],fi=[...document.querySelectorAll('#ht .hf')],pg=document.getElementById('hpg'),inf=document.getElementById('hin'),no=document.getElementById('hno');let p=1,m=rs;
const v=n=>(fi.find(x=>x.name===n)||{value:''}).value.toLowerCase().trim();
function ap(){const u=v('u'),a=(fi.find(x=>x.name==='a')||{value:''}).value,d=v('d');m=rs.filter(r=>r.dataset.u.includes(u)&&(!a||r.dataset.a===a)&&r.dataset.d.includes(d));p=1;rd()}
function bt(t,n,on){const a=document.createElement('a');a.href='#';a.className='pg'+(on?' on':'');a.textContent=t;a.onclick=e=>{e.preventDefault();p=n;rd()};pg.appendChild(a)}
function rd(){const n=Math.max(1,Math.ceil(m.length/per));p=Math.min(Math.max(p,1),n);rs.forEach(r=>r.hidden=true);m.slice((p-1)*per,p*per).forEach(r=>r.hidden=false);no.hidden=m.length>0;
inf.textContent=m.length+' data (dari '+rs.length+' terakhir) · hal '+p+'/'+n;pg.innerHTML='';
if(p>1){bt('«',1);bt('‹',p-1)}for(let i=Math.max(1,p-2);i<=Math.min(n,p+2);i++)bt(i,i,i===p);if(p<n){bt('›',p+1);bt('»',n)}}
fi.forEach(x=>{x.oninput=x.onchange=ap});ap()})()</script>
JS;
}
