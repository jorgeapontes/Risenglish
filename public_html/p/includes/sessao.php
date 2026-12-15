<?php
/**
 * Configuração única da sessão do site. Toda página que usa $_SESSION deve chamar
 * iniciar_sessao() em vez de session_start(), para o cookie sair sempre igual.
 *
 * - O cookie de sessão dura até fechar o navegador (lifetime 0). Antes o login gravava
 *   um cookie com validade fixa de 30 min, que o PHP não renova, e o usuário caía no
 *   meio do uso.
 * - O servidor guarda os dados da sessão por até 24h sem uso (gc_maxlifetime).
 */

if (!function_exists('iniciar_sessao')) {
    function iniciar_sessao(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.gc_maxlifetime', '86400'); // servidor mantém dados da sessão por 24h

        session_set_cookie_params(sessao_parametros_cookie());
        session_start();
    }
}

if (!function_exists('sessao_parametros_cookie')) {
    /** Parâmetros do cookie de sessão (também usados no logout para apagar o cookie). */
    function sessao_parametros_cookie(): array
    {
        // O domínio continua explícito, como já era: trocar por cookie "host-only" deixaria
        // dois cookies PHPSESSID no navegador de quem já está logado. A porta é removida
        // (localhost:8080 não é um domínio válido para cookie).
        $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));

        return [
            'lifetime' => 0, // 0 = cookie de sessão, dura até fechar o navegador
            'path' => '/',
            'domain' => $host,
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (!empty($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443),
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }
}
