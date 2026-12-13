<?php require 'inc.php';$me=need_perm('menu.roles');$W=can('roles.write');$ALL=perm_all();
function others($perm,$rid){return (int)q("SELECT COUNT(*) FROM role_perms WHERE role_id<>? AND perm IN('*',?)",[$rid,$perm])->fetchColumn();}
function had($rid,$perm){return (bool)q("SELECT 1 FROM role_perms WHERE role_id=? AND perm IN('*',?)",[$rid,$perm])->fetch();}
if($_SERVER['REQUEST_METHOD']==='POST'){chk();if(!$W){flash('Anda tidak punya izin',false);go('/roles.php');}
 $do=$_POST['do']??'';$id=(int)($_POST['id']??0);$R=$id?q("SELECT * FROM roles WHERE id=?",[$id])->fetch():null;$to='/roles.php'.($id?"?id=$id":'');
 if($do==='add'){$name=preg_replace('/[^a-z0-9_]/','',strtolower(trim($_POST['name']??'')));$label=mb_substr(trim($_POST['label']??''),0,80)?:$name;
  if(strlen($name)<2||strlen($name)>30)flash('Nama role 2–30 karakter (huruf kecil, angka, _)',false);
  elseif(q("SELECT 1 FROM roles WHERE name=?",[$name])->fetch())flash('Nama role sudah ada',false);
  else{q("INSERT INTO roles(name,label) VALUES(?,?)",[$name,$label]);$nid=(int)$GLOBALS['db']->lastInsertId();
   q("INSERT INTO role_perms(role_id,perm) SELECT ?,perm FROM role_perms WHERE role_id=(SELECT id FROM roles WHERE name='user')",[$nid]);
   hist($me['id'],$me['username'],'ROLE_SAVE','Buat role '.$name);flash("Role $name dibuat (izin awal = user)");$to="/roles.php?id=$nid";}}
 elseif(!$R)flash('Role tidak ditemukan',false);
 elseif($do==='save'){
  if($R['name']==='admin')flash('Role admin tidak dapat diedit',false);
  else{$new=array_values(array_intersect((array)($_POST['perms']??[]),$ALL));
   /* tidak boleh memberi / mencabut izin yang tidak Anda miliki */
   $new=array_merge(array_filter($new,'can'),array_filter(role_perms_of($id),function($p){return !can($p);}));
   foreach(MENU as $m)if($m[4]&&in_array($m[4],$new,true)&&!in_array($m[3],$new,true))$new[]=$m[3];
   /* pengaman: jangan sampai tidak ada lagi yang bisa mengelola role */
   $lock='';foreach(['menu.roles','roles.write'] as $g)if(had($id,$g)&&!in_array($g,$new,true)&&!others($g,$id))$lock=$g;
   if($lock)flash("Tidak boleh mencabut $lock dari role terakhir yang memilikinya",false);
   else{q("UPDATE roles SET label=? WHERE id=?",[mb_substr(trim($_POST['label']??''),0,80)?:$R['name'],$id]);q("DELETE FROM role_perms WHERE role_id=?",[$id]);foreach(array_unique($new) as $p)q("INSERT INTO role_perms(role_id,perm) VALUES(?,?)",[$id,$p]);
    hist($me['id'],$me['username'],'ROLE_SAVE',"Simpan izin role {$R['name']} (".count($new).' izin)');flash('Izin role tersimpan — berlaku pada request berikutnya');}}}
 elseif($do==='del'){
  if($R['is_system'])flash('Role bawaan tidak bisa dihapus',false);
  elseif(q("SELECT COUNT(*) FROM users WHERE role_id=?",[$id])->fetchColumn()>0)flash('Role masih dipakai user',false);
  elseif((had($id,'menu.roles')&&!others('menu.roles',$id))||(had($id,'roles.write')&&!others('roles.write',$id)))flash('Role ini adalah satu-satunya pengelola role',false);
  else{q("DELETE FROM roles WHERE id=?",[$id]);hist($me['id'],$me['username'],'ROLE_DEL','Hapus role '.$R['name']);flash('Role dihapus');$to='/roles.php';}}
 go($to);}
$rs=q("SELECT r.*,(SELECT COUNT(*) FROM users WHERE role_id=r.id) uc FROM roles r ORDER BY r.id")->fetchAll();
$sid=(int)($_GET['id']??$rs[0]['id']);$sel=null;foreach($rs as $r)if($r['id']==$sid)$sel=$r;if(!$sel)$sel=$rs[0];
$has=role_perms_of($sel['id']);$adm=$sel['name']==='admin';$ro=$adm||!$W;
$chk=function($p)use($has,$adm,$ro){return in_array($p,$has,true)||$adm?'checked':'';};
head('Roles');?>
<div class="row" style="justify-content:space-between"><div><h2>🛡️ Roles</h2><p class="mut">Atur menu dan aksi yang boleh diakses tiap role. Server selalu memeriksa izin di setiap halaman.</p></div><?php if($W):?><button onclick="dn.showModal()">＋ Tambah Role</button><?php endif;?></div>
<div class="split"><div class="card"><?php foreach($rs as $r)echo '<a class="rc'.($r['id']==$sel['id']?' on':'').'" href="/roles.php?id='.$r['id'].'"><b>'.h($r['name']).'</b> '.($r['is_system']?'<span class="tag">system</span>':'').'<br><small>'.h($r['label']).' · '.$r['uc'].' user</small></a>';?></div>
<form method="post" class="card" id="pf"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="id" value="<?=$sel['id']?>"><input type="hidden" name="do" value="save">
<h3>Izin role: <?=h($sel['name'])?></h3><?php if($adm):?><p class="mut">Role admin memiliki semua izin dan terkunci.</p><?php endif;?>
<label>Label</label><input name="label" value="<?=h($sel['label'])?>" maxlength="80" <?=$ro?'disabled':''?>>
<table class="mx"><thead><tr><th>Menu</th><th>👁 Lihat</th><th>✍ Ubah</th></tr></thead><tbody>
<?php foreach(MENU as $m):?><tr><td><?=$m[1].' '.$m[2]?></td><td data-label="👁 Lihat"><input type="checkbox" name="perms[]" value="<?=$m[3]?>" class="v" <?=$chk($m[3])?> <?=$ro?'disabled':''?>></td><td data-label="✍ Ubah"><?=$m[4]?'<input type="checkbox" name="perms[]" value="'.$m[4].'" class="w" '.$chk($m[4]).' '.($ro?'disabled':'').'>':'<span class="mut">—</span>'?></td></tr><?php endforeach;?></tbody></table>
<h3 style="margin-top:22px">Izin tambahan</h3><?php foreach(EXTRA as $k=>$l)echo '<label class="ck"><input type="checkbox" name="perms[]" value="'.$k.'" '.$chk($k).' '.($ro?'disabled':'').'>'.h($l).'</label>';?>
<?php if(!$ro):?><div class="btns"><button>💾 Simpan</button></div><?php endif;?></form></div>
<?php if($W&&!$sel['is_system']):?><form method="post" onsubmit="return confirm('Hapus role ini?')"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="id" value="<?=$sel['id']?>"><input type="hidden" name="do" value="del"><button class="danger">Hapus role <?=h($sel['name'])?></button></form><?php endif;?>
<?php if($W):?><dialog id="dn"><form method="post"><h3>Tambah Role</h3><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="add"><label>Nama (huruf kecil, angka, _)</label><input name="name" required maxlength="30" autocomplete="off"><label>Label</label><input name="label" maxlength="80" autocomplete="off"><small class="mut">Izin awal sama dengan role <code>user</code>; ubah setelah dibuat.</small>
<div class="row" style="margin-top:18px;justify-content:flex-end"><button type="button" class="btn" onclick="dn.close()">Batal</button><button>Buat</button></div></form></dialog><?php endif;?>
<script>document.querySelectorAll('.w').forEach(w=>w.onchange=()=>{if(w.checked)w.closest('tr').querySelector('.v').checked=true});document.querySelectorAll('.v').forEach(v=>v.onchange=()=>{const w=v.closest('tr').querySelector('.w');if(!v.checked&&w)w.checked=false});const dn=document.getElementById('dn');if(dn)dn.onclick=e=>{if(e.target===dn)dn.close()}</script><?php foot();
