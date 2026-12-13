<?php require 'inc.php';$u=me();if($u)hist($u['id'],$u['username'],'LOGOUT','Logout');session_destroy();go('/');
