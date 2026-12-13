<?php require 'inc.php';$me=need();$uid=$me['id'];
$row=q("SELECT * FROM users WHERE id=?",[$uid])->fetch();$on=tfa_on($uid);$treq=(int)$row['tfa_req'];$rot=(int)cfg_o($me['org'],'pw_rotate_days','0');$expd=pw_expired($me['org'],$row['pw_changed_at']);$codes=null;
if($_SERVER['REQUEST_METHOD']==='POST'){chk();$do=$_POST['do']??'';
 if($do==='pw'){$cur=$_POST['cur']??'';$n=$_POST['new']??'';
  if(!password_verify($cur,$row['pass']))flash('Password saat ini salah',false);
  elseif($n!==($_POST['cf']??''))flash('Konfirmasi password tidak sama',false);
  elseif($e=pw_ok($n,$me['username']))flash($e,false);
  elseif(password_verify($n,$row['pass']))flash('Password baru tidak boleh sama dengan yang lama',false);
  else{q("UPDATE users SET pass=?,must_change=0,pw_changed_at=NOW() WHERE id=?",[password_hash($n,PASSWORD_DEFAULT),$uid]);hist($uid,$me['username'],'PASSWORD','Ganti password');flash('Password berhasil diganti');}
  go('/profile.php');}
 if($do==='regen'&&$on){
  $v=password_verify($_POST['cur']??'',$row['pass'])?tfa_verify($uid,$_POST['code']??''):false;
  if($v!==true)flash($v==='lock'?'Terkunci 5 menit karena terlalu banyak percobaan':'Password atau kode salah',false);
  else{$codes=tfa_codes($uid);hist($uid,$me['username'],'TWOFA_ENABLE','Kode pemulihan dibuat ulang');}}
}
$left=$on?(int)q("SELECT COUNT(*) FROM user_2fa_recovery WHERE user_id=? AND used_at IS NULL",[$uid])->fetchColumn():0;
head('Profile');?>
<h2>👤 Profile</h2><p class="mut">Akun, password, dan keamanan.</p>
<?php if($row['must_change']||$expd):?><div class="msg er">⚠ <?=$expd?'Password sudah melewati masa berlaku ('.$rot.' hari).':'Anda wajib mengganti password sebelum melanjutkan.'?></div><?php endif;?>
<div class="grid sg">
<div class="card"><h3>👤 Akun</h3><div class="grid wg"><div class="wd"><small>Username</small><span class="big"><?=h($me['username'])?></span></div><div class="wd"><small>Role</small><span class="pill v"><?=h($me['role'])?></span></div><div class="wd"><small>Organisasi</small><span class="mid"><?=h(org_name())?></span></div></div></div>
<div class="card"><h3>🔑 Keamanan / 2FA</h3>
<?php if($codes):?><div class="msg ok">Kode pemulihan baru (hanya tampil sekali):</div><div class="codes"><?php foreach($codes as $c)echo h($c).'<br>';?></div>
<?php else:?>
<p>Status: <?=$on?'<span class="pill okp">✅ Aktif</span> <small class="mut">'.$left.' kode pemulihan tersisa</small>':'<span class="pill wn">⚠ Belum aktif</span>'?></p>
<?php if(!$on):?><p class="mut">2FA diaktifkan oleh admin organisasi (menu User). Hubungi admin bila Anda memerlukannya.</p><?php else:?>
<details class="d"><summary>Buat ulang kode pemulihan</summary><form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="regen"><label>Password</label><input type="password" name="cur" required autocomplete="current-password"><label>Kode 6 digit</label><input name="code" inputmode="numeric" required><div class="btns"><button>Buat ulang</button></div></form></details>
<p class="mut">Penonaktifan 2FA dilakukan oleh admin.</p><?php endif;endif;?></div></div>
<div class="card"><h3>🔒 Ganti password</h3><form method="post" id="pf"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="pw">
<div class="grid sg"><div><label>Password saat ini</label><span class="pw"><input type="password" name="cur" required autocomplete="current-password"><i onclick="eye(this)">👁</i></span>
<label>Password baru</label><span class="pw"><input type="password" name="new" id="np" required autocomplete="new-password"><i onclick="eye(this)">👁</i></span><div class="bar"><span id="br"></span></div>
<label>Ulangi password baru</label><span class="pw"><input type="password" name="cf" id="cf" required autocomplete="new-password"><i onclick="eye(this)">👁</i></span></div>
<div><label>Syarat password</label><ul class="rl" id="rl"></ul></div></div><div class="btns"><button id="sv" disabled>💾 Simpan password</button></div></form></div>
<script>const un=<?=json_encode(strtolower($me['username']))?>,np=document.getElementById('np'),cf=document.getElementById('cf'),sv=document.getElementById('sv'),br=document.getElementById('br'),rl=document.getElementById('rl');
const R=[['Minimal 8 karakter',p=>p.length>=8],['Huruf besar',p=>/[A-Z]/.test(p)],['Huruf kecil',p=>/[a-z]/.test(p)],['Angka',p=>/\d/.test(p)],['Karakter spesial',p=>/[^A-Za-z0-9]/.test(p)],['Tidak mengandung username',p=>!p.toLowerCase().includes(un)]];
rl.innerHTML=R.map(r=>'<li>'+r[0]+'</li>').join('');
function ck(){const p=np.value;let n=0;[...rl.children].forEach((li,i)=>{const y=R[i][1](p);li.className=p?(y?'y':'n'):'';if(y)n++});br.style.width=(p?n/R.length*100:0)+'%';br.style.background=n<4?'#ff4d6d':n<6?'#ff9f43':'#00dc96';sv.disabled=!(n===R.length&&p===cf.value)}
np.oninput=cf.oninput=ck;</script>
<?php foot();
