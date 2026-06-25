<?php
// logout.php
require_once __DIR__ . '/includes/auth.php';
secureLogout();
header("Location: login.php");
exit();
?>
