<?php
define('UKLOOLE', true);
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/admin-layout.php';
requireAdmin();
requirePagePermission('applications');

header('Content-Type: application/json');

$id    = (int)($_POST['id'] ?? 0);
$field = $_POST['field'] ?? '';
$value = $_POST['value'] ?? '';

$allowedFields = ['notes', 'has_laptop', 'has_internet'];
if (!$id || !in_array($field, $allowedFields, true)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid request']);
    exit;
}

ensureColumn('applications', 'notes', "`notes` TEXT DEFAULT NULL");
ensureColumn('applications', 'has_laptop', "`has_laptop` TINYINT(1) DEFAULT 0");
ensureColumn('applications', 'has_internet', "`has_internet` TINYINT(1) DEFAULT 0");

$db = db();
if ($field === 'notes') {
    $db->prepare("UPDATE applications SET notes=? WHERE id=?")->execute([$value, $id]);
} else {
    $db->prepare("UPDATE applications SET `$field`=? WHERE id=?")->execute([$value ? 1 : 0, $id]);
}

echo json_encode(['ok' => true]);
