<?php
require_once __DIR__ . '/includes/sessao.php';
iniciar_sessao();
session_unset();
session_destroy();
// Apaga também o cookie de sessão do navegador
$params_cookie = sessao_parametros_cookie();
unset($params_cookie['lifetime']);
setcookie(session_name(), '', ['expires' => time() - 3600] + $params_cookie);
header("Location: login");
exit;
?>