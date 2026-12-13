<?php require 'inc.php';$me=need_perm('menu.history');head('Audit Log');?>
<h2>📜 Audit Log</h2><p class="mut"><?=can('history.all')?'Semua aktivitas di organisasi ini':'Aktivitas Anda'?> · 500 baris terakhir</p>
<div class="card"><?php hist_view(can('history.all')?null:$me['id']);?></div><?php foot();
