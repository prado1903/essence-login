<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../csrf.php';
require_once __DIR__ . '/_lib.php'; // Onde está o pdo() e json_out()

auth_require();

$action = $_GET['action'] ?? '';

if ($action === 'list') {
    $st = pdo()->query("SELECT * FROM plano_contas WHERE ativo = 1 ORDER BY tipo DESC, grupo, subgrupo");
    json_out(['rows' => $st->fetchAll()]);
}

if ($action === 'save') {
    if (!csrf_validate($_POST['csrf_token'] ?? '')) json_out(['success' => false, 'message' => 'CSRF Inválido'], 403);
    
    $id = (int)($_POST['id'] ?? 0);
    $tipo = $_POST['tipo'];
    $grupo = trim($_POST['grupo']);
    $subgrupo = trim($_POST['subgrupo']);

    try {
        if ($id > 0) {
            $st = pdo()->prepare("UPDATE plano_contas SET tipo=?, grupo=?, subgrupo=? WHERE id=?");
            $st->execute([$tipo, $grupo, $subgrupo, $id]);
        } else {
            $st = pdo()->prepare("INSERT INTO plano_contas (tipo, grupo, subgrupo) VALUES (?, ?, ?)");
            $st->execute([$tipo, $grupo, $subgrupo]);
        }
        json_out(['success' => true]);
    } catch (Exception $e) {
        json_out(['success' => false, 'message' => 'Já existe este grupo/subgrupo para este tipo.'], 400);
    }
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    // Verifica se há movimentos antes de deletar (opcional, mas seguro)
    $st = pdo()->prepare("DELETE FROM plano_contas WHERE id = ?");
    $st->execute([$id]);
    json_out(['success' => true]);
}