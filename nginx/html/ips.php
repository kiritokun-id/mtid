<?php require 'inc.php';$me=need_perm('menu.ips');$W=can('ips.write');$S=$W||can('ips.sync');$O=oid();
function jx($a,$c=200){http_response_code($c);header('Content-Type: application/json');echo json_encode($a);exit;}
/* ?s tidak ada = daftar subnet; ?s=ID = isi subnet; ?s=0 = IP manual (tanpa subnet) */
$sid=isset($_GET['s'])?(int)$_GET['s']:null;$sub=null;
if($sid){$sub=q("SELECT * FROM subnets WHERE id=? AND org_id=?",[$sid,$O])->fetch();if(!$sub){flash('Subnet tidak ditemukan',false);go('/ips.php');}}
if(isset($_GET['data'])){header('Content-Type: application/json');
 echo json_encode(q("SELECT id,ip,kind,status,note,IFNULL(DATE_FORMAT(last_check,'%d-%m-%Y %H:%i'),'') lc FROM ips WHERE org_id=? AND IFNULL(subnet_id,0)=? ORDER BY id",[$O,(int)$sid])->fetchAll(PDO::FETCH_NUM));exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){chk();$do=$_POST['do']??'';$cs=(int)($_POST['s']??0);
 $cn=$cs?q("SELECT cidr FROM subnets WHERE id=? AND org_id=?",[$cs,$O])->fetchColumn():null;
 $back=in_array($do,['subnet','delsubnet'],true)?'/ips.php':'/ips.php?s='.$cs;
 if($cs&&!$cn){if(in_array($do,['note','sync','synclog'],true))jx(['e'=>'Subnet tidak ditemukan'],404);flash('Subnet tidak ditemukan',false);go('/ips.php');}
 /* --- AJAX (JSON) --- */
 if($do==='note'){if(!$W)jx(['e'=>'Tidak diizinkan'],403);$id=(int)($_POST['id']??0);$n=mb_substr(trim($_POST['note']??''),0,150);
  $r=q("SELECT ip FROM ips WHERE id=? AND org_id=?",[$id,$O])->fetch();if(!$r)jx(['e'=>'Tidak ditemukan'],404);
  q("UPDATE ips SET note=? WHERE id=? AND org_id=?",[$n,$id,$O]);hist($me['id'],$me['username'],'IP_NOTE',$r['ip'].' | '.$n);jx(['ok'=>1,'n'=>$n]);}
 if($do==='sync'){if(!$S)jx(['e'=>'Tidak diizinkan'],403);$ids=array_slice(array_unique(array_filter(array_map('intval',explode(',',$_POST['ids']??'')))),0,128);
  if(!$ids)jx(['res'=>new stdClass]);$in=implode(',',array_fill(0,count($ids),'?'));$list=[];
  /* hanya IP milik subnet yang sedang dibuka */
  foreach(q("SELECT id,ip FROM ips WHERE org_id=? AND IFNULL(subnet_id,0)=? AND kind='host' AND id IN($in)",array_merge([$O,$cs],$ids))->fetchAll() as $r)$list[$r['id']]=$r['ip'];
  $res=ping_many($list,(int)cfg('ping_timeout','1'));
  foreach($res as $id=>$s)q("UPDATE ips SET status=?,last_check=NOW() WHERE id=? AND org_id=?",[$s,$id,$O]);
  jx(['res'=>$res?:new stdClass,'t'=>date('d-m-Y H:i')]);}
 if($do==='synclog'){if(!$S)jx(['e'=>'x'],403);hist($me['id'],$me['username'],'SYNC',sprintf('Sync %s: %d IP, %d online, %d offline',$cn?:'Manual',(int)$_POST['n'],(int)$_POST['on'],(int)$_POST['off']));jx(['ok'=>1]);}
 /* --- aksi tulis (PRG) --- */
 if(!$W){flash('Anda tidak punya izin mengubah data',false);go($back);}
 if($do==='subnet'){$r=cidr_expand($_POST['cidr']??'',$err);
  if(!$r)flash($err,false);
  elseif(q("SELECT 1 FROM subnets WHERE org_id=? AND cidr=?",[$O,$r['cidr']])->fetch())flash($r['cidr'].' sudah ada',false);
  else{$db->beginTransaction();q("INSERT INTO subnets(org_id,cidr,version,note,created_by) VALUES(?,?,?,?,?)",[$O,$r['cidr'],$r['ver'],mb_substr(trim($_POST['note']??''),0,100),$me['username']]);$nid=(int)$db->lastInsertId();$ins=0;
   foreach(array_chunk($r['list'],400) as $ch){$p=[];foreach($ch as $x)array_push($p,$O,$nid,$x[0],$r['ver'],$x[1]);
    $ins+=q("INSERT IGNORE INTO ips(org_id,subnet_id,ip,version,kind) VALUES ".implode(',',array_fill(0,count($ch),'(?,?,?,?,?)')),$p)->rowCount();}
   $db->commit();$sk=count($r['list'])-$ins;hist($me['id'],$me['username'],'SUBNET_ADD',"Tambah {$r['cidr']} | $ins alamat".($sk?", $sk dilewati (sudah ada)":''));flash("Subnet {$r['cidr']} dibuat: $ins alamat".($sk?" ($sk sudah ada, dilewati)":''));}}
 elseif($do==='delsubnet'){$r=q("SELECT cidr FROM subnets WHERE id=? AND org_id=?",[$cs,$O])->fetch();
  if($r){q("DELETE FROM ips WHERE subnet_id=? AND org_id=?",[$cs,$O]);q("DELETE FROM subnets WHERE id=? AND org_id=?",[$cs,$O]);hist($me['id'],$me['username'],'SUBNET_DEL','Hapus '.$r['cidr']);flash('Subnet '.$r['cidr'].' dihapus beserta alamatnya');}else flash('Data tidak ditemukan',false);}
 elseif($do==='ip'){$id=(int)($_POST['id']??0);$ip=ip_canon($_POST['ip']??'');$n=mb_substr(trim($_POST['note']??''),0,150);
  if($id&&!q("SELECT 1 FROM ips WHERE id=? AND org_id=? AND IFNULL(subnet_id,0)=?",[$id,$O,$cs])->fetch())flash('Data tidak ditemukan',false);
  elseif($ip===false)flash('IP tidak valid (IPv4 atau IPv6)',false);
  elseif($cn&&!ip_in_cidr($ip,$cn))flash("$ip di luar subnet $cn",false);
  elseif(q("SELECT 1 FROM ips WHERE org_id=? AND ip=? AND id<>?",[$O,$ip,$id])->fetch())flash("$ip sudah ada",false);
  elseif($id){q("UPDATE ips SET status=IF(ip=?,status,'unknown'),last_check=IF(ip=?,last_check,NULL),ip=?,version=?,note=? WHERE id=? AND org_id=?",[$ip,$ip,$ip,ip_ver($ip),$n,$id,$O]);hist($me['id'],$me['username'],'IP_EDIT',"Ubah $ip | $n");flash("Tersimpan: $ip");}
  else{q("INSERT INTO ips(org_id,subnet_id,ip,version,note) VALUES(?,?,?,?,?)",[$O,$cs?:null,$ip,ip_ver($ip),$n]);hist($me['id'],$me['username'],'IP_ADD',"Tambah $ip | $n");flash("Ditambahkan: $ip");}}
 elseif($do==='del'){$id=(int)($_POST['id']??0);$r=q("SELECT ip FROM ips WHERE id=? AND org_id=? AND IFNULL(subnet_id,0)=?",[$id,$O,$cs])->fetch();
  if($r){q("DELETE FROM ips WHERE id=? AND org_id=?",[$id,$O]);hist($me['id'],$me['username'],'IP_DEL','Hapus '.$r['ip']);flash('Dihapus: '.$r['ip']);}else flash('Data tidak ditemukan',false);}
 elseif($do==='import'){$sep=['comma'=>',','semi'=>';','tab'=>"\t",'pipe'=>'|'][$_POST['sep']??'']??',';$mk=!empty($_POST['mk']);
  $lines=preg_split('/\r\n|\r|\n/',(string)($_POST['data']??''));
  if(count($lines)>5000){flash('Maksimal 5000 baris per import',false);go($back);}
  $up=$nw=$bad=0;$bl=[];$sel=$db->prepare("SELECT id,IFNULL(subnet_id,0) s FROM ips WHERE org_id=? AND ip=?");
  foreach($lines as $i=>$ln){$ln=trim($ln);if($ln===''||$ln[0]==='#')continue;$p=array_map('trim',explode($sep,$ln,3));$ip=ip_canon($p[0]);
   if($ip===false||($cn&&!ip_in_cidr($ip,$cn))){$bad++;if(count($bl)<5)$bl[]=$i+1;continue;}
   $has=isset($p[1]);$note=$has?mb_substr($p[1],0,150):'';$st=strtolower($p[2]??'');if(!in_array($st,['online','offline','unknown'],true))$st='';
   $sel->execute([$O,$ip]);$ex=$sel->fetch();
   if($ex&&(int)$ex['s']!==$cs){$bad++;if(count($bl)<5)$bl[]=$i+1;continue;}
   if($ex){if($has){$sets=['note=?'];$pr=[$note];if($st){$sets[]='status=?';$sets[]='last_check=NOW()';$pr[]=$st;}$pr[]=$ex['id'];$pr[]=$O;q("UPDATE ips SET ".implode(',',$sets)." WHERE id=? AND org_id=?",$pr);$up++;}}
   elseif($mk){q("INSERT INTO ips(org_id,subnet_id,ip,version,note,status,last_check) VALUES(?,?,?,?,?,?,?)",[$O,$cs?:null,$ip,ip_ver($ip),$note,$st?:'unknown',$st?date('Y-m-d H:i:s'):null]);$nw++;}}
  hist($me['id'],$me['username'],'IMPORT',($cn?:'Manual')." | $up diperbarui, $nw baru, $bad dilewati");
  flash("Import selesai: $up diperbarui, $nw baru, $bad baris tidak valid / di luar subnet".($bl?' (baris '.implode(', ',$bl).')':''),$bad===0);}
 go($back);}

/* ===================== TAMPILAN 1: daftar subnet ===================== */
if($sid===null){
 $st="COUNT(i.id) tot,SUM(i.kind='host') hs,SUM(i.kind='host' AND i.status='online') a,SUM(i.kind='host' AND i.status='offline') d,SUM(i.kind='host' AND (i.status='online' OR i.note<>'')) used";
 $subs=q("SELECT s.id,s.cidr,s.note,s.version,$st FROM subnets s LEFT JOIN ips i ON i.subnet_id=s.id WHERE s.org_id=? GROUP BY s.id ORDER BY s.id",[$O])->fetchAll();
 $man=q("SELECT 0 id,'Manual (tanpa subnet)' cidr,'IP yang ditambahkan manual' note,0 version,$st FROM ips i WHERE i.org_id=? AND i.subnet_id IS NULL",[$O])->fetch();
 $all=array_merge([$man],$subs);
 head('Manage IP');?>
<div class="row" style="justify-content:space-between"><div><h2>Manage IP</h2><p class="mut">Pilih subnet untuk melihat dan mengelola IP di dalamnya · <span id="cnt"><?=count($all)?></span> / <?=count($all)?> ditampilkan</p></div><?php if($W):?><button onclick="osn()">＋ Tambah Subnet</button><?php endif;?></div>
<div class="card"><table id="ut" class="tbl" style="min-width:1000px"><colgroup><col style="width:56px"><col style="width:250px"><col><col style="width:100px"><col style="width:90px"><col style="width:90px"><col style="width:100px"><col style="width:200px"></colgroup>
<thead><tr><th>ID</th><th>Subnet</th><th>Keterangan</th><th>Address</th><th>Aktif</th><th>Down</th><th>Usage</th><th></th></tr>
<tr class="fr"><th></th><th><input data-i="1" placeholder="🔍 cari subnet"></th><th><input data-i="2" placeholder="🔍 cari keterangan"></th><th></th><th></th><th></th><th></th><th></th></tr></thead><tbody>
<?php foreach($all as $r):$hs=(int)$r['hs'];$m=$r['id']==0;if($m&&!(int)$r['tot']&&!$W&&false)continue;?>
<tr><td><?=$m?'—':$r['id']?></td><td class="nw"><a href="/ips.php?s=<?=$r['id']?>"><code><?=h($r['cidr'])?></code></a></td><td><?=h($r['note']?:'-')?></td><td><?=number_format($hs)?></td><td><span class="pill okp"><?=(int)$r['a']?></span></td><td><span class="pill off2"><?=(int)$r['d']?></span></td><td><?=$hs?round($r['used']*100/$hs,1).'%':'-'?></td>
<td class="act"><a class="btn" href="/ips.php?s=<?=$r['id']?>">Buka ›</a><?php if($W&&!$m):?><form method="post" onsubmit="return confirm('Hapus subnet <?=h($r['cidr'])?> beserta <?=(int)$r['tot']?> alamatnya?')"><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="delsubnet"><input type="hidden" name="s" value="<?=$r['id']?>"><button class="danger">Hapus</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($W):?><dialog id="ds"><form method="post"><h3>Tambah Subnet</h3><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="subnet">
<label>Subnet (CIDR)</label><input name="cidr" required autocomplete="off" placeholder="192.168.1.0/24 atau 2001:db8::/120"><small class="mut">IPv4 /16–/32 · IPv6 /112–/128. Untuk IPv4, alamat network & broadcast dibuat otomatis, host 1–N mengikuti prefix.</small>
<label>Keterangan subnet</label><input name="note" maxlength="100" autocomplete="off" placeholder="mis. VLAN Server">
<div class="row" style="margin-top:18px;justify-content:flex-end"><button type="button" class="btn" onclick="ds.close()">Batal</button><button>Buat</button></div></form></dialog>
<script>const ds=document.getElementById('ds');function osn(){ds.showModal()}ds.onclick=e=>{if(e.target===ds)ds.close()}</script><?php endif;?>
<script>tf('ut','cnt')</script><?php foot();exit;}

/* ===================== TAMPILAN 2: isi satu subnet ===================== */
$title=$sub?$sub['cidr']:'Manual (tanpa subnet)';
head('Manage IP · '.$title);?>
<p><a href="/ips.php">← Semua subnet</a></p>
<div class="row" style="justify-content:space-between"><div><h2><code><?=h($title)?></code></h2><p class="mut"><?=h($sub?($sub['note']?:'Tanpa keterangan'):'IP yang ditambahkan manual')?> · <span id="cnt">0</span> / <span id="tot">0</span> ditampilkan · <span id="sts"></span></p></div>
<div class="row"><?php if($W):?><button onclick="oi()">＋ IP</button><button onclick="oim()">⇪ Import</button><?php endif;if($S):?><button onclick="sync()">⟳ Sync subnet ini</button><?php endif;?></div></div>
<div id="sp" class="card" hidden><b id="spt">Sync…</b><div class="pb" style="margin-top:8px"><span id="spb"></span></div></div>
<div class="card"><table id="it" class="tbl"><colgroup><col style="width:70px"><col style="width:270px"><col style="width:105px"><col style="width:120px"><col><col style="width:150px"><col style="width:<?=$W?170:20?>px"></colgroup>
<thead><tr><th>ID</th><th>IP</th><th>Jenis</th><th>Status</th><th>Keterangan</th><th>Cek terakhir</th><th></th></tr>
<tr class="fr"><th></th><th><input id="fi" placeholder="🔍 cari IP"></th><th><select id="fk"><option value="">Semua</option><option value="host">host</option><option value="network">network</option><option value="broadcast">broadcast</option></select></th>
<th><select id="ft"><option value="">Semua</option><option value="online">Online</option><option value="offline">Offline</option><option value="unknown">Belum dicek</option></select></th><th><input id="fn" placeholder="🔍 cari keterangan"></th><th></th><th></th></tr></thead>
<tbody id="tb"><tr><td colspan="7" class="mut">Memuat…</td></tr></tbody></table><div class="pager"><small class="mut" id="pin"></small><span id="pgs"></span></div></div>
<?php if($W):?>
<dialog id="di"><form method="post"><h3 id="dit">Tambah IP</h3><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="ip"><input type="hidden" name="s" value="<?=(int)$sid?>"><input type="hidden" name="id" id="iid" value="0">
<label>Alamat IP (IPv4 / IPv6)</label><input name="ip" id="iip" required autocomplete="off" placeholder="contoh 10.0.0.5 atau 2001:db8::5"><?php if($sub):?><small class="mut">Harus berada di dalam <?=h($sub['cidr'])?></small><?php endif;?><label>Keterangan</label><input name="note" id="inn" maxlength="150" autocomplete="off" placeholder="mis. Server DB">
<div class="row" style="margin-top:18px;justify-content:flex-end"><button type="button" class="btn" onclick="di.close()">Batal</button><button>Simpan</button></div></form></dialog>
<dialog id="dm" style="width:min(640px,94vw)"><form method="post"><h3>Import / Update Massal</h3><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="import"><input type="hidden" name="s" value="<?=(int)$sid?>">
<label>Pemisah kolom</label><select name="sep"><option value="comma">Koma ( , )</option><option value="semi">Titik koma ( ; )</option><option value="tab">Tab</option><option value="pipe">Pipa ( | )</option></select>
<label>Data — satu baris per IP: <code>IP</code> pemisah <code>keterangan</code> [pemisah <code>online|offline</code>]</label><textarea name="data" placeholder="10.0.0.5,Server DB&#10;10.0.0.6,Web 1,online"></textarea>
<label class="ck"><input type="checkbox" name="mk" value="1" checked>Buat IP baru bila belum ada (jika tidak, hanya memperbarui yang sudah ada)</label>
<small class="mut">Hanya IP di dalam <?=h($title)?> yang diproses; lainnya dilewati. Baris kosong atau diawali # diabaikan. Maks 5000 baris.</small>
<div class="row" style="margin-top:18px;justify-content:flex-end"><button type="button" class="btn" onclick="dm.close()">Batal</button><button>Proses</button></div></form></dialog>
<form method="post" id="df" hidden><input type="hidden" name="t" value="<?=csrf()?>"><input type="hidden" name="do" value="del"><input type="hidden" name="s" value="<?=(int)$sid?>"><input type="hidden" name="id" id="did"></form>
<?php endif;?>
<script>
const T=<?=json_encode(csrf())?>,SID=<?=(int)$sid?>,W=<?=$W?'true':'false'?>;
const $=s=>document.querySelector(s),esc=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const per=20;let D=[],ix=new Map(),m=[],p=1;
const di=$('#di'),dm=$('#dm');[di,dm].forEach(d=>d&&(d.onclick=e=>{if(e.target===d)d.close()}));
function oim(){dm.showModal()}
function oi(r){const e=!!r;$('#dit').textContent=e?'Edit IP':'Tambah IP';$('#iid').value=e?r[0]:0;$('#iip').value=e?r[1]:'';$('#inn').value=e?r[4]:'';di.showModal()}
function oe(id){oi(ix.get(id))}function dl(id){const r=ix.get(id);if(confirm('Hapus '+r[1]+'?')){$('#did').value=id;$('#df').submit()}}
function ap(){const a=$('#fi').value.toLowerCase().trim(),k=$('#fk').value,t=$('#ft').value,n=$('#fn').value.toLowerCase().trim();
 m=D.filter(r=>r[1].toLowerCase().includes(a)&&(!k||r[2]===k)&&(!t||r[3]===t)&&r[4].toLowerCase().includes(n));p=1;rd()}
const ST={online:['okp','Online'],offline:['off2','Offline'],unknown:['v','Belum dicek']};
function row(r){const s=ST[r[3]];return `<tr><td data-label="ID">${r[0]}</td><td class="nw" data-label="IP"><code>${esc(r[1])}</code></td><td data-label="Jenis"><span class="tag">${r[2]}</span></td><td data-label="Status"><span class="pill ${s[0]}">${s[1]}</span></td>
<td data-label="Keterangan">${W?`<input class="ni" value="${esc(r[4])}" maxlength="150" data-id="${r[0]}" placeholder="keterangan…">`:esc(r[4]||'-')}</td><td class="nw" data-label="Cek terakhir">${esc(r[5]||'-')}</td>
<td class="act">${W?`<button class="btn" onclick="oe(${r[0]})">Edit</button><button class="danger" onclick="dl(${r[0]})">Hapus</button>`:''}</td></tr>`}
function bt(t,n,on){const a=document.createElement('a');a.href='#';a.className='pg'+(on?' on':'');a.textContent=t;a.onclick=e=>{e.preventDefault();p=n;rd()};$('#pgs').appendChild(a)}
function rd(){const n=Math.max(1,Math.ceil(m.length/per));p=Math.min(Math.max(p,1),n);
 $('#tb').innerHTML=m.slice((p-1)*per,p*per).map(row).join('')||'<tr><td colspan="7" class="mut">Tidak ada data</td></tr>';
 $('#cnt').textContent=m.length;$('#tot').textContent=D.length;$('#pin').textContent=`hal ${p}/${n}`;const g=$('#pgs');g.innerHTML='';
 const h=D.filter(r=>r[2]==='host');$('#sts').textContent=`host ${h.length} · online ${h.filter(r=>r[3]==='online').length} · down ${h.filter(r=>r[3]==='offline').length}`;
 if(p>1){bt('«',1);bt('‹',p-1)}for(let i=Math.max(1,p-2);i<=Math.min(n,p+2);i++)bt(i,i,i===p);if(p<n){bt('›',p+1);bt('»',n)}}
['#fi','#fn'].forEach(s=>$(s).oninput=ap);['#fk','#ft'].forEach(s=>$(s).onchange=ap);
$('#tb').addEventListener('change',async e=>{const i=e.target;if(!i.classList.contains('ni'))return;
 const fd=new FormData();fd.append('t',T);fd.append('do','note');fd.append('s',SID);fd.append('id',i.dataset.id);fd.append('note',i.value);
 try{const j=await(await fetch('/ips.php',{method:'POST',body:fd})).json();if(j.ok){ix.get(+i.dataset.id)[4]=j.n;i.value=j.n;i.classList.add('sv');setTimeout(()=>i.classList.remove('sv'),900)}else alert(j.e||'Gagal menyimpan')}catch(x){alert('Gagal menyimpan')}});
async function sync(){const ids=m.filter(r=>r[2]==='host').map(r=>+r[0]);if(!ids.length){alert('Tidak ada IP host pada filter saat ini');return}
 if(!confirm(`Sync ${ids.length} IP host di subnet ini (sesuai filter)?`))return;
 $('#sp').hidden=false;let on=0,off=0,done=0;
 try{for(let i=0;i<ids.length;i+=64){const fd=new FormData();fd.append('t',T);fd.append('do','sync');fd.append('s',SID);fd.append('ids',ids.slice(i,i+64).join(','));
  const j=await(await fetch('/ips.php',{method:'POST',body:fd})).json();if(!j.res)throw 0;
  for(const [id,s] of Object.entries(j.res)){const r=ix.get(+id);if(r){r[3]=s;r[5]=j.t}if(s==='online')on++;else if(s==='offline')off++}
  done=Math.min(i+64,ids.length);$('#spt').textContent=`Sync ${done} / ${ids.length} · ${on} online · ${off} offline`;$('#spb').style.width=done/ids.length*100+'%';rd()}
 }catch(x){$('#spt').textContent='❌ Sync terhenti (cek koneksi/izin). '+done+' IP sudah diproses.'}
 const fd=new FormData();fd.append('t',T);fd.append('do','synclog');fd.append('s',SID);fd.append('n',done);fd.append('on',on);fd.append('off',off);fetch('/ips.php',{method:'POST',body:fd});
 if(done===ids.length)$('#spt').textContent=`✅ Sync selesai: ${done} IP · ${on} online · ${off} offline`}
fetch('/ips.php?data=1&s='+SID).then(r=>r.json()).then(j=>{D=j;ix=new Map(D.map(r=>[+r[0],r]));ap()}).catch(()=>{$('#tb').innerHTML='<tr><td colspan="7" class="mut">Gagal memuat data</td></tr>'});
</script><?php foot();
