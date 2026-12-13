<?php require 'inc.php';need();chk();
if(can('scope.all_orgs')&&q("SELECT 1 FROM orgs WHERE id=?",[(int)($_POST['org']??0)])->fetch())$_SESSION['org']=(int)$_POST['org'];
$p=parse_url($_SERVER['HTTP_REFERER']??'',PHP_URL_PATH);if(!$p||$p[0]!=='/'||strpos($p,'//')===0)$p='/dashboard.php';go($p);
