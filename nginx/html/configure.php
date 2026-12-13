<?php require 'inc.php';$me=need_perm('menu.configure');$W=can('configure.write');
if($_SERVER['REQUEST_METHOD']==='POST'){chk();
 if(!$W)flash('Anda tidak punya izin untuk aksi ini',false);
 elseif(($_POST['do']??'')==='net'){$t=max(1,min(5,(int)($_POST['to']??1)));cfg_set('ping_timeout',(string)$t);hist($me['id'],$me['username'],'CONFIG',"Ping timeout = {$t}s");flash('Konfigurasi sync tersimpan');}
 go('/configure.php');}
$to=(int)cfg('ping_timeout','1');
head('Configure');?>
<h2>🔧 Configure</h2><p class="mut">Pengaturan Manage IP untuk organisasi <b><?=h(org_name())?></b>.</p>
<div class="card" style="max-width:560px"><h3>⟳ Sync (ping)</h3><form method="post"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="net">
<label>Timeout ping per IP (detik, 1–5)</label><input type="number" name="to" min="1" max="5" value="<?=$to?>" <?=$W?'':'disabled'?>><small class="mut">Sync memakai ICMP ping dari container PHP. Hanya alamat yang dapat dijangkau dari server ini yang bisa terdeteksi online.</small>
<?php if($W):?><div class="btns"><button>💾 Simpan</button></div><?php endif;?></form></div><?php foot();
