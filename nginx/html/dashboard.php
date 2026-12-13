<?php require 'inc.php';$me=need_perm('menu.dashboard');$O=oid();
$sn=(int)q("SELECT COUNT(*) FROM subnets WHERE org_id=?",[$O])->fetchColumn();
$s=q("SELECT COUNT(*) t,SUM(status='online') a,SUM(status='offline') d,SUM(status='unknown') u,SUM(status='online' OR note<>'') used,SUM(version=4) v4,SUM(version=6) v6 FROM ips WHERE org_id=? AND kind='host'",[$O])->fetch();
$t=(int)$s['t'];$a=(int)$s['a'];$d=(int)$s['d'];$u=(int)$s['u'];$used=(int)$s['used'];
$pc=function($n)use($t){return $t?round($n*100/$t,1):0;};
$ps=q("SELECT IFNULL(s.cidr,'Manual') c,COUNT(*) t,SUM(i.status='online') a,SUM(i.status='offline') d,SUM(i.status='unknown') u,SUM(i.status='online' OR i.note<>'') used FROM ips i LEFT JOIN subnets s ON s.id=i.subnet_id WHERE i.org_id=? AND i.kind='host' GROUP BY i.subnet_id,s.cidr ORDER BY t DESC LIMIT 12",[$O])->fetchAll();
$hs=q("SELECT * FROM history WHERE org_id=? ".(can('history.all')?"":"AND user_id=? ")."ORDER BY id DESC LIMIT 5",can('history.all')?[$O]:[$O,$me['id']])->fetchAll();
head('Dashboard');?>
<div class="row" style="justify-content:space-between"><div><h2>Halo, <?=h(ucfirst($me['username']))?> 👋</h2><p class="mut">Ringkasan IP address · <?=h(org_name())?></p></div><div class="big" id="clk" style="word-break:normal"></div></div>
<div class="grid">
<div class="card stat"><small>Subnet</small><b><?=$sn?></b><span class="pill v">terdaftar</span></div>
<div class="card stat"><small>Address (host)</small><b><?=number_format($t)?></b><span class="pill v">v4 <?=(int)$s['v4']?> · v6 <?=(int)$s['v6']?></span></div>
<div class="card stat"><small>Usage</small><b><?=$pc($used)?>%</b><span class="pill v"><?=number_format($used)?> terpakai</span></div>
<div class="card stat"><small>Aktif</small><b><?=number_format($a)?></b><span class="pill okp"><?=$pc($a)?>%</span></div>
<div class="card stat"><small>Down</small><b><?=number_format($d)?></b><span class="pill off2"><?=$pc($d)?>%</span></div>
<div class="card stat"><small>Belum dicek</small><b><?=number_format($u)?></b><span class="pill wn"><?=$pc($u)?>%</span></div></div>
<div class="grid sg"><div class="card"><h3>Status address</h3><div class="row" style="flex-wrap:nowrap;gap:22px">
<?php $seg=[[$a,'#00dc96','Aktif'],[$d,'#ff4d6d','Down'],[$u,'#9aa0c8','Belum dicek']];$off=25;?>
<svg class="donut" viewBox="0 0 42 42"><circle cx="21" cy="21" r="15.9155" fill="none" stroke="rgba(128,128,160,.25)" stroke-width="6"/>
<?php foreach($seg as $x){if(!$t||!$x[0])continue;$l=$x[0]*100/$t;echo '<circle cx="21" cy="21" r="15.9155" fill="none" stroke="'.$x[1].'" stroke-width="6" stroke-dasharray="'.round($l,2).' '.round(100-$l,2).'" stroke-dashoffset="'.round($off,2).'"/>';$off-=$l;}?>
<text x="21" y="22.5" text-anchor="middle" font-size="6" font-weight="700" fill="currentColor"><?=number_format($t)?></text><text x="21" y="27" text-anchor="middle" font-size="2.6" fill="#9aa0c8">address</text></svg>
<div class="lg" style="flex-direction:column;gap:8px"><?php foreach($seg as $x)echo '<span><i style="background:'.$x[1].'"></i>'.$x[2].' — '.number_format($x[0]).' ('.$pc($x[0]).'%)</span>';?></div></div></div>
<div class="card"><h3>Usage per subnet</h3><?php if(!$ps)echo '<p class="mut">Belum ada data. Tambahkan subnet di menu Manage IP.</p>';
foreach($ps as $r){$tt=max(1,(int)$r['t']);echo '<div style="margin:12px 0"><div class="row" style="justify-content:space-between"><code>'.h($r['c']).'</code><small class="mut">usage '.round($r['used']*100/$tt,1).'% · '.(int)$r['used'].'/'.(int)$r['t'].'</small></div><div class="ub"><span style="width:'.($r['a']*100/$tt).'%;background:#00dc96"></span><span style="width:'.($r['d']*100/$tt).'%;background:#ff4d6d"></span><span style="width:'.($r['u']*100/$tt).'%;background:#9aa0c8"></span></div></div>';}?>
<div class="lg"><span><i style="background:#00dc96"></i>Aktif</span><span><i style="background:#ff4d6d"></i>Down</span><span><i style="background:#9aa0c8"></i>Belum dicek</span></div></div></div>
<div class="card"><h3>Aktivitas terakhir</h3><table><thead><tr><th>Waktu</th><th>Aksi</th><th>User</th><th>Detail</th></tr></thead><tbody>
<?php foreach($hs as $r)echo '<tr><td class="nw">'.h($r['created_at']).'</td><td><span class="tag">'.h($r['action']).'</span></td><td>'.h($r['username']).'</td><td>'.h($r['detail']).'</td></tr>';if(!$hs)echo '<tr><td colspan="4" class="mut">Belum ada aktivitas</td></tr>';?></tbody></table></div>
<script>const ck=()=>{document.getElementById('clk').textContent=new Date().toLocaleString('id-ID',{dateStyle:'full',timeStyle:'medium'})};ck();setInterval(ck,1000)</script>
<?php foot();
