<?php
// api/validation_rules.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/validation.php';

echo json_encode(getValidationRules(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit();
?>
