<?php
// Sessão: o cookie dura até fechar o navegador (configuração em includes/sessao.php)
require_once __DIR__ . '/sessao.php';
iniciar_sessao();

// Verifica se o usuário está logado
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

// =============================================
// PROTEÇÃO CONTRA SESSION HIJACKING
// Valida IP e User Agent
// =============================================

function getRealIP() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

$ip_atual = getRealIP();
$user_agent_atual = $_SERVER['HTTP_USER_AGENT'] ?? '';

// Compara o user agent sem os números de versão: continua pegando um cookie usado em
// outro navegador/sistema, mas não derruba o usuário quando o navegador se atualiza
// (Chrome 120 -> 121) com a aba aberta.
if (!function_exists('user_agent_sem_versao')) {
    function user_agent_sem_versao(string $ua): string
    {
        return preg_replace('/\d+(?:[._]\d+)*/', '', $ua);
    }
}

if (!isset($_SESSION['user_agent'])) {
    // Sessão aberta antes desta verificação existir: só grava, sem derrubar o usuário
    $_SESSION['user_agent'] = $user_agent_atual;
} elseif (user_agent_sem_versao((string) $_SESSION['user_agent']) !== user_agent_sem_versao($user_agent_atual)) {
    // Possível sequestro de sessão
    session_unset();
    session_destroy();
    header("Location: ../login.php?erro=sessao_invalida");
    exit;
}
?><?php
// =============================================
// MASTER: só usa a área dele (p/master). Qualquer outra página da área logada leva para lá.
// =============================================
if (!empty($_SESSION['user_master'])) {
    // sessões abertas antes da pasta p/master (o master entrava como admin)
    $_SESSION['user_tipo'] = 'master';
    unset($_SESSION['user_master']);
}
if (($_SESSION['user_tipo'] ?? '') === 'master' && basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? '')) !== 'master') {
    header("Location: ../master/monitoramento");
    exit;
}

// =============================================
// REGISTRO DE ACESSO NEGADO
// As páginas de p/admin, p/professor, p/aluno e p/master são de um perfil só. Cada página continua
// fazendo o próprio redirecionamento; aqui só fica o registro na auditoria.
// =============================================
$pasta_perfil = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
if (in_array($pasta_perfil, ['admin', 'professor', 'aluno', 'master'], true)) {
    $pagina_atual = basename($_SERVER['SCRIPT_FILENAME'], '.php');
    $perfis_permitidos = [$pasta_perfil];
    if ($pasta_perfil === 'professor' && $pagina_atual === 'detalhes_aula') {
        $perfis_permitidos[] = 'admin'; // o admin também visualiza os detalhes da aula
    }
    if (!in_array($_SESSION['user_tipo'] ?? '', $perfis_permitidos, true)) {
        require_once __DIR__ . '/auditoria.php';
        registrar_auditoria('acesso_negado', "Tentou abrir {$pasta_perfil}/{$pagina_atual} sem permissão", 'pagina');
    }
}
