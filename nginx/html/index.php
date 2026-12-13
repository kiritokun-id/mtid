<?php require 'inc.php';
if(me()&&empty($_SESSION['pre']))go('/dashboard.php');
function finish($r){session_regenerate_id(true);unset($_SESSION['pre']);$_SESSION['u']=['id'=>(int)$r['id'],'username'=>$r['username'],'role'=>'','org'=>(int)$r['org_id'],'rid'=>(int)$r['role_id']];
 hist($r['id'],$r['username'],'LOGIN','Login berhasil',$r['org_id']);go('/dashboard.php');}
if(!empty($_SESSION['pre'])&&time()-$_SESSION['pre']['ts']>600)unset($_SESSION['pre']);
if($_SERVER['REQUEST_METHOD']==='POST'){chk();$do=$_POST['do']??'';
 if($do==='login'){$r=q("SELECT * FROM users WHERE username=?",[trim($_POST['username']??'')])->fetch();
  if(!$r||!password_verify($_POST['password']??'',$r['pass'])){if($r)hist($r['id'],$r['username'],'LOGIN_FAIL','Password salah',$r['org_id']);flash('Username atau password salah',false);go('/');}
  if(!$r['active']){flash('Akun dinonaktifkan. Hubungi admin.',false);go('/');}
  if(tfa_on($r['id'])){$_SESSION['pre']=['id'=>(int)$r['id'],'ts'=>time()];go('/');}
  finish($r);}
 if($do==='code'&&!empty($_SESSION['pre'])){$r=q("SELECT * FROM users WHERE id=? AND active=1",[$_SESSION['pre']['id']])->fetch();if(!$r){unset($_SESSION['pre']);go('/');}
  if(!empty($_POST['rec'])){if(tfa_recover($r['id'],$_POST['code']??'')){hist($r['id'],$r['username'],'TWOFA_RECOVERY','Login dengan kode pemulihan',$r['org_id']);finish($r);}
   hist($r['id'],$r['username'],'TWOFA_FAIL','Kode pemulihan salah',$r['org_id']);flash('Kode pemulihan salah',false);go('/');}
  $v=tfa_verify($r['id'],$_POST['code']??'');if($v===true)finish($r);
  flash($v==='lock'?'Terlalu banyak percobaan. Coba lagi dalam 5 menit.':'Kode salah',false);go('/');}
 if($do==='cancel'){unset($_SESSION['pre']);go('/');}
 go('/');}
$pre=!empty($_SESSION['pre']);$f=flash();$v='?v='.@filemtime(__DIR__.'/assets/style.css');
?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>Login · <?=APP?></title><script src="/assets/theme.js?v=<?=@filemtime(__DIR__.'/assets/theme.js')?>"></script><link rel="stylesheet" href="/assets/style.css<?=$v?>"></head>
<body class="c"><div class="orb o1"></div><div class="orb o2"></div><button class="tgb" onclick="tg()" title="Dark / Light" aria-label="Dark / Light">◐</button>
<div class="card login"><h1>🧬 <?=APP?></h1>
<?php if($f):?><div class="msg <?=$f[1]?'ok':'er'?>"><?=h($f[0])?></div><?php endif;?>
<?php if(!$pre):?>
<form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="login">
<label>Username</label><input name="username" required autofocus autocomplete="username">
<label>Password</label><span class="pw"><input type="password" name="password" required autocomplete="current-password"><i onclick="eye(this)">👁</i></span>
<div class="btns"><button>Masuk</button></div></form>
<?php else:?>
<p class="mut">🔑 Masukkan kode 6 digit dari aplikasi authenticator.</p>
<form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="code">
<label id="lb">Kode authenticator</label><input name="code" id="cd" inputmode="numeric" autocomplete="one-time-code" required autofocus>
<label class="ck"><input type="checkbox" name="rec" value="1" onchange="lb.textContent=this.checked?'Kode pemulihan (xxxxx-xxxxx)':'Kode authenticator';cd.inputMode=this.checked?'text':'numeric'">Pakai kode pemulihan</label>
<div class="btns"><button>Verifikasi</button></div></form>
<form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="cancel"><button class="btn">← Kembali</button></form>
<?php endif;?></div></body></html>
