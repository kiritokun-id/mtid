<?php require 'inc.php';$me=need();$uid=$me['id'];
if(tfa_on($uid))go('/profile.php');
$req=(int)q("SELECT tfa_req FROM users WHERE id=?",[$uid])->fetchColumn();
if(!$req){flash('Aktivasi 2FA dilakukan oleh admin (menu User)',false);go('/profile.php');}
if(empty($_SESSION['enr']))$_SESSION['enr']=b32e(random_bytes(20));
$sec=$_SESSION['enr'];$codes=null;
if($_SERVER['REQUEST_METHOD']==='POST'){chk();$c=preg_replace('/\D/','',$_POST['code']??'');$st=(int)floor(time()/30);$ok=false;
 for($i=-1;$i<=1;$i++)if(strlen($c)===6&&hash_equals(totp($sec,$st+$i),$c))$ok=$st+$i;
 if($ok!==false){q("REPLACE INTO user_2fa(user_id,secret_enc,confirmed_at,last_step,fail_count,locked_until) VALUES(?,?,NOW(),?,0,NULL)",[$uid,enc($sec),$ok]);$codes=tfa_codes($uid);unset($_SESSION['enr']);hist($uid,$me['username'],'TWOFA_ENABLE','2FA diaktifkan');}
 else flash('Kode salah. Pastikan jam perangkat akurat, lalu coba lagi.',false);}
head('Aktifkan 2FA');
$uri='otpauth://totp/'.rawurlencode(APP).':'.rawurlencode($me['username']).'?secret='.$sec.'&issuer='.rawurlencode(APP);
?><h2>🔑 Aktifkan 2FA</h2><p class="mut"><?='Admin mewajibkan 2FA untuk akun Anda. Daftarkan aplikasi authenticator sekarang; setelah itu Anda dapat masuk ke aplikasi.'?></p>
<?php if($codes):?>
<div class="card"><h3>✅ 2FA aktif — simpan kode pemulihan</h3><p class="mut">Kode ini hanya ditampilkan <b>sekali</b>. Tiap kode hanya bisa dipakai satu kali bila perangkat hilang.</p>
<div class="codes" id="cl"><?php foreach($codes as $c)echo h($c).'<br>';?></div>
<div class="btns"><button type="button" class="btn" onclick="dl()">💾 Unduh</button><a class="btn" href="/dashboard.php" style="text-align:center">Lanjut →</a></div></div>
<script>function dl(){const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([document.getElementById('cl').innerText],{type:'text/plain'}));a.download='kode-pemulihan.txt';a.click()}</script>
<?php else:?>
<div class="card"><div class="grid sg"><div><h3>1. Pindai QR</h3><div class="qr" id="qr"></div><label>Atau masukkan kunci manual</label><code style="word-break:break-all"><?=h($sec)?></code></div>
<div><h3>2. Konfirmasi kode</h3><form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><label>Kode 6 digit</label><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required autofocus><div class="btns"><button>Aktifkan</button></div></form>
<a class="out" href="/logout.php">⏻ Logout</a></div></div></div>
<script src="/assets/qr.js"></script><script>(function(){var q=qrcode(0,'M');q.addData(<?=json_encode($uri)?>);q.make();document.getElementById('qr').innerHTML=q.createImgTag(5,4)})()</script>
<?php endif;foot();
