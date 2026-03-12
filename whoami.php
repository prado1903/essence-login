<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=utf-8');

echo "SCRIPT_FILENAME: " . ($_SERVER['SCRIPT_FILENAME'] ?? '') . PHP_EOL;
echo "SCRIPT_NAME:     " . ($_SERVER['SCRIPT_NAME'] ?? '') . PHP_EOL;
echo "REQUEST_URI:     " . ($_SERVER['REQUEST_URI'] ?? '') . PHP_EOL;
echo "PHP_SELF:        " . ($_SERVER['PHP_SELF'] ?? '') . PHP_EOL;
echo "LOGADO:          " . (!empty($_SESSION['user_id']) ? 'SIM' : 'NAO') . PHP_EOL;