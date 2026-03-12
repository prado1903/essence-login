<?php
echo "PHP está funcionando.<br>";
echo "Versão: " . phpversion() . "<br>";
echo "Script: " . $_SERVER['SCRIPT_FILENAME'] . "<br>";
echo "URI: " . $_SERVER['REQUEST_URI'] . "<br>";

// Testa includes
echo "<hr>Testando includes:<br>";
$files = ['config.php', 'helpers.php', 'auth.php'];
foreach ($files as $file) {
    $path = __DIR__ . '/' . $file;
    if (file_exists($path)) {
        echo "✅ $file existe<br>";
    } else {
        echo "❌ $file NÃO existe<br>";
    }
}