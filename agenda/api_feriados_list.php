<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/_lib.php';

auth_require();

$st = pdo()->query("SELECT id,tipo,dia,mes,dataCompleta,descricao,ativo,criadoEm,atualizadoEm FROM feriados ORDER BY ativo DESC, tipo ASC, mes ASC, dia ASC, dataCompleta ASC, descricao ASC");
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

json_out(['success'=>true,'rows'=>$rows]);