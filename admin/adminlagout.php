<?php
session_start();
session_destroy();
header("Location: LNS.php");
exit();
?>