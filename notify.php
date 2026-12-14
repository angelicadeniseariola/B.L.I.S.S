<?php
require 'config/db.php';   

if (empty($_SESSION['c']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(403);
  exit;
}
try {
  q('CALL sp_mark_notifications_read(?::int, NULL::int)', [(int)$_SESSION['c']['customer_id']]);
  http_response_code(204);
} catch (PDOException $x) {
  error_log('BLISS notify: ' . $x->getMessage());
  http_response_code(500);
}