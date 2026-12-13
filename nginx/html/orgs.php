<?php require 'inc.php';$me=need_perm('menu.orgs');$W=can('orgs.write');
/* akun global (role dengan akses semua organisasi, mis. admin) tidak terikat organisasi: tidak dihitung sebagai isi organisasi */
$GL="EXISTS(SELECT 1 FROM role_perms rp WHERE rp.role_id=users.role_id AND rp.perm IN('*','scope.all_orgs'))";
if($_SERVER['REQUEST_METHOD']==='POST'){chk();if(!$W){flash('Anda tidak punya izin',false);go('/orgs.php');}
 $id=(int)($_POST['id']??0);$n=trim($_POST['name']??'');
 if(($_POST['do']??'')==='del'){
  if(!q("SELECT 1 FROM orgs WHERE id=?",[$id])->fetch())flash('Data tidak ditemukan',false);
  elseif($id===oid())flash('Organisasi yang sedang aktif tidak bisa dihapus',false);
  elseif(q("SELECT (SELECT COUNT(*) FROM users WHERE org_id=? AND NOT $GL)+(SELECT COUNT(*) FROM ips WHERE org_id=?)+(SELECT COUNT(*) FROM subnets WHERE org_id=?)",[$id,$id,$id])->fetchColumn()>0)flash('Organisasi masih berisi user / data. Kosongkan dulu.',false);
  else{$o=q("SELECT name FROM orgs WHERE id=?",[$id])->fetch();q("UPDATE users SET org_id=? WHERE org_id=? AND $GL",[oid(),$id]);q("DELETE FROM orgs WHERE id=?",[$id]);q("DELETE FROM settings WHERE k LIKE ?",["$id:%"]);hist($me['id'],$me['username'],'ORG','Hapus '.$o['name']);flash('Organisasi dihapus');}}
 elseif($n===''||mb_strlen($n)>80)flash('Nama organisasi wajib (maks 80 karakter)',false);
 elseif(q("SELECT 1 FROM orgs WHERE name=? AND id<>?",[$n,$id])->fetch())flash('Nama sudah dipakai',false);
 elseif($id){q("UPDATE orgs SET name=? WHERE id=?",[$n,$id]);hist($me['id'],$me['username'],'ORG','Ubah nama: '.$n);flash('Tersimpan');}
 else{q("INSERT INTO orgs(name) VALUES(?)",[$n]);hist($me['id'],$me['username'],'ORG','Tambah '.$n);flash('Organisasi ditambahkan');}
 go('/orgs.php');}
$rows=q("SELECT o.*,(SELECT COUNT(*) FROM users WHERE org_id=o.id AND NOT $GL) uc,(SELECT COUNT(*) FROM subnets WHERE org_id=o.id) sc,(SELECT COUNT(*) FROM ips WHERE org_id=o.id) ic FROM orgs o ORDER BY o.name")->fetchAll();
head('Organization');?>
<div class="row" style="justify-content:space-between"><div><h2>Organization</h2><p class="mut">Tiap organisasi punya data IP, subnet, user, dan pengaturan sendiri.</p></div><?php if($W):?><button onclick="om()">＋ Tambah</button><?php endif;?></div>
<div class="card"><table><thead><tr><th>ID</th><th>Nama</th><th>User <small class="mut">(tanpa akun global)</small></th><th>Subnet</th><th>Address</th><th>Dibuat</th><th></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><?=$r['id']?></td><td><?=h($r['name'])?> <?=$r['id']==oid()?'<span class="pill v">aktif</span>':''?></td><td><?=$r['uc']?></td><td><?=$r['sc']?></td><td><?=number_format($r['ic'])?></td><td class="nw"><?=h($r['created_at'])?></td>
<td class="act"><?php if($W):?><button class="btn" onclick='om(<?=json_encode(["id"=>$r["id"],"n"=>$r["name"]],JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>Edit</button><form method="post" onsubmit="return confirm('Hapus organisasi ini?')"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="id" value="<?=$r['id']?>"><input type="hidden" name="do" value="del"><button class="danger">Hapus</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div>
<dialog id="dm"><form method="post"><h3 id="dt">Tambah Organisasi</h3><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="id" id="fid" value="0"><label>Nama</label><input name="name" id="fn" maxlength="80" required autocomplete="off">
<div class="row" style="margin-top:18px;justify-content:flex-end"><button type="button" class="btn" onclick="dm.close()">Batal</button><button>Simpan</button></div></form></dialog>
<script>const dm=document.getElementById('dm');function om(d){const e=!!d;d=d||{id:0,n:''};dt.textContent=e?'Edit Organisasi':'Tambah Organisasi';fid.value=d.id;fn.value=d.n;dm.showModal()}dm.onclick=e=>{if(e.target===dm)dm.close()}</script><?php foot();
