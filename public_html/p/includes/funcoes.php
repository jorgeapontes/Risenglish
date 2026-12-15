<?php
/**
 * Funções utilitárias comuns da área logada.
 * Carregado por includes/conexao.php, então fica disponível em todas as páginas.
 */

if (!function_exists('js')) {
    /**
     * Converte um valor PHP em literal JavaScript para usar dentro de blocos <script>.
     * Use SEM aspas em volta:   var nome = <?= js($nome) ?>;
     * Os flags JSON_HEX_* trocam ' " < > & por \u00XX, então o texto não fecha a string JS
     * nem o </script>.
     */
    function js($valor): string
    {
        $json = json_encode($valor, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        return $json === false ? 'null' : $json;
    }
}

if (!function_exists('js_attr')) {
    /**
     * Mesmo que js(), já escapado para ficar dentro de um atributo HTML entre aspas
     * duplas (onclick, onchange, onsubmit). Use SEM aspas em volta:
     *     onclick="abrir(<?= js_attr($nome) ?>)"
     * As aspas da string JSON viram &quot;, que o navegador decodifica antes de rodar o JS.
     * (Não use htmlspecialchars('...') dentro de aspas simples: o navegador decodifica o
     * &#039; e o apóstrofo fecha a string JS.)
     */
    function js_attr($valor): string
    {
        return htmlspecialchars(js($valor), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('url_base')) {
    /**
     * Endereço público do site, sem barra no final (ex.: https://risenglish.com.br).
     * Vem de APP_URL no .env; não usa o header Host, que pode ser forjado.
     */
    function url_base(): string
    {
        return rtrim(getenv('APP_URL') ?: 'https://risenglish.com.br', '/');
    }
}

if (!function_exists('link_notificacao_aula')) {
    /**
     * Caminho absoluto (a partir da raiz do site) da página da aula para cada perfil.
     * O professor abre detalhes_aula?aula_id=X; o aluno abre detalhes_aula?id=X.
     */
    function link_notificacao_aula(string $perfil, int $aula_id, string $ancora = ''): string
    {
        $link = $perfil === 'professor'
            ? '/p/professor/detalhes_aula?aula_id=' . $aula_id
            : '/p/aluno/detalhes_aula?id=' . $aula_id;
        return $link . ($ancora !== '' ? '#' . $ancora : '');
    }
}

if (!function_exists('href_notificacao')) {
    /**
     * Link para exibir uma notificação nas páginas de p/aluno e p/professor (sino do
     * dashboard e página de notificações). Quando a notificação é de uma aula, monta um
     * link relativo à pasta do perfil, que funciona em produção e no ambiente local.
     * Aceita também os links antigos gravados no banco ("detalhes_aula.php?id=X#anotacoes").
     */
    function href_notificacao(string $perfil, array $notif): string
    {
        $link = (string) ($notif['link'] ?? '');
        $aula_id = (int) ($notif['aula_id'] ?? 0);
        if (!$aula_id && preg_match('/[?&](?:id|aula_id)=(\d+)/', $link, $m)) {
            $aula_id = (int) $m[1];
        }
        if ($aula_id > 0) {
            $parametro = $perfil === 'professor' ? 'aula_id' : 'id';
            $ancora = strpos($link, '#anotacoes') !== false ? '#anotacoes' : '';
            return 'detalhes_aula?' . $parametro . '=' . $aula_id . $ancora;
        }
        // Sem aula: só aceita links do próprio site (caminho relativo ou absoluto); o resto vai para a lista
        if ($link === '' || preg_match('#^[a-z][a-z0-9+.-]*:|^//#i', $link)) {
            return 'notificacoes';
        }
        return $link;
    }
}

if (!function_exists('professor_dono_da_aula')) {
    /** true se a aula existe e pertence ao professor informado. */
    function professor_dono_da_aula(PDO $pdo, int $aula_id, int $professor_id): bool
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM aulas WHERE id = :aula_id AND professor_id = :professor_id");
        $stmt->execute([':aula_id' => $aula_id, ':professor_id' => $professor_id]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
