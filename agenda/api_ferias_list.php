<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

$st = pdo()->query("SELECT id,dataInicio,dataFim,descricao,ativo,criadoEm,atualizadoEm FROM ferias ORDER BY ativo DESC, dataInicio DESC, dataFim DESC, id DESC");
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

json_out(['success'=>true,'rows'=>$rows]);