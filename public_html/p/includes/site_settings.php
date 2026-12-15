<?php
// Helper simples para configurações do site (armazenadas no banco): get/set
// A tabela site_settings está em database/schema.sql (não é mais criada a cada acesso)
require_once __DIR__ . '/conexao.php';

function get_setting($key, $default = ''){
    global $pdo;
    $stmt = $pdo->prepare('SELECT setting_value FROM site_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if($row && $row['setting_value'] !== null && $row['setting_value'] !== '') return $row['setting_value'];
    return $default;
}

function set_setting($key, $value){
    global $pdo;
    $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    return $stmt->execute([$key, $value]);
}

?>
