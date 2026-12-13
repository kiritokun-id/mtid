<?php require 'inc.php';$me=need_perm('menu.config');$CW=can('config.write');
if($_SERVER['REQUEST_METHOD']==='POST'){chk();$do=$_POST['do']??'';
 if(!$CW){flash('Anda tidak punya izin untuk aksi ini',false);go('/config.php');}
 if($do==='rot'){$lg=(int)($_POST['log']??0);$pw=(int)($_POST['pw']??0);
  if(($lg!==0&&($lg<7||$lg>3650))||($pw!==0&&($pw<7||$pw>365)))flash('Rotasi log: 0 atau 7–3650 hari · rotasi password: 0 atau 7–365 hari',false);
  else{cfg_set('log_keep_days',(string)$lg);cfg_set('pw_rotate_days',(string)$pw);hist($me['id'],$me['username'],'CONFIG',"Rotasi log = ".($lg?"$lg hari":'nonaktif').", rotasi password = ".($pw?"$pw hari":'nonaktif'));flash('Konfigurasi rotasi tersimpan');}}
 elseif($do==='rotnow'){$n=log_rotate(oid());flash($n?"$n baris log dihapus":'Tidak ada log yang melewati masa simpan (atau rotasi log nonaktif)');}
 go('/config.php');}
$lg=(int)cfg('log_keep_days','0');$pw=(int)cfg('pw_rotate_days','0');
head('Setting');?>
<h2>☁ Setting</h2><p class="mut">Pengaturan untuk organisasi <b><?=h(org_name())?></b> (disimpan di database).</p>
<div class="grid sg"><div class="card"><h3>♻ Rotasi</h3><form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="rot">
<label>Log rotate — simpan audit log selama (hari, 0 = tanpa batas)</label><input type="number" name="log" min="0" max="3650" value="<?=$lg?>" <?=$CW?'':'disabled'?>><small class="mut">Log lebih lama dihapus otomatis sekali per hari. Minimal 7 hari.</small>
<label>Password rotation — password kedaluwarsa setelah (hari, 0 = tidak pernah)</label><input type="number" name="pw" min="0" max="365" value="<?=$pw?>" <?=$CW?'':'disabled'?>><small class="mut">User wajib mengganti password saat login berikutnya setelah masa berlaku habis.</small>
<?php if($CW):?><div class="btns"><button>💾 Simpan</button></div><?php endif;?></form>
<?php if($CW&&$lg):?><form method="post" onsubmit="return confirm('Hapus log yang melewati masa simpan sekarang?')"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="rotnow"><button class="btn">♻ Jalankan rotasi log sekarang</button></form><?php endif;?></div></div><?php foot();
